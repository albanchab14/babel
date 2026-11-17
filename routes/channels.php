<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// Canal public `recherche-reseau.{identifiant}` (aucune autorisation requise)
Broadcast::channel('recherche-reseau.{identifiant}', fn () => true);
