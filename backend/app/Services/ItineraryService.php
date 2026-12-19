<?php

namespace App\Services;

use App\Models\Attraction;
use App\Models\ItineraryDay;
use App\Models\ItineraryItem;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * R5: builds a day-by-day itinerary for a trip.
 *
 * Days are shared out between the trip's stops and the best attractions of each stop are chosen
 * (popularity plus the traveler's interests). The pace then decides how full a day is: relaxed
 * plans 3 stops a day, moderate 5, packed 7. A stop only uses as many days as it needs at that
 * pace (the rest of its days stay free), so a slower pace spreads the same places over more days
 * and a packed pace fits them into fewer. The AI service groups each day's stops by location,
 * keeps every day within its share, and orders them. If the AI service is down, attractions are
 * simply spread over the days so the traveler still gets a plan to edit.
 */
class ItineraryService
{
    /** Attractions per day for each pace. */
    public const PER_DAY = ['relaxed' => 3, 'moderate' => 5, 'packed' => 7];

    private const MAX_DAYS = 30;

    public function __construct(private AiService $ai) {}

    /**
     * Build the whole itinerary again from scratch. Returns whether the AI service was used.
     */
    public function generate(Trip $trip, User $user, string $pace): bool
    {
        $dayCount = $trip->dayCount();

        if ($dayCount === null) {
            throw ValidationException::withMessages([
                'start_date' => ['Add start and end dates to this trip before generating an itinerary.'],
            ]);
        }

        if ($dayCount > self::MAX_DAYS) {
            throw ValidationException::withMessages([
                'end_date' => ['Itineraries cover up to '.self::MAX_DAYS.' days. Shorten the trip dates.'],
            ]);
        }

        $trip->load('stops.destination.attractions');

        $weights = $user->interestWeights()->pluck('weight', 'tag')->all();
        $perDay = self::PER_DAY[$pace] ?? self::PER_DAY['moderate'];
        $allocation = $this->allocateDays($trip->stops->count(), $dayCount);

        $layout = [];
        $offset = 0;
        $aiUsed = true;

        foreach ($trip->stops as $index => $stop) {
            $days = $allocation[$index];

            if ($days === 0) {
                continue;
            }

            $chosen = $this->pickAttractions($stop->destination->attractions, $weights, $days * $perDay);

            if ($chosen->isNotEmpty()) {
                // As many days as the pace needs for these places, never more than this stop's share.
                $usedDays = min($days, max(1, (int) ceil($chosen->count() / $perDay)));
                [$stopDays, $used] = $this->layoutDays($chosen, $usedDays);
                $aiUsed = $aiUsed && $used;

                foreach ($stopDays as $dayIndex => $blocks) {
                    $layout[$offset + $dayIndex + 1] = $blocks;
                }
            }

            $offset += $days;
        }

        DB::transaction(function () use ($trip, $dayCount, $layout): void {
            $trip->itineraryDays()->delete();

            for ($number = 1; $number <= $dayCount; $number++) {
                $day = $trip->itineraryDays()->create([
                    'day_number' => $number,
                    'date' => $trip->start_date->copy()->addDays($number - 1),
                ]);

                $this->storeBlocks($day, $layout[$number] ?? []);
                $this->refreshDistance($day);
            }
        });

        return $aiUsed;
    }

    /**
     * Re-order one day's stops and rebalance its morning, afternoon and evening blocks.
     * Uses whatever is in the day now, so hand edits are kept.
     */
    public function regenerateDay(ItineraryDay $day): bool
    {
        $attractions = $day->items()->with('attraction')->get()->pluck('attraction')->values();
        [$layouts, $aiUsed] = $this->layoutDays($attractions, 1);

        DB::transaction(function () use ($day, $layouts): void {
            $day->items()->delete();
            $this->storeBlocks($day, $layouts[0] ?? []);
            $this->refreshDistance($day);
        });

        return $aiUsed;
    }

    public function addItem(Trip $trip, int $attractionId, int $dayNumber, string $block): void
    {
        $day = $this->dayOf($trip, $dayNumber);
        $attraction = Attraction::findOrFail($attractionId);

        if (! $trip->stops()->where('destination_id', $attraction->destination_id)->exists()) {
            throw ValidationException::withMessages([
                'attraction_id' => ['That attraction is not in one of this trip\'s destinations.'],
            ]);
        }

        $day->items()->create([
            'attraction_id' => $attraction->id,
            'block' => $block,
            'position' => $this->nextPosition($day, $block),
        ]);

        $this->refreshDistance($day);
    }

    public function moveItem(Trip $trip, ItineraryItem $item, int $dayNumber, string $block): void
    {
        $from = $item->day;
        $to = $this->dayOf($trip, $dayNumber);

        $item->update([
            'itinerary_day_id' => $to->id,
            'block' => $block,
            'position' => $this->nextPosition($to, $block),
        ]);

        $this->refreshDistance($from);

        if ($to->id !== $from->id) {
            $this->refreshDistance($to);
        }
    }

    public function removeItem(ItineraryItem $item): void
    {
        $day = $item->day;
        $item->delete();
        $this->refreshDistance($day);
    }

    /**
     * The itinerary as the React board shows it.
     *
     * @return array<string, mixed>
     */
    public function present(Trip $trip): array
    {
        $trip->load('stops.destination.attractions:id,destination_id,name');

        $days = $trip->itineraryDays()
            ->with('items.attraction:id,destination_id,name,tags', 'items.attraction.destination:id,name')
            ->get();

        $dayCount = $trip->dayCount();
        $stopIds = $trip->stops->pluck('destination_id');

        $stale = $days->isNotEmpty() && (
            $days->count() !== $dayCount
            || $days->flatMap->items->contains(fn (ItineraryItem $item): bool => ! $stopIds->contains($item->attraction->destination_id))
        );

        return [
            'days' => $days->map(fn (ItineraryDay $day): array => [
                'id' => $day->id,
                'day_number' => $day->day_number,
                'date' => $day->date?->toDateString(),
                'distance_km' => $day->distance_km,
                ...collect(ItineraryItem::BLOCKS)->mapWithKeys(fn (string $block): array => [
                    $block => $day->items->where('block', $block)->map(fn (ItineraryItem $item): array => [
                        'id' => $item->id,
                        'attraction_id' => $item->attraction_id,
                        'name' => $item->attraction->name,
                        'tags' => $item->attraction->tags,
                        'destination' => $item->attraction->destination?->name,
                    ])->values()->all(),
                ])->all(),
            ])->values()->all(),
            'attractions' => $trip->stops->flatMap(fn ($stop) => $stop->destination->attractions->map(fn (Attraction $a): array => [
                'id' => $a->id,
                'name' => $a->name,
                'destination' => $stop->destination->name,
            ]))->values()->all(),
            'stale' => $stale,
        ];
    }

    /**
     * Share the trip's days between its stops, as evenly as possible (earlier stops get the extra day).
     * If there are more stops than days, only the first stops get a day.
     *
     * @return list<int>
     */
    private function allocateDays(int $stops, int $days): array
    {
        $base = intdiv($days, $stops);
        $extra = $days % $stops;

        return array_map(fn (int $index): int => $base + ($index < $extra ? 1 : 0), range(0, $stops - 1));
    }

    /**
     * @param  Collection<int, Attraction>  $attractions
     * @param  array<string, mixed>  $weights
     * @return Collection<int, Attraction>
     */
    private function pickAttractions(Collection $attractions, array $weights, int $limit): Collection
    {
        return $attractions
            ->sortByDesc(fn (Attraction $attraction): float => $attraction->popularity
                + 0.5 * collect($attraction->tags)->sum(fn (string $tag): float => (float) ($weights[$tag] ?? 0)))
            ->take($limit)
            ->values();
    }

    /**
     * @param  Collection<int, Attraction>  $attractions
     * @return array{0: list<array<string, list<int>>>, 1: bool} one entry per day with attraction ids per block, and whether the AI service answered
     */
    private function layoutDays(Collection $attractions, int $days): array
    {
        if ($attractions->isEmpty()) {
            return [[], true];
        }

        $result = $this->ai->itinerary(
            $attractions->map(fn (Attraction $a): array => [
                'id' => $a->id,
                'name' => $a->name,
                'latitude' => $a->latitude,
                'longitude' => $a->longitude,
            ])->values()->all(),
            $days,
            (int) ceil($attractions->count() / $days), // an even share of stops per day
        );

        if ($result !== null) {
            return [
                collect($result['days'])->map(fn (array $day): array => collect(ItineraryItem::BLOCKS)
                    ->mapWithKeys(fn (string $block): array => [$block => collect($day[$block] ?? [])->pluck('id')->all()])
                    ->all())->all(),
                true,
            ];
        }

        $groups = array_fill(0, $days, []);
        foreach ($attractions->sortBy('id')->values() as $index => $attraction) {
            $groups[$index % $days][] = $attraction->id;
        }

        return [array_map(fn (array $ids): array => $this->splitIntoBlocks($ids), $groups), false];
    }

    /**
     * @param  list<int>  $ids
     * @return array<string, list<int>>
     */
    private function splitIntoBlocks(array $ids): array
    {
        $base = intdiv(count($ids), 3);
        $extra = count($ids) % 3;
        $morning = $base + ($extra > 0 ? 1 : 0);
        $afternoon = $base + ($extra > 1 ? 1 : 0);

        return [
            'morning' => array_slice($ids, 0, $morning),
            'afternoon' => array_slice($ids, $morning, $afternoon),
            'evening' => array_slice($ids, $morning + $afternoon),
        ];
    }

    /**
     * @param  array<string, list<int>>  $blocks
     */
    private function storeBlocks(ItineraryDay $day, array $blocks): void
    {
        foreach (ItineraryItem::BLOCKS as $block) {
            foreach ($blocks[$block] ?? [] as $position => $attractionId) {
                $day->items()->create(['attraction_id' => $attractionId, 'block' => $block, 'position' => $position]);
            }
        }
    }

    private function dayOf(Trip $trip, int $dayNumber): ItineraryDay
    {
        $day = $trip->itineraryDays()->where('day_number', $dayNumber)->first();

        if ($day === null) {
            throw ValidationException::withMessages(['day_number' => ['That day is not part of this itinerary.']]);
        }

        return $day;
    }

    private function nextPosition(ItineraryDay $day, string $block): int
    {
        $last = $day->items()->where('block', $block)->max('position');

        return $last === null ? 0 : $last + 1;
    }

    /**
     * Travel distance of the day: straight-line kilometres between consecutive stops, in visiting order.
     */
    private function refreshDistance(ItineraryDay $day): void
    {
        $stops = $day->items()->with('attraction')->get()
            ->sortBy(fn (ItineraryItem $item): int => array_search($item->block, ItineraryItem::BLOCKS, true) * 10000 + $item->position)
            ->pluck('attraction')
            ->values();

        $km = 0.0;
        for ($i = 1; $i < $stops->count(); $i++) {
            $km += $this->kilometres($stops[$i - 1], $stops[$i]);
        }

        $day->update(['distance_km' => round($km, 2)]);
    }

    private function kilometres(Attraction $a, Attraction $b): float
    {
        $lat1 = deg2rad($a->latitude);
        $lat2 = deg2rad($b->latitude);
        $deltaLat = $lat2 - $lat1;
        $deltaLon = deg2rad($b->longitude - $a->longitude);

        $h = sin($deltaLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($deltaLon / 2) ** 2;

        return 2 * 6371.0 * asin(sqrt($h));
    }
}
