<?php

namespace App\Services\Babel;

use App\Models\Adresse;
use App\Models\Collection;
use App\Models\TexteBanni;
use Babel\Moteur\Moteur;

class VerificateurTexteBanniService
{
    public function __construct(
        private readonly ClientPairService $clientPair,
    ) {}

    public function verifierAdresse(Adresse $adresse, Moteur $moteur): void
    {
        if ($adresse->texte_banni_id !== null) {
            return;
        }

        $bannis = TexteBanni::where('statut', 'applique')->get(['id', 'texte']);
        if ($bannis->isEmpty()) {
            return;
        }

        $adresse->loadMissing('bibliotheque');
        $bib = $adresse->bibliotheque;

        if ($bib->est_locale) {
            if ($adresse->page !== null) {
                $this->marquerSiContient($adresse, $moteur->lire($adresse->formater()), $bannis);

                return;
            }

            $baseLivre = $adresse->formater();
            for ($page = 1; $page <= Moteur::PAGES; $page++) {
                if ($this->marquerSiContient($adresse, $moteur->lire("{$baseLivre}:{$page}"), $bannis)) {
                    return;
                }
            }

            return;
        }

        if ($bib->url_actuelle === '') {
            return;
        }

        if ($adresse->page !== null) {
            $res = $this->clientPair->lirePage($bib, $adresse->formater());
            if ($res['ok']) {
                $this->marquerSiContient($adresse, $res['texte'], $bannis);
            }

            return;
        }

        $baseLivre = $adresse->formater();
        $pages = [];
        for ($p = 1; $p <= Moteur::PAGES; $p++) {
            $pages[] = "{$baseLivre}:{$p}";
        }

        foreach (array_chunk($pages, 50) as $lot) {
            $res = $this->clientPair->lectures($bib, $lot);
            if (! $res['ok']) {
                return;
            }

            foreach ($res['textes'] as $textePage) {
                if ($textePage !== null && $this->marquerSiContient($adresse, $textePage, $bannis)) {
                    return;
                }
            }
        }
    }

    public function verifierCollection(Collection $collection, Moteur $moteur): void
    {
        if (! $collection->est_publique) {
            return;
        }

        if (TexteBanni::where('statut', 'applique')->doesntExist()) {
            return;
        }

        $collection->loadMissing('pages.adresse.bibliotheque');

        foreach ($collection->pages as $page) {
            if ($page->adresse !== null) {
                $this->verifierAdresse($page->adresse, $moteur);
            }
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, TexteBanni>  $bannis
     */
    private function marquerSiContient(Adresse $adresse, string $textePage, \Illuminate\Support\Collection $bannis): bool
    {
        foreach ($bannis as $banni) {
            if (str_contains($textePage, $banni->texte)) {
                $adresse->forceFill(['texte_banni_id' => $banni->id])->save();

                return true;
            }
        }

        return false;
    }
}
