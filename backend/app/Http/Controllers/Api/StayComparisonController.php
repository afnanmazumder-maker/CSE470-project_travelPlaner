<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BookStayRequest;
use App\Http\Requests\CompareStaysRequest;
use App\Http\Requests\StayQuoteRequest;
use App\Models\Accommodation;
use App\Models\Budget;
use App\Services\StayBookingService;
use App\Services\StayQuoteService;
use App\Services\TripMemberService;
use Illuminate\Http\JsonResponse;

/**
 * R10: price breakdown of a stay, side-by-side comparison, and booking a stay (if rooms
 * are left) with its cancellation and payment deadlines (which R18 reminds about).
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

    public function book(BookStayRequest $request, Accommodation $accommodation, TripMemberService $trips, StayBookingService $bookings): JsonResponse
    {
        $data = $request->validated();
        $budget = isset($data['budget_id']) ? Budget::findOrFail($data['budget_id']) : null;

        abort_if($budget !== null && ! $trips->canEdit($budget, $request->user()), 403,
            'Only the trip owner or an editor can add bookings to this trip.');

        [$booking, $quote] = $bookings->book($accommodation, $request->user(), $data, $budget);

        return response()->json(['booking' => $booking->load('budget:id,title'), 'quote' => $quote], 201);
    }
}
