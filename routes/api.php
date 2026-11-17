<?php

use App\Http\Controllers\Api\App\AnnotationController;
use App\Http\Controllers\Api\App\AppPageController;
use App\Http\Controllers\Api\App\AuthController;
use App\Http\Controllers\Api\App\BibliothequeReseauController;
use App\Http\Controllers\Api\App\CollectionController;
use App\Http\Controllers\Api\App\ExportImportController;
use App\Http\Controllers\Api\App\HistoriqueController;
use App\Http\Controllers\Api\App\InfosController;
use App\Http\Controllers\Api\App\LienCourtController;
use App\Http\Controllers\Api\App\MarquePageController;
use App\Http\Controllers\Api\App\MoiController;
use App\Http\Controllers\Api\App\RechercheReseauController;
use App\Http\Controllers\Api\App\SignalementController;
use App\Http\Controllers\Api\App\VoteController;
use App\Http\Controllers\Api\Reseau\DecouverteController;
use App\Http\Controllers\Api\Reseau\IdentiteController;
use App\Http\Controllers\Api\Reseau\PageController;
use App\Http\Controllers\Api\Reseau\RechercheController;
use App\Http\Controllers\Api\Reseau\TexteBanniController;
use App\Http\Middleware\VerifierJetonReseau;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:babel-api')->group(function () {
    // ------------------------------------------------------------------
    // Porte réseau (/api/v1/...)
    // ------------------------------------------------------------------
    Route::get('/identite', IdentiteController::class);
    Route::get('/pages/{adresse}', [PageController::class, 'show']);
    Route::post('/lectures', [PageController::class, 'lectures']);
    Route::post('/recherches', RechercheController::class);
    Route::get('/collections', [DecouverteController::class, 'collections']);
    Route::get('/collections/{id}', [DecouverteController::class, 'collection']);
    Route::get('/pages-populaires', [DecouverteController::class, 'pagesPopulaires']);
    Route::get('/textes-bannis', TexteBanniController::class)->middleware(VerifierJetonReseau::class);

    // ------------------------------------------------------------------
    // Porte application publique / optionnellement authentifiée (/api/v1/app/...)
    // ------------------------------------------------------------------
    Route::prefix('app')->group(function () {
        Route::get('/infos', [InfosController::class, 'infos']);
        Route::get('/bibliotheques', [InfosController::class, 'bibliotheques']);
        Route::get('/bibliotheques/{identifiant}/collections', [BibliothequeReseauController::class, 'collections']);
        Route::get('/bibliotheques/{identifiant}/collections/{id}', [BibliothequeReseauController::class, 'collection']);
        Route::get('/bibliotheques/{identifiant}/pages-populaires', [BibliothequeReseauController::class, 'pagesPopulaires']);

        Route::post('/auth/inscription', [AuthController::class, 'inscription']);
        Route::post('/auth/connexion', [AuthController::class, 'connexion']);

        Route::get('/hasard', [AppPageController::class, 'hasard']);
        Route::get('/pages/{adresse}', [AppPageController::class, 'show']);
        Route::post('/recherches', [AppPageController::class, 'rechercher']);
        Route::post('/recherches-reseau', [RechercheReseauController::class, 'store']);
        Route::get('/recherches-reseau/{identifiant}', [RechercheReseauController::class, 'show']);

        Route::post('/liens-courts', [LienCourtController::class, 'store']);
        Route::get('/liens-courts/{slug}', [LienCourtController::class, 'show']);

        Route::post('/signalements', [SignalementController::class, 'store']);
    });
});

// Routes nécessitant un membre connecté (Sanctum)
Route::prefix('app')->middleware('auth:sanctum')->group(function () {
    Route::post('/auth/deconnexion', [AuthController::class, 'deconnexion']);

    Route::get('/moi', [MoiController::class, 'show']);
    Route::patch('/moi', [MoiController::class, 'update']);
    Route::delete('/moi', [MoiController::class, 'destroy']);

    // Votes
    Route::put('/pages/{adresse}/vote', [VoteController::class, 'upsert']);
    Route::delete('/pages/{adresse}/vote', [VoteController::class, 'destroy']);
    Route::get('/moi/votes', [VoteController::class, 'index']);

    // Liens courts du membre
    Route::get('/moi/liens-courts', [LienCourtController::class, 'index']);
    Route::delete('/moi/liens-courts/{slug}', [LienCourtController::class, 'destroy']);

    // Marque-pages
    Route::get('/moi/marque-pages', [MarquePageController::class, 'index']);
    Route::post('/moi/marque-pages', [MarquePageController::class, 'store']);
    Route::patch('/moi/marque-pages/{id}', [MarquePageController::class, 'update']);
    Route::delete('/moi/marque-pages/{id}', [MarquePageController::class, 'destroy']);

    // Collections
    Route::get('/moi/collections', [CollectionController::class, 'index']);
    Route::post('/moi/collections', [CollectionController::class, 'store']);
    Route::get('/moi/collections/{id}', [CollectionController::class, 'show']);
    Route::patch('/moi/collections/{id}', [CollectionController::class, 'update']);
    Route::delete('/moi/collections/{id}', [CollectionController::class, 'destroy']);
    Route::post('/moi/collections/{id}/pages', [CollectionController::class, 'ajouterPage']);
    Route::put('/moi/collections/{id}/pages', [CollectionController::class, 'reordonnerPages']);
    Route::delete('/moi/collections/{id}/pages/{position}', [CollectionController::class, 'retirerPage']);

    // Annotations
    Route::get('/moi/annotations', [AnnotationController::class, 'index']);
    Route::post('/moi/annotations', [AnnotationController::class, 'store']);
    Route::patch('/moi/annotations/{id}', [AnnotationController::class, 'update']);
    Route::delete('/moi/annotations/{id}', [AnnotationController::class, 'destroy']);

    // Signalements & Historique
    Route::get('/moi/signalements', [SignalementController::class, 'index']);
    Route::get('/moi/recherches', [HistoriqueController::class, 'index']);
    Route::delete('/moi/recherches', [HistoriqueController::class, 'destroyAll']);
    Route::delete('/moi/recherches/{id}', [HistoriqueController::class, 'destroy']);

    // Export & Import de compte
    Route::get('/moi/export', [ExportImportController::class, 'export']);
    Route::post('/moi/import', [ExportImportController::class, 'import']);
    Route::get('/moi/import', [ExportImportController::class, 'etatImport']);
});
