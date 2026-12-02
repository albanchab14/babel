<?php

use App\Models\Collection;
use App\Models\User;
use App\Services\Babel\CollectionService;
use Babel\Moteur\Moteur;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('CollectionService adds, reorders with error aggregation, and removes pages without gaps', function () {
    $service = app(CollectionService::class);
    $moteur = app(Moteur::class);
    $user = User::factory()->create();
    $collection = Collection::factory()->create(['utilisateur_id' => $user->id]);

    $r1 = $service->ajouterPage($collection, '0-w1-s1-v1:1', null, null, $moteur);
    expect($r1['ok'])->toBeTrue()
        ->and($r1['collection']->pages)->toHaveCount(1);

    // Position out of bounds -> 422
    $rErr = $service->ajouterPage($collection, '0-w1-s1-v1:2', null, 5, $moteur);
    expect($rErr['ok'])->toBeFalse()
        ->and($rErr['statut'])->toBe(422)
        ->and($rErr['erreurs'][0]['champ'])->toBe('position');

    // Insert at position 1
    $r2 = $service->ajouterPage($collection, '0-w1-s1-v1:2', null, 1, $moteur);
    expect($r2['ok'])->toBeTrue()
        ->and($r2['collection']->pages->map(fn ($p) => $p->adresse->formater())->all())
        ->toBe(['0-w1-s1-v1:2', '0-w1-s1-v1:1']);

    // Reorder with unknown library -> 404
    $rReorderErr = $service->reordonnerPages($collection, [
        ['adresse' => '0-w1-s1-v1:1', 'bibliotheque' => 'inconnue'],
    ], $moteur);
    expect($rReorderErr['ok'])->toBeFalse()
        ->and($rReorderErr['statut'])->toBe(404);

    // Remove non-existent position -> null
    expect($service->retirerPage($collection, 99))->toBeNull();

    // Remove position 1 -> position 2 shifts to 1
    $maj = $service->retirerPage($collection, 1);
    expect($maj)->not->toBeNull()
        ->and($maj->pages)->toHaveCount(1)
        ->and($maj->pages->first()->position)->toBe(1);
});
