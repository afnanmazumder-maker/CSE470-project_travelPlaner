<?php

namespace App\Services;

use App\Models\Accommodation;
use App\Models\Booking;
use App\Models\Budget;
use App\Models\StayBookingDetail;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * R10: booking a stay (if rooms are left), and cancelling or changing it under the rules
 * it was booked with: free until the deadline, then the first night; non-refundable = full price.
 */
class StayBookingService
{
    public function __construct(private StayQuoteService $quotes) {}

    /**
     * @param  array{check_in: string, check_out: string, guests: int|string, rooms?: int|string|null, status: string, confirmation_number?: string|null, notes?: string|null}  $data
     * @return array{0: Booking, 1: array<string, mixed>}
     */
    public function book(Accommodation $stay, User $user, array $data, ?Budget $budget = null): array
    {
        return DB::transaction(function () use ($stay, $user, $data, $budget): array {
            $this->lockStay($stay);
            $quote = $this->availableQuote($stay, $data);

            $booking = new Booking([
                'type' => 'stay',
                'accommodation_id' => $stay->id,
                'budget_id' => $budget?->id,
                'title' => $stay->name,
                'provider' => $stay->address,
                'confirmation_number' => $data['confirmation_number'] ?? null,
                'status' => $data['status'],
                'notes' => $this->summary($quote, $data['notes'] ?? null),
            ] + $this->bookingFields($quote));
            $booking->user()->associate($user);
            $booking->save();

            StayBookingDetail::create(['booking_id' => $booking->id] + $this->detailFields($stay, $quote));

            return [$booking, $quote];
        });
    }

