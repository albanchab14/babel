<?php

namespace App\Services\Babel;

use App\Models\Collection;
use App\Models\CollectionPage;
use Babel\Moteur\Moteur;
use Illuminate\Support\Facades\DB;

class CollectionService
{
    public function __construct(
        private readonly AdresseEnregistrementService $adresses,
    ) {}

    /**
     * @return array{ok: true, collection: Collection}
     *                                                 | array{ok: false, statut: int, erreurs: list<array{code: string, champ: string|null, message: string}>}
     */
    public function ajouterPage(
        Collection $collection,
        string $adresse,
        ?string $bibliotheque,
        ?int $position,
        Moteur $moteur,
    ): array {
        $res = $this->adresses->validerEtEnregistrer($adresse, $bibliotheque, $moteur);
        if (! $res['ok']) {
            return $res;
        }

        $total = $collection->pages()->count();
        $ciblePosition = $position ?? $total + 1;

        if ($ciblePosition > $total + 1) {
            return [
                'ok' => false,
                'statut' => 422,
                'erreurs' => [[
                    'code' => 'ERR_INVALID_PARAMETER',
                    'champ' => 'position',
                    'message' => 'La position dépasse la fin de la collection.',
                ]],
            ];
        }

        DB::transaction(function () use ($collection, $res, $ciblePosition): void {
            $aDecaler = CollectionPage::query()
                ->where('collection_id', $collection->id)
                ->where('position', '>=', $ciblePosition)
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
                'position' => $ciblePosition,
                'adresse_id' => $res['adresse']->id,
            ]);

            $collection->touch();
        });

        return [
            'ok' => true,
            'collection' => $collection->fresh(['pages.adresse.bibliotheque', 'pages.adresse.texteBanni']),
        ];
    }

    /**
     * @param  list<array{adresse: string, bibliotheque?: string|null}>  $pages
     * @return array{ok: true, collection: Collection}
     *                                                 | array{ok: false, statut: int, erreurs: list<array{code: string, champ: string|null, message: string}>}
     */
    public function reordonnerPages(Collection $collection, array $pages, Moteur $moteur): array
    {
        $adressesResolues = [];
        $erreurs = [];
        $statutMax = 422;

        foreach ($pages as $entree) {
            $res = $this->adresses->validerEtEnregistrer(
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
            return [
                'ok' => false,
                'statut' => $statutMax,
                'erreurs' => $erreurs,
            ];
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

        return [
            'ok' => true,
            'collection' => $collection->fresh(['pages.adresse.bibliotheque', 'pages.adresse.texteBanni']),
        ];
    }

    public function retirerPage(Collection $collection, int $position): ?Collection
    {
        $cible = CollectionPage::query()
            ->where('collection_id', $collection->id)
            ->where('position', $position)
            ->first();

        if (! $cible) {
            return null;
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

        return $collection->fresh(['pages.adresse.bibliotheque', 'pages.adresse.texteBanni']);
    }
}
