<?php

use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Recherche;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('policies allow owners and deny other users across all member resources', function () {
    $proprietaire = User::factory()->create();
    $autre = User::factory()->create();
    $locale = Bibliotheque::firstWhere('est_locale', true);
    $adr = Adresse::firstWhere('bibliotheque_id', $locale->id);

    $collection = Collection::factory()->create(['utilisateur_id' => $proprietaire->id]);
    $annotation = Annotation::factory()->create(['utilisateur_id' => $proprietaire->id, 'adresse_id' => $adr->id]);
    $marquePage = MarquePage::factory()->create(['utilisateur_id' => $proprietaire->id, 'adresse_id' => $adr->id]);
    $lienCourt = LienCourt::factory()->create(['utilisateur_id' => $proprietaire->id, 'adresse_id' => $adr->id]);
    $recherche = Recherche::factory()->create(['utilisateur_id' => $proprietaire->id]);

    expect($proprietaire->can('view', $collection))->toBeTrue()
        ->and($proprietaire->can('update', $collection))->toBeTrue()
        ->and($proprietaire->can('delete', $collection))->toBeTrue()
        ->and($autre->can('view', $collection))->toBeFalse()
        ->and($autre->can('update', $collection))->toBeFalse()
        ->and($autre->can('delete', $collection))->toBeFalse();

    expect($proprietaire->can('update', $annotation))->toBeTrue()
        ->and($proprietaire->can('delete', $annotation))->toBeTrue()
        ->and($autre->can('update', $annotation))->toBeFalse()
        ->and($autre->can('delete', $annotation))->toBeFalse();

    expect($proprietaire->can('update', $marquePage))->toBeTrue()
        ->and($proprietaire->can('delete', $marquePage))->toBeTrue()
        ->and($autre->can('update', $marquePage))->toBeFalse()
        ->and($autre->can('delete', $marquePage))->toBeFalse();

    expect($proprietaire->can('delete', $lienCourt))->toBeTrue()
        ->and($autre->can('delete', $lienCourt))->toBeFalse();

    expect($proprietaire->can('delete', $recherche))->toBeTrue()
        ->and($autre->can('delete', $recherche))->toBeFalse();
});
