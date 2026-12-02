<?php

namespace App\Policies;

use App\Models\Recherche;
use App\Models\User;

class RecherchePolicy
{
    public function delete(User $user, Recherche $recherche): bool
    {
        return $recherche->utilisateur_id === $user->id;
    }
}
