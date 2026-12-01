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
                'identifiant' => 'alban-babel',
                'nom' => "La Bibliothèque d'Alban",
                'description' => '',
                'url_actuelle' => rtrim((string) config('app.url', 'http://localhost:8000'), '/'),
                'est_locale' => true,
                'etat' => 'en_ligne',
                'echecs_consecutifs' => 0,
                'empreinte_cle' => $moteur->empreinte(),
            ]);
    }
}
