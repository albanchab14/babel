<?php

use App\Events\RechercheReseauTerminee;
use App\Events\ResultatPairRecu;
use App\Jobs\InterrogerPairRechercheJob;
use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('GET /api/v1/app/infos exposes Reverb temps_reel config when configured', function () {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'ma-cle-reverb',
        'broadcasting.connections.reverb.options.host' => 'localhost',
        'broadcasting.connections.reverb.options.port' => 8080,
        'broadcasting.connections.reverb.options.scheme' => 'http',
    ]);

    $this->getJson('/api/v1/app/infos')
        ->assertOk()
        ->assertJsonPath('temps_reel.protocole', 'pusher')
        ->assertJsonPath('temps_reel.cle', 'ma-cle-reverb')
        ->assertJsonPath('temps_reel.port', 8080)
        ->assertJsonPath('temps_reel.tls', false);
});

test('POST /api/v1/app/recherches-reseau dispatches jobs for online peers and rejects duplicate UUID', function () {
    Queue::fake();

    Bibliotheque::factory()->create(['identifiant' => 'voisine', 'etat' => 'en_ligne', 'url_actuelle' => 'http://voisine.test']);
    Bibliotheque::factory()->create(['identifiant' => 'eteinte', 'etat' => 'hors_ligne', 'url_actuelle' => 'http://eteinte.test']);

    $uuid = '3f2c8a1e-6b7d-4c1a-9e2f-0a1b2c3d4e5f';

    $this->postJson('/api/v1/app/recherches-reseau', [
        'identifiant' => $uuid,
        'texte' => "Où est passé l'été ?",
        'mode' => 'exact',
    ])
        ->assertStatus(202)
        ->assertJsonPath('identifiant', $uuid)
        ->assertJsonPath('texte_normalise', 'ou est passe l ete')
        ->assertJsonPath('interroges', ['voisine'])
        ->assertJsonPath('absents', ['eteinte'])
        ->assertJsonPath('canal', "recherche-reseau.{$uuid}");

    Queue::assertPushed(InterrogerPairRechercheJob::class, 1);

    // Duplicate UUID -> 409 ERR_ALREADY_EXISTS
    $this->postJson('/api/v1/app/recherches-reseau', [
        'identifiant' => $uuid,
        'texte' => 'autre',
        'mode' => 'exact',
    ])->assertStatus(409)->assertJsonPath('erreurs.0.code', 'ERR_ALREADY_EXISTS');

    $this->getJson("/api/v1/app/recherches-reseau/{$uuid}")
        ->assertOk()
        ->assertJsonPath('etat', 'en_cours');

    $this->getJson('/api/v1/app/recherches-reseau/00000000-0000-4000-8000-000000000000')
        ->assertStatus(404);
});

