<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('member collections CRUD, inserting at position, reordering, and removing without gaps', function () {
    $u1 = User::factory()->create();
    $u2 = User::factory()->create();
    $j1 = $u1->createToken('session')->plainTextToken;
    $j2 = $u2->createToken('session')->plainTextToken;

    $col = $this->withToken($j1)
        ->postJson('/api/v1/app/moi/collections', ['nom' => 'Ma Liste'])
        ->assertStatus(201)
        ->assertJsonPath('description', '')
        ->assertJsonPath('est_publique', false);

    $id = $col->json('id');
    expect($id)->toBeString();

    // Add 2 pages
    $this->withToken($j1)->postJson("/api/v1/app/moi/collections/{$id}/pages", [
        'adresse' => '0-w1-s1-v1:1',
    ])->assertOk()->assertJsonPath('nombre_pages', 1);

    $this->withToken($j1)->postJson("/api/v1/app/moi/collections/{$id}/pages", [
        'adresse' => '0-w1-s1-v1:3',
    ])->assertOk()->assertJsonPath('nombre_pages', 2);

    // Insert at position 2
    $apresInsert = $this->withToken($j1)->postJson("/api/v1/app/moi/collections/{$id}/pages", [
        'adresse' => '0-w1-s1-v1:2',
        'position' => 2,
    ])->assertOk()->assertJsonPath('nombre_pages', 3);

    expect(array_column($apresInsert->json('pages'), 'adresse'))
        ->toBe(['0-w1-s1-v1:1', '0-w1-s1-v1:2', '0-w1-s1-v1:3']);

    // Position out of bounds -> 422
    $this->withToken($j1)->postJson("/api/v1/app/moi/collections/{$id}/pages", [
        'adresse' => '0-w1-s1-v1:4',
        'position' => 99,
    ])->assertStatus(422)->assertJsonPath('erreurs.0.champ', 'position');

    // Reorder pages via PUT
    $apresOrdre = $this->withToken($j1)->putJson("/api/v1/app/moi/collections/{$id}/pages", [
        'pages' => [
            ['adresse' => '0-w1-s1-v1:3'],
            ['adresse' => '0-w1-s1-v1:1'],
            ['adresse' => '0-w1-s1-v1:2'],
        ],
    ])->assertOk();

    expect(array_column($apresOrdre->json('pages'), 'adresse'))
        ->toBe(['0-w1-s1-v1:3', '0-w1-s1-v1:1', '0-w1-s1-v1:2']);

    // Delete position 2 -> positions renumber 1, 2 without gap
    $apresSuppr = $this->withToken($j1)
        ->deleteJson("/api/v1/app/moi/collections/{$id}/pages/2")
        ->assertOk()
        ->assertJsonPath('nombre_pages', 2);

    expect(array_column($apresSuppr->json('pages'), 'position'))->toBe([1, 2])
        ->and(array_column($apresSuppr->json('pages'), 'adresse'))->toBe(['0-w1-s1-v1:3', '0-w1-s1-v1:2']);

    // Isolation -> 404 for another user
    app('auth')->forgetGuards();
    $this->withToken($j2)
        ->getJson("/api/v1/app/moi/collections/{$id}")
        ->assertStatus(404);

    // Update & Delete collection
    app('auth')->forgetGuards();
    $this->withToken($j1)
        ->patchJson("/api/v1/app/moi/collections/{$id}", ['est_publique' => true])
        ->assertOk()
        ->assertJsonPath('est_publique', true);

    $this->withToken($j1)
        ->deleteJson("/api/v1/app/moi/collections/{$id}")
        ->assertNoContent();
});
