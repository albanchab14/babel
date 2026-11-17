<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Api\Reseau\DecouverteController;
use App\Http\Controllers\Controller;
use App\Models\Bibliotheque;
use App\Services\Babel\BibliothequeLocaleService;
use App\Services\Babel\ClientPairService;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BibliothequeReseauController extends Controller
{
    public function collections(
        Request $request,
        string $identifiant,
        Moteur $moteur,
        BibliothequeLocaleService $bibliotheques,
        ClientPairService $clientPair,
        DecouverteController $decouverte,
    ): JsonResponse {
        $locale = $bibliotheques->locale($moteur);
        if ($identifiant === $locale->identifiant) {
            return $decouverte->collections($request);
        }

        $pair = Bibliotheque::firstWhere('identifiant', $identifiant);
        if (! $pair) {
            return $this->bibliothequeInconnue();
        }

        $valide = $request->validate([
            'lot' => ['sometimes', 'integer', 'min:1'],
            'taille' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $res = $clientPair->getJsonContrat($pair, '/collections', [
            'lot' => (int) ($valide['lot'] ?? 1),
            'taille' => (int) ($valide['taille'] ?? 20),
        ]);

        if (! $res['ok']) {
            return $this->reponseErreurPair($res);
        }

        return response()->json($res['data']);
    }

    public function collection(
        string $identifiant,
        string $id,
        Moteur $moteur,
        BibliothequeLocaleService $bibliotheques,
        ClientPairService $clientPair,
        DecouverteController $decouverte,
    ): JsonResponse {
        $locale = $bibliotheques->locale($moteur);
        if ($identifiant === $locale->identifiant) {
            return $decouverte->collection($id);
        }

        $pair = Bibliotheque::firstWhere('identifiant', $identifiant);
        if (! $pair) {
            return $this->bibliothequeInconnue();
        }

        $res = $clientPair->getJsonContrat($pair, '/collections/'.rawurlencode($id));
        if (! $res['ok']) {
            return $this->reponseErreurPair($res);
        }

        $collection = $res['data'];
        $pages = $collection['pages'] ?? [];

        if (is_array($pages) && $pages !== []) {
            $adresses = array_values(array_unique(array_filter(array_column($pages, 'adresse'))));
            $lectures = $clientPair->lectures($pair, $adresses);
            if (! $lectures['ok']) {
                return $this->reponseErreurPair($lectures);
            }

            $pagesFiltrees = [];
            foreach ($pages as $page) {
                $adr = $page['adresse'] ?? null;
                $texte = is_string($adr) ? ($lectures['textes'][$adr] ?? null) : null;
                if ($texte !== null && ! $clientPair->contientTexteBanni($texte)) {
                    $pagesFiltrees[] = $page;
                }
            }

            $collection['pages'] = $pagesFiltrees;
            $collection['nombre_pages'] = count($pagesFiltrees);
        }

        return response()->json($collection);
    }

    public function pagesPopulaires(
        Request $request,
        string $identifiant,
        Moteur $moteur,
        BibliothequeLocaleService $bibliotheques,
        ClientPairService $clientPair,
        DecouverteController $decouverte,
    ): JsonResponse {
        $locale = $bibliotheques->locale($moteur);
        if ($identifiant === $locale->identifiant) {
            return $decouverte->pagesPopulaires($request);
        }

        $pair = Bibliotheque::firstWhere('identifiant', $identifiant);
        if (! $pair) {
            return $this->bibliothequeInconnue();
        }

        $valide = $request->validate([
            'taille' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $res = $clientPair->getJsonContrat($pair, '/pages-populaires', [
            'taille' => (int) ($valide['taille'] ?? 20),
        ]);

        if (! $res['ok']) {
            return $this->reponseErreurPair($res);
        }

        $elements = $res['data']['elements'] ?? [];
        if (is_array($elements) && $elements !== []) {
            $adresses = array_values(array_unique(array_filter(array_column($elements, 'adresse'))));
            $lectures = $clientPair->lectures($pair, $adresses);
            if (! $lectures['ok']) {
                return $this->reponseErreurPair($lectures);
            }

            $elementsFiltres = [];
            foreach ($elements as $el) {
                $adr = $el['adresse'] ?? null;
                $texte = is_string($adr) ? ($lectures['textes'][$adr] ?? null) : null;
                if ($texte !== null && ! $clientPair->contientTexteBanni($texte)) {
                    $elementsFiltres[] = $el;
                }
            }

            $res['data']['elements'] = $elementsFiltres;
        }

        return response()->json($res['data']);
    }

    private function bibliothequeInconnue(): JsonResponse
    {
        return response()->json([
            'erreurs' => [[
                'code' => 'ERR_UNKNOWN_LIBRARY',
                'champ' => 'identifiant',
                'message' => 'Cette bibliothèque ne fait pas partie du réseau.',
            ]],
        ], 404);
    }

    /**
     * @param array{statut: int, erreurs: list<array<string, mixed>>, retry_after?: int} $res
     */
    private function reponseErreurPair(array $res): JsonResponse
    {
        $headers = isset($res['retry_after']) ? ['Retry-After' => (string) $res['retry_after']] : [];

        return response()->json(['erreurs' => $res['erreurs']], $res['statut'], $headers);
    }
}
