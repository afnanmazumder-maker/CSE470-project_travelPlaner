<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Budget;
use App\Models\TripMember;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * R18: one timeline of flights, stays, activities and booking deadlines, grouped by day.
 */
class TimelineService
{
    /** Order of events that happen at the same minute. */
    private const KIND_ORDER = [
        'check_out' => 0, 'flight_departure' => 1, 'flight_arrival' => 2, 'check_in' => 3,
        'activity' => 4, 'payment_due' => 5, 'cancellation_deadline' => 6,
    ];

    /**
     * Bookings the traveler saved, plus bookings in trips they own or have joined (R16).
     *
     * @return Builder<Booking>
     */
    public function visibleBookings(User $user): Builder
    {
        $tripIds = $this->tripIdsFor($user);

        return Booking::query()->where(function (Builder $query) use ($user, $tripIds): void {
            $query->where('user_id', $user->id)->orWhereIn('budget_id', $tripIds);
        });
    }

    /**
     * @return list<int>
     */
    public function tripIdsFor(User $user): array
    {
        return Budget::where('user_id', $user->id)->pluck('id')
            ->merge(TripMember::active()->where('user_id', $user->id)->pluck('budget_id'))
            ->unique()->values()->all();
    }

    /**
     * @return array{days: list<array{date: string, events: list<array<string, mixed>>}>, count: int}
     */
    public function forUser(User $user, bool $includePast = false): array
    {
        return $this->build($this->visibleBookings($user)->with(['budget:id,title', 'flight'])->get(), $includePast);
    }

    /**
     * @return array{days: list<array{date: string, events: list<array<string, mixed>>}>, count: int}
     */
    public function forBudget(Budget $budget, bool $includePast = false): array
    {
        return $this->build(Booking::where('budget_id', $budget->id)->with(['budget:id,title', 'flight'])->get(), $includePast);
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     * @return array{days: list<array{date: string, events: list<array<string, mixed>>}>, count: int}
     */
    private function build(Collection $bookings, bool $includePast): array
    {
        $from = now()->startOfDay();

        $events = $bookings
            ->flatMap(fn (Booking $booking): array => $this->eventsFor($booking))
            ->filter(fn (array $event): bool => $includePast || $event['at_time']->gte($from))
            ->sortBy([
                fn (array $a, array $b): int => $a['at_time'] <=> $b['at_time'],
                fn (array $a, array $b): int => self::KIND_ORDER[$a['kind']] <=> self::KIND_ORDER[$b['kind']],
            ])
            ->values();

        $days = $events
            ->groupBy(fn (array $event): string => $event['at_time']->format('Y-m-d'))
            ->map(fn (Collection $dayEvents, string $date): array => [
                'date' => $date,
                'events' => $dayEvents->map(fn (array $event): array => collect($event)->except('at_time')->all())->values()->all(),
            ])
            ->values()
            ->all();

        return ['days' => $days, 'count' => $events->count()];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function eventsFor(Booking $booking): array
    {
        $events = [];
        $route = $booking->flight ? "{$booking->flight->origin} → {$booking->flight->destination}" : null;

        $add = function (string $kind, ?CarbonInterface $at, string $title, ?string $detail = null) use (&$events, $booking): void {
            if ($at === null) {
                return;
            }

            $events[] = [
                'kind' => $kind,
                'at' => $at->format('Y-m-d\TH:i'),
                'at_time' => $at,
                'title' => $title,
                'detail' => $detail,
                'booking_id' => $booking->id,
                'booking_type' => $booking->type,
                'status' => $booking->status,
                'confirmation_number' => $booking->confirmation_number,
                'trip' => $booking->budget ? ['id' => $booking->budget->id, 'title' => $booking->budget->title] : null,
            ];
        };

        match ($booking->type) {
            'flight' => [
                $add('flight_departure', $booking->start_at, "Flight departs: {$booking->title}", $route),
                $add('flight_arrival', $booking->end_at, "Flight lands: {$booking->title}", $route),
            ],
            'stay' => [
                $add('check_in', $booking->start_at, "Check in: {$booking->title}", $booking->provider),
                $add('check_out', $booking->end_at, "Check out: {$booking->title}", $booking->provider),
            ],
            default => $add('activity', $booking->start_at, $booking->title,
                $booking->end_at ? 'Until '.$booking->end_at->format('j M, H:i') : $booking->provider),
        };

        if ($booking->status !== 'cancelled') {
            $add('cancellation_deadline', $booking->cancellation_deadline, "Free cancellation ends: {$booking->title}");
            $add('payment_due', $booking->payment_due_at, "Payment due: {$booking->title}",
                $booking->price !== null ? '$'.number_format($booking->price, 2) : null);
        }

        return $events;
    }
}
