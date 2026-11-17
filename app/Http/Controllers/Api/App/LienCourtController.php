<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Services\Babel\AdresseEnregistrementService;
use Babel\Moteur\Moteur;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LienCourtController extends Controller
{
    public function store(
        Request $request,
        Moteur $moteur,
        AdresseEnregistrementService $adresses,
    ): JsonResponse {
        $user = auth('sanctum')->user();

        $valide = $request->validate([
            'cible' => ['required', 'array'],
            'cible.type' => ['required', 'string', Rule::in(['adresse', 'collection'])],
            'cible.bibliotheque' => ['sometimes', 'nullable', 'string'],
            'cible.adresse' => ['required_if:cible.type,adresse', 'string'],
            'cible.id' => ['required_if:cible.type,collection', 'string'],
            'passage' => ['sometimes', 'nullable', 'string', 'max:3200'],
            'expire_le' => ['sometimes', 'nullable', 'date'],
        ]);

        $passage = $valide['passage'] ?? null;
        $dureeMax = (int) config('babel.duree_lien_visiteur_jours', 30);

        if ($user === null) {
            if (! array_key_exists('expire_le', $valide) || $valide['expire_le'] === null) {
                $expireLe = now()->addDays($dureeMax);
            } else {
                $expireLe = Carbon::parse($valide['expire_le']);
                if ($expireLe->isPast() || $expireLe->greaterThan(now()->addDays($dureeMax)->addMinute())) {
                    return $this->erreurParametre('expire_le', "La date d'expiration est invalide ou dépasse la durée maximale autorisée.");
                }
            }
        } else {
            $expireLe = isset($valide['expire_le']) ? Carbon::parse($valide['expire_le']) : null;
            if ($expireLe !== null && $expireLe->isPast()) {
                return $this->erreurParametre('expire_le', "La date d'expiration doit être dans le futur.");
            }
        }

        $adresseId = null;
        $collectionId = null;

        if ($valide['cible']['type'] === 'adresse') {
            $res = $adresses->validerEtEnregistrer(
                $valide['cible']['adresse'],
                $valide['cible']['bibliotheque'] ?? null,
                $moteur,
                autoriserLivre: true,
            );
            if (! $res['ok']) {
                return response()->json(['erreurs' => $res['erreurs']], $res['statut']);
            }

            if ($passage !== null && $passage !== '') {
                if ($res['niveau'] !== 'page') {
                    return $this->erreurParametre('passage', 'Un passage à surligner ne peut viser qu\'une page.');
                }

                if ($res['bibliotheque']->est_locale) {
                    $textePage = $moteur->lire($valide['cible']['adresse']);
                    if (! str_contains($textePage, $passage)) {
                        return $this->erreurParametre('passage', 'Ce passage ne figure pas dans la page.');
                    }
                }
            }

            $adresseId = $res['adresse']->id;
        } else {
            if ($passage !== null && $passage !== '') {
                return $this->erreurParametre('passage', 'Un passage à surligner ne peut viser qu\'une page.');
            }

            $collection = Collection::query()
                ->whereKey($valide['cible']['id'])
                ->where(function ($q) use ($user): void {
                    $q->where(fn ($pub) => $pub->where('est_publique', true)->whereNull('masque_le'));
                    if ($user) {
                        $q->orWhere('utilisateur_id', $user->id);
                    }
                })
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

            $collectionId = $collection->id;
        }

        do {
            $slug = Str::random(6);
        } while (LienCourt::where('slug', $slug)->exists());

        $lien = LienCourt::create([
            'slug' => $slug,
            'utilisateur_id' => $user?->id,
            'collection_id' => $collectionId,
            'adresse_id' => $adresseId,
            'passage' => $passage === '' ? null : $passage,
            'visites' => 0,
            'expire_le' => $expireLe,
        ]);

        $lien->load(['adresse.bibliotheque']);

        return response()->json($this->formaterLienCourt($lien), 201);
    }

    public function show(string $slug): JsonResponse
    {
        $lien = LienCourt::query()
            ->where('slug', $slug)
            ->whereNull('masque_le')
            ->with(['adresse.bibliotheque', 'adresse.texteBanni', 'collection.pages.adresse.bibliotheque', 'collection.pages.adresse.texteBanni'])
            ->first();

        if (! $lien) {
            return $this->introuvable('slug');
        }

        if ($lien->expire_le !== null && $lien->expire_le->isPast()) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_SHORT_LINK_EXPIRED',
                    'champ' => 'slug',
                    'message' => 'Ce lien a expiré.',
                ]],
            ], 410);
        }

        if ($lien->adresse_id !== null) {
            $adr = $lien->adresse;
            if (! $adr || $adr->texteBanni?->statut === 'applique') {
                return $this->introuvable('slug');
            }

            $lien->increment('visites');
            $adresseStr = $adr->formater();
            $niveau = $adr->page !== null ? 'page' : 'livre';

            return response()->json([
                'slug' => $lien->slug,
                'cible' => [
                    'type' => 'adresse',
                    'bibliotheque' => $adr->bibliotheque->identifiant,
                    'adresse' => $adresseStr,
                    'niveau' => $niveau,
                    'adresse_a_ouvrir' => $niveau === 'page' ? $adresseStr : $adresseStr.':1',
                ],
                'passage' => $lien->passage,
                'expire_le' => $lien->expire_le?->toIso8601String(),
            ]);
        }

        $col = $lien->collection;
        if (! $col || ! $col->est_publique || $col->masque_le !== null) {
            return $this->introuvable('slug');
        }

        $lien->increment('visites');

        $pages = $col->pages
            ->filter(fn ($p) => $p->adresse !== null && $p->adresse->texteBanni?->statut !== 'applique')
            ->map(fn ($p): array => [
                'position' => (int) $p->position,
                'bibliotheque' => $p->adresse->bibliotheque->identifiant,
                'adresse' => $p->adresse->formater(),
            ])
            ->values();

        return response()->json([
            'slug' => $lien->slug,
            'cible' => [
                'type' => 'collection',
                'collection' => [
                    'id' => (string) $col->id,
                    'nom' => $col->nom,
                    'description' => $col->description ?? '',
                    'nombre_pages' => $pages->count(),
                    'maj_le' => $col->updated_at->toIso8601String(),
                    'pages' => $pages,
                ],
            ],
            'passage' => $lien->passage,
            'expire_le' => $lien->expire_le?->toIso8601String(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $valide = $request->validate([
            'lot' => ['sometimes', 'integer', 'min:1'],
            'taille' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $lot = (int) ($valide['lot'] ?? 1);
        $taille = (int) ($valide['taille'] ?? 20);

        $requete = LienCourt::query()
            ->where('utilisateur_id', $request->user()->id)
            ->with('adresse.bibliotheque')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $total = $requete->count();
        $elements = $requete
            ->forPage($lot, $taille)
            ->get()
            ->map(fn (LienCourt $l): array => $this->formaterLienCourt($l))
            ->values();

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }

    public function destroy(Request $request, string $slug): JsonResponse|Response
    {
        $lien = LienCourt::query()
            ->where('slug', $slug)
            ->where('utilisateur_id', $request->user()->id)
            ->first();

        if (! $lien) {
            return $this->introuvable('slug');
        }

        $lien->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function formaterLienCourt(LienCourt $lien): array
    {
        if ($lien->adresse_id !== null) {
            $adr = $lien->adresse;
            $cible = [
                'type' => 'adresse',
                'bibliotheque' => $adr->bibliotheque->identifiant,
                'adresse' => $adr->formater(),
                'niveau' => $adr->page !== null ? 'page' : 'livre',
            ];
        } else {
            $cible = [
                'type' => 'collection',
                'id' => (string) $lien->collection_id,
            ];
        }

        return [
            'slug' => $lien->slug,
            'cible' => $cible,
            'passage' => $lien->passage,
            'visites' => (int) $lien->visites,
            'expire_le' => $lien->expire_le?->toIso8601String(),
            'cree_le' => $lien->created_at->toIso8601String(),
        ];
    }

    private function erreurParametre(string $champ, string $message): JsonResponse
    {
        return response()->json([
            'erreurs' => [[
                'code' => 'ERR_INVALID_PARAMETER',
                'champ' => $champ,
                'message' => $message,
            ]],
        ], 422);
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
