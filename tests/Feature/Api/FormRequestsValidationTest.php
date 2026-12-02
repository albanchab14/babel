<?php

use App\Http\Requests\App\InscriptionRequest;
use App\Http\Requests\App\StoreAnnotationRequest;
use App\Http\Requests\App\StoreCollectionRequest;
use App\Http\Requests\App\UpsertVoteRequest;
use App\Http\Requests\PaginationRequest;
use App\Http\Requests\Reseau\LecturesRequest;
use Illuminate\Support\Facades\Validator;

test('FormRequests authorize requests and validate rules properly', function () {
    $inscription = new InscriptionRequest;
    expect($inscription->authorize())->toBeTrue();
    expect(Validator::make(['pseudo' => 'borges', 'email' => 'b@babel.test', 'mot_de_passe' => 'secret123'], $inscription->rules())->fails())->toBeFalse();
    expect(Validator::make(['pseudo' => '', 'email' => 'invalid', 'mot_de_passe' => '123'], $inscription->rules())->fails())->toBeTrue();

    $vote = new UpsertVoteRequest;
    expect($vote->authorize())->toBeTrue();
    expect(Validator::make(['valeur' => 1], $vote->rules())->fails())->toBeFalse();
    expect(Validator::make(['valeur' => -1], $vote->rules())->fails())->toBeFalse();
    expect(Validator::make(['valeur' => 0], $vote->rules())->fails())->toBeTrue();

    $collection = new StoreCollectionRequest;
    expect(Validator::make(['nom' => 'Ma collection'], $collection->rules())->fails())->toBeFalse();
    expect(Validator::make(['nom' => ''], $collection->rules())->fails())->toBeTrue();

    $annotation = new StoreAnnotationRequest;
    expect(Validator::make([
        'adresse' => '0-w1-s1-v1:1',
        'contenu' => 'Note',
        'est_publique' => true,
    ], $annotation->rules())->fails())->toBeFalse();

    $lectures = new LecturesRequest;
    expect(Validator::make(['adresses' => []], $lectures->rules())->fails())->toBeTrue();
    expect(Validator::make(['adresses' => ['']], $lectures->rules())->fails())->toBeFalse();

    $pagination = new PaginationRequest;
    expect(Validator::make(['lot' => 0, 'taille' => 51], $pagination->rules())->fails())->toBeTrue();
    expect(Validator::make(['lot' => 1, 'taille' => 20], $pagination->rules())->fails())->toBeFalse();
});
