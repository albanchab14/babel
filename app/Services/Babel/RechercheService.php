<?php

namespace App\Services\Babel;

use Babel\Moteur\Erreur\CodeErreur;
use Babel\Moteur\Erreur\Erreur;
use Babel\Moteur\Erreur\ErreurMoteur;
use Babel\Moteur\Moteur;

class RechercheService
{
    public function __construct(
        private readonly NormaliseurTexte $normaliseur,
        private readonly ActiviteService $activite,
        private readonly BibliothequeLocaleService $bibliotheques,
    ) {}

    /**
     * Exécute F3 + F2 et retourne soit le résultat, soit une liste d'erreurs HTTP 422.
     *
     * @return array{ok: true, resultat: array{bibliotheque: string, texte_normalise: string, mode: string, adresse: string}}
     *                                                                                                                        | array{ok: false, statut: int, erreurs: list<array{code: string, champ: string|null, message: string}>}
     */
    public function chercher(mixed $texte, mixed $mode, Moteur $moteur): array
    {
        if (! is_string($mode) || ! in_array($mode, Moteur::MODES, true)) {
            $erreur = new Erreur(CodeErreur::ModeInconnu, 'mode');

            return [
                'ok' => false,
                'statut' => 422,
                'erreurs' => [$erreur->versTableau()],
            ];
        }

        if (! is_string($texte) || $texte === '') {
            $erreur = new Erreur(CodeErreur::RechercheVide, 'texte');

            return [
                'ok' => false,
                'statut' => 422,
                'erreurs' => [$erreur->versTableau()],
            ];
        }

        $texteNormalise = $mode === 'page'
            ? $this->normaliseur->normaliserPage($texte)
            : $this->normaliseur->normaliser($texte);

        try {
            $adresse = $moteur->chercher($texteNormalise, $mode);
        } catch (ErreurMoteur $e) {
            return [
                'ok' => false,
                'statut' => 422,
                'erreurs' => $e->versTableau(),
            ];
        }

        $this->activite->enregistrerRecherche();
        $locale = $this->bibliotheques->locale($moteur);

        return [
            'ok' => true,
            'resultat' => [
                'bibliotheque' => $locale->identifiant,
                'texte_normalise' => $texteNormalise,
                'mode' => $mode,
                'adresse' => $adresse,
            ],
        ];
    }
}