test('InterrogerPairRechercheJob handles trouve, 429 occupe, 3rd failure hors_ligne, and broadcasts Reverb events', function () {
    Event::fake();

    $p1 = Bibliotheque::factory()->create(['identifiant' => 'pair-ok', 'etat' => 'en_ligne', 'url_actuelle' => 'http://p1.test']);
    $p2 = Bibliotheque::factory()->create(['identifiant' => 'pair-busy', 'etat' => 'en_ligne', 'url_actuelle' => 'http://p2.test', 'echecs_consecutifs' => 0]);
    $p3 = Bibliotheque::factory()->create(['identifiant' => 'pair-ko', 'etat' => 'en_ligne', 'url_actuelle' => 'http://p3.test', 'echecs_consecutifs' => 2]);

    $uuid = '11111111-2222-4333-8444-555555555555';
    Cache::put("recherche_reseau:{$uuid}", [
        'identifiant' => $uuid,
        'texte_normalise' => 'bonjour',
        'mode' => 'exact',
        'etat' => 'en_cours',
        'locale' => ['bibliotheque' => 'alban-babel', 'adresse' => '0-w1-s1-v1:1'],
        'interroges' => ['pair-ok', 'pair-busy', 'pair-ko'],
        'absents' => [],
        'resultats' => [],
        'lancee_le' => now()->toIso8601String(),
    ], now()->addMinutes(15));

    Http::fake([
        'http://p1.test/api/v1/recherches' => Http::response([
            'bibliotheque' => 'pair-ok',
            'texte_normalise' => 'bonjour',
            'mode' => 'exact',
            'adresse' => '0-w1-s1-v1:1',
        ], 200),
        'http://p2.test/api/v1/recherches' => Http::response([], 429),
        'http://p3.test/api/v1/recherches' => Http::response([], 500),
    ]);

    InterrogerPairRechercheJob::dispatchSync($uuid, $p1->id, 'bonjour', 'exact');
    InterrogerPairRechercheJob::dispatchSync($uuid, $p2->id, 'bonjour', 'exact');
    InterrogerPairRechercheJob::dispatchSync($uuid, $p3->id, 'bonjour', 'exact');

    $etat = Cache::get("recherche_reseau:{$uuid}");
    expect($etat['etat'])->toBe('terminee')
        ->and($etat['resultats'][0]['statut'])->toBe('trouve')
        ->and($etat['resultats'][1]['statut'])->toBe('occupe')
        ->and($etat['resultats'][2]['statut'])->toBe('sans_reponse')
        ->and($p2->fresh()->echecs_consecutifs)->toBe(0)
        ->and($p3->fresh()->echecs_consecutifs)->toBe(3)
        ->and($p3->fresh()->etat)->toBe('hors_ligne');

    Event::assertDispatched(ResultatPairRecu::class, 3);
    Event::assertDispatched(RechercheReseauTerminee::class, function (RechercheReseauTerminee $e) {
        return $e->interroges === 3 && $e->ontRepondu === 1 && count($e->absents) === 2;
    });
});

test('babel:verifier-pairs detects key fingerprint change and babel:relever-textes-bannis imports as propose', function () {
    $pair = Bibliotheque::factory()->create([
        'identifiant' => 'voisine',
        'url_actuelle' => 'http://voisine.test',
        'etat' => 'en_ligne',
        'empreinte_cle' => str_repeat('0', 64),
        'cle_changee_le' => null,
    ]);

    $nouvelleEmpreinte = str_repeat('a', 64);

    Http::fake([
        'http://voisine.test/api/v1/identite' => Http::response([
            'identifiant' => 'voisine',
            'nom' => 'Voisine MAJ',
            'description' => 'Desc',
            'empreinte_cle' => $nouvelleEmpreinte,
            'algorithme' => 'babel-moteur/v1',
            'contrat' => '1.1.0',
            'application_web' => null,
        ], 200),
        'http://voisine.test/api/v1/textes-bannis' => Http::response([
            'elements' => [
                [
                    'texte' => 'Texte Interdit !',
                    'empreinte' => hash('sha256', 'texte interdit'),
                    'motif' => 'Motif pair',
                    'banni_le' => '2026-11-17T10:00:00+01:00',
                ],
            ],
        ], 200),
    ]);

    $this->artisan('babel:verifier-pairs')->assertSuccessful();

    $pair->refresh();
    expect($pair->nom)->toBe('Voisine MAJ')
        ->and($pair->empreinte_cle)->toBe($nouvelleEmpreinte)
        ->and($pair->cle_changee_le)->not->toBeNull();

    $this->artisan('babel:relever-textes-bannis')->assertSuccessful();

    $banni = TexteBanni::firstWhere('origine_id', $pair->id);
    expect($banni)->not->toBeNull()
        ->and($banni->texte)->toBe('texte interdit')
        ->and($banni->statut)->toBe('propose');
});

