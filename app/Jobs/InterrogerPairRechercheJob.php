<?php

namespace App\Jobs;

use App\Events\RechercheReseauTerminee;
use App\Events\ResultatPairRecu;
use App\Models\Bibliotheque;
use App\Services\Babel\ClientPairService;
use App\Services\Babel\ValidateurAdresse;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class InterrogerPairRechercheJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $rechercheIdentifiant,
        public readonly int $bibliothequeId,
        public readonly string $texteNormalise,
        public readonly string $mode,
    ) {}

    public function handle(ClientPairService $clientPair, ValidateurAdresse $validateur): void
    {
        $pair = Bibliotheque::find($this->bibliothequeId);
        if (! $pair) {
            return;
        }

        $resultat = $this->interroger($pair, $clientPair, $validateur);
        $cleCache = "recherche_reseau:{$this->rechercheIdentifiant}";

        $etat = Cache::get($cleCache);
        if (! is_array($etat)) {
            return;
        }

        $etat['resultats'][] = $resultat;
        $estTerminee = count($etat['resultats']) >= count($etat['interroges']);

        if ($estTerminee) {
            $etat['etat'] = 'terminee';
        }

        Cache::put($cleCache, $etat, now()->addMinutes(15));

        ResultatPairRecu::dispatch($this->rechercheIdentifiant, $resultat);

        if ($estTerminee) {
            $ontRepondu = 0;
            $absents = $etat['absents'];

            foreach ($etat['resultats'] as $r) {
                if ($r['statut'] === 'trouve') {
                    $ontRepondu++;
                } else {
                    $absents[] = $r['bibliotheque'];
                }
            }

            RechercheReseauTerminee::dispatch(
                $this->rechercheIdentifiant,
                count($etat['interroges']),
                $ontRepondu,
                array_values(array_unique($absents)),
            );
        }
    }

    /**
     * @return array{bibliotheque: string, statut: string, adresse: string|null, texte_normalise: string|null, recu_le: string}
     */
    private function interroger(
        Bibliotheque $pair,
        ClientPairService $clientPair,
        ValidateurAdresse $validateur,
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

        $adresse = $response->json('adresse');
        $texteNormalise = $response->json('texte_normalise');
        $valide = is_string($adresse) && $validateur->valider($adresse)['valide'];

        if (! $response->successful() || ! $valide || ! is_string($texteNormalise)) {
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
            'adresse' => $adresse,
            'texte_normalise' => $texteNormalise,
            'recu_le' => now()->toIso8601String(),
        ];
    }
}
