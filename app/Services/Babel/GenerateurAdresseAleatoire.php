<?php

namespace App\Services\Babel;

use Babel\Moteur\Moteur;

class GenerateurAdresseAleatoire
{
    private readonly \GMP $n;

    /** @var int<1, max> */
    private readonly int $octets;

    private readonly int $masquePremierOctet;

    public function __construct()
    {
        $this->n = gmp_pow(strlen(Moteur::ALPHABET), Moteur::LONGUEUR_PAGE);
        $bits = strlen(gmp_strval(gmp_sub($this->n, 1), 2));
        $this->octets = max(1, intdiv($bits + 7, 8));
        $bitsEnTrop = $this->octets * 8 - $bits;
        $this->masquePremierOctet = 0xFF >> $bitsEnTrop;
    }

    /**
     * F7 : tire une adresse de page valide uniformément sur [0, 29^3200 - 1], sans graine.
     */
    public function auHasard(): string
    {
        do {
            $bytes = random_bytes($this->octets);
            $bytes[0] = chr(ord($bytes[0]) & $this->masquePremierOctet);
            $numero = gmp_import($bytes);
        } while (gmp_cmp($numero, $this->n) >= 0);

        [$reste, $page] = $this->diviser($numero, Moteur::PAGES);
        [$reste, $volume] = $this->diviser($reste, Moteur::VOLUMES);
        [$reste, $etagere] = $this->diviser($reste, Moteur::ETAGERES);
        [$hexagone, $mur] = $this->diviser($reste, Moteur::MURS);

        return sprintf(
            '%s-w%d-s%d-v%d:%d',
            gmp_strval($hexagone, 36),
            $mur + 1,
            $etagere + 1,
            $volume + 1,
            $page + 1,
        );
    }

    /**
     * @return array{\GMP, int}
     */
    private function diviser(\GMP $nombre, int $diviseur): array
    {
        return [gmp_div_q($nombre, $diviseur), gmp_intval(gmp_div_r($nombre, $diviseur))];
    }
}
