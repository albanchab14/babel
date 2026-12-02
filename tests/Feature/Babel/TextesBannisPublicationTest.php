<?php

use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\TexteBanni;
use App\Models\User;
use Babel\Moteur\Moteur;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('creating a short link to a local book containing a banned text marks the book and hides the link', function () {
    $locale = Bibliotheque::firstWhere('est_locale', true);
    $moteur = app(Moteur::class);

    $adressePage = $moteur->chercher('mot banni livre', 'exact');
    $adresseLivre = substr($adressePage, 0, (int) strrpos($adressePage, ':'));

    $banni = TexteBanni::factory()->create([
        'origine_id' => $locale->id,
        'texte' => 'mot banni livre',
        'statut' => 'applique',
    ]);

    $res = $this->postJson('/api/v1/app/liens-courts', [
        'cible' => ['type' => 'adresse', 'adresse' => $adresseLivre],
    ])->assertStatus(201);

    $adrModel = Adresse::where('bibliotheque_id', $locale->id)
        ->where('empreinte', hash('sha256', $adresseLivre))
        ->first();

    expect($adrModel)->not->toBeNull()
        ->and($adrModel->texte_banni_id)->toBe($banni->id);

    $this->getJson('/api/v1/app/liens-courts/'.$res->json('slug'))
        ->assertStatus(404);
});

test('publishing a peer page containing a locally banned text marks the peer address', function () {
    $locale = Bibliotheque::firstWhere('est_locale', true);
    $pair = Bibliotheque::factory()->create([
        'identifiant' => 'voisine-bannie',
        'url_actuelle' => 'http://voisine-bannie.test',
        'etat' => 'en_ligne',
    ]);

    $banni = TexteBanni::factory()->create([
        'origine_id' => $locale->id,
        'texte' => 'phrase interdite',
        'statut' => 'applique',
    ]);

    $textePageBanni = 'phrase interdite'.str_repeat(' ', Moteur::LONGUEUR_PAGE - 16);

    Http::fake([
        'http://voisine-bannie.test/api/v1/pages/*' => Http::response([
            'bibliotheque' => 'voisine-bannie',
            'adresse' => '0-w1-s1-v1:1',
            'texte' => $textePageBanni,
        ], 200),
    ]);

    $user = User::factory()->create();
    $jeton = $user->createToken('session')->plainTextToken;

    $this->withToken($jeton)
        ->postJson('/api/v1/app/moi/annotations', [
            'bibliotheque' => 'voisine-bannie',
            'adresse' => '0-w1-s1-v1:1',
            'contenu' => 'Annotation sur page pair bannie',
            'est_publique' => true,
        ])
        ->assertStatus(201)
        ->assertJsonPath('masquee', true);

    $adrPair = Adresse::where('bibliotheque_id', $pair->id)->first();
    expect($adrPair)->not->toBeNull()
        ->and($adrPair->texte_banni_id)->toBe($banni->id);
});

test('making a private collection public verifies all its pages against applied banned texts', function () {
    $locale = Bibliotheque::firstWhere('est_locale', true);
    $moteur = app(Moteur::class);
    $user = User::factory()->create();
    $jeton = $user->createToken('session')->plainTextToken;

    $adrSaine = Adresse::firstWhere('bibliotheque_id', $locale->id);

    $pageBannieStr = $moteur->chercher('secret interdit collection', 'exact');
    preg_match('/\A([^-]+)-w(\d+)-s(\d+)-v(\d+):(\d+)\z/', $pageBannieStr, $m);
    $adrBannie = Adresse::create([
        'bibliotheque_id' => $locale->id,
        'hexagone' => $m[1],
        'mur' => (int) $m[2],
        'etagere' => (int) $m[3],
        'volume' => (int) $m[4],
        'page' => (int) $m[5],
        'empreinte' => hash('sha256', $pageBannieStr),
        'empreinte_livre' => hash('sha256', "{$m[1]}-w{$m[2]}-s{$m[3]}-v{$m[4]}"),
    ]);

    $collection = Collection::create([
        'utilisateur_id' => $user->id,
        'nom' => 'Collection Privée',
        'description' => '',
        'est_publique' => false,
    ]);
    CollectionPage::create(['collection_id' => $collection->id, 'position' => 1, 'adresse_id' => $adrSaine->id]);
    CollectionPage::create(['collection_id' => $collection->id, 'position' => 2, 'adresse_id' => $adrBannie->id]);

    // Un texte est banni après l'ajout dans la collection privée
    $banni = TexteBanni::factory()->create([
        'origine_id' => $locale->id,
        'texte' => 'secret interdit collection',
        'statut' => 'applique',
    ]);

    // Le membre passe sa collection en publique -> la page 2 doit être détectée et masquée
    $this->withToken($jeton)
        ->patchJson("/api/v1/app/moi/collections/{$collection->id}", ['est_publique' => true])
        ->assertOk()
        ->assertJsonPath('est_publique', true)
        ->assertJsonPath('pages.1.masquee', true);

    expect($adrBannie->fresh()->texte_banni_id)->toBe($banni->id);

    // Sur la porte réseau, la collection publique n'expose que la page saine
    $this->getJson("/api/v1/collections/{$collection->id}")
        ->assertOk()
        ->assertJsonPath('nombre_pages', 1)
        ->assertJsonCount(1, 'pages');
});
