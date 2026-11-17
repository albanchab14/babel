<?php

namespace App\Http\Controllers\Api\Reseau;

use App\Http\Controllers\Controller;
use App\Services\Babel\RechercheService;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RechercheController extends Controller
{
    public function __invoke(Request $request, Moteur $moteur, RechercheService $service): JsonResponse
    {
        $reponse = $service->chercher(
            $request->input('texte'),
            $request->input('mode'),
            $moteur,
        );

        if (! $reponse['ok']) {
            return response()->json(['erreurs' => $reponse['erreurs']], $reponse['statut']);
        }

        return response()->json($reponse['resultat']);
    }
}
