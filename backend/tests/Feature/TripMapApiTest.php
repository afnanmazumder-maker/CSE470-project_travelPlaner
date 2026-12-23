<?php

namespace Tests\Feature;

use App\Models\Accommodation;
use App\Models\Attraction;
use App\Models\Destination;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\DestinationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TripMapApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Trip $trip;

    private Destination $paris;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.openrouteservice.key' => null]);

        $this->seed(DestinationSeeder::class);
        $this->user = User::factory()->create();
        $this->paris = Destination::where('name', 'Paris')->firstOrFail();
        Sanctum::actingAs($this->user);

        $this->trip = $this->user->trips()->create([
            'title' => 'Paris', 'start_date' => now()->addDays(10)->toDateString(),
            'end_date' => now()->addDays(11)->toDateString(), 'travelers' => 2,
        ]);
        $this->trip->replaceStops([$this->paris->id]);

        // Day 1: Eiffel Tower in the afternoon is added first, to prove stops are sorted by time of day.
        $this->plan(1, 'afternoon', 'Eiffel Tower');
        $this->plan(1, 'morning', 'Louvre Museum');
        $this->plan(2, 'morning', 'Notre-Dame Cathedral');
    }

    private function plan(int $dayNumber, string $block, string $attractionName): void
    {
        $day = $this->trip->itineraryDays()->firstOrCreate(
            ['day_number' => $dayNumber],
            ['date' => now()->addDays(9 + $dayNumber)->toDateString()],
        );
        $day->items()->create([
            'attraction_id' => Attraction::where('name', $attractionName)->firstOrFail()->id,
            'block' => $block,
            'position' => 0,
        ]);
    }

    private function map(string $query = ''): \Illuminate\Testing\TestResponse
    {
        return $this->getJson("/api/my-trips/{$this->trip->id}/map{$query}");
    }

    public function test_the_map_requires_login(): void
    {
        $this->app['auth']->forgetGuards();

        $this->map()->assertUnauthorized();
    }

    public function test_only_the_owner_can_see_the_map(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->map()->assertForbidden();
    }

    public function test_each_day_lists_its_stops_in_time_order_with_estimated_travel_times(): void
    {
        $this->map()
            ->assertOk()
            ->assertJsonPath('mode', 'walking')
            ->assertJsonPath('estimated', true)
            ->assertJsonCount(2, 'days')
            ->assertJsonPath('days.0.day_number', 1)
            ->assertJsonPath('days.0.stops.0.name', 'Louvre Museum')
            ->assertJsonPath('days.0.stops.1.name', 'Eiffel Tower')
            ->assertJsonCount(1, 'days.0.legs')
            ->assertJsonPath('days.0.legs.0.from', 'Louvre Museum')
            ->assertJsonPath('days.0.legs.0.to', 'Eiffel Tower')
            ->assertJsonPath('days.0.source', 'estimate')
            // A day with one stop has nothing to travel between.
            ->assertJsonCount(0, 'days.1.legs')
            ->assertJsonPath('days.1.total_minutes', 0);
    }

    public function test_driving_is_faster_than_walking(): void
    {
        $walking = $this->map('?mode=walking')->json('days.0.total_minutes');
        $driving = $this->map('?mode=driving')->json('days.0.total_minutes');

        $this->assertGreaterThan($driving, $walking);
    }

    public function test_an_unknown_travel_mode_is_rejected(): void
    {
        $this->map('?mode=teleport')->assertUnprocessable()->assertJsonValidationErrors(['mode']);
    }

    public function test_places_are_the_attractions_not_yet_in_the_itinerary_and_food_spots_are_marked(): void
    {
        $response = $this->map()->assertOk();
        $places = collect($response->json('places'));

        $this->assertFalse($places->contains('name', 'Louvre Museum'));
        $this->assertTrue($places->contains('name', 'Luxembourg Gardens'));
        $this->assertTrue($places->firstWhere('name', 'Le Marais')['is_food']);
        $this->assertFalse($places->firstWhere('name', 'Luxembourg Gardens')['is_food']);
    }

    public function test_hotels_are_only_those_of_the_trip_destinations(): void
    {
        $rome = Destination::where('name', 'Rome')->firstOrFail();
        $stay = fn (Destination $destination, string $name) => Accommodation::create([
            'destination_id' => $destination->id, 'name' => $name, 'property_type' => 'hotel',
            'price_per_night' => 120, 'rating' => 4.5, 'latitude' => $destination->latitude,
            'longitude' => $destination->longitude, 'address' => '1 Main St', 'amenities' => ['wifi'],
        ]);
        $stay($this->paris, 'Hotel Paris');
        $stay($rome, 'Hotel Roma');

        $this->map()
            ->assertOk()
            ->assertJsonCount(1, 'hotels')
            ->assertJsonPath('hotels.0.name', 'Hotel Paris');
    }

    public function test_saving_a_place_to_a_day_puts_it_on_that_days_route(): void
    {
        $gardens = Attraction::where('name', 'Luxembourg Gardens')->firstOrFail();

        $this->postJson("/api/my-trips/{$this->trip->id}/itinerary/items", [
            'attraction_id' => $gardens->id, 'day_number' => 2, 'block' => 'afternoon',
        ])->assertCreated();

        $response = $this->map()->assertOk()->assertJsonCount(2, 'days.1.stops')->assertJsonCount(1, 'days.1.legs');

        $this->assertFalse(collect($response->json('places'))->contains('name', 'Luxembourg Gardens'));
    }

    public function test_openrouteservice_times_are_used_when_a_key_is_set(): void
    {
        config(['services.openrouteservice.key' => 'test-key']);
        Http::fake(['*openrouteservice.org/*' => Http::response([
            'routes' => [['segments' => [['distance' => 1500, 'duration' => 1200]]]],
        ])]);

        $this->map('?mode=cycling')
            ->assertOk()
            ->assertJsonPath('estimated', false)
            ->assertJsonPath('days.0.source', 'openrouteservice')
            ->assertJsonPath('days.0.legs.0.distance_km', 1.5)
            ->assertJsonPath('days.0.legs.0.minutes', 20)
            ->assertJsonPath('days.0.total_minutes', 20);

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/v2/directions/cycling-regular')
            && $request->hasHeader('Authorization', 'test-key'));
    }

    public function test_it_falls_back_to_estimates_when_openrouteservice_fails(): void
    {
        config(['services.openrouteservice.key' => 'test-key']);
        Http::fake(['*openrouteservice.org/*' => Http::response(['error' => 'down'], 500)]);

        $this->map()
            ->assertOk()
            ->assertJsonPath('estimated', true)
            ->assertJsonPath('days.0.source', 'estimate');
    }
}
