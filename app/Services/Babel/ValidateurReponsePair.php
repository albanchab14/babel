<?php

namespace App\Services\Babel;

use Babel\Moteur\Moteur;

class ValidateurReponsePair
{
    public function __construct(
        private readonly ValidateurAdresse $validateur,
    ) {}

    public function estTextePageValide(mixed $texte): bool
    {
        return is_string($texte)
            && strlen($texte) === Moteur::LONGUEUR_PAGE
            && preg_match('/\A['.preg_quote(Moteur::ALPHABET, '/').']{3200}\z/', $texte) === 1;
    }

    public function validerIdentite(mixed $data): bool
    {
        if (! is_array($data)) {
            return false;
        }

        if (! $this->estChaineNonVide($data['identifiant'] ?? null)
            || ! $this->estChaineNonVide($data['nom'] ?? null)
            || ! $this->estChaineNonVide($data['contrat'] ?? null)) {
            return false;
        }

        if (array_key_exists('description', $data) && $data['description'] !== null && ! is_string($data['description'])) {
            return false;
        }

        if (! is_string($data['empreinte_cle'] ?? null) || preg_match('/\A[0-9a-f]{64}\z/', $data['empreinte_cle']) !== 1) {
            return false;
        }

        return ($data['algorithme'] ?? null) === Moteur::ALGORITHME;
    }

    public function validerPage(mixed $data): bool
    {
        if (! is_array($data)) {
            return false;
        }

        if (! $this->estChaineNonVide($data['bibliotheque'] ?? null)) {
            return false;
        }

        return $this->estAdressePageValide($data['adresse'] ?? null)
            && $this->estTextePageValide($data['texte'] ?? null);
    }

    public function validerLectures(mixed $data, int $nbAttendu): bool
    {
        if (! is_array($data) || ! $this->estChaineNonVide($data['bibliotheque'] ?? null)) {
            return false;
        }

        $elements = $data['elements'] ?? null;
        if (! is_array($elements) || ! array_is_list($elements) || count($elements) !== $nbAttendu) {
            return false;
        }

        foreach ($elements as $el) {
            if (! is_array($el) || ! is_string($el['adresse'] ?? null)) {
                return false;
            }

            $texte = $el['texte'] ?? null;
            if ($texte !== null && ! $this->estTextePageValide($texte)) {
                return false;
            }

            $erreurs = $el['erreurs'] ?? null;
            if ($erreurs !== null && (! is_array($erreurs) || ! array_is_list($erreurs) || $erreurs === [])) {
                return false;
            }
        }

        return true;
    }

    public function validerRecherche(mixed $data): bool
    {
        if (! is_array($data)) {
            return false;
        }

        return $this->estChaineNonVide($data['bibliotheque'] ?? null)
            && is_string($data['texte_normalise'] ?? null)
            && in_array($data['mode'] ?? null, Moteur::MODES, true)
            && $this->estAdressePageValide($data['adresse'] ?? null);
    }

    public function validerListeCollections(mixed $data): bool
    {
        if (! is_array($data)) {
            return false;
        }

        if (! is_int($data['lot'] ?? null) || $data['lot'] < 1
            || ! is_int($data['taille'] ?? null) || $data['taille'] < 1
            || ! is_int($data['total'] ?? null) || $data['total'] < 0) {
            return false;
        }

        $elements = $data['elements'] ?? null;
        if (! is_array($elements) || ! array_is_list($elements)) {
            return false;
        }

        foreach ($elements as $el) {
            if (! is_array($el)
                || ! $this->estChaineNonVide($el['id'] ?? null)
                || ! is_string($el['nom'] ?? null)
                || ! is_string($el['description'] ?? null)
                || ! is_int($el['nombre_pages'] ?? null) || $el['nombre_pages'] < 0
                || ! $this->estChaineNonVide($el['maj_le'] ?? null)) {
                return false;
            }
        }

        return true;
    }

    public function validerCollection(mixed $data): bool
    {
        if (! is_array($data)) {
            return false;
        }

        if (! $this->estChaineNonVide($data['id'] ?? null)
            || ! is_string($data['nom'] ?? null)
            || ! is_string($data['description'] ?? null)
            || ! is_int($data['nombre_pages'] ?? null) || $data['nombre_pages'] < 0
            || ! $this->estChaineNonVide($data['maj_le'] ?? null)) {
            return false;
        }

        $pages = $data['pages'] ?? null;
        if (! is_array($pages) || ! array_is_list($pages)) {
            return false;
        }

        foreach ($pages as $page) {
            if (! is_array($page)
                || ! is_int($page['position'] ?? null) || $page['position'] < 1
                || ! $this->estChaineNonVide($page['bibliotheque'] ?? null)
                || ! $this->estAdressePageValide($page['adresse'] ?? null)) {
                return false;
            }
        }

        return true;
    }

    public function validerPagesPopulaires(mixed $data): bool
    {
        if (! is_array($data)) {
            return false;
        }

        $elements = $data['elements'] ?? null;
        if (! is_array($elements) || ! array_is_list($elements)) {
            return false;
        }

        foreach ($elements as $el) {
            if (! is_array($el)
                || ! $this->estChaineNonVide($el['bibliotheque'] ?? null)
                || ! $this->estAdressePageValide($el['adresse'] ?? null)
                || ! is_int($el['score'] ?? null)) {
                return false;
            }
        }

        return true;
    }

    public function validerTextesBannis(mixed $data): bool
    {
        if (! is_array($data)) {
            return false;
        }

        $elements = $data['elements'] ?? null;
        if (! is_array($elements) || ! array_is_list($elements)) {
            return false;
        }

        foreach ($elements as $el) {
            if (! is_array($el)
                || ! $this->estChaineNonVide($el['texte'] ?? null)
                || ! is_string($el['empreinte'] ?? null) || preg_match('/\A[0-9a-f]{64}\z/', $el['empreinte']) !== 1
                || ! $this->estChaineNonVide($el['banni_le'] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private function estChaineNonVide(mixed $valeur): bool
    {
        return is_string($valeur) && $valeur !== '';
    }

    private function estAdressePageValide(mixed $adresse): bool
    {
        if (! is_string($adresse) || $adresse === '') {
            return false;
        }

        $res = $this->validateur->valider($adresse);

        return $res['valide'] && $res['niveau'] === 'page';
    }
}
