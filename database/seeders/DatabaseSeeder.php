<?php

namespace Database\Seeders;

use App\Models\Bibliotheque;
use App\Models\Reglage;
use App\Models\User;
use Babel\Moteur\Moteur;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(Moteur $moteur): void
    {
        Bibliotheque::updateOrCreate(
            ['identifiant' => 'babel-locale'],
            [
                'nom' => 'Bibliothèque de Babel',
                'description' => 'Bibliothèque locale du réseau Babel.',
                'url_actuelle' => config('app.url', 'http://localhost:8000'),
                'est_locale' => true,
                'etat' => 'en_ligne',
                'echecs_consecutifs' => 0,
                'empreinte_cle' => $moteur->empreinte(),
            ],
        );

        Reglage::updateOrCreate(['cle' => 'inscriptions_ouvertes'], ['valeur' => '1']);
        Reglage::updateOrCreate(['cle' => 'api_rate_limit'], ['valeur' => '60']);

        User::firstOrCreate(
            ['email' => 'admin@babel.test'],
            [
                'pseudo' => 'admin',
                'password' => 'password',
                'role' => 'admin',
                'email_verified_at' => now(),
            ],
        );
    }
}
