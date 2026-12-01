<?php

use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\MarquePage;
use App\Models\Recherche;
use App\Models\Reglage;
use App\Models\Signalement;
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

test('GET /api/v1/app/infos returns full configuration matching OpenAPI schema', function () {
    $this->getJson('/api/v1/app/infos')
        ->assertOk()
        ->assertJsonPath('identifiant', 'alban-babel')
        ->assertJsonPath('inscriptions_ouvertes', true)
        ->assertJsonPath('constantes.longueur_page', 3200)
        ->assertJsonPath('limites.taille_lot_max', 50)
        ->assertJsonPath('reseau.delai_pair_ms', 2000)
        ->assertJsonPath('temps_reel', null);
});

test('GET /api/v1/app/bibliotheques returns local library first followed by peers', function () {
    $pair = Bibliotheque::factory()->create(['nom' => 'Zzz Pair', 'description' => null]);

    $this->getJson('/api/v1/app/bibliotheques')
        ->assertOk()
        ->assertJsonCount(2, 'elements')
        ->assertJsonPath('elements.0.est_locale', true)
        ->assertJsonPath('elements.1.identifiant', $pair->identifiant)
        ->assertJsonPath('elements.1.description', '');
});

test('POST /api/v1/app/auth/inscription creates member, checks duplicates and closed registrations', function () {
    $res = $this->postJson('/api/v1/app/auth/inscription', [
        'pseudo' => 'borges',
        'email' => 'borges@babel.test',
        'mot_de_passe' => 'secret1234',
    ]);

    $res->assertStatus(201)
        ->assertJsonPath('type', 'Bearer')
        ->assertJsonPath('utilisateur.pseudo', 'borges')
        ->assertJsonPath('utilisateur.role', 'membre');

    expect($res->json('utilisateur.id'))->toBeString();

    // Duplicate email -> 409
    $this->postJson('/api/v1/app/auth/inscription', [
        'pseudo' => 'autre',
        'email' => 'borges@babel.test',
        'mot_de_passe' => 'secret1234',
    ])->assertStatus(409)->assertJsonPath('erreurs.0.code', 'ERR_ALREADY_EXISTS');

    // Closed registrations -> 403
    Reglage::where('cle', 'inscriptions_ouvertes')->update(['valeur' => '0']);
    $this->postJson('/api/v1/app/auth/inscription', [
        'pseudo' => 'nouveau',
        'email' => 'nouveau@babel.test',
        'mot_de_passe' => 'secret1234',
    ])->assertStatus(403)->assertJsonPath('erreurs.0.code', 'ERR_REGISTRATION_CLOSED');
});

test('POST /api/v1/app/auth/connexion and deconnexion handle credentials, suspension, and token revocation', function () {
    $user = User::factory()->create(['email' => 'membre@babel.test', 'password' => 'secret1234']);

    $this->postJson('/api/v1/app/auth/connexion', [
        'email' => 'membre@babel.test',
        'mot_de_passe' => 'mauvais',
    ])->assertStatus(401)->assertJsonPath('erreurs.0.code', 'ERR_INVALID_CREDENTIALS');

    $login = $this->postJson('/api/v1/app/auth/connexion', [
        'email' => 'membre@babel.test',
        'mot_de_passe' => 'secret1234',
    ])->assertOk();

    $jeton = $login->json('jeton');
    expect($user->fresh()->derniere_connexion_le)->not->toBeNull();

    $this->withToken($jeton)
        ->postJson('/api/v1/app/auth/deconnexion')
        ->assertNoContent();

    // Token is revoked (clear guard cache to test fresh request)
    app('auth')->forgetGuards();
    $this->withToken($jeton)
        ->getJson('/api/v1/app/moi')
        ->assertStatus(401)
        ->assertJsonPath('erreurs.0.code', 'ERR_UNAUTHENTICATED');

    // Suspended user -> 403
    $user->forceFill(['suspendu_le' => now()])->save();
    $this->postJson('/api/v1/app/auth/connexion', [
        'email' => 'membre@babel.test',
        'mot_de_passe' => 'secret1234',
    ])->assertStatus(403)->assertJsonPath('erreurs.0.code', 'ERR_ACCOUNT_SUSPENDED');
});

