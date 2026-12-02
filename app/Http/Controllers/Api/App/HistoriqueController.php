<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\PaginationRequest;
use App\Http\Resources\RechercheResource;
use App\Models\Recherche;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class HistoriqueController extends Controller
{
    public function index(PaginationRequest $request): JsonResponse
    {
        $lot = $request->lot();
        $taille = $request->taille();

        $requete = Recherche::query()
            ->where('utilisateur_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $total = $requete->count();
        $elements = RechercheResource::collection(
            $requete->forPage($lot, $taille)->get(),
        )->resolve($request);

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }

    public function destroyAll(Request $request): Response
    {
        Recherche::where('utilisateur_id', $request->user()->id)->delete();

        return response()->noContent();
    }

    public function destroy(Request $request, string $id): JsonResponse|Response
    {
        $recherche = Recherche::query()
            ->whereKey($id)
            ->where('utilisateur_id', $request->user()->id)
            ->first();

        if (! $recherche) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_NOT_FOUND',
                    'champ' => 'id',
                    'message' => "Cette ressource n'existe pas ou n'est pas visible.",
                ]],
            ], 404);
        }

        $recherche->delete();

        return response()->noContent();
    }
}
