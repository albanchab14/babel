<?php

use App\Models\Annotation;
use App\Models\Recherche;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('annotations CRUD and member isolation', function () {
    $u1 = User::factory()->create(['pseudo' => 'borges']);
    $u2 = User::factory()->create();
    $j1 = $u1->createToken('session')->plainTextToken;
    $j2 = $u2->createToken('session')->plainTextToken;

    $ann = $this->withToken($j1)
        ->postJson('/api/v1/app/moi/annotations', [
            'adresse' => '0-w1-s1-v1:1',
            'contenu' => 'Note importante',
            'est_publique' => true,
        ])
        ->assertStatus(201)
        ->assertJsonPath('auteur.pseudo', 'borges')
        ->assertJsonPath('est_a_moi', true);

    $id = $ann->json('id');
    expect($id)->toBeString();

    $this->withToken($j1)
        ->getJson('/api/v1/app/moi/annotations')
        ->assertOk()
        ->assertJsonPath('total', 1);

    app('auth')->forgetGuards();
    $this->withToken($j2)
        ->patchJson("/api/v1/app/moi/annotations/{$id}", ['contenu' => 'Piraté'])
        ->assertStatus(404);

    app('auth')->forgetGuards();
    $this->withToken($j1)
        ->patchJson("/api/v1/app/moi/annotations/{$id}", ['contenu' => 'Note mise à jour'])
        ->assertOk()
        ->assertJsonPath('contenu', 'Note mise à jour');

    $this->withToken($j1)
        ->deleteJson("/api/v1/app/moi/annotations/{$id}")
        ->assertNoContent();
});

test('signalements support idempotent member reporting, private target 404, and listing', function () {
    $auteur = User::factory()->create();
    $signaleur = User::factory()->create();
    $jeton = $signaleur->createToken('session')->plainTextToken;

    $publique = Annotation::factory()->create(['utilisateur_id' => $auteur->id, 'est_publique' => true]);
    $privee = Annotation::factory()->create(['utilisateur_id' => $auteur->id, 'est_publique' => false]);

    // Private annotation -> 404
    $this->withToken($jeton)
        ->postJson('/api/v1/app/signalements', [
            'cible' => ['type' => 'annotation', 'id' => (string) $privee->id],
            'motif' => 'Test',
        ])->assertStatus(404);

    // First report -> 201
    $premier = $this->withToken($jeton)
        ->postJson('/api/v1/app/signalements', [
            'cible' => ['type' => 'annotation', 'id' => (string) $publique->id],
            'motif' => 'Contenu inapproprié',
        ])->assertStatus(201);

    // Second report by same member -> 200 idempotent
    $this->withToken($jeton)
        ->postJson('/api/v1/app/signalements', [
            'cible' => ['type' => 'annotation', 'id' => (string) $publique->id],
            'motif' => 'Encore',
        ])
        ->assertStatus(200)
        ->assertJsonPath('id', $premier->json('id'));

    $this->withToken($jeton)
        ->getJson('/api/v1/app/moi/signalements')
        ->assertOk()
        ->assertJsonPath('total', 1);
});

test('historique recherches listing, single delete, and clear all', function () {
    $u1 = User::factory()->create();
    $u2 = User::factory()->create();
    $j1 = $u1->createToken('session')->plainTextToken;
    $j2 = $u2->createToken('session')->plainTextToken;

    $r1 = Recherche::factory()->create(['utilisateur_id' => $u1->id, 'texte' => 'un']);
    $r2 = Recherche::factory()->create(['utilisateur_id' => $u1->id, 'texte' => 'deux']);

    $this->withToken($j1)
        ->getJson('/api/v1/app/moi/recherches')
        ->assertOk()
        ->assertJsonPath('total', 2);

    // Other member cannot delete -> 404
    app('auth')->forgetGuards();
    $this->withToken($j2)
        ->deleteJson("/api/v1/app/moi/recherches/{$r1->id}")
        ->assertStatus(404);

    // Delete single
    app('auth')->forgetGuards();
    $this->withToken($j1)
        ->deleteJson("/api/v1/app/moi/recherches/{$r1->id}")
        ->assertNoContent();

    expect(Recherche::count())->toBe(1);

    // Clear all
    $this->withToken($j1)
        ->deleteJson('/api/v1/app/moi/recherches')
        ->assertNoContent();

    expect(Recherche::where('utilisateur_id', $u1->id)->count())->toBe(0);
});
