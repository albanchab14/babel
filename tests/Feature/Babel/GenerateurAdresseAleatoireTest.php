<?php

use App\Services\Babel\GenerateurAdresseAleatoire;
use App\Services\Babel\ValidateurAdresse;
use Babel\Moteur\Moteur;

test('auHasard generates valid addresses readable by Moteur::lire()', function () {
    $generateur = new GenerateurAdresseAleatoire;
    $validateur = new ValidateurAdresse;
    $moteur = app(Moteur::class);

    for ($i = 0; $i < 20; $i++) {
        $adresse = $generateur->auHasard();
        $validation = $validateur->valider($adresse);

        expect($validation['valide'])->toBeTrue("Invalid address generated: {$adresse}")
            ->and($validation['niveau'])->toBe('page')
            ->and(strlen($moteur->lire($adresse)))->toBe(Moteur::LONGUEUR_PAGE);
    }
});

test('auHasard produces a uniform distribution across 10 000 draws', function () {
    $generateur = new GenerateurAdresseAleatoire;
    $tirages = 10_000;

    $longueur3004 = 0;
    $longueur3003 = 0;
    $murs = array_fill(1, Moteur::MURS, 0);
    $etageres = array_fill(1, Moteur::ETAGERES, 0);
    $volumes = array_fill(1, Moteur::VOLUMES, 0);

    for ($i = 0; $i < $tirages; $i++) {
        $adresse = $generateur->auHasard();
        preg_match('/\A([0-9a-z]+)-w(\d+)-s(\d+)-v(\d+):(\d+)\z/', $adresse, $m);

        $len = strlen($m[1]);
        if ($len === 3004) {
            $longueur3004++;
        } elseif ($len === 3003) {
            $longueur3003++;
        }

        $murs[(int) $m[2]]++;
        $etageres[(int) $m[3]]++;
        $volumes[(int) $m[4]]++;
    }

    // Expected ~79% length 3004 and ~20% length 3003
    expect($longueur3004 / $tirages)->toBeGreaterThan(0.75)->toBeLessThan(0.83)
        ->and($longueur3003 / $tirages)->toBeGreaterThan(0.16)->toBeLessThan(0.24);

    // Uniformity on walls (expected 2500 each)
    foreach ($murs as $count) {
        expect($count)->toBeGreaterThan(2250)->toBeLessThan(2750);
    }

    // Uniformity on shelves (expected 2000 each)
    foreach ($etageres as $count) {
        expect($count)->toBeGreaterThan(1750)->toBeLessThan(2250);
    }

    // Uniformity on volumes (expected ~312.5 each)
    foreach ($volumes as $count) {
        expect($count)->toBeGreaterThan(230)->toBeLessThan(400);
    }
});
