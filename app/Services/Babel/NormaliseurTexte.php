<?php

namespace App\Services\Babel;

use Babel\Moteur\Moteur;

class NormaliseurTexte
{
    private const LIGATURES = [
        'œ' => 'oe',
        'æ' => 'ae',
    ];

    private const ACCENTS_REPLI = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
        'ç' => 'c',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
        'ñ' => 'n',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
        'ý' => 'y', 'ÿ' => 'y',
    ];

    /**
     * F3 : convertit une phrase quelconque en texte cherchable (29 symboles).
     */
    public function normaliser(string $texte): string
    {
        $texte = $this->normaliserPage($texte);
        $texte = preg_replace('/ +/', ' ', $texte) ?? '';

        return trim($texte, ' ');
    }

    /**
     * Étapes 1 à 3 de la normalisation uniquement : conserve la longueur exacte d'une page (mode `page`).
     */
    public function normaliserPage(string $texte): string
    {
        $texte = mb_strtolower($texte, 'UTF-8');
        $texte = strtr($texte, self::LIGATURES);
        $texte = $this->retirerAccents($texte);

        $pattern = '/[^'.preg_quote(Moteur::ALPHABET, '/').']/';

        return preg_replace($pattern, ' ', $texte) ?? '';
    }

    private function retirerAccents(string $texte): string
    {
        if (class_exists(\Normalizer::class)) {
            $decomp = \Normalizer::normalize($texte, \Normalizer::FORM_D);
            if ($decomp !== false) {
                $sansAccents = preg_replace('/\p{Mn}+/u', '', $decomp);
                if (is_string($sansAccents)) {
                    $texte = $sansAccents;
                }
            }
        }

        return strtr($texte, self::ACCENTS_REPLI);
    }
}
