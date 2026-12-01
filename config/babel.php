<?php

return [
    'network_token' => env('BABEL_JETON_RESEAU') ?: env('BABEL_NETWORK_TOKEN'),
    'jeton_reseau' => env('BABEL_JETON_RESEAU') ?: env('BABEL_NETWORK_TOKEN'),
    'contrat' => '1.1.0',
    'duree_lien_visiteur_jours' => 30,
    'delai_pair_ms' => 2000,
    'annuaire' => env('BABEL_ANNUAIRE') ?: env('BABEL_ANNUAIRE_URL', 'https://web-mmi2.iutbeziers.fr/~damien.marill/babel'),
    'secret_annonce' => env('BABEL_SECRET_ANNONCE') ?: env('BABEL_ANNUAIRE_SECRET'),
    'public_url' => env('BABEL_PUBLIC_URL', env('APP_URL', 'http://localhost:8000')),
];
