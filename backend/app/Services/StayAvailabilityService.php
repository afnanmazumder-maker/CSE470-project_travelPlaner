<?php

namespace App\Services;

use App\Models\Accommodation;
use App\Models\StayBookingDetail;
use App\Models\StayPolicy;
use Illuminate\Support\Carbon;

/**
 * R10: how many rooms of a stay are still free for a date range. A room counts as taken on
 * every night of a stay booking that is not cancelled; the busiest night decides what is left.
 */
class StayAvailabilityService
{
    public function roomsBooked(Accommodation $stay, string $checkIn, string $checkOut, ?int $exceptBookingId = null): int
    {
        $from = Carbon::parse($checkIn)->startOfDay();
        $to = Carbon::parse($checkOut)->startOfDay();

        $reservations = StayBookingDetail::query()
            ->where('accommodation_id', $stay->id)
            ->whereNull('cancelled_at')
            ->whereHas('booking', fn ($query) => $query->where('status', '!=', 'cancelled'))
            ->where('check_in', '<', $to->toDateString())
            ->where('check_out', '>', $from->toDateString())
            ->when($exceptBookingId, fn ($query) => $query->where('booking_id', '!=', $exceptBookingId))
            ->get(['check_in', 'check_out', 'rooms']);

        $busiest = 0;

        foreach (StayBookingDetail::nightsBetween($from, $to) as $night) {
            $taken = $reservations
                ->filter(fn (StayBookingDetail $r): bool => $r->check_in->format('Y-m-d') <= $night && $r->check_out->format('Y-m-d') > $night)
                ->sum('rooms');
            $busiest = max($busiest, (int) $taken);
        }

        return $busiest;
    }

    public function roomsLeft(Accommodation $stay, string $checkIn, string $checkOut, ?int $exceptBookingId = null): int
    {
        $total = StayPolicy::forStay($stay)->total_rooms;

        return max(0, $total - $this->roomsBooked($stay, $checkIn, $checkOut, $exceptBookingId));
    }
}
