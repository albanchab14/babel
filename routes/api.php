<?php

use App\Http\Controllers\Api\App\AppPageController;
use App\Http\Controllers\Api\App\AuthController;
use App\Http\Controllers\Api\App\InfosController;
use App\Http\Controllers\Api\App\MoiController;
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
    // Porte application (/api/v1/app/...)
    // ------------------------------------------------------------------
    Route::prefix('app')->group(function () {
        Route::get('/infos', [InfosController::class, 'infos']);
        Route::get('/bibliotheques', [InfosController::class, 'bibliotheques']);

        Route::post('/auth/inscription', [AuthController::class, 'inscription']);
        Route::post('/auth/connexion', [AuthController::class, 'connexion']);

        Route::get('/hasard', [AppPageController::class, 'hasard']);
        Route::get('/pages/{adresse}', [AppPageController::class, 'show']);
        Route::post('/recherches', [AppPageController::class, 'rechercher']);
    });
});

// Routes nécessitant un membre connecté (Sanctum)
Route::prefix('app')->middleware('auth:sanctum')->group(function () {
    Route::post('/auth/deconnexion', [AuthController::class, 'deconnexion']);
    Route::get('/moi', [MoiController::class, 'show']);
    Route::patch('/moi', [MoiController::class, 'update']);
    Route::delete('/moi', [MoiController::class, 'destroy']);
});
