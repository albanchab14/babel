<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Vote;
use App\Services\Babel\AdresseEnregistrementService;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VoteController extends Controller
{
    public function upsert(
        Request $request,
        string $adresse,
        Moteur $moteur,
        AdresseEnregistrementService $adresses,
    ): JsonResponse {
        $valide = $request->validate([
            'valeur' => ['required', 'integer', Rule::in([1, -1])],
        ]);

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

    public function index(Request $request): JsonResponse
    {
        $valide = $request->validate([
            'lot' => ['sometimes', 'integer', 'min:1'],
            'taille' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $lot = (int) ($valide['lot'] ?? 1);
        $taille = (int) ($valide['taille'] ?? 20);

        $requete = Vote::query()
            ->where('utilisateur_id', $request->user()->id)
            ->with('adresse.bibliotheque')
            ->orderByDesc('created_at');

        $total = $requete->count();
        $elements = $requete
            ->forPage($lot, $taille)
            ->get()
            ->map(fn (Vote $v): array => [
                'bibliotheque' => $v->adresse->bibliotheque->identifiant,
                'adresse' => $v->adresse->formater(),
                'valeur' => (int) $v->valeur,
                'cree_le' => $v->created_at->toIso8601String(),
            ])
            ->values();

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }
}
