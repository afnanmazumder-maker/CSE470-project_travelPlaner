<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * R10: the Travel Agent actor's profile. An agent lists stays and sets their policy and rooms.
 */
class TravelAgent extends Model
{
    public const ROLE = 'travel_agent';

    protected $fillable = ['agency_name', 'license_no', 'phone'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function isAgent(?User $user): bool
    {
        return $user?->role === self::ROLE;
    }
}
