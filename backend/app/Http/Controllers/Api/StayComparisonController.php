<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BookStayRequest;
use App\Http\Requests\CompareStaysRequest;
use App\Http\Requests\StayQuoteRequest;
use App\Models\Accommodation;
use App\Models\Booking;
use App\Models\Budget;
use App\Services\StayQuoteService;
use App\Services\TripMemberService;
use Illuminate\Http\JsonResponse;

/**
 * R10: price breakdown of a stay, side-by-side comparison, and booking a stay
 * with its cancellation and payment deadlines (which R18 reminds about).
 */
class StayComparisonController extends Controller
{
    public function __construct(private StayQuoteService $quotes) {}

    public function quote(StayQuoteRequest $request, Accommodation $accommodation): JsonResponse
    {
        $data = $request->validated();

        return response()->json(
            $this->quotes->quote($accommodation, $data['check_in'], $data['check_out'], (int) $data['guests'], (int) ($data['rooms'] ?? 1))
        );
    }

    public function compare(CompareStaysRequest $request): JsonResponse
    {
        $data = $request->validated();
        $ids = array_map('intval', $data['ids']);
        $stays = Accommodation::whereIn('id', $ids)->get()
            ->sortBy(fn (Accommodation $stay): int => array_search($stay->id, $ids, true))
            ->values();

        return response()->json(
            $this->quotes->compare($stays, $data['check_in'], $data['check_out'], (int) $data['guests'], (int) ($data['rooms'] ?? 1))
        );
    }

    public function book(BookStayRequest $request, Accommodation $accommodation, TripMemberService $trips): JsonResponse
    {
        $data = $request->validated();
        $budget = isset($data['budget_id']) ? Budget::findOrFail($data['budget_id']) : null;

        abort_if($budget !== null && ! $trips->canEdit($budget, $request->user()), 403,
            'Only the trip owner or an editor can add bookings to this trip.');

        $quote = $this->quotes->quote($accommodation, $data['check_in'], $data['check_out'], (int) $data['guests'], (int) ($data['rooms'] ?? 1));

        $summary = sprintf(
            '%d %s, %d %s, %d %s. Room $%s + cleaning $%s + taxes %s%% $%s.',
            $quote['rooms'], $quote['rooms'] === 1 ? 'room' : 'rooms',
            $quote['nights'], $quote['nights'] === 1 ? 'night' : 'nights',
            $quote['guests'], $quote['guests'] === 1 ? 'guest' : 'guests',
            number_format($quote['room_cost'], 2), number_format($quote['cleaning_fee'], 2),
            rtrim(rtrim(number_format($quote['tax_percent'], 1), '0'), '.'), number_format($quote['taxes'], 2),
        );

        $booking = new Booking([
            'type' => 'stay',
            'accommodation_id' => $accommodation->id,
            'budget_id' => $budget?->id,
            'title' => $accommodation->name,
            'provider' => $accommodation->address,
            'confirmation_number' => $data['confirmation_number'] ?? null,
            'start_at' => $quote['check_in_at'],
            'end_at' => $quote['check_out_at'],
            'status' => $data['status'],
            'price' => $quote['total'],
            'party_size' => $quote['guests'],
            'cancellation_deadline' => $quote['cancellation_deadline'],
            'payment_due_at' => $quote['payment_due_at'],
            'notes' => trim($summary.' '.($data['notes'] ?? '')),
        ]);
        $booking->user()->associate($request->user());
        $booking->save();

        return response()->json(['booking' => $booking->load('budget:id,title'), 'quote' => $quote], 201);
    }
}
