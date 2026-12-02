<?php

use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\User;
use App\Services\Babel\ExportImportService;
use Babel\Moteur\Moteur;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('ExportImportService validates malformed import payloads across all sections', function () {
    $service = app(ExportImportService::class);

    $erreurs = $service->validerImport([
        'format' => 'bad',
        'bibliotheque' => 'INVALID_ID',
        'profil' => ['pseudo' => '', 'email' => 'not-an-email'],
        'marque_pages' => [['bibliotheque' => 'BAD', 'adresse' => '0-w1-s1-v1']],
        'collections' => [[
            'nom' => '',
            'pages' => [['position' => 0, 'bibliotheque' => 'ok-pair', 'adresse' => 'bad']],
        ]],
        'annotations' => [['bibliotheque' => 'ok-pair', 'adresse' => '0-w1-s1-v1:1', 'contenu' => '']],
    ]);

    $champs = array_column($erreurs, 'champ');
    expect($champs)->toContain('format')
        ->toContain('exporte_le')
        ->toContain('bibliotheque')
        ->toContain('profil.pseudo')
        ->toContain('profil.email')
        ->toContain('marque_pages[0].bibliotheque')
        ->toContain('marque_pages[0].adresse')
        ->toContain('collections[0].nom')
        ->toContain('collections[0].pages[0].position')
        ->toContain('collections[0].pages[0].adresse')
        ->toContain('annotations[0].contenu');
});

test('ExportImportService exports address-targeted short links cleanly', function () {
    $service = app(ExportImportService::class);
    $moteur = app(Moteur::class);
    $locale = Bibliotheque::firstWhere('est_locale', true);
    $user = User::factory()->create();
    $adr = Adresse::firstWhere('bibliotheque_id', $locale->id);

    LienCourt::create(['slug' => 'AbCdEf', 'utilisateur_id' => $user->id, 'adresse_id' => $adr->id]);
    Collection::create(['utilisateur_id' => $user->id, 'nom' => 'Vide', 'description' => null, 'est_publique' => false]);

    $export = $service->exporter($user, $moteur);

    expect($export['nom_fichier'])->toStartWith('babel-export-alban-babel-')
        ->and($export['payload']['liens_courts'][0]['cible']['type'])->toBe('adresse')
        ->and($export['payload']['liens_courts'][0]['cible']['bibliotheque'])->toBe('alban-babel')
        ->and($export['payload']['collections'][0]['description'])->toBe('');
});

test('POST /api/v1/app/moi/import rejects payloads larger than 10 MB', function () {
    $user = User::factory()->create();
    $jeton = $user->createToken('session')->plainTextToken;

    $tropGros = str_repeat('a', 10485761);

    $this->call('POST', '/api/v1/app/moi/import', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_AUTHORIZATION' => "Bearer {$jeton}",
    ], $tropGros)
        ->assertStatus(422)
        ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_IMPORT');
});
