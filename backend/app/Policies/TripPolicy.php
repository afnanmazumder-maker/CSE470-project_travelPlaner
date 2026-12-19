<?php

namespace App\Policies;

use App\Models\Trip;
use App\Models\User;

class TripPolicy
{
    public function manage(User $user, Trip $trip): bool
    {
        return (int) $trip->user_id === (int) $user->id;
    }
}
