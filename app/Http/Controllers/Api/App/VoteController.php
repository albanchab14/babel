<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\UpsertVoteRequest;
use App\Http\Requests\PaginationRequest;
use App\Http\Resources\VoteResource;
use App\Models\Vote;
use App\Services\Babel\AdresseEnregistrementService;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VoteController extends Controller
{
    public function upsert(
        UpsertVoteRequest $request,
        string $adresse,
        Moteur $moteur,
        AdresseEnregistrementService $adresses,
    ): JsonResponse {
        $valide = $request->validated();

        $bib = $request->query('bibliotheque');
        $res = $adresses->validerEtEnregistrer($adresse, is_string($bib) ? $bib : null, $moteur);
        if (! $res['ok']) {
            return response()->json(['erreurs' => $res['erreurs']], $res['statut']);
        }

        $adresseModel = $res['adresse'];
        $bibliotheque = $res['bibliotheque'];

        Vote::upsert(
            [[
                'utilisateur_id' => $request->user()->id,
                'adresse_id' => $adresseModel->id,
                'valeur' => (int) $valide['valeur'],
                'created_at' => now(),
            ]],
            ['utilisateur_id', 'adresse_id'],
            ['valeur'],
        );

        $score = (int) $adresseModel->votes()->sum('valeur') + $adresseModel->marquePages()->count();

        return response()->json([
            'bibliotheque' => $bibliotheque->identifiant,
            'adresse' => $adresse,
            'mon_vote' => (int) $valide['valeur'],
            'score' => $score,
        ]);
    }

    public function destroy(
        Request $request,
        string $adresse,
        Moteur $moteur,
        AdresseEnregistrementService $adresses,
    ): JsonResponse {
        $bib = $request->query('bibliotheque');
        $res = $adresses->validerEtEnregistrer($adresse, is_string($bib) ? $bib : null, $moteur);
        if (! $res['ok']) {
            return response()->json(['erreurs' => $res['erreurs']], $res['statut']);
        }

        $adresseModel = $res['adresse'];
        $bibliotheque = $res['bibliotheque'];

        Vote::query()
            ->where('utilisateur_id', $request->user()->id)
            ->where('adresse_id', $adresseModel->id)
            ->delete();

        $score = (int) $adresseModel->votes()->sum('valeur') + $adresseModel->marquePages()->count();

        return response()->json([
            'bibliotheque' => $bibliotheque->identifiant,
            'adresse' => $adresse,
            'mon_vote' => null,
            'score' => $score,
        ]);
    }

    public function index(PaginationRequest $request): JsonResponse
    {
        $lot = $request->lot();
        $taille = $request->taille();

        $requete = Vote::query()
            ->where('utilisateur_id', $request->user()->id)
            ->with('adresse.bibliotheque')
            ->orderByDesc('created_at');

        $total = $requete->count();
        $elements = VoteResource::collection(
            $requete->forPage($lot, $taille)->get(),
        )->resolve($request);

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }
}
