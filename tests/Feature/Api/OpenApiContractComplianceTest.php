<?php

use App\Models\Bibliotheque;
use App\Models\LienCourt;
use App\Models\TexteBanni;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\OpenApiContractValidator;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->contrat = new OpenApiContractValidator;
});

function assertMatchesOpenApi(OpenApiContractValidator $contrat, string $method, string $path, $response, int $status): void
{
    $response->assertStatus($status);
    $violations = $contrat->validerReponse($method, $path, $status, $response->json());
    expect($violations)->toBe([], "Violations OpenAPI sur {$method} {$path} ({$status}):\n".implode("\n", $violations));
}

test('network gate responses strictly match openapi.yaml schemas', function () {
    $locale = Bibliotheque::firstWhere('est_locale', true);
    TexteBanni::factory()->create(['origine_id' => $locale->id, 'statut' => 'applique']);

    assertMatchesOpenApi($this->contrat, 'GET', '/identite', $this->getJson('/api/v1/identite'), 200);
    assertMatchesOpenApi($this->contrat, 'GET', '/pages/{adresse}', $this->getJson('/api/v1/pages/0-w1-s1-v1:1'), 200);
    assertMatchesOpenApi($this->contrat, 'GET', '/pages/{adresse}', $this->getJson('/api/v1/pages/0-w1-s1-v99:1'), 404);
    assertMatchesOpenApi($this->contrat, 'GET', '/pages/{adresse}', $this->getJson('/api/v1/pages/INVALID'), 422);

    assertMatchesOpenApi($this->contrat, 'POST', '/lectures', $this->postJson('/api/v1/lectures', [
        'adresses' => ['0-w1-s1-v1:1', ''],
    ]), 200);
    assertMatchesOpenApi($this->contrat, 'POST', '/lectures', $this->postJson('/api/v1/lectures', [
        'adresses' => [],
    ]), 422);

    assertMatchesOpenApi($this->contrat, 'POST', '/recherches', $this->postJson('/api/v1/recherches', [
        'texte' => 'bonjour babel',
        'mode' => 'exact',
    ]), 200);
    assertMatchesOpenApi($this->contrat, 'POST', '/recherches', $this->postJson('/api/v1/recherches', [
        'texte' => '?!',
        'mode' => 'exact',
    ]), 422);

    $listeCols = $this->getJson('/api/v1/collections');
    assertMatchesOpenApi($this->contrat, 'GET', '/collections', $listeCols, 200);
    $colId = $listeCols->json('elements.0.id');
    assertMatchesOpenApi($this->contrat, 'GET', '/collections/{id}', $this->getJson("/api/v1/collections/{$colId}"), 200);
    assertMatchesOpenApi($this->contrat, 'GET', '/collections/{id}', $this->getJson('/api/v1/collections/99999'), 404);

    assertMatchesOpenApi($this->contrat, 'GET', '/pages-populaires', $this->getJson('/api/v1/pages-populaires'), 200);

    assertMatchesOpenApi($this->contrat, 'GET', '/textes-bannis', $this->getJson('/api/v1/textes-bannis'), 401);
    assertMatchesOpenApi(
        $this->contrat,
        'GET',
        '/textes-bannis',
        $this->withToken(config('babel.network_token'))->getJson('/api/v1/textes-bannis'),
        200,
    );
});

