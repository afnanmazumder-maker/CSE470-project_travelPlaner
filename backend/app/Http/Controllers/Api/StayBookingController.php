<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangeStayDatesRequest;
use App\Models\Booking;
use App\Models\StayBookingDetail;
use App\Services\StayBookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * R10: managing booked stays: what cancelling would cost, cancelling, and changing dates or guests.
 */
class StayBookingController extends Controller
{
    public function __construct(private StayBookingService $bookings) {}

    /**
     * The traveler's stays booked through R10, with the current cancellation terms.
     */
    public function index(Request $request): JsonResponse
    {
        $details = StayBookingDetail::query()
            ->whereHas('booking', fn ($query) => $query->where('user_id', $request->user()->id))
            ->with(['booking.budget:id,title', 'accommodation.destination:id,name,country'])
            ->orderBy('check_in')
            ->get();

        return response()->json($details->map(fn (StayBookingDetail $detail): array => $detail->toArray() + [
            'terms' => $this->bookings->cancellationTerms($detail->booking),
        ])->values());
    }

    public function cancellation(Booking $booking): JsonResponse
    {
        Gate::authorize('manage', $booking);

        return response()->json($this->bookings->cancellationTerms($booking));
    }

    public function cancel(Booking $booking): JsonResponse
    {
        Gate::authorize('manage', $booking);
        $terms = $this->bookings->cancel($booking);

        return response()->json(['booking' => $booking->fresh(), 'charged' => $terms['fee'], 'refund' => $terms['refund'], 'rule' => $terms['rule']]);
    }

    public function changeDates(ChangeStayDatesRequest $request, Booking $booking): JsonResponse
    {
        Gate::authorize('manage', $booking);
        [$updated, $quote] = $this->bookings->changeDates($booking, $request->validated());

        return response()->json(['booking' => $updated, 'quote' => $quote]);
    }
}
