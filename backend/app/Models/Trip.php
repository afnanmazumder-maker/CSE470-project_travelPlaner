<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * R1: a traveler's trip with dates, travelers and ordered destination stops.
 * The status (planning, upcoming, ongoing, completed) is worked out from the dates, never stored.
 */
class Trip extends Model
{
    protected $fillable = ['title', 'start_date', 'end_date', 'travelers'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'archived_at' => 'datetime',
            'travelers' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function stops(): HasMany
    {
        return $this->hasMany(TripDestination::class)->orderBy('position');
    }

    public function itineraryDays(): HasMany
    {
        return $this->hasMany(ItineraryDay::class)->orderBy('day_number');
    }

    public function status(): string
    {
        if ($this->start_date === null || $this->end_date === null) {
            return 'planning';
        }

        $today = today();

        return match (true) {
            $today->lt($this->start_date) => 'upcoming',
            $today->gt($this->end_date) => 'completed',
            default => 'ongoing',
        };
    }

    public function dayCount(): ?int
    {
        if ($this->start_date === null || $this->end_date === null) {
            return null;
        }

        return (int) $this->start_date->diffInDays($this->end_date) + 1;
    }

    /**
     * Replace the stops with these destinations, keeping the order given.
     *
     * @param  list<int>  $destinationIds
     */
    public function replaceStops(array $destinationIds): void
    {
        $this->stops()->delete();

        foreach (array_values($destinationIds) as $position => $destinationId) {
            $this->stops()->create(['destination_id' => $destinationId, 'position' => $position]);
        }
    }
}
