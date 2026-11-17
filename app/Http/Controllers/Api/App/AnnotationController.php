<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Annotation;
use App\Services\Babel\AdresseEnregistrementService;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AnnotationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $valide = $request->validate([
            'lot' => ['sometimes', 'integer', 'min:1'],
            'taille' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $lot = (int) ($valide['lot'] ?? 1);
        $taille = (int) ($valide['taille'] ?? 20);

        $requete = Annotation::query()
            ->where('utilisateur_id', $request->user()->id)
            ->with(['adresse.bibliotheque', 'adresse.texteBanni', 'utilisateur'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $total = $requete->count();
        $elements = $requete
            ->forPage($lot, $taille)
            ->get()
            ->map(fn (Annotation $a): array => $this->formater($a, $request->user()->id))
            ->values();

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }

    public function store(
        Request $request,
        Moteur $moteur,
        AdresseEnregistrementService $adresses,
    ): JsonResponse {
        $valide = $request->validate([
            'bibliotheque' => ['sometimes', 'nullable', 'string'],
            'adresse' => ['required', 'string'],
            'contenu' => ['required', 'string', 'min:1', 'max:2000'],
            'est_publique' => ['required', 'boolean'],
        ]);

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

        return response()->json($this->formater($annotation, $request->user()->id), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $annotation = Annotation::query()
            ->whereKey($id)
            ->where('utilisateur_id', $request->user()->id)
            ->with(['adresse.bibliotheque', 'adresse.texteBanni', 'utilisateur'])
            ->first();

        if (! $annotation) {
            return $this->introuvable();
        }

        $valide = $request->validate([
            'contenu' => ['sometimes', 'string', 'min:1', 'max:2000'],
            'est_publique' => ['sometimes', 'boolean'],
        ]);

        if (! array_key_exists('contenu', $valide) && ! array_key_exists('est_publique', $valide)) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_PARAMETER',
                    'champ' => null,
                    'message' => 'Au moins un champ doit être modifié.',
                ]],
            ], 422);
        }

        if (array_key_exists('contenu', $valide)) {
            $annotation->contenu = $valide['contenu'];
        }
        if (array_key_exists('est_publique', $valide)) {
            $annotation->est_publique = (bool) $valide['est_publique'];
        }

        $annotation->save();

        return response()->json($this->formater($annotation, $request->user()->id));
    }

    public function destroy(Request $request, string $id): JsonResponse|Response
    {
        $annotation = Annotation::query()
            ->whereKey($id)
            ->where('utilisateur_id', $request->user()->id)
            ->first();

        if (! $annotation) {
            return $this->introuvable();
        }

        $annotation->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function formater(Annotation $a, int $userId): array
    {
        $pageBannie = $a->adresse->texteBanni?->statut === 'applique';

        return [
            'id' => (string) $a->id,
            'bibliotheque' => $a->adresse->bibliotheque->identifiant,
            'adresse' => $a->adresse->formater(),
            'contenu' => $a->contenu,
            'est_publique' => (bool) $a->est_publique,
            'masquee' => $a->masque_le !== null || $pageBannie,
            'a_convertir' => (bool) $a->adresse->a_convertir,
            'auteur' => [
                'pseudo' => $a->utilisateur->pseudo,
            ],
            'est_a_moi' => $a->utilisateur_id === $userId,
            'cree_le' => $a->created_at->toIso8601String(),
            'maj_le' => $a->updated_at->toIso8601String(),
        ];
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
