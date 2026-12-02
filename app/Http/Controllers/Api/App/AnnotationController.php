<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreAnnotationRequest;
use App\Http\Requests\App\UpdateAnnotationRequest;
use App\Http\Requests\PaginationRequest;
use App\Http\Resources\AnnotationResource;
use App\Models\Annotation;
use App\Services\Babel\AdresseEnregistrementService;
use App\Services\Babel\VerificateurTexteBanniService;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AnnotationController extends Controller
{
    public function index(PaginationRequest $request): JsonResponse
    {
        $lot = $request->lot();
        $taille = $request->taille();

        $requete = Annotation::query()
            ->where('utilisateur_id', $request->user()->id)
            ->with(['adresse.bibliotheque', 'adresse.texteBanni', 'utilisateur'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $total = $requete->count();
        $elements = AnnotationResource::collection(
            $requete->forPage($lot, $taille)->get(),
        )->resolve($request);

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }

    public function store(
        StoreAnnotationRequest $request,
        Moteur $moteur,
        AdresseEnregistrementService $adresses,
    ): JsonResponse {
        $valide = $request->validated();

        $res = $adresses->validerEtEnregistrer(
            $valide['adresse'],
            $valide['bibliotheque'] ?? null,
            $moteur,
        );
        if (! $res['ok']) {
            return response()->json(['erreurs' => $res['erreurs']], $res['statut']);
        }

        $annotation = Annotation::create([
            'utilisateur_id' => $request->user()->id,
            'adresse_id' => $res['adresse']->id,
            'contenu' => $valide['contenu'],
            'est_publique' => (bool) $valide['est_publique'],
        ]);

        $annotation->load(['adresse.bibliotheque', 'adresse.texteBanni', 'utilisateur']);

        return response()->json((new AnnotationResource($annotation))->resolve($request), 201);
    }

    public function update(
        UpdateAnnotationRequest $request,
        string $id,
        Moteur $moteur,
        VerificateurTexteBanniService $verificateurBanni,
    ): JsonResponse {
        $annotation = Annotation::query()
            ->with(['adresse.bibliotheque', 'adresse.texteBanni', 'utilisateur'])
            ->find($id);

        if (! $annotation || $request->user()->cannot('update', $annotation)) {
            return $this->introuvable();
        }

        $valide = $request->validated();

        if (! array_key_exists('contenu', $valide) && ! array_key_exists('est_publique', $valide)) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_PARAMETER',
                    'champ' => null,
                    'message' => 'Au moins un champ doit être modifié.',
                ]],
            ], 422);
        }

        $devientPublique = ! $annotation->est_publique && ! empty($valide['est_publique']);

        if (array_key_exists('contenu', $valide)) {
            $annotation->contenu = $valide['contenu'];
        }
        if (array_key_exists('est_publique', $valide)) {
            $annotation->est_publique = (bool) $valide['est_publique'];
        }

        $annotation->save();

        if ($devientPublique) {
            $verificateurBanni->verifierAdresse($annotation->adresse, $moteur);
            $annotation->adresse->load('texteBanni');
        }

        return response()->json((new AnnotationResource($annotation))->resolve($request));
    }

    public function destroy(Request $request, string $id): JsonResponse|Response
    {
        $annotation = Annotation::find($id);

        if (! $annotation || $request->user()->cannot('delete', $annotation)) {
            return $this->introuvable();
        }

        $annotation->delete();

        return response()->noContent();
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
