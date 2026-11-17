<?php

use App\Models\Bibliotheque;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('votes PUT, DELETE, and GET /app/moi/votes follow OpenAPI contract', function () {
    $user = User::factory()->create();
    $jeton = $user->createToken('session')->plainTextToken;

    $this->withToken($jeton)
        ->putJson('/api/v1/app/pages/0-w1-s1-v1:1/vote', ['valeur' => 1])
        ->assertOk()
        ->assertExactJson([
            'bibliotheque' => 'babel-locale',
            'adresse' => '0-w1-s1-v1:1',
            'mon_vote' => 1,
            'score' => 1,
        ]);

    // Update vote to -1
    $this->withToken($jeton)
        ->putJson('/api/v1/app/pages/0-w1-s1-v1:1/vote', ['valeur' => -1])
        ->assertOk()
        ->assertJsonPath('mon_vote', -1)
        ->assertJsonPath('score', -1);

    // Invalid vote value -> 422
    $this->withToken($jeton)
        ->putJson('/api/v1/app/pages/0-w1-s1-v1:1/vote', ['valeur' => 2])
        ->assertStatus(422)
        ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_PARAMETER');

    // List my votes
    $this->withToken($jeton)
        ->getJson('/api/v1/app/moi/votes')
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('elements.0.valeur', -1);

    // Delete vote
    $this->withToken($jeton)
        ->deleteJson('/api/v1/app/pages/0-w1-s1-v1:1/vote')
        ->assertOk()
        ->assertJsonPath('mon_vote', null)
        ->assertJsonPath('score', 0);
});

test('marque-pages CRUD, duplicate 409, book filter, and member isolation (404)', function () {
    $u1 = User::factory()->create();
    $u2 = User::factory()->create();
    $j1 = $u1->createToken('session')->plainTextToken;
    $j2 = $u2->createToken('session')->plainTextToken;

    $cree = $this->withToken($j1)
        ->postJson('/api/v1/app/moi/marque-pages', [
            'adresse' => '0-w1-s1-v1:1',
            'titre' => 'Page 1',
        ])
        ->assertStatus(201)
        ->assertJsonPath('bibliotheque', 'babel-locale')
        ->assertJsonPath('adresse', '0-w1-s1-v1:1')
        ->assertJsonPath('titre', 'Page 1')
        ->assertJsonPath('a_convertir', false);

    $id = $cree->json('id');
    expect($id)->toBeString();

    // Duplicate -> 409 ERR_ALREADY_EXISTS
    $this->withToken($j1)
        ->postJson('/api/v1/app/moi/marque-pages', ['adresse' => '0-w1-s1-v1:1'])
        ->assertStatus(409)
        ->assertJsonPath('erreurs.0.code', 'ERR_ALREADY_EXISTS');

    // Add second page in same book
    $this->withToken($j1)
        ->postJson('/api/v1/app/moi/marque-pages', ['adresse' => '0-w1-s1-v1:2'])
        ->assertStatus(201);

    // Filter by livre
    $this->withToken($j1)
        ->getJson('/api/v1/app/moi/marque-pages?livre=0-w1-s1-v1')
        ->assertOk()
        ->assertJsonPath('total', 2);

    // Filter by another livre
    $this->withToken($j1)
        ->getJson('/api/v1/app/moi/marque-pages?livre=0-w1-s1-v2')
        ->assertOk()
        ->assertJsonPath('total', 0);

    // Update titre
    $this->withToken($j1)
        ->patchJson("/api/v1/app/moi/marque-pages/{$id}", ['titre' => null])
        ->assertOk()
        ->assertJsonPath('titre', null);

    // Other member isolation -> 404
    app('auth')->forgetGuards();
    $this->withToken($j2)
        ->patchJson("/api/v1/app/moi/marque-pages/{$id}", ['titre' => 'Volé'])
        ->assertStatus(404)
        ->assertJsonPath('erreurs.0.code', 'ERR_NOT_FOUND');

    $this->withToken($j2)
        ->deleteJson("/api/v1/app/moi/marque-pages/{$id}")
        ->assertStatus(404);

    // Owner deletes
    app('auth')->forgetGuards();
    $this->withToken($j1)
        ->deleteJson("/api/v1/app/moi/marque-pages/{$id}")
        ->assertNoContent();
});