    /**
     * What cancelling costs now, and whether the dates can still be changed.
     *
     * @return array<string, mixed>
     */
    public function cancellationTerms(Booking $booking, ?CarbonInterface $now = null): array
    {
        $now = Carbon::instance($now ?? now());
        $detail = $this->detailFor($booking);
        $checkInAt = $booking->start_at;
        $deadline = $detail->free_cancellation_days === null ? null : $checkInAt->copy()->subDays($detail->free_cancellation_days);
        $firstNight = round(min($detail->total, $detail->price_per_night * $detail->rooms * (1 + $detail->tax_percent / 100)), 2);

        [$rule, $fee] = match (true) {
            $deadline === null => ['non_refundable', $detail->total],
            $now->lte($deadline) => ['free', 0.0],
            default => ['first_night', $firstNight],
        };

        $message = match ($rule) {
            'free' => "Free cancellation until {$deadline->format('D j M Y, H:i')}: you will not be charged.",
            'first_night' => "Free cancellation ended on {$deadline->format('D j M Y, H:i')}. Cancelling now costs the first night: $".number_format($fee, 2).'.',
            default => 'This stay is non-refundable. Cancelling costs the full price: $'.number_format($fee, 2).'.',
        };

        $cancelled = $booking->status === 'cancelled';
        $started = $now->gte($checkInAt);

        return [
            'booking_id' => $booking->id,
            'status' => $booking->status,
            'rule' => $rule,
            'fee' => (float) $fee,
            'refund' => round($detail->total - $fee, 2),
            'total' => $detail->total,
            'deadline' => $deadline?->format('Y-m-d\TH:i'),
            'message' => $cancelled ? 'This booking is already cancelled.' : ($started ? 'This stay has already started.' : $message),
            'can_cancel' => ! $cancelled && ! $started,
            'can_change_dates' => ! $cancelled && ! $started && $rule === 'free',
            'cancellation_fee' => $detail->cancellation_fee,
            'cancelled_at' => $detail->cancelled_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed> the terms that applied
     */
    public function cancel(Booking $booking): array
    {
        $terms = $this->cancellationTerms($booking);

        if (! $terms['can_cancel']) {
            throw ValidationException::withMessages(['booking' => $terms['message']]);
        }

        DB::transaction(function () use ($booking, $terms): void {
            $booking->update([
                'status' => 'cancelled',
                'notes' => trim(($booking->notes ?? '')."\nCancelled on ".now()->format('j M Y').': fee $'.number_format($terms['fee'], 2).'.'),
            ]);

            $this->detailFor($booking)->forceFill(['cancellation_fee' => $terms['fee'], 'cancelled_at' => now()])->save();
        });

        return $terms;
    }

    /**
     * New dates, guests or rooms while free cancellation is open; re-priced with the stay's current policy.
     *
     * @param  array{check_in: string, check_out: string, guests: int|string, rooms?: int|string|null}  $data
     * @return array{0: Booking, 1: array<string, mixed>}
     */
    public function changeDates(Booking $booking, array $data): array
    {
        $terms = $this->cancellationTerms($booking);

        if (! $terms['can_change_dates']) {
            throw ValidationException::withMessages([
                'check_in' => 'Dates can only be changed while free cancellation is open. Cancel and book again instead.',
            ]);
        }

        $stay = Accommodation::findOrFail($this->detailFor($booking)->accommodation_id);

        return DB::transaction(function () use ($booking, $stay, $data): array {
            $this->lockStay($stay);
            $quote = $this->availableQuote($stay, $data, $booking->id);

            $booking->update(['notes' => $this->summary($quote, null)] + $this->bookingFields($quote));
            $this->detailFor($booking)->update($this->detailFields($stay, $quote));

            return [$booking->fresh(), $quote];
        });
    }

    public function detailFor(Booking $booking): StayBookingDetail
    {
        $detail = StayBookingDetail::where('booking_id', $booking->id)->first();

        abort_if($detail === null, 422, 'Only stays booked from Compare & manage stays can be cancelled or changed here.');

        return $detail;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function availableQuote(Accommodation $stay, array $data, ?int $exceptBookingId = null): array
    {
        $quote = $this->quotes->quote(
            $stay, $data['check_in'], $data['check_out'], (int) $data['guests'], (int) ($data['rooms'] ?? 1), null, $exceptBookingId,
        );

        if (! $quote['available']) {
            throw ValidationException::withMessages([
                'rooms' => $quote['rooms_left'] === 0
                    ? 'This stay is fully booked for these dates.'
                    : "Only {$quote['rooms_left']} ".($quote['rooms_left'] === 1 ? 'room is' : 'rooms are')." left for these dates; you need {$quote['rooms']}.",
            ]);
        }

        return $quote;
    }

    /**
     * Bookings of one stay are made one at a time, so two travelers cannot take the last room.
     */
    private function lockStay(Accommodation $stay): void
    {
        Accommodation::whereKey($stay->id)->lockForUpdate()->first();
    }

    /**
     * @param  array<string, mixed>  $quote
     * @return array<string, mixed>
     */
    private function bookingFields(array $quote): array
    {
        return [
            'start_at' => $quote['check_in_at'],
            'end_at' => $quote['check_out_at'],
            'price' => $quote['total'],
            'party_size' => $quote['guests'],
            'cancellation_deadline' => $quote['cancellation_deadline'],
            'payment_due_at' => $quote['payment_due_at'],
        ];
    }

    /**
     * @param  array<string, mixed>  $quote
     * @return array<string, mixed>
     */
    private function detailFields(Accommodation $stay, array $quote): array
    {
        return [
            'accommodation_id' => $stay->id,
            'check_in' => substr($quote['check_in_at'], 0, 10),
            'check_out' => substr($quote['check_out_at'], 0, 10),
            'guests' => $quote['guests'],
            'rooms' => $quote['rooms'],
            'price_per_night' => $quote['price_per_night'],
            'room_cost' => $quote['room_cost'],
            'cleaning_fee' => $quote['cleaning_fee'],
            'tax_percent' => $quote['tax_percent'],
            'taxes' => $quote['taxes'],
            'total' => $quote['total'],
            'free_cancellation_days' => $quote['policy']['free_cancellation_days'],
            'pay_at_property' => $quote['pay_at_property'],
        ];
    }

    /**
     * @param  array<string, mixed>  $quote
     */
    private function summary(array $quote, ?string $notes): string
    {
        $summary = sprintf(
            '%d %s, %d %s, %d %s. Room $%s + cleaning $%s + taxes %s%% $%s.',
            $quote['rooms'], $quote['rooms'] === 1 ? 'room' : 'rooms',
            $quote['nights'], $quote['nights'] === 1 ? 'night' : 'nights',
            $quote['guests'], $quote['guests'] === 1 ? 'guest' : 'guests',
            number_format($quote['room_cost'], 2), number_format($quote['cleaning_fee'], 2),
            rtrim(rtrim(number_format($quote['tax_percent'], 1), '0'), '.'), number_format($quote['taxes'], 2),
        );

        return trim($summary.' '.($notes ?? ''));
    }
}
