<?php

namespace App\Http\Controllers\Api\Reseau;

use App\Http\Controllers\Controller;
use App\Http\Requests\PaginationRequest;
use App\Http\Requests\Reseau\PagesPopulairesRequest;
use App\Http\Resources\CollectionPubliqueResource;
use App\Models\Adresse;
use App\Models\Collection;
use Illuminate\Http\JsonResponse;

class DecouverteController extends Controller
{
    public function collections(PaginationRequest $request): JsonResponse
    {
        $lot = $request->lot();
        $taille = $request->taille();

        $requete = Collection::query()
            ->where('est_publique', true)
            ->whereNull('masque_le')
            ->withCount([
                'pages as nombre_pages' => fn ($q) => $q->whereHas(
                    'adresse',
                    fn ($a) => $a->whereDoesntHave('texteBanni', fn ($b) => $b->where('statut', 'applique')),
                ),
            ])
            ->orderByDesc('updated_at')
            ->orderByDesc('id');

        $total = $requete->count();
        $elements = CollectionPubliqueResource::collection(
            $requete->forPage($lot, $taille)->get(),
        )->resolve($request);

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }

    public function collection(string $id): JsonResponse
    {
        $collection = Collection::query()
            ->whereKey($id)
            ->where('est_publique', true)
            ->whereNull('masque_le')
            ->with(['pages.adresse.bibliotheque', 'pages.adresse.texteBanni'])
            ->first();

        if (! $collection) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_NOT_FOUND',
                    'champ' => 'id',
                    'message' => "Cette ressource n'existe pas ou n'est pas visible.",
                ]],
            ], 404);
        }

        $pages = $collection->pages
            ->filter(fn ($p) => $p->adresse !== null && $p->adresse->texteBanni?->statut !== 'applique')
            ->map(fn ($p): array => [
                'position' => (int) $p->position,
                'bibliotheque' => $p->adresse->bibliotheque->identifiant,
                'adresse' => $p->adresse->formater(),
            ])
            ->values();

        return response()->json([
            'id' => (string) $collection->id,
            'nom' => $collection->nom,
            'description' => $collection->description ?? '',
            'nombre_pages' => $pages->count(),
            'maj_le' => $collection->updated_at->toIso8601String(),
            'pages' => $pages,
        ]);
    }

    public function pagesPopulaires(PagesPopulairesRequest $request): JsonResponse
    {
        $taille = $request->taille();

        $elements = Adresse::query()
            ->whereNotNull('page')
            ->whereDoesntHave('texteBanni', fn ($q) => $q->where('statut', 'applique'))
            ->with('bibliotheque')
            ->withSum('votes', 'valeur')
            ->withCount('marquePages')
            ->get()
            ->map(fn (Adresse $a): array => [
                'bibliotheque' => $a->bibliotheque->identifiant,
                'adresse' => $a->formater(),
                'score' => (int) ($a->votes_sum_valeur ?? 0) + (int) $a->marque_pages_count,
            ])
            ->sortByDesc('score')
            ->take($taille)
            ->values();

        return response()->json([
            'elements' => $elements,
        ]);
    }
}
