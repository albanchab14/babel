<?php

namespace App\Services\Babel;

use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\CollectionPage;
use App\Models\LienCourt;
use App\Models\Signalement;
use App\Models\TexteBanni;
use App\Models\User;
use Babel\Moteur\Moteur;

class ModerationService
{
    public function __construct(
        private readonly NormaliseurTexte $normaliseur,
        private readonly BibliothequeLocaleService $bibliotheques,
    ) {}

    public function suspendreUtilisateur(User $user): void
    {
        $user->forceFill(['suspendu_le' => now()])->save();
        $user->tokens()->delete();
    }

    public function retablirUtilisateur(User $user): void
    {
        $user->forceFill(['suspendu_le' => null])->save();
    }

    public function masquerContenuSignalement(Signalement $signalement, User $admin): void
    {
        $cible = $this->cibleSignalement($signalement);
        if ($cible !== null) {
            $cible->forceFill(['masque_le' => now()])->save();
        }

        $signalement->forceFill([
            'statut' => 'traite',
            'traite_par_id' => $admin->id,
            'traite_le' => now(),
        ])->save();
    }

    public function retablirContenuSignalement(Signalement $signalement, User $admin): void
    {
        $cible = $this->cibleSignalement($signalement);
        if ($cible !== null) {
            $cible->forceFill(['masque_le' => null])->save();
        }

        $signalement->forceFill([
            'statut' => 'traite',
            'traite_par_id' => $admin->id,
            'traite_le' => now(),
        ])->save();
    }

    public function rejeterSignalement(Signalement $signalement, User $admin): void
    {
        $signalement->forceFill([
            'statut' => 'rejete',
            'traite_par_id' => $admin->id,
            'traite_le' => now(),
        ])->save();
    }

    public function bannirLocalement(string $texteBrut, ?string $motif, Moteur $moteur): TexteBanni
    {
        $texteNormalise = $this->normaliseur->normaliser($texteBrut);
        $locale = $this->bibliotheques->locale($moteur);
        $empreinte = hash('sha256', $texteNormalise);

        $banni = TexteBanni::updateOrCreate(
            ['empreinte' => $empreinte],
            [
                'texte' => $texteNormalise,
                'motif' => $motif,
                'origine_id' => $locale->id,
                'statut' => 'applique',
                'decide_le' => now(),
            ],
        );

        $this->marquerAdressesLocales($banni, $moteur);

        return $banni;
    }

    public function appliquerTexteBanni(TexteBanni $banni, Moteur $moteur): void
    {
        $banni->forceFill([
            'statut' => 'applique',
            'decide_le' => now(),
        ])->save();

        $this->marquerAdressesLocales($banni, $moteur);
    }

    public function rejeterTexteBanni(TexteBanni $banni): void
    {
        $banni->forceFill([
            'statut' => 'rejete',
            'decide_le' => now(),
        ])->save();
    }

    public function leverBannissement(TexteBanni $banni, Moteur $moteur): void
    {
        $banni->forceFill([
            'statut' => 'rejete',
            'decide_le' => now(),
        ])->save();

        $adressesLiberees = Adresse::query()
            ->where('texte_banni_id', $banni->id)
            ->with('bibliotheque')
            ->get();

        Adresse::where('texte_banni_id', $banni->id)->update(['texte_banni_id' => null]);

        $autresBannis = TexteBanni::where('statut', 'applique')->get(['id', 'texte']);
        if ($autresBannis->isEmpty()) {
            return;
        }

        foreach ($adressesLiberees as $adr) {
            if (! $adr->bibliotheque->est_locale || $adr->page === null) {
                continue;
            }

            $textePage = $moteur->lire($adr->formater());
            foreach ($autresBannis as $autre) {
                if (str_contains($textePage, $autre->texte)) {
                    $adr->forceFill(['texte_banni_id' => $autre->id])->save();
                    break;
                }
            }
        }
    }

    private function marquerAdressesLocales(TexteBanni $banni, Moteur $moteur): void
    {
        $locale = $this->bibliotheques->locale($moteur);

        // 1. Marque les adresses retournées par chercher() en modes exact et bruit si enregistrées
        foreach (['exact', 'bruit'] as $mode) {
            $adresseStr = $moteur->chercher($banni->texte, $mode);
            Adresse::query()
                ->where('bibliotheque_id', $locale->id)
                ->where('empreinte', hash('sha256', $adresseStr))
                ->whereNull('texte_banni_id')
                ->update(['texte_banni_id' => $banni->id]);
        }

        // 2. Balaye les adresses locales déjà publiées (annotations publiques, collections publiques, liens courts)
        $idsPublies = collect()
            ->merge(Annotation::where('est_publique', true)->pluck('adresse_id'))
            ->merge(
                CollectionPage::whereHas('collection', fn ($q) => $q->where('est_publique', true))
                    ->pluck('adresse_id'),
            )
            ->merge(LienCourt::whereNotNull('adresse_id')->pluck('adresse_id'))
            ->unique()
            ->values();

        if ($idsPublies->isEmpty()) {
            return;
        }

        $adresses = Adresse::query()
            ->whereIn('id', $idsPublies)
            ->where('bibliotheque_id', $locale->id)
            ->whereNotNull('page')
            ->whereNull('texte_banni_id')
            ->get();

        foreach ($adresses as $adr) {
            $textePage = $moteur->lire($adr->formater());
            if (str_contains($textePage, $banni->texte)) {
                $adr->forceFill(['texte_banni_id' => $banni->id])->save();
            }
        }
    }

    private function cibleSignalement(Signalement $signalement): Annotation|\App\Models\Collection|LienCourt|null
    {
        if ($signalement->annotation_id !== null) {
            return $signalement->annotation;
        }
        if ($signalement->collection_id !== null) {
            return $signalement->collection;
        }
        if ($signalement->lien_court_id !== null) {
            return $signalement->lienCourt;
        }

        return null;
    }
}
