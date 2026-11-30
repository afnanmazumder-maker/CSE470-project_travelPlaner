<?php

namespace App\Services;

use App\Models\Accommodation;
use App\Models\StayPolicy;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * R10: prices a stay for given dates, guests and rooms (nights, rooms needed, cleaning fee,
 * taxes, total), checks rooms left, works out its free-cancellation deadline and payment date,
 * and compares stays.
 */
class StayQuoteService
{
    public function __construct(private StayAvailabilityService $availability) {}

    /**
     * Price, deadlines and rooms left. $exceptBookingId leaves that booking's own rooms out
     * of the count, for changing its dates.
     *
     * @return array<string, mixed>
     */
    public function quote(Accommodation $stay, string $checkIn, string $checkOut, int $guests, int $rooms = 1, ?CarbonInterface $now = null, ?int $exceptBookingId = null): array
    {
        $now = Carbon::instance($now ?? now());
        $policy = StayPolicy::forStay($stay);

        $checkInAt = Carbon::parse(Carbon::parse($checkIn)->format('Y-m-d').' '.$policy->check_in_time);
        $checkOutAt = Carbon::parse(Carbon::parse($checkOut)->format('Y-m-d').' '.$policy->check_out_time);
        $nights = (int) Carbon::parse($checkIn)->startOfDay()->diffInDays(Carbon::parse($checkOut)->startOfDay());

        $roomsNeeded = (int) ceil($guests / max(1, $policy->max_guests_per_room));
        $rooms = max($rooms, $roomsNeeded);

        $roomCost = round($stay->price_per_night * $nights * $rooms, 2);
        $cleaning = round($policy->cleaning_fee * $rooms, 2);
        $taxes = round(($roomCost + $cleaning) * $policy->tax_percent / 100, 2);
        $total = round($roomCost + $cleaning + $taxes, 2);

        [$cancellation, $deadline] = $this->cancellation($policy, $checkInAt, $now);
        $roomsLeft = max(0, $policy->total_rooms - $this->availability->roomsBooked($stay, $checkIn, $checkOut, $exceptBookingId));

        return [
            'accommodation_id' => $stay->id,
            'check_in_at' => $checkInAt->format('Y-m-d\TH:i'),
            'check_out_at' => $checkOutAt->format('Y-m-d\TH:i'),
            'nights' => $nights,
            'guests' => $guests,
            'rooms' => $rooms,
            'rooms_needed' => $roomsNeeded,
            'total_rooms' => $policy->total_rooms,
            'rooms_left' => $roomsLeft,
            'available' => $roomsLeft >= $rooms,
            'price_per_night' => $stay->price_per_night,
            'room_cost' => $roomCost,
            'cleaning_fee' => $cleaning,
            'tax_percent' => $policy->tax_percent,
            'taxes' => $taxes,
            'total' => $total,
            'average_per_night' => $nights > 0 ? round($total / $nights, 2) : $total,
            'per_person' => round($total / max(1, $guests), 2),
            'cancellation' => $cancellation,
            'cancellation_deadline' => $deadline?->format('Y-m-d\TH:i'),
            'pay_at_property' => $policy->pay_at_property,
            'payment_due_at' => $this->paymentDue($policy, $cancellation, $deadline, $checkInAt, $now)->format('Y-m-d\TH:i'),
            'policy' => $policy->summary(),
        ];
    }

    /**
     * Compares 2 to 4 stays for the same dates and party.
     *
     * @param  Collection<int, Accommodation>  $stays
     * @return array<string, mixed>
     */
    public function compare(Collection $stays, string $checkIn, string $checkOut, int $guests, int $rooms = 1): array
    {
        $stays->loadMissing('destination:id,name,country,latitude,longitude');

        $rows = $stays->map(function (Accommodation $stay) use ($checkIn, $checkOut, $guests, $rooms): array {
            $centre = $stay->destination;
            $distance = $centre
                ? round(StaySearchService::distanceKm($centre->latitude, $centre->longitude, $stay->latitude, $stay->longitude), 2)
                : null;

            return [
                'id' => $stay->id,
                'name' => $stay->name,
                'property_type' => $stay->property_type,
                'rating' => $stay->rating,
                'review_count' => $stay->review_count,
                'address' => $stay->address,
                'amenities' => $stay->amenities,
                'destination' => $centre?->only(['id', 'name', 'country']),
                'distance_km' => $distance,
                'quote' => $this->quote($stay, $checkIn, $checkOut, $guests, $rooms),
            ];
        })->values();

        $amenities = collect(Accommodation::AMENITIES)
            ->filter(fn (string $amenity): bool => $rows->contains(fn (array $row): bool => in_array($amenity, $row['amenities'], true)))
            ->map(fn (string $amenity): array => [
                'amenity' => $amenity,
                'stays' => $rows->mapWithKeys(fn (array $row): array => [$row['id'] => in_array($amenity, $row['amenities'], true)])->all(),
            ])
            ->values();

        return [
            'check_in' => Carbon::parse($checkIn)->format('Y-m-d'),
            'check_out' => Carbon::parse($checkOut)->format('Y-m-d'),
            'guests' => $guests,
            'stays' => $rows->all(),
            'highlights' => $this->highlights($rows),
            'amenities' => $amenities->all(),
        ];
    }

    /**
     * @return array{0: string, 1: ?Carbon} free_until | no_longer_free | non_refundable, and the deadline if still ahead
     */
    private function cancellation(StayPolicy $policy, Carbon $checkInAt, Carbon $now): array
    {
        if (! $policy->isRefundable()) {
            return ['non_refundable', null];
        }

        $deadline = $checkInAt->copy()->subDays($policy->free_cancellation_days);

        return $deadline->gt($now) ? ['free_until', $deadline] : ['no_longer_free', null];
    }

    /**
     * Pay on arrival, or when free cancellation ends, or within a day (never after check-in).
     */
    private function paymentDue(StayPolicy $policy, string $cancellation, ?Carbon $deadline, Carbon $checkInAt, Carbon $now): Carbon
    {
        if ($policy->pay_at_property) {
            return $checkInAt->copy();
        }

        if ($cancellation === 'free_until' && $deadline !== null) {
            return $deadline->copy();
        }

        return $now->copy()->addDay()->min($checkInAt);
    }

    /**
     * Which stay is cheapest, best rated, closest to the centre and has the most amenities.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, int|null>
     */
    private function highlights(Collection $rows): array
    {
        $pick = fn (callable $score) => $rows->sortBy($score)->first()['id'] ?? null;

        return [
            'cheapest' => $pick(fn (array $row): float => $row['quote']['total']),
            'best_rated' => $pick(fn (array $row): array => [-$row['rating'], -$row['review_count']]),
            'closest' => $rows->whereNotNull('distance_km')->isEmpty() ? null
                : $rows->whereNotNull('distance_km')->sortBy('distance_km')->first()['id'],
            'most_amenities' => $pick(fn (array $row): int => -count($row['amenities'])),
        ];
    }
}
