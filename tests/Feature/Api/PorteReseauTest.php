<?php

use App\Models\ActiviteJour;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\MarquePage;
use App\Models\TexteBanni;
use App\Models\User;
use App\Models\Vote;
use Babel\Moteur\Moteur;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('GET /api/v1/identite returns local library identity matching OpenAPI schema', function () {
    $moteur = app(Moteur::class);

    $this->getJson('/api/v1/identite')
        ->assertOk()
        ->assertExactJson([
            'identifiant' => 'alban-babel',
            'nom' => "La Bibliothèque d'Alban",
            'description' => 'Bibliothèque locale du réseau Babel.',
            'empreinte_cle' => $moteur->empreinte(),
            'algorithme' => 'babel-moteur/v1',
            'contrat' => '1.1.0',
            'application_web' => config('app.frontend_url'),
        ]);
});

test('GET /api/v1/pages/{adresse} reads valid page, increments activites_jour, and handles 404/422 errors', function () {
    $this->getJson('/api/v1/pages/0-w1-s1-v1:1')
        ->assertOk()
        ->assertJsonStructure(['bibliotheque', 'adresse', 'texte'])
        ->assertJsonPath('bibliotheque', 'alban-babel')
        ->assertJsonPath('adresse', '0-w1-s1-v1:1');

    expect(ActiviteJour::find(now()->toDateString())?->pages_lues)->toBe(1);

    // Book address (missing :page) -> 422 ERR_INVALID_ADDRESS_SYNTAX
    $this->getJson('/api/v1/pages/0-w1-s1-v1')
        ->assertStatus(422)
        ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_ADDRESS_SYNTAX')
        ->assertJsonPath('erreurs.0.champ', 'page');

    // Multiple errors -> 422
    $this->getJson('/api/v1/pages/ABC-w9-s1-v1:1')
        ->assertStatus(422)
        ->assertJsonCount(2, 'erreurs');

    // Out-of-bounds only -> 404 ERR_OUT_OF_BOUNDS
    $this->getJson('/api/v1/pages/0-w1-s1-v33:1')
        ->assertStatus(404)
        ->assertJsonPath('erreurs.0.code', 'ERR_OUT_OF_BOUNDS')
        ->assertJsonPath('erreurs.0.champ', 'volume');
});

test('POST /api/v1/lectures returns ordered results and rejects > 50 addresses', function () {
    $this->postJson('/api/v1/lectures', [
        'adresses' => ['0-w1-s1-v1:1', '0-w1-s1-v33:1'],
    ])
        ->assertOk()
        ->assertJsonPath('bibliotheque', 'alban-babel')
        ->assertJsonPath('elements.0.adresse', '0-w1-s1-v1:1')
        ->assertJsonPath('elements.0.erreurs', null)
        ->assertJsonPath('elements.1.adresse', '0-w1-s1-v33:1')
        ->assertJsonPath('elements.1.texte', null)
        ->assertJsonPath('elements.1.erreurs.0.code', 'ERR_OUT_OF_BOUNDS');

    $trop = array_fill(0, 51, '0-w1-s1-v1:1');
    $this->postJson('/api/v1/lectures', ['adresses' => $trop])
        ->assertStatus(422)
        ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_PARAMETER')
        ->assertJsonPath('erreurs.0.champ', 'adresses');
});

test('POST /api/v1/lectures handles empty string and null elements with HTTP 200 and per-element errors', function () {
    $this->postJson('/api/v1/lectures', [
        'adresses' => ['0-w1-s1-v1:1', '', null],
    ])
        ->assertOk()
        ->assertJsonPath('bibliotheque', 'alban-babel')
        ->assertJsonPath('elements.0.adresse', '0-w1-s1-v1:1')
        ->assertJsonPath('elements.0.erreurs', null)
        ->assertJsonPath('elements.1.adresse', '')
        ->assertJsonPath('elements.1.texte', null)
        ->assertJsonPath('elements.1.erreurs.0.code', 'ERR_INVALID_ADDRESS_SYNTAX')
        ->assertJsonPath('elements.1.erreurs.0.champ', 'adresse')
        ->assertJsonPath('elements.2.adresse', '')
        ->assertJsonPath('elements.2.texte', null)
        ->assertJsonPath('elements.2.erreurs.0.code', 'ERR_INVALID_ADDRESS_SYNTAX')
        ->assertJsonPath('elements.2.erreurs.0.champ', 'adresse');
});

