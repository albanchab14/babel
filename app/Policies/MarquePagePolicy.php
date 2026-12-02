<?php

namespace App\Policies;

use App\Models\MarquePage;
use App\Models\User;

class MarquePagePolicy
{
    public function update(User $user, MarquePage $marquePage): bool
    {
        return $marquePage->utilisateur_id === $user->id;
    }

    public function delete(User $user, MarquePage $marquePage): bool
    {
        return $marquePage->utilisateur_id === $user->id;
    }
}
