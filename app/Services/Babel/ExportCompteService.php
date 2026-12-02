<?php

namespace App\Services\Babel;

use App\Models\Annotation;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Recherche;
use App\Models\User;
use App\Models\Vote;
use Babel\Moteur\Moteur;

class ExportCompteService
{
    public function __construct(
        private readonly BibliothequeLocaleService $bibliotheques,
    ) {}

    /**
     * @return array{payload: array<string, mixed>, nom_fichier: string}
     */
    public function exporter(User $user, Moteur $moteur): array
    {
        $locale = $this->bibliotheques->locale($moteur);

        $marquePages = MarquePage::query()
            ->where('utilisateur_id', $user->id)
            ->with('adresse.bibliotheque')
            ->orderBy('id')
            ->get()
            ->map(fn (MarquePage $mp): array => [
                'bibliotheque' => $mp->adresse->bibliotheque->identifiant,
                'adresse' => $mp->adresse->formater(),
                'titre' => $mp->titre,
                'cree_le' => $mp->created_at->toIso8601String(),
            ])
            ->values();

        $collectionsModels = Collection::query()
            ->where('utilisateur_id', $user->id)
            ->with('pages.adresse.bibliotheque')
            ->orderBy('id')
            ->get();

        $indexCollections = [];
        foreach ($collectionsModels as $idx => $col) {
            $indexCollections[$col->id] = $idx;
        }

        $collections = $collectionsModels->map(fn (Collection $col): array => [
            'nom' => $col->nom,
            'description' => $col->description ?? '',
            'est_publique' => (bool) $col->est_publique,
            'pages' => $col->pages->map(fn (CollectionPage $p): array => [
                'position' => (int) $p->position,
                'bibliotheque' => $p->adresse->bibliotheque->identifiant,
                'adresse' => $p->adresse->formater(),
            ])->values(),
            'cree_le' => $col->created_at->toIso8601String(),
        ])->values();

        $annotations = Annotation::query()
            ->where('utilisateur_id', $user->id)
            ->with('adresse.bibliotheque')
            ->orderBy('id')
            ->get()
            ->map(fn (Annotation $a): array => [
                'bibliotheque' => $a->adresse->bibliotheque->identifiant,
                'adresse' => $a->adresse->formater(),
                'contenu' => $a->contenu,
                'est_publique' => (bool) $a->est_publique,
                'cree_le' => $a->created_at->toIso8601String(),
                'maj_le' => $a->updated_at->toIso8601String(),
            ])
            ->values();

        $votes = Vote::query()
            ->where('utilisateur_id', $user->id)
            ->with('adresse.bibliotheque')
            ->get()
            ->map(fn (Vote $v): array => [
                'bibliotheque' => $v->adresse->bibliotheque->identifiant,
                'adresse' => $v->adresse->formater(),
                'valeur' => (int) $v->valeur,
                'cree_le' => $v->created_at->toIso8601String(),
            ])
            ->values();

        $recherches = Recherche::query()
            ->where('utilisateur_id', $user->id)
            ->orderBy('id')
            ->get()
            ->map(fn (Recherche $r): array => [
                'texte' => $r->texte,
                'mode' => $r->mode,
                'portee' => $r->portee,
                'cree_le' => $r->created_at->toIso8601String(),
            ])
            ->values();

        $liensCourts = LienCourt::query()
            ->where('utilisateur_id', $user->id)
            ->with('adresse.bibliotheque')
            ->orderBy('id')
            ->get()
            ->toBase()
            ->map(function (LienCourt $l) use ($indexCollections): array {
                if ($l->adresse_id !== null && $l->adresse !== null) {
                    $cible = [
                        'type' => 'adresse',
                        'bibliotheque' => $l->adresse->bibliotheque->identifiant,
                        'adresse' => $l->adresse->formater(),
                    ];
                } else {
                    $cible = [
                        'type' => 'collection',
                        'collection' => $indexCollections[$l->collection_id] ?? 0,
                    ];
                }

                return [
                    'slug' => $l->slug,
                    'cible' => $cible,
                    'passage' => $l->passage,
                    'visites' => (int) $l->visites,
                    'expire_le' => $l->expire_le?->toIso8601String(),
                    'cree_le' => $l->created_at->toIso8601String(),
                ];
            })
            ->values();

        return [
            'payload' => [
                'format' => 'babel-export/v1',
                'exporte_le' => now()->toIso8601String(),
                'bibliotheque' => $locale->identifiant,
                'profil' => [
                    'pseudo' => $user->pseudo,
                    'email' => $user->email,
                    'cree_le' => $user->created_at->toIso8601String(),
                ],
                'marque_pages' => $marquePages,
                'collections' => $collections,
                'annotations' => $annotations,
                'votes' => $votes,
                'recherches' => $recherches,
                'liens_courts' => $liensCourts,
            ],
            'nom_fichier' => "babel-export-{$locale->identifiant}-".now()->format('Y-m-d').'.json',
        ];
    }
}
