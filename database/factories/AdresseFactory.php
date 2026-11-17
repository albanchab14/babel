<?php

namespace Database\Factories;

use App\Models\Adresse;
use App\Models\Bibliotheque;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Adresse>
 */
class AdresseFactory extends Factory
{
    public function definition(): array
    {
        $hexagone = base_convert((string) fake()->unique()->numberBetween(1, 9999999), 10, 36);
        $mur = fake()->numberBetween(1, 4);
        $etagere = fake()->numberBetween(1, 5);
        $volume = fake()->numberBetween(1, 32);
        $page = fake()->numberBetween(1, 410);

        $adresseLivre = sprintf('%s-w%d-s%d-v%d', $hexagone, $mur, $etagere, $volume);
        $adresseComplete = sprintf('%s:%d', $adresseLivre, $page);

        return [
            'bibliotheque_id' => Bibliotheque::factory(),
            'hexagone' => $hexagone,
            'mur' => $mur,
            'etagere' => $etagere,
            'volume' => $volume,
            'page' => $page,
            'empreinte' => hash('sha256', $adresseComplete),
            'empreinte_livre' => hash('sha256', $adresseLivre),
            'texte_banni_id' => null,
        ];
    }
}
