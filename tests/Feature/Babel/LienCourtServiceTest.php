<?php

use App\Models\Collection;
use App\Models\User;
use App\Services\Babel\LienCourtService;
use Babel\Moteur\Moteur;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('LienCourtService validates visitor/member expirations, passage constraints, and private collections', function () {
    $service = app(LienCourtService::class);
    $moteur = app(Moteur::class);
    $membre = User::factory()->create();

    // Visitor expiration > max days -> 422
    $tropTard = $service->creer(null, [
        'cible' => ['type' => 'adresse', 'adresse' => '0-w1-s1-v1:1'],
        'expire_le' => now()->addDays(60)->toIso8601String(),
    ], $moteur);
    expect($tropTard['ok'])->toBeFalse()
        ->and($tropTard['statut'])->toBe(422)
        ->and($tropTard['erreurs'][0]['champ'])->toBe('expire_le');

    // Member past expiration -> 422
    $passee = $service->creer($membre, [
        'cible' => ['type' => 'adresse', 'adresse' => '0-w1-s1-v1:1'],
        'expire_le' => now()->subHour()->toIso8601String(),
    ], $moteur);
    expect($passee['ok'])->toBeFalse()
        ->and($passee['statut'])->toBe(422);

    // Passage on book -> 422
    $passageLivre = $service->creer($membre, [
        'cible' => ['type' => 'adresse', 'adresse' => '0-w1-s1-v1'],
        'passage' => 'bonjour',
    ], $moteur);
    expect($passageLivre['ok'])->toBeFalse()
        ->and($passageLivre['erreurs'][0]['champ'])->toBe('passage');

    // Private collection made by member -> can create link, but opening fails with 404
    $colPrivee = Collection::factory()->create(['utilisateur_id' => $membre->id, 'est_publique' => false]);
    $resCol = $service->creer($membre, [
        'cible' => ['type' => 'collection', 'id' => (string) $colPrivee->id],
    ], $moteur);
    expect($resCol['ok'])->toBeTrue();

    $ouverture = $service->ouvrir($resCol['lien']->slug);
    expect($ouverture['ok'])->toBeFalse()
        ->and($ouverture['statut'])->toBe(404);
});
