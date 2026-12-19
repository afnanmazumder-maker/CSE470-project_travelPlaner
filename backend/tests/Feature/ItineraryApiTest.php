<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\Destination;
use App\Models\ItineraryItem;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\DestinationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ItineraryApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Trip $trip;

    private Destination $paris;

    private Destination $rome;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DestinationSeeder::class);
        $this->user = User::factory()->create();
        $this->paris = Destination::where('name', 'Paris')->firstOrFail();
        $this->rome = Destination::where('name', 'Rome')->firstOrFail();
        Sanctum::actingAs($this->user);

        $this->trip = $this->makeTrip('Europe tour', 4, [$this->paris, $this->rome]);
    }

    /**
     * @param  list<Destination>  $destinations
     */
    private function makeTrip(string $title, int $days, array $destinations): Trip
    {
        $trip = $this->user->trips()->create([
            'title' => $title,
            'start_date' => now()->addDays(10)->toDateString(),
            'end_date' => now()->addDays(9 + $days)->toDateString(),
            'travelers' => 2,
        ]);
        $trip->replaceStops(array_map(fn (Destination $d): int => $d->id, $destinations));

        return $trip;
    }

    /** The AI service stand-in: spreads the attractions it receives over the days, all in the morning. */
    private function fakeAiService(): void
    {
        Http::fake([
            '*/itinerary' => function (Request $request) {
                $days = [];
                for ($day = 1; $day <= $request['num_days']; $day++) {
                    $days[] = ['day' => $day, 'morning' => [], 'afternoon' => [], 'evening' => [], 'distance_km' => 0];
                }
                foreach ($request['attractions'] as $index => $attraction) {
                    $days[$index % count($days)]['morning'][] = $attraction;
                }

                return Http::response(['days' => $days]);
            },
        ]);
    }

    private function generate(array $body = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson("/api/my-trips/{$this->trip->id}/itinerary/generate", $body);
    }

    public function test_generate_builds_one_day_per_trip_date_and_splits_days_between_stops(): void
    {
        $this->fakeAiService();

        $response = $this->generate(['pace' => 'relaxed'])
            ->assertOk()
            ->assertJsonPath('ai_service_available', true)
            ->assertJsonCount(4, 'days')
            ->assertJsonPath('days.0.day_number', 1)
            ->assertJsonPath('days.0.date', $this->trip->start_date->toDateString());

        // Days 1-2 are Paris, days 3-4 are Rome.
        $destinationOf = fn (int $day) => $response->json("days.{$day}.morning.0.destination");
        $this->assertSame('Paris', $destinationOf(0));
        $this->assertSame('Rome', $destinationOf(2));

        // Relaxed pace: at most 3 attractions a day.
        foreach ($response->json('days') as $day) {
            $this->assertLessThanOrEqual(3, count($day['morning']) + count($day['afternoon']) + count($day['evening']));
        }
    }

    public function test_packed_pace_puts_more_stops_in_a_day_than_relaxed(): void
    {
        $this->fakeAiService();
        // Each seeded destination has 12 attractions, so one day shows the pace limit: 3 relaxed, 5 moderate, 7 packed.
        $this->trip = $this->makeTrip('One day in Paris', 1, [$this->paris]);

        $count = fn (array $days) => collect($days)->sum(fn ($d) => count($d['morning']) + count($d['afternoon']) + count($d['evening']));

        $this->assertSame(3, $count($this->generate(['pace' => 'relaxed'])->json('days')));
        $this->assertSame(5, $count($this->generate(['pace' => 'moderate'])->json('days')));
        $this->assertSame(7, $count($this->generate(['pace' => 'packed'])->json('days')));
    }

    public function test_a_slower_pace_spreads_the_same_places_over_more_days(): void
    {
        $this->fakeAiService();
        $this->trip = $this->makeTrip('Two weeks in Paris', 13, [$this->paris]);

        $busyDays = fn (string $pace) => collect($this->generate(['pace' => $pace])->assertOk()->assertJsonCount(13, 'days')->json('days'))
            ->filter(fn ($d) => count($d['morning']) + count($d['afternoon']) + count($d['evening']) > 0)
            ->pluck('day_number')
            ->all();

        // Paris has 12 attractions: 3 a day needs 4 days, 5 a day needs 3, 7 a day needs 2.
        // The days a pace does not need stay free, at the end of the stop's days.
        $this->assertSame([1, 2, 3, 4], $busyDays('relaxed'));
        $this->assertSame([1, 2, 3], $busyDays('moderate'));
        $this->assertSame([1, 2], $busyDays('packed'));
    }

    public function test_the_ai_service_is_asked_for_the_days_the_pace_needs_with_an_even_cap(): void
    {
        $this->fakeAiService();
        $this->trip = $this->makeTrip('Two weeks in Paris', 13, [$this->paris]);

        $this->generate(['pace' => 'moderate'])->assertOk();

        Http::assertSent(fn (Request $request) => $request['num_days'] === 3
            && $request['max_per_day'] === 4
            && count($request['attractions']) === 12);
    }

    public function test_without_the_ai_service_days_still_follow_the_pace_and_use_every_time_of_day(): void
    {
        Http::fake(['*/itinerary' => Http::response([], 500)]);
        $this->trip = $this->makeTrip('Two weeks in Paris', 13, [$this->paris]);

        $days = $this->generate(['pace' => 'relaxed'])->assertOk()->json('days');

        foreach ($days as $day) {
            $this->assertLessThanOrEqual(3, count($day['morning']) + count($day['afternoon']) + count($day['evening']));
        }

        // Three stops in a day go one to the morning, one to the afternoon and one to the evening.
        $this->assertCount(1, $days[0]['morning']);
        $this->assertCount(1, $days[0]['afternoon']);
        $this->assertCount(1, $days[0]['evening']);
    }

    public function test_generate_replaces_the_previous_itinerary(): void
    {
        $this->fakeAiService();

        $this->generate()->assertOk();
        $this->generate()->assertOk();

        $this->assertDatabaseCount('itinerary_days', 4);
    }

    public function test_generate_needs_trip_dates(): void
    {
        $this->fakeAiService();
        $this->trip->update(['start_date' => null, 'end_date' => null]);

        $this->generate()->assertUnprocessable()->assertJsonValidationErrors('start_date');
    }

    public function test_generate_refuses_trips_longer_than_thirty_days(): void
    {
        $this->trip->update(['end_date' => now()->addDays(60)->toDateString()]);

        $this->generate()->assertUnprocessable()->assertJsonValidationErrors('end_date');
    }

    public function test_generate_still_works_when_the_ai_service_is_down(): void
    {
        Http::fake(['*/itinerary' => Http::response([], 500)]);

        $this->generate()
            ->assertOk()
            ->assertJsonPath('ai_service_available', false)
            ->assertJsonCount(4, 'days');

        $this->assertGreaterThan(0, ItineraryItem::count());
    }

    public function test_show_returns_the_saved_itinerary_and_addable_attractions(): void
    {
        $this->fakeAiService();
        $this->generate()->assertOk();

        $this->getJson("/api/my-trips/{$this->trip->id}/itinerary")
            ->assertOk()
            ->assertJsonCount(4, 'days')
            ->assertJsonPath('stale', false)
            ->assertJsonStructure(['days' => [['id', 'day_number', 'date', 'distance_km', 'morning', 'afternoon', 'evening']], 'attractions' => [['id', 'name', 'destination']]]);
    }

    public function test_itinerary_is_stale_when_the_trip_length_changes(): void
    {
        $this->fakeAiService();
        $this->generate()->assertOk();

        $this->trip->update(['end_date' => now()->addDays(20)->toDateString()]);

        $this->getJson("/api/my-trips/{$this->trip->id}/itinerary")->assertJsonPath('stale', true);
    }

    public function test_regenerating_a_day_keeps_its_stops(): void
    {
        $this->fakeAiService();
        $this->generate(['pace' => 'moderate'])->assertOk();
        $day = $this->trip->itineraryDays()->where('day_number', 1)->firstOrFail();
        $before = $day->items()->pluck('attraction_id')->sort()->values()->all();

        $this->postJson("/api/my-trips/{$this->trip->id}/itinerary/days/1/regenerate")
            ->assertOk()
            ->assertJsonPath('ai_service_available', true);

        $this->assertSame($before, $day->items()->pluck('attraction_id')->sort()->values()->all());
    }

    public function test_stops_can_be_added_moved_and_removed_by_hand(): void
    {
        $this->fakeAiService();
        $this->generate(['pace' => 'relaxed'])->assertOk();
        $louvre = Attraction::where('name', 'Louvre Museum')->firstOrFail();
        $base = "/api/my-trips/{$this->trip->id}/itinerary";

        $this->postJson("{$base}/items", ['attraction_id' => $louvre->id, 'day_number' => 2, 'block' => 'evening'])
            ->assertCreated()
            ->assertJsonPath('days.1.evening.0.name', 'Louvre Museum');

        $item = ItineraryItem::where('attraction_id', $louvre->id)->where('block', 'evening')->firstOrFail();

        $this->patchJson("{$base}/items/{$item->id}", ['day_number' => 1, 'block' => 'afternoon'])
            ->assertOk()
            ->assertJsonPath('days.0.afternoon.0.name', 'Louvre Museum');

        $this->deleteJson("{$base}/items/{$item->id}")->assertOk();
        $this->assertDatabaseMissing('itinerary_items', ['id' => $item->id]);
    }

    public function test_cannot_add_an_attraction_from_a_destination_outside_the_trip(): void
    {
        $this->fakeAiService();
        $this->generate()->assertOk();
        $tokyoSight = Attraction::whereHas('destination', fn ($q) => $q->where('name', 'Tokyo'))->firstOrFail();

        $this->postJson("/api/my-trips/{$this->trip->id}/itinerary/items", [
            'attraction_id' => $tokyoSight->id, 'day_number' => 1, 'block' => 'morning',
        ])->assertUnprocessable()->assertJsonValidationErrors('attraction_id');
    }

    public function test_cannot_move_a_stop_to_a_day_that_does_not_exist(): void
    {
        $this->fakeAiService();
        $this->generate()->assertOk();
        $item = ItineraryItem::firstOrFail();

        $this->patchJson("/api/my-trips/{$this->trip->id}/itinerary/items/{$item->id}", ['day_number' => 9, 'block' => 'morning'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('day_number');
    }

    public function test_other_users_cannot_use_the_itinerary(): void
    {
        $this->fakeAiService();
        $this->generate()->assertOk();
        $item = ItineraryItem::firstOrFail();
        Sanctum::actingAs(User::factory()->create());

        $base = "/api/my-trips/{$this->trip->id}/itinerary";
        $this->getJson($base)->assertForbidden();
        $this->postJson("{$base}/generate")->assertForbidden();
        $this->deleteJson("{$base}/items/{$item->id}")->assertForbidden();
    }

    public function test_an_item_from_another_trip_is_not_found(): void
    {
        $this->fakeAiService();
        $this->generate()->assertOk();
        $other = $this->makeTrip('Rome weekend', 2, [$this->rome]);
        $item = ItineraryItem::firstOrFail();

        $this->deleteJson("/api/my-trips/{$other->id}/itinerary/items/{$item->id}")->assertNotFound();
    }
}
