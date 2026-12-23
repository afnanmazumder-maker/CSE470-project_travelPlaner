<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\TripMapRequest;
use App\Models\Accommodation;
use App\Models\Attraction;
use App\Models\ItineraryDay;
use App\Models\ItineraryItem;
use App\Models\Trip;
use App\Services\RouteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * R11: the trip map. Sends what the map draws: the stops of every day in order with travel times
 * between them, the places that are not in the itinerary yet (food spots are marked), and hotels.
 * Saving a place to the trip is the R5 "add a stop" request, so there is no separate endpoint.
 */
class RouteController extends Controller
{
    public function __construct(private RouteService $routes) {}

    public function show(TripMapRequest $request, Trip $trip): JsonResponse
    {
        Gate::authorize('manage', $trip);

        $mode = $request->validated('mode') ?? 'walking';
        $destinationIds = $trip->stops()->pluck('destination_id');

        $days = $trip->itineraryDays()->with('items.attraction')->get();
        $savedIds = $days->flatMap->items->pluck('attraction_id');

        $planDays = $days->map(fn (ItineraryDay $day): array => $this->planDay($day, $mode))->values();

        $places = Attraction::query()
            ->whereIn('destination_id', $destinationIds)
            ->whereNotIn('id', $savedIds)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->orderByDesc('popularity')
            ->get()
            ->map(fn (Attraction $attraction): array => [
                'id' => $attraction->id,
                'name' => $attraction->name,
                'latitude' => $attraction->latitude,
                'longitude' => $attraction->longitude,
                'is_food' => in_array('food', $attraction->tags ?? [], true),
            ]);

        $hotels = Accommodation::query()
            ->whereIn('destination_id', $destinationIds)
            ->orderByDesc('rating')
            ->limit(50)
            ->get(['id', 'name', 'latitude', 'longitude', 'price_per_night']);

        return response()->json([
            'mode' => $mode,
            'days' => $planDays,
            'places' => $places,
            'hotels' => $hotels,
            'estimated' => $planDays->contains(fn (array $day): bool => $day['source'] === 'estimate'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function planDay(ItineraryDay $day, string $mode): array
    {
        $stops = $day->items
            ->filter(fn (ItineraryItem $item): bool => $item->attraction->latitude !== null && $item->attraction->longitude !== null)
            ->sortBy(fn (ItineraryItem $item): array => [array_search($item->block, ItineraryItem::BLOCKS, true), $item->position, $item->id])
            ->values();

        $route = $this->routes->legs(
            $stops->map(fn (ItineraryItem $item): array => [
                'lat' => $item->attraction->latitude,
                'lng' => $item->attraction->longitude,
            ])->all(),
            $mode,
        );

        $legs = collect($route['legs'])->map(fn (array $leg, int $index): array => $leg + [
            'from' => $stops[$index]->attraction->name,
            'to' => $stops[$index + 1]->attraction->name,
        ]);

        return [
            'day_number' => $day->day_number,
            'date' => $day->date?->toDateString(),
            'stops' => $stops->map(fn (ItineraryItem $item): array => [
                'id' => $item->attraction_id,
                'name' => $item->attraction->name,
                'latitude' => $item->attraction->latitude,
                'longitude' => $item->attraction->longitude,
                'block' => $item->block,
            ])->all(),
            'legs' => $legs->all(),
            'total_km' => round($legs->sum('distance_km'), 1),
            'total_minutes' => (int) $legs->sum('minutes'),
            'source' => $route['source'],
        ];
    }
}