test('POST /api/v1/recherches normalizes text, preserves edge spaces in page mode, and validates order', function () {
    $this->postJson('/api/v1/recherches', [
        'texte' => "Où est passé l'été ?",
        'mode' => 'exact',
    ])
        ->assertOk()
        ->assertJsonPath('texte_normalise', 'ou est passe l ete')
        ->assertJsonPath('mode', 'exact');

    // Mode page: 3200 chars starting/ending with spaces must NOT be trimmed by TrimStrings
    $moteur = app(Moteur::class);
    $pageOriginale = ' '.str_repeat('a', 3198).' ';
    $this->postJson('/api/v1/recherches', [
        'texte' => $pageOriginale,
        'mode' => 'page',
    ])
        ->assertOk()
        ->assertJsonPath('texte_normalise', $pageOriginale)
        ->assertJsonPath('adresse', $moteur->chercher($pageOriginale, 'page'));

    // Unknown mode
    $this->postJson('/api/v1/recherches', ['texte' => 'bonjour', 'mode' => 'Exact'])
        ->assertStatus(422)
        ->assertJsonPath('erreurs.0.code', 'ERR_UNKNOWN_MODE');

    // Empty after normalization
    $this->postJson('/api/v1/recherches', ['texte' => '?!', 'mode' => 'exact'])
        ->assertStatus(422)
        ->assertJsonPath('erreurs.0.code', 'ERR_EMPTY_QUERY');
});

test('DatabaseSeeder public collection is exposed on GET /api/v1/collections and /collections/{id}', function () {
    $liste = $this->getJson('/api/v1/collections')
        ->assertOk()
        ->assertJsonPath('total', 1);

    $id = $liste->json('elements.0.id');
    expect($id)->toBeString();

    $this->getJson("/api/v1/collections/{$id}")
        ->assertOk()
        ->assertJsonPath('id', $id)
        ->assertJsonPath('nombre_pages', 2)
        ->assertJsonPath('pages.0.bibliotheque', 'alban-babel')
        ->assertJsonPath('pages.0.adresse', '0-w1-s1-v1:1')
        ->assertJsonPath('pages.1.bibliotheque', 'alban-babel')
        ->assertJsonPath('pages.1.adresse', '0-w1-s1-v1:2');
});

test('GET /api/v1/collections and /collections/{id} return string IDs and filter private/masked/banned content', function () {
    Collection::query()->delete();

    $locale = Bibliotheque::firstWhere('est_locale', true);
    $user = User::factory()->create();

    $publique = Collection::factory()->create([
        'utilisateur_id' => $user->id,
        'nom' => 'Publique',
        'description' => null,
        'est_publique' => true,
    ]);
    Collection::factory()->create([
        'utilisateur_id' => $user->id,
        'est_publique' => false,
    ]);
    Collection::factory()->create([
        'utilisateur_id' => $user->id,
        'est_publique' => true,
        'masque_le' => now(),
    ]);

    $adrOk = Adresse::factory()->create(['bibliotheque_id' => $locale->id]);
    $banni = TexteBanni::factory()->create(['origine_id' => $locale->id, 'statut' => 'applique']);
    $adrBannie = Adresse::factory()->create(['bibliotheque_id' => $locale->id, 'texte_banni_id' => $banni->id]);

    CollectionPage::create(['collection_id' => $publique->id, 'position' => 1, 'adresse_id' => $adrOk->id]);
    CollectionPage::create(['collection_id' => $publique->id, 'position' => 2, 'adresse_id' => $adrBannie->id]);

    $this->getJson('/api/v1/collections')
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('elements.0.id', (string) $publique->id)
        ->assertJsonPath('elements.0.description', '')
        ->assertJsonPath('elements.0.nombre_pages', 1);

    $this->getJson("/api/v1/collections/{$publique->id}")
        ->assertOk()
        ->assertJsonPath('id', (string) $publique->id)
        ->assertJsonPath('nombre_pages', 1)
        ->assertJsonCount(1, 'pages');

    $this->getJson('/api/v1/collections/99999')
        ->assertStatus(404)
        ->assertJsonPath('erreurs.0.code', 'ERR_NOT_FOUND');

    $this->getJson('/api/v1/collections?taille=51')
        ->assertStatus(422)
        ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_PARAMETER');
});