test('GET, PATCH, DELETE /api/v1/app/moi manage profile and cascade deletion', function () {
    $user = User::factory()->create(['pseudo' => 'ancien', 'password' => 'secret1234']);
    $jeton = $user->createToken('session')->plainTextToken;

    $this->withToken($jeton)
        ->getJson('/api/v1/app/moi')
        ->assertOk()
        ->assertJsonPath('id', (string) $user->id)
        ->assertJsonPath('pseudo', 'ancien');

    // Update pseudo without current password
    $this->withToken($jeton)
        ->patchJson('/api/v1/app/moi', ['pseudo' => 'nouveau'])
        ->assertOk()
        ->assertJsonPath('pseudo', 'nouveau');

    // Update email with wrong current password -> 401
    $this->withToken($jeton)
        ->patchJson('/api/v1/app/moi', [
            'email' => 'nouveau@babel.test',
            'mot_de_passe_actuel' => 'faux',
        ])->assertStatus(401)->assertJsonPath('erreurs.0.code', 'ERR_INVALID_CREDENTIALS');

    // Delete account with wrong password -> 401
    $this->withToken($jeton)
        ->deleteJson('/api/v1/app/moi', ['mot_de_passe' => 'faux'])
        ->assertStatus(401);

    // Signalement authored by user must survive with auteur_id = null
    $autre = User::factory()->create();
    $locale = Bibliotheque::firstWhere('est_locale', true);
    $adr = Adresse::factory()->create(['bibliotheque_id' => $locale->id]);
    $ann = Annotation::factory()->create(['utilisateur_id' => $autre->id, 'adresse_id' => $adr->id]);
    $sig = Signalement::factory()->create(['annotation_id' => $ann->id, 'auteur_id' => $user->id]);

    $this->withToken($jeton)
        ->deleteJson('/api/v1/app/moi', ['mot_de_passe' => 'secret1234'])
        ->assertNoContent();

    expect(User::find($user->id))->toBeNull()
        ->and(Signalement::find($sig->id)?->auteur_id)->toBeNull();
});

test('GET /api/v1/app/hasard returns a valid random address', function () {
    $res = $this->getJson('/api/v1/app/hasard')
        ->assertOk()
        ->assertJsonStructure(['bibliotheque', 'adresse']);

    expect(strlen(app(Moteur::class)->lire($res->json('adresse'))))->toBe(3200);
});

test('GET /api/v1/app/pages/{adresse} returns context for visitor and member and hides banned public annotations', function () {
    $locale = Bibliotheque::firstWhere('est_locale', true);
    $user = User::factory()->create();
    $autre = User::factory()->create();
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

    Vote::create(['utilisateur_id' => $user->id, 'adresse_id' => $adr->id, 'valeur' => 1]);
    MarquePage::create(['utilisateur_id' => $user->id, 'adresse_id' => $adr->id, 'titre' => 'Début']);
    $annPublique = Annotation::factory()->create(['utilisateur_id' => $autre->id, 'adresse_id' => $adr->id, 'est_publique' => true]);
    Annotation::factory()->create(['utilisateur_id' => $autre->id, 'adresse_id' => $adr->id, 'est_publique' => false]);
    $annPriveeMoi = Annotation::factory()->create(['utilisateur_id' => $user->id, 'adresse_id' => $adr->id, 'est_publique' => false]);

    $this->withToken($jeton)
        ->getJson('/api/v1/app/pages/0-w1-s1-v1:1')
        ->assertOk()
        ->assertJsonPath('adresse_livre', '0-w1-s1-v1')
        ->assertJsonPath('score', 2)
        ->assertJsonPath('mon_vote', 1)
        ->assertJsonPath('marque_page.titre', 'Début')
        ->assertJsonCount(2, 'annotations');

    // If page contains an applied banned text, public annotations from others are hidden
    $banni = TexteBanni::factory()->create(['origine_id' => $locale->id, 'statut' => 'applique']);
    $adr->forceFill(['texte_banni_id' => $banni->id])->save();

    app('auth')->forgetGuards();
    $this->withHeaders(['Authorization' => ''])
        ->getJson('/api/v1/app/pages/0-w1-s1-v1:1')
        ->assertOk()
        ->assertJsonCount(0, 'annotations');

    // Unknown library -> 404 ERR_UNKNOWN_LIBRARY
    $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=inconnue')
        ->assertStatus(404)
        ->assertJsonPath('erreurs.0.code', 'ERR_UNKNOWN_LIBRARY');
});

test('POST /api/v1/app/recherches saves search history only for authenticated members', function () {
    $this->postJson('/api/v1/app/recherches', ['texte' => 'bonjour', 'mode' => 'exact'])
        ->assertOk();

    expect(Recherche::count())->toBe(0);

    $user = User::factory()->create();
    $jeton = $user->createToken('session')->plainTextToken;

    $this->withToken($jeton)
        ->postJson('/api/v1/app/recherches', ['texte' => 'Bonjour !', 'mode' => 'bruit'])
        ->assertOk()
        ->assertJsonPath('texte_normalise', 'bonjour');

    expect(Recherche::count())->toBe(1)
        ->and(Recherche::first()->utilisateur_id)->toBe($user->id)
        ->and(Recherche::first()->portee)->toBe('locale');
});
