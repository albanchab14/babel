<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Recherche;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class HistoriqueController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $valide = $request->validate([
            'lot' => ['sometimes', 'integer', 'min:1'],
            'taille' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $lot = (int) ($valide['lot'] ?? 1);
        $taille = (int) ($valide['taille'] ?? 20);

        $requete = Recherche::query()
            ->where('utilisateur_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $total = $requete->count();
        $elements = $requete
            ->forPage($lot, $taille)
            ->get()
            ->map(fn (Recherche $r): array => [
                'id' => (string) $r->id,
                'texte' => $r->texte,
                'mode' => $r->mode,
                'portee' => $r->portee,
                'cree_le' => $r->created_at->toIso8601String(),
            ])
            ->values();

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
