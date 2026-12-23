<?php

namespace Tests\Feature;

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

class TripWeatherApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Destination $paris;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed(DestinationSeeder::class);
        $this->user = User::factory()->create();
        $this->paris = Destination::where('name', 'Paris')->firstOrFail();
        Sanctum::actingAs($this->user);
    }

    private function makeTrip(?int $startsInDays, int $days = 3): Trip
    {
        $trip = $this->user->trips()->create([
            'title' => 'Paris',
            'start_date' => $startsInDays === null ? null : now()->addDays($startsInDays)->toDateString(),
            'end_date' => $startsInDays === null ? null : now()->addDays($startsInDays + $days - 1)->toDateString(),
            'travelers' => 1,
        ]);
        $trip->replaceStops([$this->paris->id]);

        return $trip;
    }

    private function weather(Trip $trip): \Illuminate\Testing\TestResponse
    {
        return $this->getJson("/api/my-trips/{$trip->id}/weather");
    }

    /**
     * Open-Meteo's "daily" answer. $days is a list of [date, max, min, rain mm, weather code].
     *
     * @param  list<array{0: string, 1: float, 2: float, 3: float, 4: int}>  $days
     */
    private function openMeteo(array $days): array
    {
        return ['daily' => [
            'time' => array_column($days, 0),
            'temperature_2m_max' => array_column($days, 1),
            'temperature_2m_min' => array_column($days, 2),
            'precipitation_sum' => array_column($days, 3),
            'weather_code' => array_column($days, 4),
        ]];
    }

    /** Every day of last year, with April to June mild and dry and the rest cold and wet. */
    private function lastYear(): array
    {
        $year = now()->year - 1;
        $days = [];

        for ($i = 0; $i < 365; $i++) {
            $date = date('Y-m-d', strtotime("{$year}-01-01 +{$i} days"));
            $mild = in_array((int) substr($date, 5, 2), [4, 5, 6], true);
            $days[] = [$date, $mild ? 25.0 : 5.0, $mild ? 17.0 : 0.0, $mild ? 0.0 : 3.0, 1];
        }

        return $this->openMeteo($days);
    }

    /** The archive answer must be matched before the forecast one: its host name ends with the forecast host. */
    private function fakeOpenMeteo(array $forecast): void
    {
        Http::fake([
            '*archive-api.open-meteo.com/*' => Http::response($this->lastYear()),
            '*api.open-meteo.com/*' => Http::response($forecast),
        ]);
    }

    public function test_weather_requires_login(): void
    {
        $trip = $this->makeTrip(2);
        $this->app['auth']->forgetGuards();

        $this->weather($trip)->assertUnauthorized();
    }

    public function test_only_the_owner_can_see_the_weather(): void
    {
        $trip = $this->makeTrip(2);
        Sanctum::actingAs(User::factory()->create());

        $this->weather($trip)->assertForbidden();
    }

    public function test_a_trip_without_dates_has_no_weather(): void
    {
        Http::fake();

        $this->weather($this->makeTrip(null))
            ->assertOk()
            ->assertExactJson(['days' => [], 'destinations' => [], 'unavailable' => false]);

        Http::assertNothingSent();
    }

    public function test_days_in_the_next_two_weeks_get_a_forecast_and_bad_days_are_flagged(): void
    {
        $trip = $this->makeTrip(2);
        $dates = [now()->addDays(2)->toDateString(), now()->addDays(3)->toDateString(), now()->addDays(4)->toDateString()];
        $this->fakeOpenMeteo($this->openMeteo([
            [$dates[0], 22.0, 14.0, 0.0, 1],
            [$dates[1], 18.0, 12.0, 14.0, 63],
            [$dates[2], 21.0, 13.0, 1.0, 2],
        ]));

        $this->weather($trip)
            ->assertOk()
            ->assertJsonPath('unavailable', false)
            ->assertJsonCount(3, 'days')
            ->assertJsonPath('days.0.source', 'forecast')
            ->assertJsonPath('days.0.destination', 'Paris')
            ->assertJsonPath('days.0.temp_max', 22.0)
            ->assertJsonPath('days.0.bad_weather', false)
            ->assertJsonPath('days.1.bad_weather', true)
            ->assertJsonPath('days.1.summary', 'Rain')
            ->assertJsonPath('days.1.reasons.0', 'Rain (14 mm)')
            ->assertJsonPath('days.2.bad_weather', false);
    }

    public function test_a_bad_day_suggests_indoor_places_that_are_not_already_planned(): void
    {
        $trip = $this->makeTrip(2);
        $day = $trip->itineraryDays()->create(['day_number' => 2, 'date' => now()->addDays(3)->toDateString()]);
        $day->items()->create(['attraction_id' => Attraction::where('name', 'Louvre Museum')->firstOrFail()->id, 'block' => 'morning', 'position' => 0]);

        $dates = [now()->addDays(2)->toDateString(), now()->addDays(3)->toDateString(), now()->addDays(4)->toDateString()];
        $this->fakeOpenMeteo($this->openMeteo([
            [$dates[0], 22.0, 14.0, 0.0, 1],
            [$dates[1], 18.0, 12.0, 14.0, 63],
            [$dates[2], 21.0, 13.0, 1.0, 2],
        ]));

        $response = $this->weather($trip)->assertOk();
        $names = collect($response->json('days.1.indoor_alternatives'))->pluck('name');

        $this->assertSame(["Musee d'Orsay", 'Montmartre and Sacre-Coeur', 'Le Marais'], $names->all());
        $this->assertSame([], $response->json('days.0.indoor_alternatives'));
    }

    public function test_later_days_get_typical_weather_from_last_year(): void
    {
        $trip = $this->makeTrip(60);
        $this->fakeOpenMeteo($this->openMeteo([]));

        $this->weather($trip)
            ->assertOk()
            ->assertJsonPath('days.0.source', 'climate')
            ->assertJsonPath('days.0.summary', 'Typical weather');

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/v1/forecast'));
    }

    public function test_it_names_the_best_months_to_visit(): void
    {
        $trip = $this->makeTrip(2);
        $this->fakeOpenMeteo($this->openMeteo([]));

        $this->weather($trip)
            ->assertOk()
            ->assertJsonPath('destinations.0.name', 'Paris')
            ->assertJsonPath('destinations.0.best_months.0.name', 'April')
            ->assertJsonPath('destinations.0.best_months.2.name', 'June');
    }

    public function test_the_trip_page_still_works_when_open_meteo_is_down(): void
    {
        $trip = $this->makeTrip(2);
        Http::fake(['*' => Http::response([], 500)]);

        $this->weather($trip)
            ->assertOk()
            ->assertJsonPath('unavailable', true)
            ->assertJsonCount(3, 'days')
            ->assertJsonPath('days.0.source', null)
            ->assertJsonPath('days.0.temp_max', null)
            ->assertJsonPath('days.0.bad_weather', false);
    }
}
