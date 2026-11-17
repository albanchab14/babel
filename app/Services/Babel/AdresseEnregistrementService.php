<?php

namespace App\Services\Babel;

use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use Babel\Moteur\Erreur\CodeErreur;
use Babel\Moteur\Erreur\Erreur;
use Babel\Moteur\Moteur;

class AdresseEnregistrementService
{
    public function __construct(
        private readonly ValidateurAdresse $validateur,
        private readonly BibliothequeLocaleService $bibliotheques,
    ) {}

    /**
     * Résout la bibliothèque (locale si absente).
     *
     * @return array{ok: true, bibliotheque: Bibliotheque}|array{ok: false, statut: int, erreurs: list<array{code: string, champ: string|null, message: string}>}
     */
    public function resoudreBibliotheque(?string $identifiant, Moteur $moteur): array
    {
        if ($identifiant === null || $identifiant === '') {
            return ['ok' => true, 'bibliotheque' => $this->bibliotheques->locale($moteur)];
        }

        $bib = Bibliotheque::firstWhere('identifiant', $identifiant);
        if (! $bib) {
            return [
                'ok' => false,
                'statut' => 404,
                'erreurs' => [[
                    'code' => 'ERR_UNKNOWN_LIBRARY',
                    'champ' => 'bibliotheque',
                    'message' => 'Cette bibliothèque ne fait pas partie du réseau.',
                ]],
            ];
        }

        return ['ok' => true, 'bibliotheque' => $bib];
    }

    /**
     * Valide une adresse (F5) et l'enregistre en base en vérifiant les textes bannis appliqués.
     *
     * @return array{ok: true, adresse: Adresse, bibliotheque: Bibliotheque, niveau: 'page'|'livre'}
     *       | array{ok: false, statut: int, erreurs: list<array{code: string, champ: string|null, message: string}>}
     */
    public function validerEtEnregistrer(
        string $adresseBrute,
        ?string $identifiantBib,
        Moteur $moteur,
        bool $autoriserLivre = false,
    ): array {
        $resBib = $this->resoudreBibliotheque($identifiantBib, $moteur);
        if (! $resBib['ok']) {
            return $resBib;
        }
        $bib = $resBib['bibliotheque'];

        $validation = $this->validateur->valider($adresseBrute);
        if (! $validation['valide']) {
            $seulementHorsLimites = collect($validation['erreurs'])
                ->every(fn (array $e) => $e['code'] === CodeErreur::HorsLimites->value);

            return [
                'ok' => false,
                'statut' => $seulementHorsLimites ? 404 : 422,
                'erreurs' => $validation['erreurs'],
            ];
        }

        $niveau = $validation['niveau'];
        if (! $autoriserLivre && $niveau !== 'page') {
            $erreur = new Erreur(CodeErreur::AdresseMalEcrite, 'page');

            return [
                'ok' => false,
                'statut' => 422,
                'erreurs' => [$erreur->versTableau()],
            ];
        }

        preg_match('/\A([^-]+)-w(\d+)-s(\d+)-v(\d+)(?::(\d+))?\z/', $adresseBrute, $m);
        $hexagone = $m[1];
        $mur = (int) $m[2];
        $etagere = (int) $m[3];
        $volume = (int) $m[4];
        $page = isset($m[5]) ? (int) $m[5] : null;

        $adresseLivre = sprintf('%s-w%d-s%d-v%d', $hexagone, $mur, $etagere, $volume);
        $empreinte = hash('sha256', $adresseBrute);
        $empreinteLivre = hash('sha256', $adresseLivre);

        $adresseModel = Adresse::firstOrCreate(
            [
                'bibliotheque_id' => $bib->id,
                'empreinte' => $empreinte,
            ],
            [
                'hexagone' => $hexagone,
                'mur' => $mur,
                'etagere' => $etagere,
                'volume' => $volume,
                'page' => $page,
                'empreinte_livre' => $empreinteLivre,
                'a_convertir' => false,
            ],
        );

        $this->verifierTexteBanni($adresseModel, $bib, $adresseBrute, $moteur);

        return [
            'ok' => true,
            'adresse' => $adresseModel,
            'bibliotheque' => $bib,
            'niveau' => $niveau,
        ];
    }

    public function verifierTexteBanni(Adresse $adresseModel, Bibliotheque $bib, string $adresseBrute, Moteur $moteur): void
    {
        if (! $bib->est_locale || $adresseModel->page === null || $adresseModel->texte_banni_id !== null) {
            return;
        }

        $bannis = TexteBanni::where('statut', 'applique')->get(['id', 'texte']);
        if ($bannis->isEmpty()) {
            return;
        }

        $textePage = $moteur->lire($adresseBrute);
        foreach ($bannis as $banni) {
            if (str_contains($textePage, $banni->texte)) {
                $adresseModel->forceFill(['texte_banni_id' => $banni->id])->save();

                return;
            }
        }
    }
}
