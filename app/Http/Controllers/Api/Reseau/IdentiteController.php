<?php

namespace App\Http\Controllers\Api\Reseau;

use App\Http\Controllers\Controller;
use App\Services\Babel\BibliothequeLocaleService;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;

class IdentiteController extends Controller
{
    public function __invoke(Moteur $moteur, BibliothequeLocaleService $bibliotheques): JsonResponse
    {
        $locale = $bibliotheques->locale($moteur);

        return response()->json([
            'identifiant' => $locale->identifiant,
            'nom' => $locale->nom,
            'description' => $locale->description ?? '',
            'empreinte_cle' => $moteur->empreinte(),
            'algorithme' => Moteur::ALGORITHME,
            'contrat' => config('babel.contrat', '1.1.0'),
            'application_web' => config('app.frontend_url') ?: null,
        ]);
    }
}
