<?php

namespace Database\Factories;

use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TexteBanni>
 */
class TexteBanniFactory extends Factory
{
    public function definition(): array
    {
        $texte = strtolower(fake()->sentence(4));
        $texte = preg_replace('/[^a-z ,.]/', ' ', $texte) ?? 'texte banni';

        return [
            'texte' => trim($texte),
            'empreinte' => hash('sha256', trim($texte).fake()->unique()->randomNumber()),
            'motif' => fake()->sentence(),
            'origine_id' => Bibliotheque::factory(),
            'statut' => 'applique',
            'decide_le' => now(),
        ];
    }
}
