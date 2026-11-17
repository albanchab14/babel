<?php

use App\Services\Babel\NormaliseurTexte;
use Babel\Moteur\Moteur;

test('normaliser converts the reference sentence from the specification', function () {
    $normaliseur = new NormaliseurTexte;

    expect($normaliseur->normaliser("Où est passé l'été ?"))->toBe('ou est passe l ete');
});

test('normaliser expands ligatures oe and ae and removes accents and cedilla', function () {
    $normaliseur = new NormaliseurTexte;

    expect($normaliseur->normaliser('Cœur, œuf, Æther, garçon, Noël, À É È Ê Ë Ç'))
        ->toBe('coeur, oeuf, aether, garcon, noel, a e e e e c');
});

test('normaliser replaces punctuation outside the 29 symbols and collapses spaces', function () {
    $normaliseur = new NormaliseurTexte;

    $resultat = $normaliseur->normaliser("  Bonjour!\n\t123 — monde, ici...  ");

    expect($resultat)->toBe('bonjour monde, ici...');

    // Every character must belong to Moteur::ALPHABET
    for ($i = 0; $i < strlen($resultat); $i++) {
        expect(str_contains(Moteur::ALPHABET, $resultat[$i]))->toBeTrue();
    }
});

test('normaliser is idempotent', function () {
    $normaliseur = new NormaliseurTexte;
    $entree = "  L'œuvre d'un été à Béziers : 42,5% !  ";

    $uneFois = $normaliseur->normaliser($entree);
    $deuxFois = $normaliseur->normaliser($uneFois);

    expect($deuxFois)->toBe($uneFois);
});

test('normaliserPage applies only steps 1 to 3 and preserves exact 3200 char length', function () {
    $normaliseur = new NormaliseurTexte;
    $page = str_repeat('É ', 1600);

    $resultat = $normaliseur->normaliserPage($page);

    expect(strlen($resultat))->toBe(Moteur::LONGUEUR_PAGE)
        ->and($resultat)->toBe(str_repeat('e ', 1600));
});
