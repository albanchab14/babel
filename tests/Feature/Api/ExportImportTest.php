<?php

use App\Jobs\ConvertirAdressesImporteesJob;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Recherche;
use App\Models\User;
use App\Models\Vote;
use Babel\Moteur\Moteur;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('GET /api/v1/app/moi/export generates valid ExportCompte JSON with attachment header', function () {
    $locale = Bibliotheque::firstWhere('est_locale', true);
    $user = User::factory()->create(['pseudo' => 'borges', 'email' => 'borges@babel.test']);
    $jeton = $user->createToken('session')->plainTextToken;

    $adr = Adresse::firstOrCreate(
        [
            'bibliotheque_id' => $locale->id,
            'empreinte' => hash('sha256', '0-w1-s1-v1:1'),
        ],
        [
            'hexagone' => '0',
            'mur' => 1,
            'etagere' => 1,
            'volume' => 1,
            'page' => 1,
            'empreinte_livre' => hash('sha256', '0-w1-s1-v1'),
        ],
    );

    MarquePage::create(['utilisateur_id' => $user->id, 'adresse_id' => $adr->id, 'titre' => 'Début']);
    $col = Collection::create(['utilisateur_id' => $user->id, 'nom' => 'Ma Col', 'description' => '', 'est_publique' => true]);
    CollectionPage::create(['collection_id' => $col->id, 'position' => 1, 'adresse_id' => $adr->id]);
    Annotation::create(['utilisateur_id' => $user->id, 'adresse_id' => $adr->id, 'contenu' => 'Note', 'est_publique' => true]);
    Vote::create(['utilisateur_id' => $user->id, 'adresse_id' => $adr->id, 'valeur' => 1]);
    Recherche::create(['utilisateur_id' => $user->id, 'texte' => 'bonjour', 'mode' => 'exact', 'portee' => 'locale']);
    LienCourt::create(['slug' => 'AbCd12', 'utilisateur_id' => $user->id, 'collection_id' => $col->id]);

    $res = $this->withToken($jeton)
        ->getJson('/api/v1/app/moi/export')
        ->assertOk()
        ->assertJsonPath('format', 'babel-export/v1')
        ->assertJsonPath('bibliotheque', 'alban-babel')
        ->assertJsonPath('profil.pseudo', 'borges')
        ->assertJsonCount(1, 'marque_pages')
        ->assertJsonCount(1, 'collections')
        ->assertJsonCount(1, 'annotations')
        ->assertJsonCount(1, 'votes')
        ->assertJsonCount(1, 'recherches')
        ->assertJsonPath('liens_courts.0.cible.type', 'collection')
        ->assertJsonPath('liens_courts.0.cible.collection', 0);

    expect($res->headers->get('Content-Disposition'))->toContain('attachment; filename="babel-export-alban-babel-');
    expect($res->json('profil'))->not->toHaveKey('password');
});

