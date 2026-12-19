<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTripRequest;
use App\Http\Requests\UpdateTripRequest;
use App\Models\Trip;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * R1: create, view, edit, duplicate, archive and delete trips.
 */
class TripController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $trips = $request->user()->trips()
            ->with('stops.destination:id,name,country')
            ->withCount('itineraryDays')
            ->when(
                $request->boolean('archived'),
                fn ($query) => $query->whereNotNull('archived_at'),
                fn ($query) => $query->whereNull('archived_at'),
            )
            ->orderByRaw('start_date asc nulls last')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Trip $trip): array => $this->payload($trip));

        return response()->json($trips);
    }

    public function store(StoreTripRequest $request): JsonResponse
    {
        $data = $request->validated();

        $trip = DB::transaction(function () use ($request, $data): Trip {
            $trip = $request->user()->trips()->create($data);
            $trip->replaceStops($data['destination_ids']);

            return $trip;
        });

        return response()->json($this->payload($trip), 201);
    }

    public function show(Trip $trip): JsonResponse
    {
        Gate::authorize('manage', $trip);

        return response()->json($this->payload($trip));
    }

    public function update(UpdateTripRequest $request, Trip $trip): JsonResponse
    {
        Gate::authorize('manage', $trip);

        $data = $request->validated();

        DB::transaction(function () use ($trip, $data): void {
            $trip->update($data);
            $trip->replaceStops($data['destination_ids']);
        });

        return response()->json($this->payload($trip->refresh()));
    }

    /**
     * A copy with the same stops and travelers. Dates and the itinerary are not copied,
     * so the copy starts in "planning" and is ready for new dates.
     */
    public function duplicate(Trip $trip): JsonResponse
    {
        Gate::authorize('manage', $trip);

        $copy = DB::transaction(function () use ($trip): Trip {
            $copy = $trip->user->trips()->create([
                'title' => 'Copy of '.$trip->title,
                'travelers' => $trip->travelers,
            ]);
            $copy->replaceStops($trip->stops()->pluck('destination_id')->all());

            return $copy;
        });

        return response()->json($this->payload($copy), 201);
    }

    /**
     * Permanently removes the trip together with its stops and itinerary.
     */
    public function destroy(Trip $trip): JsonResponse
    {
        Gate::authorize('manage', $trip);

        $trip->delete();

        return response()->json(['message' => 'Trip deleted']);
    }

    public function archive(Trip $trip): JsonResponse
    {
        Gate::authorize('manage', $trip);

        $trip->forceFill(['archived_at' => now()])->save();

        return response()->json($this->payload($trip));
    }

    public function restore(Trip $trip): JsonResponse
    {
        Gate::authorize('manage', $trip);

        $trip->forceFill(['archived_at' => null])->save();

        return response()->json($this->payload($trip));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Trip $trip): array
    {
        $trip->loadMissing('stops.destination:id,name,country');

        return [
            'id' => $trip->id,
            'title' => $trip->title,
            'start_date' => $trip->start_date?->toDateString(),
            'end_date' => $trip->end_date?->toDateString(),
            'travelers' => $trip->travelers,
            'status' => $trip->status(),
            'day_count' => $trip->dayCount(),
            'archived' => $trip->archived_at !== null,
            'destinations' => $trip->stops->map(fn ($stop): array => [
                'id' => $stop->destination->id,
                'name' => $stop->destination->name,
                'country' => $stop->destination->country,
            ])->values()->all(),
            'has_itinerary' => ($trip->itinerary_days_count ?? $trip->itineraryDays()->count()) > 0,
        ];
    }
}
