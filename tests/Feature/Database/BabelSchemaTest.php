<?php

use App\Enums\RoleUtilisateur;
use App\Models\ActiviteJour;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Recherche;
use App\Models\Reglage;
use App\Models\Signalement;
use App\Models\TexteBanni;
use App\Models\User;
use App\Models\Vote;
use Babel\Moteur\Moteur;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

test('all 14 MLD tables exist in database', function () {
    $tables = [
        'users',
        'bibliotheques',
        'adresses',
        'marque_pages',
        'collections',
        'collection_pages',
        'annotations',
        'votes',
        'liens_courts',
        'signalements',
        'textes_bannis',
        'recherches',
        'activites_jour',
        'reglages',
    ];

    foreach ($tables as $table) {
        expect(Schema::hasTable($table))->toBeTrue("Table {$table} should exist");
    }
});

test('database seeder initializes local library, default settings, admin user, and public collection', function () {
    $this->seed(DatabaseSeeder::class);

    $moteur = app(Moteur::class);
    $locale = Bibliotheque::firstWhere('est_locale', true);
    $admin = User::firstWhere('email', 'admin@babel.test');
    $collection = Collection::where('utilisateur_id', $admin?->id)
        ->where('est_publique', true)
        ->whereNull('masque_le')
        ->with(['pages.adresse'])
        ->first();

    expect($locale)->not->toBeNull()
        ->and($locale->identifiant)->toBe('alban-babel')
        ->and($locale->nom)->toBe("La Bibliothèque d'Alban")
        ->and($locale->etat)->toBe('en_ligne')
        ->and($locale->empreinte_cle)->toBe($moteur->empreinte())
        ->and(Reglage::find('inscriptions_ouvertes')?->valeur)->toBe('1')
        ->and(Reglage::find('api_rate_limit')?->valeur)->toBe('60')
        ->and($admin)->not->toBeNull()
        ->and($admin?->isAdmin())->toBeTrue()
        ->and($admin?->role)->toBe(RoleUtilisateur::Admin)
        ->and($collection)->not->toBeNull()
        ->and($collection?->pages)->toHaveCount(2)
        ->and($collection?->pages->map(fn ($p) => $p->adresse->formater())->all())
        ->toBe(['0-w1-s1-v1:1', '0-w1-s1-v1:2']);
});

test('uniqueness constraints are enforced on adresses, marque_pages, votes, and collection_pages', function () {
    $user = User::factory()->create();
    $bib = Bibliotheque::factory()->create();
    $adresse = Adresse::factory()->create(['bibliotheque_id' => $bib->id]);

    // Duplicate (bibliotheque_id, empreinte)
    expect(fn () => Adresse::factory()->create([
        'bibliotheque_id' => $bib->id,
        'empreinte' => $adresse->empreinte,
    ]))->toThrow(QueryException::class);

    // Duplicate (utilisateur_id, adresse_id) in marque_pages
    MarquePage::factory()->create([
        'utilisateur_id' => $user->id,
        'adresse_id' => $adresse->id,
    ]);
    expect(fn () => MarquePage::factory()->create([
        'utilisateur_id' => $user->id,
        'adresse_id' => $adresse->id,
    ]))->toThrow(QueryException::class);

    // Duplicate (utilisateur_id, adresse_id) in votes
    Vote::create([
        'utilisateur_id' => $user->id,
        'adresse_id' => $adresse->id,
        'valeur' => 1,
    ]);
    expect(fn () => Vote::create([
        'utilisateur_id' => $user->id,
        'adresse_id' => $adresse->id,
        'valeur' => -1,
    ]))->toThrow(QueryException::class);

    // Duplicate (collection_id, position) in collection_pages
    $collection = Collection::factory()->create(['utilisateur_id' => $user->id]);
    CollectionPage::create([
        'collection_id' => $collection->id,
        'position' => 1,
        'adresse_id' => $adresse->id,
    ]);
    expect(fn () => CollectionPage::create([
        'collection_id' => $collection->id,
        'position' => 1,
        'adresse_id' => $adresse->id,
    ]))->toThrow(QueryException::class);
});

test('deleting a user cascades user data and preserves signalements with null auteur_id', function () {
    $user = User::factory()->create();
    $bib = Bibliotheque::factory()->create();
    $adresse = Adresse::factory()->create(['bibliotheque_id' => $bib->id]);

    $marquePage = MarquePage::factory()->create(['utilisateur_id' => $user->id, 'adresse_id' => $adresse->id]);
    $collection = Collection::factory()->create(['utilisateur_id' => $user->id]);
    $annotation = Annotation::factory()->create(['utilisateur_id' => $user->id, 'adresse_id' => $adresse->id]);
    Vote::create(['utilisateur_id' => $user->id, 'adresse_id' => $adresse->id, 'valeur' => 1]);
    $lien = LienCourt::factory()->create(['utilisateur_id' => $user->id, 'adresse_id' => $adresse->id]);
    $recherche = Recherche::factory()->create(['utilisateur_id' => $user->id]);

    // Signalement authored by $user targeting another user's annotation
    $autreUser = User::factory()->create();
    $autreAnnotation = Annotation::factory()->create(['utilisateur_id' => $autreUser->id, 'adresse_id' => $adresse->id]);
    $signalement = Signalement::factory()->create([
        'annotation_id' => $autreAnnotation->id,
        'auteur_id' => $user->id,
    ]);

    $user->delete();

    expect(MarquePage::find($marquePage->id))->toBeNull()
        ->and(Collection::find($collection->id))->toBeNull()
        ->and(Annotation::find($annotation->id))->toBeNull()
        ->and(Vote::where('utilisateur_id', $user->id)->count())->toBe(0)
        ->and(LienCourt::find($lien->id))->toBeNull()
        ->and(Recherche::find($recherche->id))->toBeNull()
        ->and(Signalement::find($signalement->id)?->auteur_id)->toBeNull();
});

test('deleting a texte_banni sets adresse texte_banni_id to null', function () {
    $bib = Bibliotheque::factory()->create();
    $banni = TexteBanni::factory()->create(['origine_id' => $bib->id]);
    $adresse = Adresse::factory()->create([
        'bibliotheque_id' => $bib->id,
        'texte_banni_id' => $banni->id,
    ]);

    $banni->delete();
    $adresse->refresh();

    expect($adresse->texte_banni_id)->toBeNull();
});

test('activites_jour stores daily counters with date primary key', function () {
    $jour = ActiviteJour::create([
        'jour' => '2026-11-17',
        'pages_lues' => 42,
        'recherches' => 7,
    ]);

    expect(ActiviteJour::find('2026-11-17')?->pages_lues)->toBe(42);
});
