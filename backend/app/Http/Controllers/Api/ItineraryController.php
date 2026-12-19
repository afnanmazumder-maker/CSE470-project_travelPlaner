<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\GenerateItineraryRequest;
use App\Http\Requests\MoveItineraryItemRequest;
use App\Http\Requests\StoreItineraryItemRequest;
use App\Models\ItineraryItem;
use App\Models\Trip;
use App\Services\ItineraryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * R5: the smart itinerary for a trip. The whole trip or a single day can be regenerated,
 * and every stop can be moved, added or removed by hand.
 */
class ItineraryController extends Controller
{
    public function __construct(private ItineraryService $itineraries) {}

    public function show(Trip $trip): JsonResponse
    {
        Gate::authorize('manage', $trip);

        return response()->json($this->itineraries->present($trip));
    }

    public function generate(GenerateItineraryRequest $request, Trip $trip): JsonResponse
    {
        Gate::authorize('manage', $trip);

        $user = $request->user();
        $pace = $request->validated('pace')
            ?? (in_array($user->profile?->pace, config('voyenta.paces'), true) ? $user->profile->pace : 'moderate');

        $aiUsed = $this->itineraries->generate($trip, $user, $pace);

        return response()->json($this->itineraries->present($trip) + ['ai_service_available' => $aiUsed]);
    }

    public function regenerateDay(Trip $trip, int $dayNumber): JsonResponse
    {
        Gate::authorize('manage', $trip);

        $day = $trip->itineraryDays()->where('day_number', $dayNumber)->firstOrFail();
        $aiUsed = $this->itineraries->regenerateDay($day);

        return response()->json($this->itineraries->present($trip) + ['ai_service_available' => $aiUsed]);
    }

    public function storeItem(StoreItineraryItemRequest $request, Trip $trip): JsonResponse
    {
        Gate::authorize('manage', $trip);

        $data = $request->validated();
        $this->itineraries->addItem($trip, $data['attraction_id'], $data['day_number'], $data['block']);

        return response()->json($this->itineraries->present($trip), 201);
    }

    public function moveItem(MoveItineraryItemRequest $request, Trip $trip, ItineraryItem $item): JsonResponse
    {
        Gate::authorize('manage', $trip);
        $this->ensureItemBelongsTo($trip, $item);

        $data = $request->validated();
        $this->itineraries->moveItem($trip, $item, $data['day_number'], $data['block']);

        return response()->json($this->itineraries->present($trip));
    }

    public function destroyItem(Trip $trip, ItineraryItem $item): JsonResponse
    {
        Gate::authorize('manage', $trip);
        $this->ensureItemBelongsTo($trip, $item);

        $this->itineraries->removeItem($item);

        return response()->json($this->itineraries->present($trip));
    }

    private function ensureItemBelongsTo(Trip $trip, ItineraryItem $item): void
    {
        abort_unless($item->day->trip_id === $trip->id, 404);
    }
}
