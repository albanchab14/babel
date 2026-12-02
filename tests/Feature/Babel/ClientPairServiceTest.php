<?php

use App\Models\Bibliotheque;
use App\Services\Babel\ClientPairService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

test('ClientPairService tracks successes, 429 busy without failure count, and marks peer hors_ligne on 3rd failure', function () {
    $service = app(ClientPairService::class);

    $pair = Bibliotheque::factory()->create([
        'identifiant' => 'pair-resilience',
        'url_actuelle' => 'http://pair-resilience.test',
        'etat' => 'en_ligne',
        'echecs_consecutifs' => 0,
    ]);

    Http::fake([
        'http://pair-resilience.test/api/v1/pages/*' => Http::sequence()
            ->push([], 429, ['Retry-After' => '10'])
            ->push([], 500)
            ->push([], 500)
            ->push([], 500),
    ]);

    // 429 -> 503 ERR_PEER_BUSY, echecs_consecutifs reste 0
    $r1 = $service->lirePage($pair, '0-w1-s1-v1:1');
    expect($r1['ok'])->toBeFalse()
        ->and($r1['statut'])->toBe(503)
        ->and($r1['erreurs'][0]['code'])->toBe('ERR_PEER_BUSY')
        ->and($r1['retry_after'])->toBe(10)
        ->and($pair->fresh()->echecs_consecutifs)->toBe(0)
        ->and($pair->fresh()->etat)->toBe('en_ligne');

    // 1er et 2e échecs -> toujours en_ligne
    $service->lirePage($pair->fresh(), '0-w1-s1-v1:1');
    $service->lirePage($pair->fresh(), '0-w1-s1-v1:1');
    expect($pair->fresh()->echecs_consecutifs)->toBe(2)
        ->and($pair->fresh()->etat)->toBe('en_ligne');

    // 3e échec -> passe hors_ligne
    $service->lirePage($pair->fresh(), '0-w1-s1-v1:1');
    expect($pair->fresh()->echecs_consecutifs)->toBe(3)
        ->and($pair->fresh()->etat)->toBe('hors_ligne');

    // Succès réinitialise les compteurs
    $service->enregistrerSucces($pair->fresh());
    expect($pair->fresh()->echecs_consecutifs)->toBe(0)
        ->and($pair->fresh()->etat)->toBe('en_ligne');
});
