<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Jobs\ConvertirAdressesImporteesJob;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Recherche;
use App\Models\Reglage;
use App\Models\User;
use App\Models\Vote;
use App\Services\Babel\BibliothequeLocaleService;
use App\Services\Babel\ValidateurAdresse;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExportImportController extends Controller
{
    public function export(
        Request $request,
        Moteur $moteur,
        BibliothequeLocaleService $bibliotheques,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $locale = $bibliotheques->locale($moteur);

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

        $payload = [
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
        ];

        $date = now()->format('Y-m-d');
        $nomFichier = "babel-export-{$locale->identifiant}-{$date}.json";

        return response()->json($payload, 200, [
            'Content-Disposition' => "attachment; filename=\"{$nomFichier}\"",
        ]);
    }

    public function import(
        Request $request,
        Moteur $moteur,
        ValidateurAdresse $validateur,
        BibliothequeLocaleService $bibliotheques,
    ): JsonResponse {
        if (strlen($request->getContent()) > 10485760) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_IMPORT',
                    'champ' => null,
                    'message' => "Le fichier d'import dépasse la taille maximale de 10 Mo.",
                ]],
            ], 422);
        }

        $data = $request->json()->all();
        $erreurs = $this->validerImport($data, $validateur);

        if ($erreurs !== []) {
            return response()->json(['erreurs' => $erreurs], 422);
        }

        /** @var User $user */
        $user = $request->user();
        $locale = $bibliotheques->locale($moteur);

        $importesMp = 0;
        $importesCol = 0;
        $importesAnn = 0;
        $fusionnes = 0;
        $adressesAConvertirIds = [];

        DB::transaction(function () use (
            $data,
            $user,
            $locale,
            &$importesMp,
            &$importesCol,
            &$importesAnn,
            &$fusionnes,
            &$adressesAConvertirIds,
        ): void {
            $resoudreAdresse = function (string $bibIdentifiant, string $adresseStr) use ($locale, &$adressesAConvertirIds): Adresse {
                $bib = Bibliotheque::firstOrCreate(
                    ['identifiant' => $bibIdentifiant],
                    [
                        'nom' => $bibIdentifiant,
                        'description' => '',
                        'url_actuelle' => '',
                        'est_locale' => false,
                        'etat' => 'inconnu',
                    ],
                );

                preg_match('/\A([^-]+)-w(\d+)-s(\d+)-v(\d+):(\d+)\z/', $adresseStr, $m);
                $adresseLivre = sprintf('%s-w%d-s%d-v%d', $m[1], (int) $m[2], (int) $m[3], (int) $m[4]);
                $estDistante = $bib->id !== $locale->id;

                $adr = Adresse::firstOrCreate(
                    [
                        'bibliotheque_id' => $bib->id,
                        'empreinte' => hash('sha256', $adresseStr),
                    ],
                    [
                        'hexagone' => $m[1],
                        'mur' => (int) $m[2],
                        'etagere' => (int) $m[3],
                        'volume' => (int) $m[4],
                        'page' => (int) $m[5],
                        'empreinte_livre' => hash('sha256', $adresseLivre),
                        'a_convertir' => $estDistante,
                    ],
                );

                if ($estDistante && ! $adr->a_convertir) {
                    $adr->forceFill(['a_convertir' => true])->save();
                }

                if ($adr->a_convertir) {
                    $adressesAConvertirIds[$adr->id] = true;
                }

                return $adr;
            };

            foreach ($data['marque_pages'] as $mpData) {
                $adr = $resoudreAdresse($mpData['bibliotheque'], $mpData['adresse']);
                $existe = MarquePage::where('utilisateur_id', $user->id)
                    ->where('adresse_id', $adr->id)
                    ->exists();

                if ($existe) {
                    $fusionnes++;
                } else {
                    MarquePage::create([
                        'utilisateur_id' => $user->id,
                        'adresse_id' => $adr->id,
                        'titre' => $mpData['titre'] ?? null,
                    ]);
                    $importesMp++;
                }
            }

            foreach ($data['collections'] as $colData) {
                $collection = Collection::create([
                    'utilisateur_id' => $user->id,
                    'nom' => mb_substr($colData['nom'], 0, 120),
                    'description' => $colData['description'] ?? '',
                    'est_publique' => false,
                ]);

                $pages = $colData['pages'] ?? [];
                usort($pages, fn (array $a, array $b) => $a['position'] <=> $b['position']);

                foreach (array_values($pages) as $index => $pageData) {
                    $adr = $resoudreAdresse($pageData['bibliotheque'], $pageData['adresse']);
                    CollectionPage::create([
                        'collection_id' => $collection->id,
                        'position' => $index + 1,
                        'adresse_id' => $adr->id,
                    ]);
                }

                $importesCol++;
            }

            foreach ($data['annotations'] as $annData) {
                $adr = $resoudreAdresse($annData['bibliotheque'], $annData['adresse']);
                Annotation::create([
                    'utilisateur_id' => $user->id,
                    'adresse_id' => $adr->id,
                    'contenu' => $annData['contenu'],
                    'est_publique' => false,
                ]);
                $importesAnn++;
            }
        });

        $aConvertir = count($adressesAConvertirIds);

        if ($aConvertir > 0) {
            ConvertirAdressesImporteesJob::dispatch($user->id);
        }

        return response()->json([
            'importes' => [
                'marque_pages' => $importesMp,
                'collections' => $importesCol,
                'annotations' => $importesAnn,
            ],
            'fusionnes' => $fusionnes,
            'a_convertir' => $aConvertir,
        ], 202);
    }

    public function etatImport(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $adresseIds = collect()
            ->merge(MarquePage::where('utilisateur_id', $userId)->pluck('adresse_id'))
            ->merge(
                CollectionPage::whereHas('collection', fn ($q) => $q->where('utilisateur_id', $userId))
                    ->pluck('adresse_id'),
            )
            ->merge(Annotation::where('utilisateur_id', $userId)->pluck('adresse_id'))
            ->unique()
            ->values();

        $aConvertir = $adresseIds->isEmpty()
            ? 0
            : Adresse::whereIn('id', $adresseIds)->where('a_convertir', true)->count();

        $derniereTentative = Reglage::find("import_derniere_tentative_{$userId}")?->valeur;

        return response()->json([
            'a_convertir' => $aConvertir,
            'derniere_tentative_le' => $derniereTentative,
        ]);
    }

    /**
     * @param array<mixed> $data
     * @return list<array{code: string, champ: string|null, message: string}>
     */
    private function validerImport(array $data, ValidateurAdresse $validateur): array
    {
        $erreurs = [];
        $ajouter = function (?string $champ, string $message) use (&$erreurs): void {
            $erreurs[] = [
                'code' => 'ERR_INVALID_IMPORT',
                'champ' => $champ,
                'message' => $message,
            ];
        };

        if (($data['format'] ?? null) !== 'babel-export/v1') {
            $ajouter('format', 'Le format doit être babel-export/v1.');
        }

        foreach (['exporte_le', 'bibliotheque', 'profil', 'marque_pages', 'collections', 'annotations', 'votes', 'recherches', 'liens_courts'] as $champRequis) {
            if (! array_key_exists($champRequis, $data)) {
                $ajouter($champRequis, "Le champ {$champRequis} est requis.");
            }
        }

        if (isset($data['bibliotheque']) && (! is_string($data['bibliotheque']) || preg_match('/\A[a-z0-9][a-z0-9-]{1,31}\z/', $data['bibliotheque']) !== 1)) {
            $ajouter('bibliotheque', "L'identifiant de bibliothèque est invalide.");
        }

        if (isset($data['profil'])) {
            if (! is_array($data['profil'])) {
                $ajouter('profil', 'Le profil doit être un objet.');
            } else {
                if (! is_string($data['profil']['pseudo'] ?? null) || $data['profil']['pseudo'] === '') {
                    $ajouter('profil.pseudo', 'Le pseudo est invalide.');
                }
                if (! is_string($data['profil']['email'] ?? null) || ! filter_var($data['profil']['email'], FILTER_VALIDATE_EMAIL)) {
                    $ajouter('profil.email', "L'email est invalide.");
                }
            }
        }

        if (isset($data['marque_pages'])) {
            if (! is_array($data['marque_pages'])) {
                $ajouter('marque_pages', 'marque_pages doit être un tableau.');
            } else {
                foreach ($data['marque_pages'] as $i => $mp) {
                    if (! is_array($mp)) {
                        $ajouter("marque_pages[{$i}]", 'Entrée invalide.');
                        continue;
                    }
                    if (! is_string($mp['bibliotheque'] ?? null) || preg_match('/\A[a-z0-9][a-z0-9-]{1,31}\z/', $mp['bibliotheque']) !== 1) {
                        $ajouter("marque_pages[{$i}].bibliotheque", 'Bibliothèque invalide.');
                    }
                    $adr = $mp['adresse'] ?? null;
                    $v = is_string($adr) ? $validateur->valider($adr) : ['valide' => false, 'niveau' => null];
                    if (! $v['valide'] || $v['niveau'] !== 'page') {
                        $ajouter("marque_pages[{$i}].adresse", 'Cette adresse est mal écrite.');
                    }
                }
            }
        }

        if (isset($data['collections'])) {
            if (! is_array($data['collections'])) {
                $ajouter('collections', 'collections doit être un tableau.');
            } else {
                foreach ($data['collections'] as $i => $col) {
                    if (! is_array($col)) {
                        $ajouter("collections[{$i}]", 'Entrée invalide.');
                        continue;
                    }
                    if (! is_string($col['nom'] ?? null) || $col['nom'] === '') {
                        $ajouter("collections[{$i}].nom", 'Le nom de la collection est requis.');
                    }
                    if (! is_array($col['pages'] ?? null)) {
                        $ajouter("collections[{$i}].pages", 'Les pages doivent être un tableau.');
                    } else {
                        foreach ($col['pages'] as $j => $page) {
                            if (! is_array($page)) {
                                $ajouter("collections[{$i}].pages[{$j}]", 'Entrée invalide.');
                                continue;
                            }
                            if (! is_int($page['position'] ?? null) || $page['position'] < 1) {
                                $ajouter("collections[{$i}].pages[{$j}].position", 'Position invalide.');
                            }
                            if (! is_string($page['bibliotheque'] ?? null) || preg_match('/\A[a-z0-9][a-z0-9-]{1,31}\z/', $page['bibliotheque']) !== 1) {
                                $ajouter("collections[{$i}].pages[{$j}].bibliotheque", 'Bibliothèque invalide.');
                            }
                            $adr = $page['adresse'] ?? null;
                            $v = is_string($adr) ? $validateur->valider($adr) : ['valide' => false, 'niveau' => null];
                            if (! $v['valide'] || $v['niveau'] !== 'page') {
                                $ajouter("collections[{$i}].pages[{$j}].adresse", 'Cette adresse est mal écrite.');
                            }
                        }
                    }
                }
            }
        }

        if (isset($data['annotations'])) {
            if (! is_array($data['annotations'])) {
                $ajouter('annotations', 'annotations doit être un tableau.');
            } else {
                foreach ($data['annotations'] as $i => $ann) {
                    if (! is_array($ann)) {
                        $ajouter("annotations[{$i}]", 'Entrée invalide.');
                        continue;
                    }
                    if (! is_string($ann['bibliotheque'] ?? null) || preg_match('/\A[a-z0-9][a-z0-9-]{1,31}\z/', $ann['bibliotheque']) !== 1) {
                        $ajouter("annotations[{$i}].bibliotheque", 'Bibliothèque invalide.');
                    }
                    $adr = $ann['adresse'] ?? null;
                    $v = is_string($adr) ? $validateur->valider($adr) : ['valide' => false, 'niveau' => null];
                    if (! $v['valide'] || $v['niveau'] !== 'page') {
                        $ajouter("annotations[{$i}].adresse", 'Cette adresse est mal écrite.');
                    }
                    if (! is_string($ann['contenu'] ?? null) || $ann['contenu'] === '' || mb_strlen($ann['contenu']) > 2000) {
                        $ajouter("annotations[{$i}].contenu", 'Contenu invalide.');
                    }
                }
            }
        }

        return $erreurs;
    }
}
