<?php

use App\Services\Babel\ValidateurAdresse;
use App\Services\Babel\ValidateurReponsePair;
use Babel\Moteur\Moteur;

beforeEach(function () {
    $this->validateur = new ValidateurReponsePair(new ValidateurAdresse);
});

test('estTextePageValide enforces exact 3200 alphabet characters', function () {
    $valide = str_repeat('a', Moteur::LONGUEUR_PAGE);

    expect($this->validateur->estTextePageValide($valide))->toBeTrue()
        ->and($this->validateur->estTextePageValide(str_repeat('a', 3199)))->toBeFalse()
        ->and($this->validateur->estTextePageValide('A'.str_repeat('a', 3199)))->toBeFalse()
        ->and($this->validateur->estTextePageValide(null))->toBeFalse();
});

test('validerIdentite checks required fields, 64 hex key fingerprint, and algorithm', function () {
    $ok = [
        'identifiant' => 'voisine',
        'nom' => 'Voisine',
        'description' => 'Desc',
        'empreinte_cle' => str_repeat('a', 64),
        'algorithme' => Moteur::ALGORITHME,
        'contrat' => '1.1.0',
    ];

    expect($this->validateur->validerIdentite($ok))->toBeTrue()
        ->and($this->validateur->validerIdentite([...$ok, 'empreinte_cle' => 'court']))->toBeFalse()
        ->and($this->validateur->validerIdentite([...$ok, 'algorithme' => 'autre/v2']))->toBeFalse()
        ->and($this->validateur->validerIdentite([...$ok, 'nom' => '']))->toBeFalse()
        ->and($this->validateur->validerIdentite('invalide'))->toBeFalse();
});

test('validerPage validates library id, page address, and 3200 char text', function () {
    $texte = str_repeat('b', Moteur::LONGUEUR_PAGE);

    expect($this->validateur->validerPage([
        'bibliotheque' => 'voisine',
        'adresse' => '0-w1-s1-v1:1',
        'texte' => $texte,
    ]))->toBeTrue();

    expect($this->validateur->validerPage([
        'bibliotheque' => 'voisine',
        'adresse' => '0-w1-s1-v1',
        'texte' => $texte,
    ]))->toBeFalse();

    expect($this->validateur->validerPage([
        'bibliotheque' => 'voisine',
        'adresse' => '0-w1-s1-v1:1',
        'texte' => 'trop court',
    ]))->toBeFalse();
});

test('validerLectures enforces exact element count and valid element schemas', function () {
    $texte = str_repeat('c', Moteur::LONGUEUR_PAGE);

    expect($this->validateur->validerLectures([
        'bibliotheque' => 'voisine',
        'elements' => [
            ['adresse' => '0-w1-s1-v1:1', 'texte' => $texte, 'erreurs' => null],
            ['adresse' => '0-w1-s1-v33:1', 'texte' => null, 'erreurs' => [['code' => 'ERR_OUT_OF_BOUNDS']]],
        ],
    ], 2))->toBeTrue();

    expect($this->validateur->validerLectures([
        'bibliotheque' => 'voisine',
        'elements' => [
            ['adresse' => '0-w1-s1-v1:1', 'texte' => $texte, 'erreurs' => null],
        ],
    ], 2))->toBeFalse();

    expect($this->validateur->validerLectures([
        'bibliotheque' => 'voisine',
        'elements' => [
            ['adresse' => '0-w1-s1-v1:1', 'texte' => 'invalide', 'erreurs' => null],
        ],
    ], 1))->toBeFalse();
});

test('validerRecherche verifies mode, texte_normalise, and page address', function () {
    expect($this->validateur->validerRecherche([
        'bibliotheque' => 'voisine',
        'texte_normalise' => 'bonjour',
        'mode' => 'exact',
        'adresse' => '0-w1-s1-v1:1',
    ]))->toBeTrue();

    expect($this->validateur->validerRecherche([
        'bibliotheque' => 'voisine',
        'texte_normalise' => 'bonjour',
        'mode' => 'inconnu',
        'adresse' => '0-w1-s1-v1:1',
    ]))->toBeFalse();

    expect($this->validateur->validerRecherche([
        'bibliotheque' => 'voisine',
        'texte_normalise' => 'bonjour',
        'mode' => 'exact',
        'adresse' => 'INVALIDE',
    ]))->toBeFalse();
});

test('validerListeCollections and validerCollection verify OpenAPI shapes strictly', function () {
    $listeOk = [
        'lot' => 1,
        'taille' => 20,
        'total' => 1,
        'elements' => [[
            'id' => '1',
            'nom' => 'Ma Liste',
            'description' => '',
            'nombre_pages' => 2,
            'maj_le' => '2026-12-01T10:00:00+01:00',
        ]],
    ];

    expect($this->validateur->validerListeCollections($listeOk))->toBeTrue()
        ->and($this->validateur->validerListeCollections([...$listeOk, 'lot' => '1']))->toBeFalse();

    $detailOk = [
        'id' => '1',
        'nom' => 'Ma Liste',
        'description' => '',
        'nombre_pages' => 1,
        'maj_le' => '2026-12-01T10:00:00+01:00',
        'pages' => [[
            'position' => 1,
            'bibliotheque' => 'voisine',
            'adresse' => '0-w1-s1-v1:1',
        ]],
    ];

    expect($this->validateur->validerCollection($detailOk))->toBeTrue()
        ->and($this->validateur->validerCollection([
            ...$detailOk,
            'pages' => [['position' => 1, 'bibliotheque' => 'voisine', 'adresse' => 'INVALIDE']],
        ]))->toBeFalse();
});

test('validerPagesPopulaires and validerTextesBannis reject malformed elements', function () {
    expect($this->validateur->validerPagesPopulaires([
        'elements' => [['bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1', 'score' => 5]],
    ]))->toBeTrue();

    expect($this->validateur->validerPagesPopulaires([
        'elements' => [['bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1', 'score' => '5']],
    ]))->toBeFalse();

    expect($this->validateur->validerTextesBannis([
        'elements' => [[
            'texte' => 'mot banni',
            'empreinte' => hash('sha256', 'mot banni'),
            'banni_le' => '2026-12-01T10:00:00+01:00',
        ]],
    ]))->toBeTrue();

    expect($this->validateur->validerTextesBannis([
        'elements' => [['texte' => 'mot banni', 'empreinte' => 'pas-hex', 'banni_le' => '2026-12-01']],
    ]))->toBeFalse();
});