test('GET /api/v1/pages-populaires ranks pages anonymously and excludes banned pages', function () {
    CollectionPage::query()->delete();
    Adresse::query()->delete();

    $locale = Bibliotheque::firstWhere('est_locale', true);
    $u1 = User::factory()->create();
    $u2 = User::factory()->create();

    $adr1 = Adresse::factory()->create(['bibliotheque_id' => $locale->id]);
    $adr2 = Adresse::factory()->create(['bibliotheque_id' => $locale->id]);
    $banni = TexteBanni::factory()->create(['origine_id' => $locale->id, 'statut' => 'applique']);
    $adrBannie = Adresse::factory()->create(['bibliotheque_id' => $locale->id, 'texte_banni_id' => $banni->id]);

    Vote::create(['utilisateur_id' => $u1->id, 'adresse_id' => $adr1->id, 'valeur' => 1]);
    MarquePage::factory()->create(['utilisateur_id' => $u1->id, 'adresse_id' => $adr1->id]); // score = 2

    Vote::create(['utilisateur_id' => $u2->id, 'adresse_id' => $adr2->id, 'valeur' => 1]); // score = 1

    Vote::create(['utilisateur_id' => $u1->id, 'adresse_id' => $adrBannie->id, 'valeur' => 1]);
    Vote::create(['utilisateur_id' => $u2->id, 'adresse_id' => $adrBannie->id, 'valeur' => 1]);

    $this->getJson('/api/v1/pages-populaires')
        ->assertOk()
        ->assertJsonCount(2, 'elements')
        ->assertJsonPath('elements.0.adresse', $adr1->formater())
        ->assertJsonPath('elements.0.score', 2)
        ->assertJsonPath('elements.1.score', 1);
});

test('GET /api/v1/textes-bannis enforces network token and returns only local applied banned texts', function () {
    $locale = Bibliotheque::firstWhere('est_locale', true);
    $pair = Bibliotheque::factory()->create();

    $localApplique = TexteBanni::factory()->create(['origine_id' => $locale->id, 'statut' => 'applique']);
    TexteBanni::factory()->create(['origine_id' => $locale->id, 'statut' => 'rejete']);
    TexteBanni::factory()->create(['origine_id' => $pair->id, 'statut' => 'applique']);

    // Missing token -> 401 + WWW-Authenticate: Bearer
    $this->getJson('/api/v1/textes-bannis')
        ->assertStatus(401)
        ->assertHeader('WWW-Authenticate', 'Bearer')
        ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_NETWORK_TOKEN');

    // Wrong token -> 401
    $this->withToken('wrong-token')
        ->getJson('/api/v1/textes-bannis')
        ->assertStatus(401)
        ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_NETWORK_TOKEN');

    // Valid token -> 200 + Cache-Control: no-store
    $reponse = $this->withToken(config('babel.network_token'))
        ->getJson('/api/v1/textes-bannis')
        ->assertOk()
        ->assertJsonCount(1, 'elements')
        ->assertJsonPath('elements.0.empreinte', $localApplique->empreinte);

    expect($reponse->headers->get('Cache-Control'))->toContain('no-store');
});

test('CleInvalide returns HTTP 500 instead of 422', function () {
    app()->bind(Moteur::class, fn () => Moteur::depuisConfiguration('invalid-key'));

    $this->getJson('/api/v1/identite')->assertStatus(500);
});

test('rate limiter returns 429 with Retry-After and ERR_TOO_MANY_REQUESTS', function () {
    for ($i = 0; $i < 60; $i++) {
        $this->getJson('/api/v1/identite')->assertOk();
    }

    $this->getJson('/api/v1/identite')
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertJsonPath('erreurs.0.code', 'ERR_TOO_MANY_REQUESTS')
        ->assertJsonPath('erreurs.0.champ', null);
});

test('untrusted client cannot spoof X-Forwarded-For to bypass rate limiter while local proxy https is trusted', function () {
    for ($i = 0; $i < 60; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
            ->withHeaders(['X-Forwarded-For' => "198.51.100.{$i}"])
            ->getJson('/api/v1/identite')
            ->assertOk();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
        ->withHeaders(['X-Forwarded-For' => '198.51.100.250'])
        ->getJson('/api/v1/identite')
        ->assertStatus(429);

    $requete = $this->withServerVariables([
        'REMOTE_ADDR' => '127.0.0.1',
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_HOST' => 'babel.ngrok-free.dev',
    ])->get('/');

    $requete->assertOk();
    expect(request()->isSecure())->toBeTrue();
    expect(config('trustedproxy.proxies'))->toBe(['127.0.0.1', '::1']);
});