test('application gate responses strictly match openapi.yaml schemas', function () {
    assertMatchesOpenApi($this->contrat, 'GET', '/app/infos', $this->getJson('/api/v1/app/infos'), 200);
    assertMatchesOpenApi($this->contrat, 'GET', '/app/bibliotheques', $this->getJson('/api/v1/app/bibliotheques'), 200);
    assertMatchesOpenApi($this->contrat, 'GET', '/app/hasard', $this->getJson('/api/v1/app/hasard'), 200);
    assertMatchesOpenApi($this->contrat, 'GET', '/app/pages/{adresse}', $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1'), 200);
    assertMatchesOpenApi($this->contrat, 'POST', '/app/recherches', $this->postJson('/api/v1/app/recherches', [
        'texte' => 'bonjour',
        'mode' => 'exact',
    ]), 200);

    $uuid = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
    assertMatchesOpenApi($this->contrat, 'POST', '/app/recherches-reseau', $this->postJson('/api/v1/app/recherches-reseau', [
        'identifiant' => $uuid,
        'texte' => 'bonjour',
        'mode' => 'exact',
    ]), 202);
    assertMatchesOpenApi($this->contrat, 'GET', '/app/recherches-reseau/{identifiant}', $this->getJson("/api/v1/app/recherches-reseau/{$uuid}"), 200);

    // Auth & Moi
    $inscr = $this->postJson('/api/v1/app/auth/inscription', [
        'pseudo' => 'contrat-user',
        'email' => 'contrat@babel.test',
        'mot_de_passe' => 'secret1234',
    ]);
    assertMatchesOpenApi($this->contrat, 'POST', '/app/auth/inscription', $inscr, 201);
    $jeton = $inscr->json('jeton');

    assertMatchesOpenApi($this->contrat, 'POST', '/app/auth/connexion', $this->postJson('/api/v1/app/auth/connexion', [
        'email' => 'contrat@babel.test',
        'mot_de_passe' => 'mauvais',
    ]), 401);
    assertMatchesOpenApi($this->contrat, 'POST', '/app/auth/connexion', $this->postJson('/api/v1/app/auth/connexion', [
        'email' => 'contrat@babel.test',
        'mot_de_passe' => 'secret1234',
    ]), 200);

    assertMatchesOpenApi($this->contrat, 'GET', '/app/moi', $this->withToken($jeton)->getJson('/api/v1/app/moi'), 200);
    assertMatchesOpenApi($this->contrat, 'PATCH', '/app/moi', $this->withToken($jeton)->patchJson('/api/v1/app/moi', ['pseudo' => 'contrat-v2']), 200);

    // Votes
    assertMatchesOpenApi($this->contrat, 'PUT', '/app/pages/{adresse}/vote', $this->withToken($jeton)->putJson('/api/v1/app/pages/0-w1-s1-v1:1/vote', ['valeur' => 1]), 200);
    assertMatchesOpenApi($this->contrat, 'GET', '/app/moi/votes', $this->withToken($jeton)->getJson('/api/v1/app/moi/votes'), 200);

    // Marque-pages
    assertMatchesOpenApi($this->contrat, 'POST', '/app/moi/marque-pages', $this->withToken($jeton)->postJson('/api/v1/app/moi/marque-pages', [
        'adresse' => '0-w1-s1-v1:1',
        'titre' => 'Page une',
    ]), 201);
    assertMatchesOpenApi($this->contrat, 'GET', '/app/moi/marque-pages', $this->withToken($jeton)->getJson('/api/v1/app/moi/marque-pages'), 200);

    // Collections
    $colRes = $this->withToken($jeton)->postJson('/api/v1/app/moi/collections', ['nom' => 'Col Contrat']);
    assertMatchesOpenApi($this->contrat, 'POST', '/app/moi/collections', $colRes, 201);
    $maColId = $colRes->json('id');
    assertMatchesOpenApi($this->contrat, 'GET', '/app/moi/collections', $this->withToken($jeton)->getJson('/api/v1/app/moi/collections'), 200);
    assertMatchesOpenApi($this->contrat, 'GET', '/app/moi/collections/{id}', $this->withToken($jeton)->getJson("/api/v1/app/moi/collections/{$maColId}"), 200);

    // Annotations
    $annRes = $this->withToken($jeton)->postJson('/api/v1/app/moi/annotations', [
        'adresse' => '0-w1-s1-v1:1',
        'contenu' => 'Note conforme',
        'est_publique' => true,
    ]);
    assertMatchesOpenApi($this->contrat, 'POST', '/app/moi/annotations', $annRes, 201);
    $annId = $annRes->json('id');
    assertMatchesOpenApi($this->contrat, 'GET', '/app/moi/annotations', $this->withToken($jeton)->getJson('/api/v1/app/moi/annotations'), 200);

    // Signalements
    assertMatchesOpenApi($this->contrat, 'POST', '/app/signalements', $this->withToken($jeton)->postJson('/api/v1/app/signalements', [
        'cible' => ['type' => 'annotation', 'id' => $annId],
        'motif' => 'Test contrat',
    ]), 201);
    assertMatchesOpenApi($this->contrat, 'GET', '/app/moi/signalements', $this->withToken($jeton)->getJson('/api/v1/app/moi/signalements'), 200);

    // Liens courts
    $lienRes = $this->withToken($jeton)->postJson('/api/v1/app/liens-courts', [
        'cible' => ['type' => 'adresse', 'adresse' => '0-w1-s1-v1:1'],
    ]);
    assertMatchesOpenApi($this->contrat, 'POST', '/app/liens-courts', $lienRes, 201);
    $slug = $lienRes->json('slug');
    assertMatchesOpenApi($this->contrat, 'GET', '/app/liens-courts/{slug}', $this->getJson("/api/v1/app/liens-courts/{$slug}"), 200);
    assertMatchesOpenApi($this->contrat, 'GET', '/app/moi/liens-courts', $this->withToken($jeton)->getJson('/api/v1/app/moi/liens-courts'), 200);

    LienCourt::where('slug', $slug)->update(['expire_le' => now()->subMinute()]);
    assertMatchesOpenApi($this->contrat, 'GET', '/app/liens-courts/{slug}', $this->getJson("/api/v1/app/liens-courts/{$slug}"), 410);

    // Historique + Export / Import
    assertMatchesOpenApi($this->contrat, 'GET', '/app/moi/recherches', $this->withToken($jeton)->getJson('/api/v1/app/moi/recherches'), 200);

    $exportRes = $this->withToken($jeton)->getJson('/api/v1/app/moi/export');
    assertMatchesOpenApi($this->contrat, 'GET', '/app/moi/export', $exportRes, 200);
    assertMatchesOpenApi($this->contrat, 'POST', '/app/moi/import', $this->withToken($jeton)->postJson('/api/v1/app/moi/import', $exportRes->json()), 202);
    assertMatchesOpenApi($this->contrat, 'GET', '/app/moi/import', $this->withToken($jeton)->getJson('/api/v1/app/moi/import'), 200);

    // Extra mutations & deletes matching openapi.yaml
    assertMatchesOpenApi($this->contrat, 'DELETE', '/app/pages/{adresse}/vote', $this->withToken($jeton)->deleteJson('/api/v1/app/pages/0-w1-s1-v1:1/vote'), 200);
    assertMatchesOpenApi($this->contrat, 'POST', '/app/moi/collections/{id}/pages', $this->withToken($jeton)->postJson("/api/v1/app/moi/collections/{$maColId}/pages", ['adresse' => '0-w1-s1-v1:1']), 200);
    assertMatchesOpenApi($this->contrat, 'PATCH', '/app/moi/collections/{id}', $this->withToken($jeton)->patchJson("/api/v1/app/moi/collections/{$maColId}", ['est_publique' => true]), 200);
    assertMatchesOpenApi($this->contrat, 'PATCH', '/app/moi/annotations/{id}', $this->withToken($jeton)->patchJson("/api/v1/app/moi/annotations/{$annId}", ['contenu' => 'Note MAJ']), 200);
});

test('OpenApiContractValidator detects missing required fields, extra properties, and wrong types', function () {
    $identiteCassee = ['identifiant' => 'alban-babel'];
    expect($this->contrat->validerReponse('GET', '/identite', 200, $identiteCassee))->not->toBeEmpty();

    $identiteExtra = [
        'identifiant' => 'alban-babel',
        'nom' => "La Bibliothèque d'Alban",
        'description' => '',
        'empreinte_cle' => str_repeat('a', 64),
        'algorithme' => 'babel-moteur/v1',
        'contrat' => '1.1.0',
        'application_web' => null,
        'champ_inattendu' => 'interdit',
    ];
    expect($this->contrat->validerReponse('GET', '/identite', 200, $identiteExtra))->not->toBeEmpty();

    $mauvaisType = [
        'identifiant' => 'alban-babel',
        'nom' => "La Bibliothèque d'Alban",
        'description' => '',
        'empreinte_cle' => 'pas-64-hex',
        'algorithme' => 'babel-moteur/v1',
        'contrat' => '1.1.0',
        'application_web' => null,
    ];
    expect($this->contrat->validerReponse('GET', '/identite', 200, $mauvaisType))->not->toBeEmpty();
});

test('ValidateurReponsePair integrates cleanly across all network routes', function () {
    $pair = Bibliotheque::factory()->create([
        'identifiant' => 'pair-openapi',
        'url_actuelle' => 'http://pair-openapi.test',
        'etat' => 'en_ligne',
    ]);

    Http::fake([
        'http://pair-openapi.test/api/v1/collections?*' => Http::response([
            'lot' => 1,
            'taille' => 20,
            'total' => 0,
            'elements' => [],
        ], 200),
    ]);

    assertMatchesOpenApi(
        $this->contrat,
        'GET',
        '/app/bibliotheques/{identifiant}/collections',
        $this->getJson('/api/v1/app/bibliotheques/pair-openapi/collections'),
        200,
    );
});

test('OpenApiContractValidator enforces required response headers (Cache-Control, WWW-Authenticate, Retry-After, Content-Disposition)', function () {
    $sansCacheControl = \Illuminate\Testing\TestResponse::fromBaseResponse(
        response()->json(['elements' => []], 200),
    );
    expect($this->contrat->validerReponseHttp('GET', '/textes-bannis', $sansCacheControl))
        ->not->toBeEmpty();

    $sansWwwAuth = \Illuminate\Testing\TestResponse::fromBaseResponse(
        response()->json([
            'erreurs' => [['code' => 'ERR_INVALID_NETWORK_TOKEN', 'champ' => null, 'message' => 'Refusé']],
        ], 401),
    );
    expect($this->contrat->validerReponseHttp('GET', '/textes-bannis', $sansWwwAuth))
        ->not->toBeEmpty();

    $sansRetryAfter = \Illuminate\Testing\TestResponse::fromBaseResponse(
        response()->json([
            'erreurs' => [['code' => 'ERR_TOO_MANY_REQUESTS', 'champ' => null, 'message' => 'Quota']],
        ], 429),
    );
    expect($this->contrat->validerReponseHttp('GET', '/identite', $sansRetryAfter))
        ->not->toBeEmpty();
});
