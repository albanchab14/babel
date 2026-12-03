<?php

use App\Filament\Pages\ConfigurationBibliotheque;
use App\Filament\Resources\BibliothequeResource;
use App\Filament\Resources\SignalementResource;
use App\Filament\Resources\TexteBanniResource;
use App\Filament\Resources\UtilisateurResource;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Signalement;
use App\Models\User;
use App\Services\Babel\ModerationService;
use Babel\Moteur\Moteur;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('admin panel allows active admin and denies membre and suspended admin with 403', function () {
    $admin = User::factory()->admin()->create();
    $membre = User::factory()->create();
    $adminSuspendu = User::factory()->admin()->create(['suspendu_le' => now()]);

    expect($admin->isAdmin())->toBeTrue()
        ->and($membre->isAdmin())->toBeFalse()
        ->and($adminSuspendu->isAdmin())->toBeTrue()
        ->and($adminSuspendu->estSuspendu())->toBeTrue();

    $this->actingAs($admin)
        ->get('/admin')
        ->assertOk();

    $this->actingAs($membre)
        ->get('/admin')
        ->assertForbidden();

    $this->actingAs($adminSuspendu)
        ->get('/admin')
        ->assertForbidden();
});

test('all Filament back-office resources and pages render for active admin', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $this->get(UtilisateurResource::getUrl('index'))->assertOk();
    $this->get(SignalementResource::getUrl('index'))->assertOk();
    $this->get(TexteBanniResource::getUrl('index'))->assertOk();
    $this->get(TexteBanniResource::getUrl('create'))->assertOk();
    $this->get(BibliothequeResource::getUrl('index'))->assertOk();
    $this->get(ConfigurationBibliotheque::getUrl())->assertOk();
});

test('ModerationService suspends user, revokes tokens, and handles signalements', function () {
    $moderation = app(ModerationService::class);
    $admin = User::factory()->admin()->create();
    $membre = User::factory()->create();
    $membre->createToken('session');

    expect($membre->tokens()->count())->toBe(1);

    $moderation->suspendreUtilisateur($membre);
    expect($membre->fresh()->suspendu_le)->not->toBeNull()
        ->and($membre->tokens()->count())->toBe(0);

    $moderation->retablirUtilisateur($membre);
    expect($membre->fresh()->suspendu_le)->toBeNull();

    $locale = Bibliotheque::firstWhere('est_locale', true);
    $adr = Adresse::factory()->create(['bibliotheque_id' => $locale->id]);
    $ann = Annotation::factory()->create(['utilisateur_id' => $membre->id, 'adresse_id' => $adr->id, 'est_publique' => true]);
    $sig = Signalement::factory()->create(['annotation_id' => $ann->id]);

    $moderation->masquerContenuSignalement($sig, $admin);
    expect($ann->fresh()->masque_le)->not->toBeNull()
        ->and($sig->fresh()->statut)->toBe('traite')
        ->and($sig->fresh()->traite_par_id)->toBe($admin->id);

    $moderation->retablirContenuSignalement($sig, $admin);
    expect($ann->fresh()->masque_le)->toBeNull();

    $sig2 = Signalement::factory()->create(['annotation_id' => $ann->id]);
    $moderation->rejeterSignalement($sig2, $admin);
    expect($sig2->fresh()->statut)->toBe('rejete')
        ->and($ann->fresh()->masque_le)->toBeNull();
});

test('ModerationService bans and lifts texte banni with normalization and address marking', function () {
    $moderation = app(ModerationService::class);
    $moteur = app(Moteur::class);
    $locale = Bibliotheque::firstWhere('est_locale', true);

    $adresseExacte = $moteur->chercher('texte interdit', 'exact');
    preg_match('/\A([^-]+)-w(\d+)-s(\d+)-v(\d+):(\d+)\z/', $adresseExacte, $m);

    $adr = Adresse::create([
        'bibliotheque_id' => $locale->id,
        'hexagone' => $m[1],
        'mur' => (int) $m[2],
        'etagere' => (int) $m[3],
        'volume' => (int) $m[4],
        'page' => (int) $m[5],
        'empreinte' => hash('sha256', $adresseExacte),
        'empreinte_livre' => hash('sha256', "{$m[1]}-w{$m[2]}-s{$m[3]}-v{$m[4]}"),
    ]);

    $banni = $moderation->bannirLocalement('Texte Interdit !', 'Motif test', $moteur);

    expect($banni->texte)->toBe('texte interdit')
        ->and($banni->statut)->toBe('applique')
        ->and($adr->fresh()->texte_banni_id)->toBe($banni->id);

    $moderation->leverBannissement($banni, $moteur);

    expect($banni->fresh()->statut)->toBe('rejete')
        ->and($adr->fresh()->texte_banni_id)->toBeNull();
});

