<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\AjouterPageCollectionRequest;
use App\Http\Requests\App\ReordonnerPagesCollectionRequest;
use App\Http\Requests\App\StoreCollectionRequest;
use App\Http\Requests\App\UpdateCollectionRequest;
use App\Http\Requests\PaginationRequest;
use App\Http\Resources\CollectionDetailResource;
use App\Http\Resources\CollectionResumeResource;
use App\Models\Collection;
use App\Services\Babel\CollectionService;
use App\Services\Babel\VerificateurTexteBanniService;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CollectionController extends Controller
{
    public function index(PaginationRequest $request): JsonResponse
    {
        $lot = $request->lot();
        $taille = $request->taille();

        $requete = Collection::query()
            ->where('utilisateur_id', $request->user()->id)
            ->withCount('pages')
            ->orderByDesc('updated_at')
            ->orderByDesc('id');

        $total = $requete->count();
        $elements = CollectionResumeResource::collection(
            $requete->forPage($lot, $taille)->get(),
        )->resolve($request);

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }

    public function store(StoreCollectionRequest $request): JsonResponse
    {
        $valide = $request->validated();

        $collection = Collection::create([
            'utilisateur_id' => $request->user()->id,
            'nom' => $valide['nom'],
            'description' => $valide['description'] ?? '',
            'est_publique' => (bool) ($valide['est_publique'] ?? false),
        ]);

        $collection->load(['pages.adresse.bibliotheque', 'pages.adresse.texteBanni']);

        return response()->json((new CollectionDetailResource($collection))->resolve($request), 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $collection = $this->trouver($request, $id, 'view');
        if (! $collection) {
            return $this->introuvable('id');
        }

        $collection->load(['pages.adresse.bibliotheque', 'pages.adresse.texteBanni']);

        return response()->json((new CollectionDetailResource($collection))->resolve($request));
    }

    public function update(
        UpdateCollectionRequest $request,
        string $id,
        Moteur $moteur,
        VerificateurTexteBanniService $verificateurBanni,
    ): JsonResponse {
        $collection = $this->trouver($request, $id);
        if (! $collection) {
            return $this->introuvable('id');
        }

        $valide = $request->validated();

        if (! array_key_exists('nom', $valide)
            && ! array_key_exists('description', $valide)
            && ! array_key_exists('est_publique', $valide)) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_PARAMETER',
                    'champ' => null,
                    'message' => 'Au moins un champ doit être modifié.',
                ]],
            ], 422);
        }

        $devientPublique = ! $collection->est_publique && ! empty($valide['est_publique']);

        if (array_key_exists('nom', $valide)) {
            $collection->nom = $valide['nom'];
        }
        if (array_key_exists('description', $valide)) {
            $collection->description = $valide['description'] ?? '';
        }
        if (array_key_exists('est_publique', $valide)) {
            $collection->est_publique = (bool) $valide['est_publique'];
        }

        $collection->save();

        if ($devientPublique) {
            $verificateurBanni->verifierCollection($collection, $moteur);
        }

        $collection->load(['pages.adresse.bibliotheque', 'pages.adresse.texteBanni']);

        return response()->json((new CollectionDetailResource($collection))->resolve($request));
    }

    public function destroy(Request $request, string $id): JsonResponse|Response
    {
        $collection = $this->trouver($request, $id, 'delete');
        if (! $collection) {
            return $this->introuvable('id');
        }

        $collection->delete();

        return response()->noContent();
    }

    public function ajouterPage(
        AjouterPageCollectionRequest $request,
        string $id,
        Moteur $moteur,
        CollectionService $service,
    ): JsonResponse {
        $collection = $this->trouver($request, $id);
        if (! $collection) {
            return $this->introuvable('id');
        }

        $valide = $request->validated();
        $res = $service->ajouterPage(
            $collection,
            $valide['adresse'],
            $valide['bibliotheque'] ?? null,
            isset($valide['position']) ? (int) $valide['position'] : null,
            $moteur,
        );

        if (! $res['ok']) {
            return response()->json(['erreurs' => $res['erreurs']], $res['statut']);
        }

        return response()->json((new CollectionDetailResource($res['collection']))->resolve($request));
    }

    public function reordonnerPages(
        ReordonnerPagesCollectionRequest $request,
        string $id,
        Moteur $moteur,
        CollectionService $service,
    ): JsonResponse {
        $collection = $this->trouver($request, $id);
        if (! $collection) {
            return $this->introuvable('id');
        }

        $res = $service->reordonnerPages($collection, $request->validated('pages'), $moteur);
        if (! $res['ok']) {
            return response()->json(['erreurs' => $res['erreurs']], $res['statut']);
        }

        return response()->json((new CollectionDetailResource($res['collection']))->resolve($request));
    }

    public function retirerPage(
        Request $request,
        string $id,
        int $position,
        CollectionService $service,
    ): JsonResponse {
        $collection = $this->trouver($request, $id);
        if (! $collection) {
            return $this->introuvable('id');
        }

        $maj = $service->retirerPage($collection, $position);
        if (! $maj) {
            return $this->introuvable('position');
        }

        return response()->json((new CollectionDetailResource($maj))->resolve($request));
    }

    private function trouver(Request $request, string $id, string $abilite = 'update'): ?Collection
    {
        $collection = Collection::find($id);
        if (! $collection || $request->user()->cannot($abilite, $collection)) {
            return null;
        }

        return $collection;
    }

    private function introuvable(string $champ): JsonResponse
    {
        return response()->json([
            'erreurs' => [[
                'code' => 'ERR_NOT_FOUND',
                'champ' => $champ,
                'message' => "Cette ressource n'existe pas ou n'est pas visible.",
            ]],
        ], 404);
    }
}
