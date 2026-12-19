<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Services\HolidayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Public holidays on a trip's dates (third-party API: Nager.Date).
 */
class TripHolidayController extends Controller
{
    public function __construct(private HolidayService $holidays) {}

    public function show(Trip $trip): JsonResponse
    {
        Gate::authorize('manage', $trip);

        return response()->json($this->holidays->forTrip($trip));
    }
}
