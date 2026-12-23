<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Services\WeatherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * R12: weather for a trip's days and the best months to visit (third-party API: Open-Meteo).
 */
class WeatherController extends Controller
{
    public function __construct(private WeatherService $weather) {}

    public function show(Trip $trip): JsonResponse
    {
        Gate::authorize('manage', $trip);

        return response()->json($this->weather->forTrip($trip));
    }
}
