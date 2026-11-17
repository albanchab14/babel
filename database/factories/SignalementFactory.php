<?php

namespace Database\Factories;

use App\Models\Annotation;
use App\Models\Signalement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Signalement>
 */
class SignalementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'annotation_id' => Annotation::factory(),
            'collection_id' => null,
            'lien_court_id' => null,
            'auteur_id' => User::factory(),
            'motif' => fake()->sentence(),
            'statut' => 'en_attente',
            'traite_par_id' => null,
            'traite_le' => null,
        ];
    }
}
