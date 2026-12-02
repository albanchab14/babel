<?php

namespace App\Policies;

use App\Models\LienCourt;
use App\Models\User;

class LienCourtPolicy
{
    public function delete(User $user, LienCourt $lienCourt): bool
    {
        return $lienCourt->utilisateur_id === $user->id;
    }
}
