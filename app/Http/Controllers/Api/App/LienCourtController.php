<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreLienCourtRequest;
use App\Http\Requests\PaginationRequest;
use App\Http\Resources\LienCourtResource;
use App\Models\LienCourt;
use App\Models\User;
use App\Services\Babel\LienCourtService;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LienCourtController extends Controller
{
    public function store(
        StoreLienCourtRequest $request,
        Moteur $moteur,
        LienCourtService $service,
    ): JsonResponse {
        $auth = auth('sanctum')->user();
        $user = $auth instanceof User ? $auth : null;
        $res = $service->creer($user, $request->validated(), $moteur);
        if (! $res['ok']) {
            return response()->json(['erreurs' => $res['erreurs']], $res['statut']);
        }

        return response()->json((new LienCourtResource($res['lien']))->resolve($request), 201);
    }

    public function show(string $slug, LienCourtService $service): JsonResponse
    {
        $res = $service->ouvrir($slug);
        if (! $res['ok']) {
            return response()->json(['erreurs' => $res['erreurs']], $res['statut']);
        }

        return response()->json($res['payload']);
    }

    public function index(PaginationRequest $request): JsonResponse
    {
        $lot = $request->lot();
        $taille = $request->taille();

        $requete = LienCourt::query()
            ->where('utilisateur_id', $request->user()->id)
            ->with('adresse.bibliotheque')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $total = $requete->count();
        $elements = LienCourtResource::collection(
            $requete->forPage($lot, $taille)->get(),
        )->resolve($request);

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }

    public function destroy(Request $request, string $slug): JsonResponse|Response
    {
        $lien = LienCourt::firstWhere('slug', $slug);

        if (! $lien || $request->user()->cannot('delete', $lien)) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_NOT_FOUND',
                    'champ' => 'slug',
                    'message' => "Cette ressource n'existe pas ou n'est pas visible.",
                ]],
            ], 404);
        }

        $lien->delete();

        return response()->noContent();
    }
}