test('babel:verifier-pairs and InterrogerPairRechercheJob reject out-of-contract peer responses', function () {
    Event::fake();

    $pair = Bibliotheque::factory()->create([
        'identifiant' => 'pair-contrat-ko',
        'url_actuelle' => 'http://pair-contrat-ko.test',
        'etat' => 'en_ligne',
        'echecs_consecutifs' => 0,
    ]);

    $uuid = '99999999-8888-4777-8666-555555555555';
    Cache::put("recherche_reseau:{$uuid}", [
        'identifiant' => $uuid,
        'texte_normalise' => 'bonjour',
        'mode' => 'exact',
        'etat' => 'en_cours',
        'locale' => ['bibliotheque' => 'alban-babel', 'adresse' => '0-w1-s1-v1:1'],
        'interroges' => ['pair-contrat-ko'],
        'absents' => [],
        'resultats' => [],
        'lancee_le' => now()->toIso8601String(),
    ], now()->addMinutes(15));

    Http::fake([
        'http://pair-contrat-ko.test/api/v1/identite' => Http::response([
            'identifiant' => 'pair-contrat-ko',
            'nom' => 'Pair KO',
            'empreinte_cle' => 'pas-une-empreinte-sha256',
            'algorithme' => 'inconnu',
            'contrat' => '1.1.0',
        ], 200),
        'http://pair-contrat-ko.test/api/v1/recherches' => Http::response([
            'bibliotheque' => 'pair-contrat-ko',
            'texte_normalise' => 'bonjour',
            'mode' => 'exact',
            'adresse' => 'ADRESSE_HORS_CONTRAT',
        ], 200),
    ]);

    $this->artisan('babel:verifier-pairs')->assertSuccessful();
    expect($pair->fresh()->echecs_consecutifs)->toBe(1);

    InterrogerPairRechercheJob::dispatchSync($uuid, $pair->id, 'bonjour', 'exact');

    $etat = Cache::get("recherche_reseau:{$uuid}");
    expect($etat['resultats'][0]['statut'])->toBe('sans_reponse')
        ->and($pair->fresh()->echecs_consecutifs)->toBe(2);
});

test('InterrogerPairRechercheJob deduplicates peer results and survives Reverb broadcast failures', function () {
    $pair = Bibliotheque::factory()->create([
        'identifiant' => 'pair-lock',
        'url_actuelle' => 'http://pair-lock.test',
        'etat' => 'en_ligne',
    ]);

    $uuid = '77777777-6666-4555-8444-333333333333';
    Cache::put("recherche_reseau:{$uuid}", [
        'identifiant' => $uuid,
        'texte_normalise' => 'bonjour',
        'mode' => 'exact',
        'etat' => 'en_cours',
        'locale' => ['bibliotheque' => 'alban-babel', 'adresse' => '0-w1-s1-v1:1'],
        'interroges' => ['pair-lock'],
        'absents' => [],
        'resultats' => [],
        'lancee_le' => now()->toIso8601String(),
    ], now()->addMinutes(15));

    Event::listen(ResultatPairRecu::class, function (): void {
        throw new RuntimeException('Reverb down');
    });

    Http::fake([
        'http://pair-lock.test/api/v1/recherches' => Http::response([
            'bibliotheque' => 'pair-lock',
            'texte_normalise' => 'bonjour',
            'mode' => 'exact',
            'adresse' => '0-w1-s1-v1:1',
        ], 200),
    ]);

    // 1re exécution malgré panne Reverb -> cache mis à jour et recherche terminée
    InterrogerPairRechercheJob::dispatchSync($uuid, $pair->id, 'bonjour', 'exact');
    // 2e exécution pour le même pair -> ignorée par déduplication sous verrou
    InterrogerPairRechercheJob::dispatchSync($uuid, $pair->id, 'bonjour', 'exact');

    $etat = Cache::get("recherche_reseau:{$uuid}");
    expect($etat['etat'])->toBe('terminee')
        ->and($etat['resultats'])->toHaveCount(1);
});

test('POST /api/v1/app/recherches-reseau completes immediately when no online peer exists', function () {
    Event::fake();

    $uuid = '55555555-4444-4333-8222-111111111111';
    $this->postJson('/api/v1/app/recherches-reseau', [
        'identifiant' => $uuid,
        'texte' => 'bonjour',
        'mode' => 'exact',
    ])
        ->assertStatus(202)
        ->assertJsonPath('interroges', []);

    $this->getJson("/api/v1/app/recherches-reseau/{$uuid}")
        ->assertOk()
        ->assertJsonPath('etat', 'terminee');

    Event::assertDispatched(RechercheReseauTerminee::class);
});
