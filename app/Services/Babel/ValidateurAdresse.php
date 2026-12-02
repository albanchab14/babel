<?php

namespace App\Services\Babel;

use Babel\Moteur\Erreur\CodeErreur;
use Babel\Moteur\Erreur\Erreur;
use Babel\Moteur\Moteur;

class ValidateurAdresse
{
    private const DECOUPAGE = '/\A([^-]*)-w([^-]*)-s([^-]*)-v([^:]*)(?::(.*))?\z/s';

    private readonly \GMP $n;

    private readonly \GMP $hexagoneMax;

    public function __construct()
    {
        $this->n = gmp_pow(strlen(Moteur::ALPHABET), Moteur::LONGUEUR_PAGE);
        $pagesParHexagone = Moteur::MURS * Moteur::ETAGERES * Moteur::VOLUMES * Moteur::PAGES;
        $this->hexagoneMax = gmp_div_q(gmp_sub($this->n, 1), $pagesParHexagone);
    }

    /**
     * F5 : valide une adresse de page ou de livre sans jamais lever d'exception.
     *
     * @return array{
     *     valide: bool,
     *     niveau: 'page'|'livre'|null,
     *     erreurs: list<array{code: string, champ: string, message: string}>
     * }
     */
    public function valider(string $adresse): array
    {
        if (preg_match(self::DECOUPAGE, $adresse, $m, PREG_UNMATCHED_AS_NULL) !== 1) {
            return $this->echec([new Erreur(CodeErreur::AdresseMalEcrite, 'adresse')]);
        }

        $niveau = isset($m[5]) ? 'page' : 'livre';
        $erreurs = [];
        $hexagone = null;

        $brut = (string) $m[1];
        if ($brut === '') {
            $erreurs[] = new Erreur(CodeErreur::AdresseMalEcrite, 'hexagone');
        } elseif (preg_match('/\A[0-9a-z]+\z/', $brut) !== 1) {
            $erreurs[] = new Erreur(CodeErreur::HexagoneInvalide, 'hexagone');
        } elseif (strlen($brut) > 1 && $brut[0] === '0') {
            $erreurs[] = new Erreur(CodeErreur::AdresseMalEcrite, 'hexagone');
        } elseif (strlen($brut) > Moteur::LONGUEUR_MAX_HEXAGONE) {
            $erreurs[] = new Erreur(CodeErreur::HorsLimites, 'hexagone');
        } else {
            $hexagone = gmp_init($brut, 36);
            if (gmp_cmp($hexagone, $this->hexagoneMax) > 0) {
                $erreurs[] = new Erreur(CodeErreur::HorsLimites, 'hexagone');
            }
        }

        $mur = $this->validerChamp('mur', $m[2], Moteur::MURS, $erreurs);
        $etagere = $this->validerChamp('etagere', $m[3], Moteur::ETAGERES, $erreurs);
        $volume = $this->validerChamp('volume', $m[4], Moteur::VOLUMES, $erreurs);
        $page = $niveau === 'page'
            ? $this->validerChamp('page', $m[5], Moteur::PAGES, $erreurs)
            : 1;

        if ($erreurs !== []) {
            return $this->echec($erreurs);
        }

        $numero = gmp_add(gmp_mul($hexagone, Moteur::MURS), $mur - 1);
        $numero = gmp_add(gmp_mul($numero, Moteur::ETAGERES), $etagere - 1);
        $numero = gmp_add(gmp_mul($numero, Moteur::VOLUMES), $volume - 1);
        $numero = gmp_add(gmp_mul($numero, Moteur::PAGES), $page - 1);

        if (gmp_cmp($numero, $this->n) >= 0) {
            return $this->echec([new Erreur(CodeErreur::HorsLimites, 'adresse')]);
        }

        return [
            'valide' => true,
            'niveau' => $niveau,
            'erreurs' => [],
        ];
    }

    /**
     * @param  list<Erreur>  $erreurs
     *
     * @param-out list<Erreur> $erreurs
     */
    private function validerChamp(string $nom, ?string $valeur, int $maximum, array &$erreurs): ?int
    {
        if ($valeur === null || preg_match('/\A(0|[1-9][0-9]*)\z/', $valeur) !== 1) {
            $erreurs[] = new Erreur(CodeErreur::AdresseMalEcrite, $nom);

            return null;
        }

        if (strlen($valeur) > 3 || (int) $valeur < 1 || (int) $valeur > $maximum) {
            $erreurs[] = new Erreur(CodeErreur::HorsLimites, $nom);

            return null;
        }

        return (int) $valeur;
    }

    /**
     * @param  non-empty-list<Erreur>  $erreurs
     * @return array{
     *     valide: false,
     *     niveau: null,
     *     erreurs: non-empty-list<array{code: string, champ: string, message: string}>
     * }
     */
    private function echec(array $erreurs): array
    {
        return [
            'valide' => false,
            'niveau' => null,
            'erreurs' => array_map(static fn (Erreur $e): array => $e->versTableau(), $erreurs),
        ];
    }
}
