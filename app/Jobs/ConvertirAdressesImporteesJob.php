<?php

namespace App\Jobs;

use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\CollectionPage;
use App\Models\MarquePage;
use App\Models\Reglage;
use App\Services\Babel\BibliothequeLocaleService;
use App\Services\Babel\ClientPairService;
use App\Services\Babel\NormaliseurTexte;
use Babel\Moteur\Moteur;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ConvertirAdressesImporteesJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $userId,
    ) {}

    public function handle(
        Moteur $moteur,
        ClientPairService $clientPair,
        NormaliseurTexte $normaliseur,
        BibliothequeLocaleService $bibliotheques,
    ): void {
        Reglage::updateOrCreate(
            ['cle' => "import_derniere_tentative_{$this->userId}"],
            ['valeur' => now()->toIso8601String()],
        );

        $locale = $bibliotheques->locale($moteur);

        $adresseIds = collect()
            ->merge(MarquePage::where('utilisateur_id', $this->userId)->pluck('adresse_id'))
            ->merge(
                CollectionPage::whereHas('collection', fn ($q) => $q->where('utilisateur_id', $this->userId))
                    ->pluck('adresse_id'),
            )
            ->merge(Annotation::where('utilisateur_id', $this->userId)->pluck('adresse_id'))
            ->unique()
            ->values();

        if ($adresseIds->isEmpty()) {
            return;
        }

        $adressesAConvertir = Adresse::query()
            ->whereIn('id', $adresseIds)
            ->where('a_convertir', true)
            ->with('bibliotheque')
            ->get()
            ->groupBy('bibliotheque_id');

        foreach ($adressesAConvertir as $bibId => $liste) {
            /** @var Bibliotheque $bibOrigine */
            $bibOrigine = $liste->first()->bibliotheque;
            if ($bibOrigine->est_locale || $bibOrigine->url_actuelle === '') {
                continue;
            }

            $mapAdresses = [];
            foreach ($liste as $adr) {
                $mapAdresses[$adr->formater()] = $adr;
            }

            $res = $clientPair->lectures($bibOrigine, array_keys($mapAdresses));
            if (! $res['ok']) {
                continue;
            }

            foreach ($res['textes'] as $ancienneAdresseStr => $textePage) {
                if ($textePage === null) {
                    continue;
                }

                $ancienneAdresse = $mapAdresses[$ancienneAdresseStr];
                $texteNormalise = $normaliseur->normaliserPage($textePage);
                $nouvelleAdresseStr = $moteur->chercher($texteNormalise, 'page');

                if (preg_match('/\A([^-]+)-w(\d+)-s(\d+)-v(\d+):(\d+)\z/', $nouvelleAdresseStr, $m) !== 1) {
                    continue;
                }
                $adresseLivre = sprintf('%s-w%d-s%d-v%d', $m[1], (int) $m[2], (int) $m[3], (int) $m[4]);

                DB::transaction(function () use ($locale, $ancienneAdresse, $nouvelleAdresseStr, $adresseLivre, $m): void {
                    $nouvelleAdresse = Adresse::firstOrCreate(
                        [
                            'bibliotheque_id' => $locale->id,
                            'empreinte' => hash('sha256', $nouvelleAdresseStr),
                        ],
                        [
                            'hexagone' => $m[1],
                            'mur' => (int) $m[2],
                            'etagere' => (int) $m[3],
                            'volume' => (int) $m[4],
                            'page' => (int) $m[5],
                            'empreinte_livre' => hash('sha256', $adresseLivre),
                            'a_convertir' => false,
                        ],
                    );

                    // Marque-pages : fusionner si le membre a déjà la page locale
                    $mps = MarquePage::where('utilisateur_id', $this->userId)
                        ->where('adresse_id', $ancienneAdresse->id)
                        ->get();

                    foreach ($mps as $mp) {
                        $dejaPresent = MarquePage::where('utilisateur_id', $this->userId)
                            ->where('adresse_id', $nouvelleAdresse->id)
                            ->exists();

                        if ($dejaPresent) {
                            $mp->delete();
                        } else {
                            $mp->forceFill(['adresse_id' => $nouvelleAdresse->id])->save();
                        }
                    }

                    // Pages de collections
                    CollectionPage::query()
                        ->where('adresse_id', $ancienneAdresse->id)
                        ->whereHas('collection', fn ($q) => $q->where('utilisateur_id', $this->userId))
                        ->update(['adresse_id' => $nouvelleAdresse->id]);

                    // Annotations
                    Annotation::query()
                        ->where('utilisateur_id', $this->userId)
                        ->where('adresse_id', $ancienneAdresse->id)
                        ->update(['adresse_id' => $nouvelleAdresse->id]);
                });
            }
        }
    }
}
