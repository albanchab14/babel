<?php

namespace App\Services\Babel;

use App\Models\Bibliotheque;
use Babel\Moteur\Moteur;

class BibliothequeLocaleService
{
    public function locale(Moteur $moteur): Bibliotheque
    {
        return Bibliotheque::firstWhere('est_locale', true)
            ?? Bibliotheque::create([
                'identifiant' => 'babel-locale',
                'nom' => 'Bibliothèque de Babel',
                'description' => '',
                'url_actuelle' => config('app.url', 'http://localhost:8000'),
                'est_locale' => true,
                'etat' => 'en_ligne',
                'echecs_consecutifs' => 0,
                'empreinte_cle' => $moteur->empreinte(),
            ]);
    }
}
