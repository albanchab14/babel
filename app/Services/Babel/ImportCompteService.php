<?php

namespace App\Services\Babel;

use App\Jobs\ConvertirAdressesImporteesJob;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\MarquePage;
use App\Models\Reglage;
use App\Models\User;
use Babel\Moteur\Moteur;
use Illuminate\Support\Facades\DB;

class ImportCompteService
{
    public function __construct(
        private readonly BibliothequeLocaleService $bibliotheques,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{importes: array{marque_pages: int, collections: int, annotations: int}, fusionnes: int, a_convertir: int}
     */
    public function importer(User $user, array $data, Moteur $moteur): array
    {
        $locale = $this->bibliotheques->locale($moteur);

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
            foreach ($data['marque_pages'] as $mpData) {
                $adr = $this->resoudreAdresse($mpData['bibliotheque'], $mpData['adresse'], $locale, $adressesAConvertirIds);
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

                foreach ($pages as $index => $pageData) {
                    $adr = $this->resoudreAdresse($pageData['bibliotheque'], $pageData['adresse'], $locale, $adressesAConvertirIds);
                    CollectionPage::create([
                        'collection_id' => $collection->id,
                        'position' => $index + 1,
                        'adresse_id' => $adr->id,
                    ]);
                }

                $importesCol++;
            }

            foreach ($data['annotations'] as $annData) {
                $adr = $this->resoudreAdresse($annData['bibliotheque'], $annData['adresse'], $locale, $adressesAConvertirIds);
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

        return [
            'importes' => [
                'marque_pages' => $importesMp,
                'collections' => $importesCol,
                'annotations' => $importesAnn,
            ],
            'fusionnes' => $fusionnes,
            'a_convertir' => $aConvertir,
        ];
    }

    /**
     * @return array{a_convertir: int, derniere_tentative_le: string|null}
     */
    public function etatImport(User $user): array
    {
        $adresseIds = collect()
            ->merge(MarquePage::where('utilisateur_id', $user->id)->pluck('adresse_id'))
            ->merge(
                CollectionPage::whereHas('collection', fn ($q) => $q->where('utilisateur_id', $user->id))
                    ->pluck('adresse_id'),
            )
            ->merge(Annotation::where('utilisateur_id', $user->id)->pluck('adresse_id'))
            ->unique()
            ->values();

        $aConvertir = $adresseIds->isEmpty()
            ? 0
            : Adresse::whereIn('id', $adresseIds)->where('a_convertir', true)->count();

        $derniereTentative = Reglage::find("import_derniere_tentative_{$user->id}")?->valeur;

        return [
            'a_convertir' => $aConvertir,
            'derniere_tentative_le' => $derniereTentative,
        ];
    }

    /**
     * @param  array<int, true>  $adressesAConvertirIds
     */
    private function resoudreAdresse(
        string $bibIdentifiant,
        string $adresseStr,
        Bibliotheque $locale,
        array &$adressesAConvertirIds,
    ): Adresse {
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

        if (preg_match('/\A([^-]+)-w(\d+)-s(\d+)-v(\d+):(\d+)\z/', $adresseStr, $m) !== 1) {
            throw new \InvalidArgumentException("Adresse invalide lors de l'import : {$adresseStr}");
        }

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
    }
}
