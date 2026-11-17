<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Services\Babel\AdresseEnregistrementService;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class CollectionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $valide = $request->validate([
            'lot' => ['sometimes', 'integer', 'min:1'],
            'taille' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $lot = (int) ($valide['lot'] ?? 1);
        $taille = (int) ($valide['taille'] ?? 20);

        $requete = Collection::query()
            ->where('utilisateur_id', $request->user()->id)
            ->withCount('pages')
            ->orderByDesc('updated_at')
            ->orderByDesc('id');

        $total = $requete->count();
        $elements = $requete
            ->forPage($lot, $taille)
            ->get()
            ->map(fn (Collection $c): array => [
                'id' => (string) $c->id,
                'nom' => $c->nom,
                'description' => $c->description ?? '',
                'est_publique' => (bool) $c->est_publique,
                'masquee' => $c->masque_le !== null,
                'nombre_pages' => (int) $c->pages_count,
                'cree_le' => $c->created_at->toIso8601String(),
                'maj_le' => $c->updated_at->toIso8601String(),
            ])
            ->values();

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $valide = $request->validate([
            'nom' => ['required', 'string', 'min:1', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'est_publique' => ['sometimes', 'boolean'],
        ]);

        $collection = Collection::create([
            'utilisateur_id' => $request->user()->id,
            'nom' => $valide['nom'],
            'description' => $valide['description'] ?? '',
            'est_publique' => (bool) ($valide['est_publique'] ?? false),
        ]);

        return response()->json($this->formaterDetail($collection), 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $collection = $this->trouver($request, $id);
        if (! $collection) {
            return $this->introuvable('id');
        }

        return response()->json($this->formaterDetail($collection));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $collection = $this->trouver($request, $id);
        if (! $collection) {
            return $this->introuvable('id');
        }

        $valide = $request->validate([
            'nom' => ['sometimes', 'string', 'min:1', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'est_publique' => ['sometimes', 'boolean'],
        ]);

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

        return response()->json($this->formaterDetail($collection));
    }

    public function destroy(Request $request, string $id): JsonResponse|Response
    {
        $collection = $this->trouver($request, $id);
        if (! $collection) {
            return $this->introuvable('id');
        }

        $collection->delete();

        return response()->noContent();
    }

    public function ajouterPage(
        Request $request,
        string $id,
        Moteur $moteur,
        AdresseEnregistrementService $adresses,
    ): JsonResponse {
        $collection = $this->trouver($request, $id);
        if (! $collection) {
            return $this->introuvable('id');
        }

        $valide = $request->validate([
            'bibliotheque' => ['sometimes', 'nullable', 'string'],
            'adresse' => ['required', 'string'],
            'position' => ['sometimes', 'integer', 'min:1'],
        ]);

        $res = $adresses->validerEtEnregistrer(
            $valide['adresse'],
            $valide['bibliotheque'] ?? null,
            $moteur,
        );
        if (! $res['ok']) {
            return response()->json(['erreurs' => $res['erreurs']], $res['statut']);
        }

        $total = $collection->pages()->count();
        $position = isset($valide['position']) ? (int) $valide['position'] : $total + 1;

        if ($position > $total + 1) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_PARAMETER',
                    'champ' => 'position',
                    'message' => 'La position dépasse la fin de la collection.',
                ]],
            ], 422);
        }

        DB::transaction(function () use ($collection, $res, $position): void {
            $aDecaler = CollectionPage::query()
                ->where('collection_id', $collection->id)
                ->where('position', '>=', $position)
                ->orderByDesc('position')
                ->get();

            foreach ($aDecaler as $ligne) {
                CollectionPage::query()
                    ->where('collection_id', $collection->id)
                    ->where('position', $ligne->position)
                    ->update(['position' => $ligne->position + 1]);
            }

            CollectionPage::create([
                'collection_id' => $collection->id,
                'position' => $position,
                'adresse_id' => $res['adresse']->id,
            ]);

            $collection->touch();
        });

        return response()->json($this->formaterDetail($collection->fresh()));
    }

    public function reordonnerPages(
        Request $request,
        string $id,
        Moteur $moteur,
        AdresseEnregistrementService $adresses,
    ): JsonResponse {
        $collection = $this->trouver($request, $id);
        if (! $collection) {
            return $this->introuvable('id');
        }

        $valide = $request->validate([
            'pages' => ['present', 'array'],
            'pages.*.bibliotheque' => ['sometimes', 'nullable', 'string'],
            'pages.*.adresse' => ['required', 'string'],
        ]);

        $adressesResolues = [];
        $erreurs = [];
        $statutMax = 422;

        foreach ($valide['pages'] as $entree) {
            $res = $adresses->validerEtEnregistrer(
                $entree['adresse'],
                $entree['bibliotheque'] ?? null,
                $moteur,
            );
            if (! $res['ok']) {
                $erreurs = array_merge($erreurs, $res['erreurs']);
                if ($res['statut'] === 404) {
                    $statutMax = 404;
                }
            } else {
                $adressesResolues[] = $res['adresse']->id;
            }
        }

        if ($erreurs !== []) {
            return response()->json(['erreurs' => $erreurs], $statutMax);
        }

        DB::transaction(function () use ($collection, $adressesResolues): void {
            CollectionPage::where('collection_id', $collection->id)->delete();

            foreach ($adressesResolues as $index => $adresseId) {
                CollectionPage::create([
                    'collection_id' => $collection->id,
                    'position' => $index + 1,
                    'adresse_id' => $adresseId,
                ]);
            }

            $collection->touch();
        });

        return response()->json($this->formaterDetail($collection->fresh()));
    }

    public function retirerPage(Request $request, string $id, int $position): JsonResponse
    {
        $collection = $this->trouver($request, $id);
        if (! $collection) {
            return $this->introuvable('id');
        }

        $cible = CollectionPage::query()
            ->where('collection_id', $collection->id)
            ->where('position', $position)
            ->first();

        if (! $cible) {
            return $this->introuvable('position');
        }

        DB::transaction(function () use ($collection, $position): void {
            CollectionPage::query()
                ->where('collection_id', $collection->id)
                ->where('position', $position)
                ->delete();

            $suivantes = CollectionPage::query()
                ->where('collection_id', $collection->id)
                ->where('position', '>', $position)
                ->orderBy('position')
                ->get();

            foreach ($suivantes as $ligne) {
                CollectionPage::query()
                    ->where('collection_id', $collection->id)
                    ->where('position', $ligne->position)
                    ->update(['position' => $ligne->position - 1]);
            }

            $collection->touch();
        });

        return response()->json($this->formaterDetail($collection->fresh()));
    }

    private function trouver(Request $request, string $id): ?Collection
    {
        return Collection::query()
            ->whereKey($id)
            ->where('utilisateur_id', $request->user()->id)
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function formaterDetail(Collection $collection): array
    {
        $collection->load(['pages.adresse.bibliotheque', 'pages.adresse.texteBanni']);

        $pages = $collection->pages->map(fn (CollectionPage $p): array => [
            'position' => (int) $p->position,
            'bibliotheque' => $p->adresse->bibliotheque->identifiant,
            'adresse' => $p->adresse->formater(),
            'masquee' => $p->adresse->texteBanni?->statut === 'applique',
            'a_convertir' => (bool) $p->adresse->a_convertir,
        ])->values();

        return [
            'id' => (string) $collection->id,
            'nom' => $collection->nom,
            'description' => $collection->description ?? '',
            'est_publique' => (bool) $collection->est_publique,
            'masquee' => $collection->masque_le !== null,
            'nombre_pages' => $pages->count(),
            'cree_le' => $collection->created_at->toIso8601String(),
            'maj_le' => $collection->updated_at->toIso8601String(),
            'pages' => $pages,
        ];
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
