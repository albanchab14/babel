<?php

namespace App\Http\Controllers\Api\Reseau;

use App\Http\Controllers\Controller;
use App\Services\Babel\ActiviteService;
use App\Services\Babel\BibliothequeLocaleService;
use Babel\Moteur\Erreur\CodeErreur;
use Babel\Moteur\Erreur\ErreurMoteur;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PageController extends Controller
{
    public function show(
        string $adresse,
        Moteur $moteur,
        ActiviteService $activite,
        BibliothequeLocaleService $bibliotheques,
    ): JsonResponse {
        try {
            $texte = $moteur->lire($adresse);
        } catch (ErreurMoteur $e) {
            $seulementHorsLimites = collect($e->erreurs())
                ->every(fn ($err) => $err->code === CodeErreur::HorsLimites);

            return response()->json(
                ['erreurs' => $e->versTableau()],
                $seulementHorsLimites ? 404 : 422,
            );
        }

        $activite->enregistrerPageLue();
        $locale = $bibliotheques->locale($moteur);

        return response()->json([
            'bibliotheque' => $locale->identifiant,
            'adresse' => $adresse,
            'texte' => $texte,
        ]);
    }

    public function lectures(
        Request $request,
        Moteur $moteur,
        BibliothequeLocaleService $bibliotheques,
    ): JsonResponse {
        $valide = $request->validate([
            'adresses' => ['required', 'array', 'min:1', 'max:50'],
        ]);

        $locale = $bibliotheques->locale($moteur);
        $elements = [];

        foreach ($valide['adresses'] as $adrBrute) {
            $adr = match (true) {
                is_string($adrBrute) => $adrBrute,
                $adrBrute === null => '',
                is_scalar($adrBrute) => (string) $adrBrute,
                default => '',
            };

            try {
                $texte = $moteur->lire($adr);
                $elements[] = [
                    'adresse' => $adr,
                    'texte' => $texte,
                    'erreurs' => null,
                ];
            } catch (ErreurMoteur $e) {
                $elements[] = [
                    'adresse' => $adr,
                    'texte' => null,
                    'erreurs' => $e->versTableau(),
                ];
            }
        }

        return response()->json([
            'bibliotheque' => $locale->identifiant,
            'elements' => $elements,
        ]);
    }
}
