<?php

use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use Babel\Moteur\Moteur;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('GET /api/v1/app/pages/{adresse}?bibliotheque= reads remote page and handles 429/502', function () {
    $pair = Bibliotheque::factory()->create([
        'identifiant' => 'voisine',
        'url_actuelle' => 'http://voisine.test',
        'etat' => 'en_ligne',
        'echecs_consecutifs' => 0,
    ]);

    $texteValide = str_repeat('a', Moteur::LONGUEUR_PAGE);

    Http::fake([
        'http://voisine.test/api/v1/pages/*' => Http::sequence()
            ->push([
                'bibliotheque' => 'voisine',
                'adresse' => '0-w1-s1-v1:1',
                'texte' => $texteValide,
            ], 200)
            ->push([], 429, ['Retry-After' => '15'])
            ->push([], 500),
    ]);

    $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=voisine')
        ->assertOk()
        ->assertJsonPath('bibliotheque', 'voisine')
        ->assertJsonPath('texte', $texteValide);

    // Peer returns 429 -> 503 ERR_PEER_BUSY without incrementing echecs_consecutifs
    $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=voisine')
        ->assertStatus(503)
        ->assertHeader('Retry-After', '15')
        ->assertJsonPath('erreurs.0.code', 'ERR_PEER_BUSY');

    expect($pair->fresh()->echecs_consecutifs)->toBe(0);

    // Peer returns 500 -> 502 ERR_PEER_UNREACHABLE and increments echecs_consecutifs
    $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=voisine')
        ->assertStatus(502)
        ->assertJsonPath('erreurs.0.code', 'ERR_PEER_UNREACHABLE');

    expect($pair->fresh()->echecs_consecutifs)->toBe(1);
});

test('GET /api/v1/app/bibliotheques/{id}/collections/{cid} and pages-populaires filter locally banned texts', function () {
    $locale = Bibliotheque::firstWhere('est_locale', true);
    Bibliotheque::factory()->create([
        'identifiant' => 'voisine',
        'url_actuelle' => 'http://voisine.test',
        'etat' => 'en_ligne',
    ]);

    TexteBanni::factory()->create([
        'origine_id' => $locale->id,
        'texte' => 'mot interdit',
        'statut' => 'applique',
    ]);

    $texteSain = str_repeat('a', Moteur::LONGUEUR_PAGE);
    $texteBanni = 'mot interdit'.str_repeat(' ', Moteur::LONGUEUR_PAGE - 12);

    Http::fake([
        'http://voisine.test/api/v1/collections/5' => Http::response([
            'id' => '5',
            'nom' => 'Col Voisine',
            'description' => '',
            'nombre_pages' => 2,
            'maj_le' => '2026-11-17T10:00:00+01:00',
            'pages' => [
                ['position' => 1, 'bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1'],
                ['position' => 2, 'bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:2'],
            ],
        ], 200),
        'http://voisine.test/api/v1/pages-populaires*' => Http::response([
            'elements' => [
                ['bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1', 'score' => 10],
                ['bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:2', 'score' => 5],
            ],
        ], 200),
        'http://voisine.test/api/v1/lectures' => Http::response([
            'bibliotheque' => 'voisine',
            'elements' => [
                ['adresse' => '0-w1-s1-v1:1', 'texte' => $texteSain, 'erreurs' => null],
                ['adresse' => '0-w1-s1-v1:2', 'texte' => $texteBanni, 'erreurs' => null],
            ],
        ], 200),
    ]);

    $this->getJson('/api/v1/app/bibliotheques/voisine/collections/5')
        ->assertOk()
        ->assertJsonPath('nombre_pages', 1)
        ->assertJsonCount(1, 'pages')
        ->assertJsonPath('pages.0.adresse', '0-w1-s1-v1:1');

    $this->getJson('/api/v1/app/bibliotheques/voisine/pages-populaires')
        ->assertOk()
        ->assertJsonCount(1, 'elements')
        ->assertJsonPath('elements.0.adresse', '0-w1-s1-v1:1');
});

test('out-of-contract peer responses return 502 ERR_PEER_UNREACHABLE and increment echecs_consecutifs', function () {
    $pair = Bibliotheque::factory()->create([
        'identifiant' => 'voisine-ko',
        'url_actuelle' => 'http://voisine-ko.test',
        'etat' => 'en_ligne',
        'echecs_consecutifs' => 0,
    ]);

    Http::fake([
        'http://voisine-ko.test/api/v1/pages/*' => Http::response([
            'bibliotheque' => 'voisine-ko',
            'adresse' => '0-w1-s1-v1:1',
            'texte' => 'texte beaucoup trop court',
        ], 200),
        'http://voisine-ko.test/api/v1/collections?*' => Http::response([
            'lot' => 'un',
            'elements' => [],
        ], 200),
        'http://voisine-ko.test/api/v1/collections/5' => Http::response([
            'id' => '5',
            'nom' => 'Col',
            'description' => '',
            'nombre_pages' => 1,
            'maj_le' => '2026-12-01T10:00:00+01:00',
            'pages' => [
                ['position' => 1, 'bibliotheque' => 'voisine-ko', 'adresse' => 'ADRESSE_INVALIDE'],
            ],
        ], 200),
        'http://voisine-ko.test/api/v1/pages-populaires*' => Http::response([
            'elements' => [
                ['bibliotheque' => 'voisine-ko', 'adresse' => '0-w1-s1-v1:1', 'score' => 'pas-un-entier'],
            ],
        ], 200),
    ]);

    $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=voisine-ko')
        ->assertStatus(502)
        ->assertJsonPath('erreurs.0.code', 'ERR_PEER_UNREACHABLE');

    $this->getJson('/api/v1/app/bibliotheques/voisine-ko/collections')
        ->assertStatus(502)
        ->assertJsonPath('erreurs.0.code', 'ERR_PEER_UNREACHABLE');

    $this->getJson('/api/v1/app/bibliotheques/voisine-ko/collections/5')
        ->assertStatus(502)
        ->assertJsonPath('erreurs.0.code', 'ERR_PEER_UNREACHABLE');

    $this->getJson('/api/v1/app/bibliotheques/voisine-ko/pages-populaires')
        ->assertStatus(502)
        ->assertJsonPath('erreurs.0.code', 'ERR_PEER_UNREACHABLE');

    expect($pair->fresh()->echecs_consecutifs)->toBe(4)
        ->and($pair->fresh()->etat)->toBe('hors_ligne');
});
