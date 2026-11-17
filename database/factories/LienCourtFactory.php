<?php

namespace Database\Factories;

use App\Models\Adresse;
use App\Models\LienCourt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<LienCourt>
 */
class LienCourtFactory extends Factory
{
    public function definition(): array
    {
        return [
            'slug' => Str::random(8),
            'utilisateur_id' => User::factory(),
            'collection_id' => null,
            'adresse_id' => Adresse::factory(),
            'passage' => null,
            'visites' => 0,
            'expire_le' => null,
            'masque_le' => null,
        ];
    }
}
