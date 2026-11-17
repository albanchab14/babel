<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Annotation;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Signalement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SignalementController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $valide = $request->validate([
            'cible' => ['required', 'array'],
            'cible.type' => ['required', 'string', Rule::in(['annotation', 'collection', 'lien_court'])],
            'cible.id' => ['required', 'string'],
            'motif' => ['required', 'string', 'min:1', 'max:500'],
        ]);

        $user = auth('sanctum')->user();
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
                return response()->json($this->formater($existant), 200);
            }
        }

        $signalement = Signalement::create([
            ...$colonnes,
            'auteur_id' => $user?->id,
            'motif' => $valide['motif'],
            'statut' => 'en_attente',
        ]);

        $signalement->load('lienCourt');

        return response()->json($this->formater($signalement), 201);
    }

    public function index(Request $request): JsonResponse
    {
        $valide = $request->validate([
            'lot' => ['sometimes', 'integer', 'min:1'],
            'taille' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $lot = (int) ($valide['lot'] ?? 1);
        $taille = (int) ($valide['taille'] ?? 20);

        $requete = Signalement::query()
            ->where('auteur_id', $request->user()->id)
            ->with('lienCourt')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $total = $requete->count();
        $elements = $requete
            ->forPage($lot, $taille)
            ->get()
            ->map(fn (Signalement $s): array => $this->formater($s))
            ->values();

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formater(Signalement $s): array
    {
        if ($s->annotation_id !== null) {
            $cible = ['type' => 'annotation', 'id' => (string) $s->annotation_id];
        } elseif ($s->collection_id !== null) {
            $cible = ['type' => 'collection', 'id' => (string) $s->collection_id];
        } else {
            $cible = ['type' => 'lien_court', 'id' => $s->lienCourt?->slug ?? (string) $s->lien_court_id];
        }

        return [
            'id' => (string) $s->id,
            'cible' => $cible,
            'motif' => $s->motif,
            'statut' => $s->statut,
            'cree_le' => $s->created_at->toIso8601String(),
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
