<?php

namespace App\Jobs;

use App\Events\RechercheReseauTerminee;
use App\Events\ResultatPairRecu;
use App\Models\Bibliotheque;
use App\Services\Babel\ClientPairService;
use App\Services\Babel\ValidateurReponsePair;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class InterrogerPairRechercheJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $rechercheIdentifiant,
        public readonly int $bibliothequeId,
        public readonly string $texteNormalise,
        public readonly string $mode,
    ) {}

    public function handle(ClientPairService $clientPair, ValidateurReponsePair $validateurReponse): void
    {
        $pair = Bibliotheque::find($this->bibliothequeId);
        if (! $pair) {
            return;
        }

        $resultat = $this->interroger($pair, $clientPair, $validateurReponse);
        $cleCache = "recherche_reseau:{$this->rechercheIdentifiant}";
        $cleVerrou = "lock:{$cleCache}";

        $estNouveau = false;
        $estTerminee = false;
        $totalInterroges = 0;
        $ontRepondu = 0;
        $absentsFinaux = [];

        Cache::lock($cleVerrou, 5)->block(5, function () use (
            $cleCache,
            $resultat,
            &$estNouveau,
            &$estTerminee,
            &$totalInterroges,
            &$ontRepondu,
            &$absentsFinaux,
        ): void {
            $etat = Cache::get($cleCache);
            if (! is_array($etat)) {
                return;
            }

            $dejaPresent = false;
            $resultatsActuels = is_array($etat['resultats'] ?? null) ? $etat['resultats'] : [];
            foreach ($resultatsActuels as $rExistant) {
                if (is_array($rExistant) && ($rExistant['bibliotheque'] ?? null) === $resultat['bibliotheque']) {
                    $dejaPresent = true;
                    break;
                }
            }

            if ($dejaPresent) {
                return;
            }

            $estNouveau = true;
            $etat['resultats'][] = $resultat;
            $totalInterroges = count($etat['interroges']);
            $estTerminee = count($etat['resultats']) >= $totalInterroges;

            if ($estTerminee) {
                $etat['etat'] = 'terminee';
            }

            Cache::put($cleCache, $etat, now()->addMinutes(15));

            if ($estTerminee) {
                $absentsFinaux = $etat['absents'];

                foreach ($etat['resultats'] as $r) {
                    if ($r['statut'] === 'trouve') {
                        $ontRepondu++;
                    } else {
                        $absentsFinaux[] = $r['bibliotheque'];
                    }
                }

                $absentsFinaux = array_values(array_unique($absentsFinaux));
            }
        });

        if (! $estNouveau) {
            return;
        }

        $this->diffuserSansEchec(function () use ($resultat): void {
            ResultatPairRecu::dispatch($this->rechercheIdentifiant, $resultat);
        });

        if ($estTerminee) {
            $this->diffuserSansEchec(function () use ($totalInterroges, $ontRepondu, $absentsFinaux): void {
                RechercheReseauTerminee::dispatch(
                    $this->rechercheIdentifiant,
                    $totalInterroges,
                    $ontRepondu,
                    $absentsFinaux,
                );
            });
        }
    }

    /**
     * @return array{bibliotheque: string, statut: string, adresse: string|null, texte_normalise: string|null, recu_le: string}
     */
    private function interroger(
        Bibliotheque $pair,
        ClientPairService $clientPair,
        ValidateurReponsePair $validateurReponse,
    ): array {
        $url = rtrim($pair->url_actuelle, '/').'/api/v1/recherches';

        try {
            $response = Http::timeout(2)->acceptJson()->post($url, [
                'texte' => $this->texteNormalise,
                'mode' => $this->mode,
            ]);
        } catch (\Throwable) {
            $clientPair->enregistrerEchec($pair);

            return [
                'bibliotheque' => $pair->identifiant,
                'statut' => 'sans_reponse',
                'adresse' => null,
                'texte_normalise' => null,
                'recu_le' => now()->toIso8601String(),
            ];
        }

        if ($response->status() === 429) {
            return [
                'bibliotheque' => $pair->identifiant,
                'statut' => 'occupe',
                'adresse' => null,
                'texte_normalise' => null,
                'recu_le' => now()->toIso8601String(),
            ];
        }

        $data = $response->json();

        if (! $response->successful() || ! $validateurReponse->validerRecherche($data)) {
            $clientPair->enregistrerEchec($pair);

            return [
                'bibliotheque' => $pair->identifiant,
                'statut' => 'sans_reponse',
                'adresse' => null,
                'texte_normalise' => null,
                'recu_le' => now()->toIso8601String(),
            ];
        }

        $clientPair->enregistrerSucces($pair);

        return [
            'bibliotheque' => $pair->identifiant,
            'statut' => 'trouve',
            'adresse' => $data['adresse'],
            'texte_normalise' => $data['texte_normalise'],
            'recu_le' => now()->toIso8601String(),
        ];
    }

    private function diffuserSansEchec(callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            Log::warning("Diffusion Reverb ignorée pour la recherche {$this->rechercheIdentifiant} : {$e->getMessage()}");
        }
    }
}
