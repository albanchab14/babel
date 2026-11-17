<?php

return [
    'network_token' => env('BABEL_NETWORK_TOKEN'),
    'contrat' => '1.1.0',
    'duree_lien_visiteur_jours' => 30,
    'delai_pair_ms' => 2000,
    'annuaire_url' => env('BABEL_ANNUAIRE_URL'),
    'annuaire_secret' => env('BABEL_ANNUAIRE_SECRET'),
    'public_url' => env('BABEL_PUBLIC_URL', env('APP_URL', 'http://localhost:8000')),
];
