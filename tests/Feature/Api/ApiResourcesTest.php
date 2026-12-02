<?php

use App\Http\Resources\BibliothequeResource;
use App\Http\Resources\MarquePageResource;
use App\Http\Resources\RechercheResource;
use App\Http\Resources\UtilisateurResource;
use App\Http\Resources\VoteResource;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\MarquePage;
use App\Models\Recherche;
use App\Models\User;
use App\Models\Vote;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('API Resources format string IDs, empty descriptions, and ISO-8601 dates', function () {
    $request = Request::create('/');
    $locale = Bibliotheque::firstWhere('est_locale', true);
    $user = User::factory()->create(['pseudo' => 'borges', 'email' => 'borges@babel.test']);
    $adr = Adresse::firstWhere('bibliotheque_id', $locale->id);

    $userJson = (new UtilisateurResource($user))->resolve($request);
    expect($userJson['id'])->toBe((string) $user->id)
        ->and($userJson['pseudo'])->toBe('borges')
        ->and($userJson)->not->toHaveKey('password');

    $pair = Bibliotheque::factory()->create(['description' => null, 'est_locale' => false]);
    $bibJson = (new BibliothequeResource($pair))->resolve($request);
    expect($bibJson['description'])->toBe('')
        ->and($bibJson['application_web'])->toBeNull();

    $mp = MarquePage::create(['utilisateur_id' => $user->id, 'adresse_id' => $adr->id, 'titre' => null]);
    $mp->load('adresse.bibliotheque');
    $mpJson = (new MarquePageResource($mp))->resolve($request);
    expect($mpJson['id'])->toBe((string) $mp->id)
        ->and($mpJson['bibliotheque'])->toBe('alban-babel')
        ->and($mpJson['a_convertir'])->toBeFalse();

    $vote = Vote::create(['utilisateur_id' => $user->id, 'adresse_id' => $adr->id, 'valeur' => 1]);
    $vote->load('adresse.bibliotheque');
    $voteJson = (new VoteResource($vote))->resolve($request);
    expect($voteJson['valeur'])->toBe(1)
        ->and($voteJson['bibliotheque'])->toBe('alban-babel');

    $recherche = Recherche::factory()->create(['utilisateur_id' => $user->id]);
    $rechercheJson = (new RechercheResource($recherche))->resolve($request);
    expect($rechercheJson['id'])->toBe((string) $recherche->id)
        ->and($rechercheJson['mode'])->toBe($recherche->mode);
});