test('babel:annoncer-annuaire announces local library, updates peers, detects key change, and outputs warnings', function () {
    config([
        'babel.annuaire' => 'http://annuaire.test',
        'babel.secret_annonce' => 'secret-annonce',
        'app.url' => 'http://babel-local.test/',
    ]);

    $ancienPair = Bibliotheque::factory()->create([
        'identifiant' => 'pair-cle-changee',
        'nom' => 'Ancien Nom',
        'url_actuelle' => 'http://pair-cle.test',
        'etat' => 'en_ligne',
        'empreinte_cle' => str_repeat('0', 64),
        'cle_changee_le' => null,
    ]);

    $nouvelleEmpreinte = str_repeat('b', 64);

    Http::fake([
        'http://annuaire.test/api/v1/annonce' => Http::response([
            'bibliotheque' => ['identifiant' => 'alban-babel', 'nom' => "La Bibliothèque d'Alban"],
            'pairs' => [
                ['identifiant' => 'alban-babel', 'nom' => 'Locale', 'url' => 'http://babel-local.test', 'en_ligne' => true],
                ['identifiant' => 'pair-un', 'nom' => 'Pair Un', 'url' => 'http://pair-un.test/', 'empreinte_cle' => str_repeat('a', 64), 'en_ligne' => true, 'derniere_annonce_le' => '2026-12-01T10:00:00+01:00'],
                ['identifiant' => 'pair-deux', 'nom' => 'Pair Deux', 'url' => 'http://pair-deux.test', 'empreinte_cle' => str_repeat('c', 64), 'en_ligne' => false],
                ['identifiant' => 'pair-cle-changee', 'nom' => 'Pair Clé Changée', 'url' => 'http://pair-cle.test', 'empreinte_cle' => $nouvelleEmpreinte, 'en_ligne' => true],
            ],
            'annonce_suivante_s' => 300,
            'avertissements' => ['Avertissement test'],
        ], 200),
    ]);

    $this->artisan('babel:annoncer-annuaire')
        ->expectsOutputToContain('Avertissement test')
        ->assertSuccessful();

    Http::assertSent(function ($request) {
        return $request->url() === 'http://annuaire.test/api/v1/annonce'
            && $request->hasHeader('Authorization', 'Bearer secret-annonce')
            && $request->data() === ['url' => 'http://babel-local.test'];
    });

    expect(Bibliotheque::where('identifiant', 'alban-babel')->count())->toBe(1);

    $pairUn = Bibliotheque::firstWhere('identifiant', 'pair-un');
    expect($pairUn)->not->toBeNull()
        ->and($pairUn->url_actuelle)->toBe('http://pair-un.test')
        ->and($pairUn->etat)->toBe('en_ligne')
        ->and($pairUn->dernier_contact_le)->not->toBeNull()
        ->and($pairUn->vue_annuaire_le)->not->toBeNull();

    $pairDeux = Bibliotheque::firstWhere('identifiant', 'pair-deux');
    expect($pairDeux)->not->toBeNull()
        ->and($pairDeux->etat)->toBe('hors_ligne')
        ->and($pairDeux->vue_annuaire_le)->not->toBeNull();

    $ancienPair->refresh();
    expect($ancienPair->empreinte_cle)->toBe($nouvelleEmpreinte)
        ->and($ancienPair->cle_changee_le)->not->toBeNull();
});

test('babel:lire-pairs fetches peers from directory and updates state and key changes', function () {
    config([
        'babel.annuaire' => 'http://annuaire.test',
        'babel.secret_annonce' => 'secret-annonce',
    ]);

    $existant = Bibliotheque::factory()->create([
        'identifiant' => 'pair-existant',
        'url_actuelle' => 'http://pair-existant.test',
        'etat' => 'hors_ligne',
        'empreinte_cle' => str_repeat('1', 64),
        'cle_changee_le' => null,
    ]);

    $nouvelleEmpreinte = str_repeat('2', 64);

    Http::fake([
        'http://annuaire.test/api/v1/pairs' => Http::response([
            'pairs' => [
                ['identifiant' => 'alban-babel', 'nom' => 'Locale', 'url' => 'http://localhost:8000', 'en_ligne' => true],
                ['identifiant' => 'pair-existant', 'nom' => 'Pair Existant MAJ', 'url' => 'http://pair-existant.test', 'empreinte_cle' => $nouvelleEmpreinte, 'en_ligne' => true, 'derniere_annonce_le' => '2026-12-01T12:00:00+01:00'],
            ],
        ], 200),
    ]);

    $this->artisan('babel:lire-pairs')->assertSuccessful();

    Http::assertSent(function ($request) {
        return $request->url() === 'http://annuaire.test/api/v1/pairs'
            && $request->hasHeader('Authorization', 'Bearer secret-annonce');
    });

    $existant->refresh();
    expect($existant->nom)->toBe('Pair Existant MAJ')
        ->and($existant->etat)->toBe('en_ligne')
        ->and($existant->empreinte_cle)->toBe($nouvelleEmpreinte)
        ->and($existant->cle_changee_le)->not->toBeNull()
        ->and($existant->dernier_contact_le)->not->toBeNull()
        ->and($existant->vue_annuaire_le)->not->toBeNull();
});
