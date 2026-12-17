<?php

namespace App\Policies;

use App\Models\StayShortlistItem;
use App\Models\User;
use App\Services\TripMemberService;

/**
 * R10: the person who shortlisted the stay, or (R16) an owner or editor of the trip it is shortlisted for.
 */
class StayShortlistItemPolicy
{
    public function __construct(private TripMemberService $trips) {}

    public function manage(User $user, StayShortlistItem $item): bool
    {
        if ((int) $item->user_id === (int) $user->id) {
            return true;
        }

        return $item->budget !== null && $this->trips->canEdit($item->budget, $user);
    }
}
