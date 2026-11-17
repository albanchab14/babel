<?php

use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\User;
use Babel\Moteur\Moteur;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('visitor creates short link with highlighted passage and opens it', function () {
    $textePage = app(Moteur::class)->lire('0-w1-s1-v1:1');
    $extrait = substr($textePage, 10, 12);

    // Invalid passage -> 422
    $this->postJson('/api/v1/app/liens-courts', [
        'cible' => ['type' => 'adresse', 'adresse' => '0-w1-s1-v1:1'],
        'passage' => 'ZZZZ_INEXISTANT_ZZZZ',
    ])->assertStatus(422)->assertJsonPath('erreurs.0.champ', 'passage');

    // Valid passage -> 201 with automatic visitor expiration
    $res = $this->postJson('/api/v1/app/liens-courts', [
        'cible' => ['type' => 'adresse', 'adresse' => '0-w1-s1-v1:1'],
        'passage' => $extrait,
    ])->assertStatus(201);

    $slug = $res->json('slug');
    expect($res->json('expire_le'))->not->toBeNull()
        ->and($res->json('passage'))->toBe($extrait);

    // Open short link -> 200 & increments visites
    $this->getJson("/api/v1/app/liens-courts/{$slug}")
        ->assertOk()
        ->assertJsonPath('cible.niveau', 'page')
        ->assertJsonPath('cible.adresse_a_ouvrir', '0-w1-s1-v1:1')
        ->assertJsonPath('passage', $extrait);

    expect(LienCourt::firstWhere('slug', $slug)->visites)->toBe(1);
});

test('short link to book opens page 1 and expired link returns 410', function () {
    $user = User::factory()->create();
    $jeton = $user->createToken('session')->plainTextToken;

    $res = $this->withToken($jeton)
        ->postJson('/api/v1/app/liens-courts', [
            'cible' => ['type' => 'adresse', 'adresse' => '0-w1-s1-v1'],
        ])->assertStatus(201);

    $slug = $res->json('slug');
    expect($res->json('expire_le'))->toBeNull();

    $this->getJson("/api/v1/app/liens-courts/{$slug}")
        ->assertOk()
        ->assertJsonPath('cible.niveau', 'livre')
        ->assertJsonPath('cible.adresse_a_ouvrir', '0-w1-s1-v1:1');

    // Force expiration -> 410 ERR_SHORT_LINK_EXPIRED
    LienCourt::where('slug', $slug)->update(['expire_le' => now()->subMinute()]);
    $this->getJson("/api/v1/app/liens-courts/{$slug}")
        ->assertStatus(410)
        ->assertJsonPath('erreurs.0.code', 'ERR_SHORT_LINK_EXPIRED');

    // Member lists and deletes their short link
    $this->withToken($jeton)
        ->getJson('/api/v1/app/moi/liens-courts')
        ->assertOk()
        ->assertJsonPath('total', 1);

    $this->withToken($jeton)
        ->deleteJson("/api/v1/app/moi/liens-courts/{$slug}")
        ->assertNoContent();
});

test('short link to public collection opens collection', function () {
    $user = User::factory()->create();
    $col = Collection::factory()->create(['utilisateur_id' => $user->id, 'est_publique' => true]);

    $res = $this->postJson('/api/v1/app/liens-courts', [
        'cible' => ['type' => 'collection', 'id' => (string) $col->id],
    ])->assertStatus(201);

    $slug = $res->json('slug');
    $this->getJson("/api/v1/app/liens-courts/{$slug}")
        ->assertOk()
        ->assertJsonPath('cible.type', 'collection')
        ->assertJsonPath('cible.collection.id', (string) $col->id);
});
