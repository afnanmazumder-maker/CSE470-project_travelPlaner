<?php

namespace App\Policies;

use App\Models\Notification;
use App\Models\User;

/**
 * R18: a notification belongs to one traveler only.
 */
class NotificationPolicy
{
    public function manage(User $user, Notification $notification): bool
    {
        return (int) $notification->user_id === (int) $user->id;
    }
}
