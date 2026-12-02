<?php

namespace App\Services\Babel;

use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\User;
use Babel\Moteur\Moteur;
use Carbon\Carbon;
use Illuminate\Support\Str;

class LienCourtService
{
    public function __construct(
        private readonly AdresseEnregistrementService $adresses,
    ) {}

    /**
     * @param  array<string, mixed>  $valide
     * @return array{ok: true, lien: LienCourt}
     *                                          | array{ok: false, statut: int, erreurs: list<array{code: string, champ: string|null, message: string}>}
     */
    public function creer(?User $user, array $valide, Moteur $moteur): array
    {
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
            $res = $this->adresses->validerEtEnregistrer(
                $valide['cible']['adresse'],
                $valide['cible']['bibliotheque'] ?? null,
                $moteur,
                autoriserLivre: true,
            );
            if (! $res['ok']) {
                return $res;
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
                return $this->introuvable('id');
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
            'expire_le' => $expireLe,
        ]);

        $lien->load('adresse.bibliotheque');

        return [
            'ok' => true,
            'lien' => $lien,
        ];
    }

    /**
     * @return array{ok: true, payload: array<string, mixed>}
     *                                                        | array{ok: false, statut: int, erreurs: list<array{code: string, champ: string|null, message: string}>}
     */
    public function ouvrir(string $slug): array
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
            return [
                'ok' => false,
                'statut' => 410,
                'erreurs' => [[
                    'code' => 'ERR_SHORT_LINK_EXPIRED',
                    'champ' => 'slug',
                    'message' => 'Ce lien a expiré.',
                ]],
            ];
        }

        if ($lien->adresse_id !== null) {
            $adr = $lien->adresse;
            if (! $adr || $adr->texteBanni?->statut === 'applique') {
                return $this->introuvable('slug');
            }

            $lien->increment('visites');
            $adresseStr = $adr->formater();
            $niveau = $adr->page !== null ? 'page' : 'livre';

            return [
                'ok' => true,
                'payload' => [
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
                ],
            ];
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

        return [
            'ok' => true,
            'payload' => [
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
            ],
        ];
    }

    /**
     * @return array{ok: false, statut: 422, erreurs: list<array{code: string, champ: string, message: string}>}
     */
    private function erreurParametre(string $champ, string $message): array
    {
        return [
            'ok' => false,
            'statut' => 422,
            'erreurs' => [[
                'code' => 'ERR_INVALID_PARAMETER',
                'champ' => $champ,
                'message' => $message,
            ]],
        ];
    }

    /**
     * @return array{ok: false, statut: 404, erreurs: list<array{code: string, champ: string, message: string}>}
     */
    private function introuvable(string $champ): array
    {
        return [
            'ok' => false,
            'statut' => 404,
            'erreurs' => [[
                'code' => 'ERR_NOT_FOUND',
                'champ' => $champ,
                'message' => "Cette ressource n'existe pas ou n'est pas visible.",
            ]],
        ];
    }
}
