<?php

namespace Database\Seeders;

use App\Enums\RoleUtilisateur;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\Reglage;
use App\Models\User;
use Babel\Moteur\Moteur;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(Moteur $moteur): void
    {
        $locale = Bibliotheque::updateOrCreate(
            ['identifiant' => 'alban-babel'],
            [
                'nom' => "La Bibliothèque d'Alban",
                'description' => 'Bibliothèque locale du réseau Babel.',
                'url_actuelle' => rtrim((string) config('app.url', 'http://localhost:8000'), '/'),
                'est_locale' => true,
                'etat' => 'en_ligne',
                'echecs_consecutifs' => 0,
                'empreinte_cle' => $moteur->empreinte(),
            ],
        );

        Reglage::updateOrCreate(['cle' => 'inscriptions_ouvertes'], ['valeur' => '1']);
        Reglage::updateOrCreate(['cle' => 'api_rate_limit'], ['valeur' => '60']);

        $admin = User::firstOrCreate(
            ['email' => 'admin@babel.test'],
            [
                'pseudo' => 'admin',
                'password' => 'password',
                'role' => RoleUtilisateur::Admin,
                'email_verified_at' => now(),
            ],
        );

        $collection = Collection::updateOrCreate(
            [
                'utilisateur_id' => $admin->id,
                'nom' => 'Sélection de la bibliothèque',
            ],
            [
                'description' => 'Collection publique de découverte des premières pages.',
                'est_publique' => true,
                'masque_le' => null,
            ],
        );

        foreach ([1 => '0-w1-s1-v1:1', 2 => '0-w1-s1-v1:2'] as $position => $adresseBrute) {
            $adresse = Adresse::firstOrCreate(
                [
                    'bibliotheque_id' => $locale->id,
                    'empreinte' => hash('sha256', $adresseBrute),
                ],
                [
                    'hexagone' => '0',
                    'mur' => 1,
                    'etagere' => 1,
                    'volume' => 1,
                    'page' => $position,
                    'empreinte_livre' => hash('sha256', '0-w1-s1-v1'),
                    'a_convertir' => false,
                ],
            );

            CollectionPage::updateOrCreate(
                [
                    'collection_id' => $collection->id,
                    'position' => $position,
                ],
                [
                    'adresse_id' => $adresse->id,
                ],
            );
        }
    }
}
