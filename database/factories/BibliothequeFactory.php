<?php

namespace Database\Factories;

use App\Models\Bibliotheque;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Bibliotheque>
 */
class BibliothequeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'identifiant' => fake()->unique()->slug(2),
            'nom' => 'Bibliothèque '.fake()->city(),
            'description' => fake()->sentence(),
            'url_actuelle' => fake()->url(),
            'est_locale' => false,
            'etat' => 'inconnu',
            'echecs_consecutifs' => 0,
            'empreinte_cle' => hash('sha256', fake()->uuid()),
        ];
    }

    public function locale(): static
    {
        return $this->state(fn (array $attributes) => [
            'est_locale' => true,
            'etat' => 'en_ligne',
        ]);
    }
}
