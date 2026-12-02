<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreSignalementRequest;
use App\Http\Requests\PaginationRequest;
use App\Http\Resources\SignalementResource;
use App\Models\Annotation;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Signalement;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class SignalementController extends Controller
{
    public function store(StoreSignalementRequest $request): JsonResponse
    {
        $valide = $request->validated();

        $auth = auth('sanctum')->user();
        $user = $auth instanceof User ? $auth : null;
        $type = $valide['cible']['type'];
        $idCible = $valide['cible']['id'];

        $colonnes = [
            'annotation_id' => null,
            'collection_id' => null,
            'lien_court_id' => null,
        ];

        if ($type === 'annotation') {
            $cible = Annotation::query()
                ->whereKey($idCible)
                ->where('est_publique', true)
                ->whereNull('masque_le')
                ->first();
            if (! $cible) {
                return $this->introuvable();
            }
            $colonnes['annotation_id'] = $cible->id;
        } elseif ($type === 'collection') {
            $cible = Collection::query()
                ->whereKey($idCible)
                ->where('est_publique', true)
                ->whereNull('masque_le')
                ->first();
            if (! $cible) {
                return $this->introuvable();
            }
            $colonnes['collection_id'] = $cible->id;
        } else {
            $cible = LienCourt::query()
                ->where('slug', $idCible)
                ->whereNull('masque_le')
                ->first();
            if (! $cible) {
                return $this->introuvable();
            }
            $colonnes['lien_court_id'] = $cible->id;
        }

        if ($user !== null) {
            $existant = Signalement::query()
                ->where('auteur_id', $user->id)
                ->where('annotation_id', $colonnes['annotation_id'])
                ->where('collection_id', $colonnes['collection_id'])
                ->where('lien_court_id', $colonnes['lien_court_id'])
                ->with('lienCourt')
                ->first();

            if ($existant) {
                return response()->json((new SignalementResource($existant))->resolve($request), 200);
            }
        }

        $signalement = Signalement::create([
            ...$colonnes,
            'auteur_id' => $user?->id,
            'motif' => $valide['motif'],
            'statut' => 'en_attente',
        ]);

        $signalement->load('lienCourt');

        return response()->json((new SignalementResource($signalement))->resolve($request), 201);
    }

    public function index(PaginationRequest $request): JsonResponse
    {
        $lot = $request->lot();
        $taille = $request->taille();

        $requete = Signalement::query()
            ->where('auteur_id', $request->user()->id)
            ->with('lienCourt')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $total = $requete->count();
        $elements = SignalementResource::collection(
            $requete->forPage($lot, $taille)->get(),
        )->resolve($request);

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }

    private function introuvable(): JsonResponse
    {
        return response()->json([
            'erreurs' => [[
                'code' => 'ERR_NOT_FOUND',
                'champ' => 'id',
                'message' => "Cette ressource n'existe pas ou n'est pas visible.",
            ]],
        ], 404);
    }
}
