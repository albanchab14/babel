<?php

namespace App\Services\Babel;

use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class ClientPairService
{
    public function __construct(
        private readonly ValidateurReponsePair $validateurReponse,
    ) {}

    public function enregistrerSucces(Bibliotheque $pair): void
    {
        $pair->forceFill([
            'echecs_consecutifs' => 0,
            'etat' => 'en_ligne',
            'dernier_contact_le' => now(),
        ])->save();
    }

    public function enregistrerEchec(Bibliotheque $pair): void
    {
        $echecs = $pair->echecs_consecutifs + 1;
        $pair->forceFill([
            'echecs_consecutifs' => $echecs,
            'etat' => $echecs >= 3 ? 'hors_ligne' : $pair->etat,
        ])->save();
    }

    /**
     * @return array{ok: true, texte: string}
     *                                        | array{ok: false, statut: int, erreurs: list<array{code: string, champ: string|null, message: string}>, retry_after?: int}
     */
    public function lirePage(Bibliotheque $pair, string $adresse): array
    {
        $url = rtrim($pair->url_actuelle, '/').'/api/v1/pages/'.rawurlencode($adresse);

        try {
            $response = Http::timeout(2)->acceptJson()->get($url);
        } catch (\Throwable) {
            $this->enregistrerEchec($pair);

            return $this->pairInjoignable();
        }

        if ($response->status() === 429) {
            return $this->pairOccupe($response);
        }

        if ($response->status() === 404) {
            $this->enregistrerSucces($pair);
            $erreursRaw = $response->json('erreurs');
            if (is_array($erreursRaw) && $erreursRaw !== []) {
                $erreursFormatees = [];
                foreach ($erreursRaw as $err) {
                    if (is_array($err) && is_string($err['code'] ?? null) && is_string($err['message'] ?? null)) {
                        $erreursFormatees[] = [
                            'code' => $err['code'],
                            'champ' => is_string($err['champ'] ?? null) ? $err['champ'] : null,
                            'message' => $err['message'],
                        ];
                    }
                }
                if ($erreursFormatees !== []) {
                    return ['ok' => false, 'statut' => 404, 'erreurs' => $erreursFormatees];
                }
            }

            return [
                'ok' => false,
                'statut' => 404,
                'erreurs' => [[
                    'code' => 'ERR_OUT_OF_BOUNDS',
                    'champ' => 'adresse',
                    'message' => "Cette page n'existe pas.",
                ]],
            ];
        }

        $data = $response->json();
        if (! $response->successful() || ! $this->validateurReponse->validerPage($data)) {
            $this->enregistrerEchec($pair);

            return $this->pairInjoignable();
        }

        $this->enregistrerSucces($pair);

        return ['ok' => true, 'texte' => $data['texte']];
    }

    /**
     * @param  list<string>  $adresses
     * @return array{ok: true, textes: array<string, string|null>}
     *                                                             | array{ok: false, statut: int, erreurs: list<array{code: string, champ: string|null, message: string}>, retry_after?: int}
     */
    public function lectures(Bibliotheque $pair, array $adresses): array
    {
        $url = rtrim($pair->url_actuelle, '/').'/api/v1/lectures';
        $textes = [];

        foreach (array_chunk($adresses, 50) as $lot) {
            try {
                $response = Http::timeout(2)->acceptJson()->post($url, ['adresses' => $lot]);
            } catch (\Throwable) {
                $this->enregistrerEchec($pair);

                return $this->pairInjoignable();
            }

            if ($response->status() === 429) {
                return $this->pairOccupe($response);
            }

            $data = $response->json();
            if (! $response->successful() || ! $this->validateurReponse->validerLectures($data, count($lot))) {
                $this->enregistrerEchec($pair);

                return $this->pairInjoignable();
            }

            $this->enregistrerSucces($pair);

            foreach ($data['elements'] as $el) {
                $t = $el['texte'] ?? null;
                $textes[$el['adresse']] = $this->estTextePageValide($t) ? $t : null;
            }
        }

        return ['ok' => true, 'textes' => $textes];
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  callable(mixed): bool|null  $validateurContrat
     * @return array{ok: true, data: array<string, mixed>}
     *                                                     | array{ok: false, statut: int, erreurs: list<array{code: string, champ: string|null, message: string}>, retry_after?: int}
     */
    public function getJsonContrat(
        Bibliotheque $pair,
        string $chemin,
        array $query = [],
        ?callable $validateurContrat = null,
    ): array {
        $url = rtrim($pair->url_actuelle, '/').'/api/v1'.$chemin;

        try {
            $response = Http::timeout(2)->acceptJson()->get($url, $query);
        } catch (\Throwable) {
            $this->enregistrerEchec($pair);

            return $this->pairInjoignable();
        }

        if ($response->status() === 429) {
            return $this->pairOccupe($response);
        }

        if ($response->status() === 404) {
            $this->enregistrerSucces($pair);

            return [
                'ok' => false,
                'statut' => 404,
                'erreurs' => [[
                    'code' => 'ERR_NOT_FOUND',
                    'champ' => 'id',
                    'message' => "Cette ressource n'existe pas ou n'est pas visible.",
                ]],
            ];
        }

        $data = $response->json();
        if (! $response->successful() || ! is_array($data)) {
            $this->enregistrerEchec($pair);

            return $this->pairInjoignable();
        }

        if ($validateurContrat !== null && ! $validateurContrat($data)) {
            $this->enregistrerEchec($pair);

            return $this->pairInjoignable();
        }

        $this->enregistrerSucces($pair);

        return ['ok' => true, 'data' => $data];
    }

    public function estTextePageValide(mixed $texte): bool
    {
        return $this->validateurReponse->estTextePageValide($texte);
    }

    public function contientTexteBanni(string $texte): bool
    {
        $bannis = TexteBanni::where('statut', 'applique')->pluck('texte');

        foreach ($bannis as $banni) {
            if (str_contains($texte, $banni)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{ok: false, statut: 502, erreurs: list<array{code: string, champ: string, message: string}>}
     */
    private function pairInjoignable(): array
    {
        return [
            'ok' => false,
            'statut' => 502,
            'erreurs' => [[
                'code' => 'ERR_PEER_UNREACHABLE',
                'champ' => 'bibliotheque',
                'message' => 'La bibliothèque voisine ne répond pas.',
            ]],
        ];
    }

    /**
     * @return array{ok: false, statut: 503, erreurs: list<array{code: string, champ: string, message: string}>, retry_after?: int}
     */
    private function pairOccupe(Response $response): array
    {
        $retryAfter = $response->header('Retry-After');
        $res = [
            'ok' => false,
            'statut' => 503,
            'erreurs' => [[
                'code' => 'ERR_PEER_BUSY',
                'champ' => 'bibliotheque',
                'message' => 'La bibliothèque voisine est occupée, réessayez plus tard.',
            ]],
        ];

        if (is_numeric($retryAfter) && (int) $retryAfter >= 1) {
            $res['retry_after'] = (int) $retryAfter;
        }

        return $res;
    }
}
