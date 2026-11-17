<?php

use App\Services\Babel\ValidateurAdresse;
use Babel\Moteur\Moteur;

function calculerHexagoneMax(): string
{
    $n = gmp_pow(strlen(Moteur::ALPHABET), Moteur::LONGUEUR_PAGE);
    $pagesParHexagone = Moteur::MURS * Moteur::ETAGERES * Moteur::VOLUMES * Moteur::PAGES;

    return gmp_strval(gmp_div_q(gmp_sub($n, 1), $pagesParHexagone), 36);
}

test('valider accepts valid page and book addresses', function () {
    $validateur = new ValidateurAdresse;

    expect($validateur->valider('0-w1-s1-v1:1'))->toBe([
        'valide' => true,
        'niveau' => 'page',
        'erreurs' => [],
    ]);

    expect($validateur->valider('abc123-w4-s5-v32:410'))->toBe([
        'valide' => true,
        'niveau' => 'page',
        'erreurs' => [],
    ]);

    expect($validateur->valider('abc123-w2-s3-v15'))->toBe([
        'valide' => true,
        'niveau' => 'livre',
        'erreurs' => [],
    ]);
});

test('valider rejects non-canonical formatting like w04, W4, uppercase hex, leading zero hex', function () {
    $validateur = new ValidateurAdresse;

    $w04 = $validateur->valider('1a-w04-s1-v1:1');
    expect($w04['valide'])->toBeFalse()
        ->and($w04['erreurs'][0]['code'])->toBe('ERR_INVALID_ADDRESS_SYNTAX')
        ->and($w04['erreurs'][0]['champ'])->toBe('mur');

    $majW = $validateur->valider('1a-W4-s1-v1:1');
    expect($majW['valide'])->toBeFalse()
        ->and($majW['erreurs'][0]['code'])->toBe('ERR_INVALID_ADDRESS_SYNTAX')
        ->and($majW['erreurs'][0]['champ'])->toBe('adresse');

    $majHex = $validateur->valider('1A-w1-s1-v1:1');
    expect($majHex['valide'])->toBeFalse()
        ->and($majHex['erreurs'][0]['code'])->toBe('ERR_INVALID_HEX_CHARS')
        ->and($majHex['erreurs'][0]['champ'])->toBe('hexagone');

    $zeroHex = $validateur->valider('01-w1-s1-v1:1');
    expect($zeroHex['valide'])->toBeFalse()
        ->and($zeroHex['erreurs'][0]['code'])->toBe('ERR_INVALID_ADDRESS_SYNTAX')
        ->and($zeroHex['erreurs'][0]['champ'])->toBe('hexagone');
});

test('valider rejects out-of-bounds coordinates and last hexagon overflow', function () {
    $validateur = new ValidateurAdresse;
    $hexMax = calculerHexagoneMax();

    // Last valid page in the entire library
    expect($validateur->valider("{$hexMax}-w1-s1-v1:1"))->toBe([
        'valide' => true,
        'niveau' => 'page',
        'erreurs' => [],
    ]);

    // Page 2 in the last hexagon does not exist
    $depassement = $validateur->valider("{$hexMax}-w1-s1-v1:2");
    expect($depassement['valide'])->toBeFalse()
        ->and($depassement['erreurs'][0]['code'])->toBe('ERR_OUT_OF_BOUNDS')
        ->and($depassement['erreurs'][0]['champ'])->toBe('adresse');

    // Out-of-bounds book in the last hexagon
    $livreDepasse = $validateur->valider("{$hexMax}-w1-s1-v2");
    expect($livreDepasse['valide'])->toBeFalse()
        ->and($livreDepasse['erreurs'][0]['code'])->toBe('ERR_OUT_OF_BOUNDS');
});

test('valider returns all field errors in a single pass without throwing', function () {
    $validateur = new ValidateurAdresse;

    $resultat = $validateur->valider('ABC-w5-s0-v33:999');

    expect($resultat['valide'])->toBeFalse()
        ->and($resultat['niveau'])->toBeNull()
        ->and($resultat['erreurs'])->toHaveCount(5)
        ->and(array_column($resultat['erreurs'], 'champ'))->toBe(['hexagone', 'mur', 'etagere', 'volume', 'page'])
        ->and(array_column($resultat['erreurs'], 'code'))->toBe([
            'ERR_INVALID_HEX_CHARS',
            'ERR_OUT_OF_BOUNDS',
            'ERR_OUT_OF_BOUNDS',
            'ERR_OUT_OF_BOUNDS',
            'ERR_OUT_OF_BOUNDS',
        ]);
});
