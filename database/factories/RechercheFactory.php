<?php

namespace Database\Factories;

use App\Models\Recherche;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Recherche>
 */
class RechercheFactory extends Factory
{
    public function definition(): array
    {
        return [
            'utilisateur_id' => User::factory(),
            'texte' => 'bonjour le monde',
            'mode' => 'exact',
            'portee' => 'locale',
        ];
    }
}