test('POST /api/v1/app/moi/import validates schema, merges bookmarks, forces private, and dispatches conversion job', function () {
    Queue::fake();

    $locale = Bibliotheque::firstWhere('est_locale', true);
    $user = User::factory()->create();
    $jeton = $user->createToken('session')->plainTextToken;

    // Invalid import -> 422 ERR_INVALID_IMPORT with all field paths
    $this->withToken($jeton)
        ->postJson('/api/v1/app/moi/import', [
            'format' => 'autre/v0',
            'exporte_le' => '2026-11-17T10:00:00+01:00',
            'bibliotheque' => 'ancienne',
            'profil' => ['pseudo' => 'borges', 'email' => 'borges@example.org', 'cree_le' => '2026-11-01T10:00:00+01:00'],
            'marque_pages' => [
                ['bibliotheque' => 'ancienne', 'adresse' => 'INVALID', 'titre' => null, 'cree_le' => '2026-11-01T10:00:00+01:00'],
            ],
            'collections' => [],
            'annotations' => [],
            'votes' => [],
            'recherches' => [],
            'liens_courts' => [],
        ])
        ->assertStatus(422)
        ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_IMPORT')
        ->assertJsonPath('erreurs.0.champ', 'format')
        ->assertJsonPath('erreurs.1.code', 'ERR_INVALID_IMPORT')
        ->assertJsonPath('erreurs.1.champ', 'marque_pages[0].adresse');

    // Existing local bookmark to test fusionnes count
    $adrLocale = Adresse::firstOrCreate(
        [
            'bibliotheque_id' => $locale->id,
            'empreinte' => hash('sha256', '0-w1-s1-v1:1'),
        ],
        [
            'hexagone' => '0',
            'mur' => 1,
            'etagere' => 1,
            'volume' => 1,
            'page' => 1,
            'empreinte_livre' => hash('sha256', '0-w1-s1-v1'),
        ],
    );
    MarquePage::create(['utilisateur_id' => $user->id, 'adresse_id' => $adrLocale->id]);

    $this->withToken($jeton)
        ->postJson('/api/v1/app/moi/import', [
            'format' => 'babel-export/v1',
            'exporte_le' => '2026-11-17T10:00:00+01:00',
            'bibliotheque' => 'ancienne',
            'profil' => ['pseudo' => 'borges', 'email' => 'borges@example.org', 'cree_le' => '2026-11-01T10:00:00+01:00'],
            'marque_pages' => [
                ['bibliotheque' => 'alban-babel', 'adresse' => '0-w1-s1-v1:1', 'titre' => 'Doublon', 'cree_le' => '2026-11-01T10:00:00+01:00'],
                ['bibliotheque' => 'ancienne', 'adresse' => '0-w1-s1-v1:2', 'titre' => 'Distant', 'cree_le' => '2026-11-01T10:00:00+01:00'],
            ],
            'collections' => [
                [
                    'nom' => 'Importée',
                    'description' => 'Desc',
                    'est_publique' => true,
                    'pages' => [['position' => 1, 'bibliotheque' => 'ancienne', 'adresse' => '0-w1-s1-v1:2']],
                    'cree_le' => '2026-11-01T10:00:00+01:00',
                ],
            ],
            'annotations' => [
                [
                    'bibliotheque' => 'ancienne',
                    'adresse' => '0-w1-s1-v1:2',
                    'contenu' => 'Note importée',
                    'est_publique' => true,
                    'cree_le' => '2026-11-01T10:00:00+01:00',
                    'maj_le' => '2026-11-01T10:00:00+01:00',
                ],
            ],
            'votes' => [],
            'recherches' => [],
            'liens_courts' => [],
        ])
        ->assertStatus(202)
        ->assertExactJson([
            'importes' => [
                'marque_pages' => 1,
                'collections' => 1,
                'annotations' => 1,
            ],
            'fusionnes' => 1,
            'a_convertir' => 1,
        ]);

    expect(Collection::firstWhere('nom', 'Importée')->est_publique)->toBeFalse()
        ->and(Annotation::firstWhere('contenu', 'Note importée')->est_publique)->toBeFalse();

    Queue::assertPushed(ConvertirAdressesImporteesJob::class);

    $this->withToken($jeton)
        ->getJson('/api/v1/app/moi/import')
        ->assertOk()
        ->assertJsonPath('a_convertir', 1);
});

test('ConvertirAdressesImporteesJob converts remote addresses using POST /lectures and Moteur::chercher', function () {
    $moteur = app(Moteur::class);
    $pageLocale = $moteur->lire('0-w1-s1-v1:1');

    $ancienne = Bibliotheque::factory()->create([
        'identifiant' => 'ancienne',
        'url_actuelle' => 'http://ancienne.test',
        'etat' => 'en_ligne',
    ]);

    Http::fake([
        'http://ancienne.test/api/v1/lectures' => Http::response([
            'bibliotheque' => 'ancienne',
            'elements' => [
                ['adresse' => 'abc-w1-s1-v1:1', 'texte' => $pageLocale, 'erreurs' => null],
            ],
        ], 200),
    ]);

    $user = User::factory()->create();
    $jeton = $user->createToken('session')->plainTextToken;

    $adrDistante = Adresse::create([
        'bibliotheque_id' => $ancienne->id,
        'hexagone' => 'abc',
        'mur' => 1,
        'etagere' => 1,
        'volume' => 1,
        'page' => 1,
        'empreinte' => hash('sha256', 'abc-w1-s1-v1:1'),
        'empreinte_livre' => hash('sha256', 'abc-w1-s1-v1'),
        'a_convertir' => true,
    ]);

    $mp = MarquePage::create(['utilisateur_id' => $user->id, 'adresse_id' => $adrDistante->id]);

    ConvertirAdressesImporteesJob::dispatchSync($user->id);

    $mp->refresh();
    expect($mp->adresse->bibliotheque->est_locale)->toBeTrue()
        ->and($mp->adresse->formater())->toBe('0-w1-s1-v1:1')
        ->and($mp->adresse->a_convertir)->toBeFalse();

    $this->withToken($jeton)
        ->getJson('/api/v1/app/moi/import')
        ->assertOk()
        ->assertJsonPath('a_convertir', 0);
});
