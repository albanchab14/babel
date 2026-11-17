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
use App\Models\TexteBanni;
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

test('babel:annoncer-annuaire announces local library and updates peers', function () {
    config([
        'babel.annuaire_url' => 'http://annuaire.test',
        'babel.annuaire_secret' => 'secret-annonce',
        'babel.public_url' => 'http://babel-local.test',
    ]);

    Http::fake([
        'http://annuaire.test/annonce' => Http::response([
            'bibliotheques' => [
                ['identifiant' => 'babel-locale', 'nom' => 'Locale', 'url' => 'http://babel-local.test'],
                ['identifiant' => 'pair-un', 'nom' => 'Pair Un', 'url' => 'http://pair-un.test'],
            ],
        ], 200),
    ]);

    $this->artisan('babel:annoncer-annuaire')->assertSuccessful();

    $pair = Bibliotheque::firstWhere('identifiant', 'pair-un');
    expect($pair)->not->toBeNull()
        ->and($pair->url_actuelle)->toBe('http://pair-un.test')
        ->and($pair->vue_annuaire_le)->not->toBeNull();
});
