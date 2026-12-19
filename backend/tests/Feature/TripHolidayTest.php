<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\DestinationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TripHolidayTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Destination $paris;

    private Destination $rome;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed(DestinationSeeder::class);
        $this->user = User::factory()->create();
        $this->paris = Destination::where('name', 'Paris')->firstOrFail();
        $this->rome = Destination::where('name', 'Rome')->firstOrFail();
        Sanctum::actingAs($this->user);
    }

    /** @param list<Destination> $destinations */
    private function makeTrip(?string $start, ?string $end, array $destinations): Trip
    {
        $trip = $this->user->trips()->create(['title' => 'Holiday trip', 'start_date' => $start, 'end_date' => $end, 'travelers' => 1]);
        $trip->replaceStops(array_map(fn (Destination $d): int => $d->id, $destinations));

        return $trip;
    }

    /** A holiday the way Nager.Date returns it. */
    private function holiday(string $date, string $name, string $local = 'Local', array $extra = []): array
    {
        return array_merge([
            'date' => $date, 'localName' => $local, 'name' => $name, 'countryCode' => 'XX',
            'fixed' => true, 'global' => true, 'counties' => null, 'launchYear' => null, 'types' => ['Public'],
        ], $extra);
    }

    private function holidays(Trip $trip): \Illuminate\Testing\TestResponse
    {
        return $this->getJson("/api/my-trips/{$trip->id}/holidays");
    }

    public function test_it_lists_only_public_holidays_inside_the_trip_dates(): void
    {
        Http::fake([
            '*/PublicHolidays/2027/FR' => Http::response([
                $this->holiday('2027-07-14', 'Bastille Day', 'Fête nationale'),
                $this->holiday('2027-07-12', 'Not a public one', 'Autre', ['types' => ['Optional']]),
                $this->holiday('2027-11-01', 'All Saints Day', 'Toussaint'),
            ]),
            '*/PublicHolidays/2027/IT' => Http::response([$this->holiday('2027-08-15', 'Assumption Day', 'Ferragosto')]),
        ]);

        $trip = $this->makeTrip('2027-07-10', '2027-07-16', [$this->paris, $this->rome]);

        $this->holidays($trip)
            ->assertOk()
            ->assertJsonPath('unavailable', false)
            ->assertJsonCount(1, 'holidays')
            ->assertJsonPath('holidays.0.date', '2027-07-14')
            ->assertJsonPath('holidays.0.day_number', 5)
            ->assertJsonPath('holidays.0.name', 'Bastille Day')
            ->assertJsonPath('holidays.0.local_name', 'Fête nationale')
            ->assertJsonPath('holidays.0.country', 'France')
            ->assertJsonPath('holidays.0.nationwide', true);
    }

    public function test_holidays_of_every_country_on_the_trip_are_merged_in_date_order(): void
    {
        Http::fake([
            '*/PublicHolidays/2027/FR' => Http::response([$this->holiday('2027-07-14', 'Bastille Day')]),
            '*/PublicHolidays/2027/IT' => Http::response([$this->holiday('2027-07-12', 'Italian day')]),
        ]);

        $trip = $this->makeTrip('2027-07-10', '2027-07-16', [$this->paris, $this->rome]);

        $this->holidays($trip)
            ->assertJsonCount(2, 'holidays')
            ->assertJsonPath('holidays.0.country', 'Italy')
            ->assertJsonPath('holidays.1.country', 'France');
    }

    public function test_a_regional_holiday_is_marked_as_not_nationwide(): void
    {
        Http::fake(['*/PublicHolidays/2027/FR' => Http::response([
            $this->holiday('2027-07-14', 'Regional day', 'Local', ['global' => false, 'counties' => ['FR-A']]),
        ])]);

        $this->holidays($this->makeTrip('2027-07-10', '2027-07-16', [$this->paris]))
            ->assertJsonPath('holidays.0.nationwide', false);
    }

    public function test_a_trip_over_new_year_asks_for_both_years(): void
    {
        Http::fake([
            '*/PublicHolidays/2027/FR' => Http::response([$this->holiday('2027-12-25', 'Christmas outside the trip')]),
            '*/PublicHolidays/2028/FR' => Http::response([$this->holiday('2028-01-01', "New Year's Day")]),
        ]);

        $trip = $this->makeTrip('2027-12-30', '2028-01-02', [$this->paris]);

        $this->holidays($trip)
            ->assertOk()
            ->assertJsonCount(1, 'holidays')
            ->assertJsonPath('holidays.0.day_number', 3);

        Http::assertSentCount(2);
    }

    public function test_results_are_cached_so_nager_is_called_once(): void
    {
        Http::fake(['*/PublicHolidays/2027/FR' => Http::response([$this->holiday('2027-07-14', 'Bastille Day')])]);
        $trip = $this->makeTrip('2027-07-10', '2027-07-16', [$this->paris]);

        $this->holidays($trip)->assertOk();
        $this->holidays($trip)->assertOk()->assertJsonCount(1, 'holidays');

        Http::assertSentCount(1);
    }

    public function test_a_country_nager_has_no_calendar_for_is_not_a_failure(): void
    {
        Http::fake(['*' => Http::response('', 404)]);

        $this->holidays($this->makeTrip('2027-07-10', '2027-07-16', [$this->paris]))
            ->assertOk()
            ->assertJsonPath('holidays', [])
            ->assertJsonPath('unavailable', false);
    }

    public function test_an_api_error_is_reported_as_unavailable_and_not_retried_straight_away(): void
    {
        Http::fake(['*' => Http::response('server error', 500)]);
        $trip = $this->makeTrip('2027-07-10', '2027-07-16', [$this->paris]);

        $this->holidays($trip)
            ->assertOk()
            ->assertJsonPath('holidays', [])
            ->assertJsonPath('unavailable', true);
        $this->holidays($trip)->assertJsonPath('unavailable', true);

        Http::assertSentCount(1);
    }

    public function test_an_unreachable_api_is_reported_as_unavailable(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Could not resolve host');
        });

        $this->holidays($this->makeTrip('2027-07-10', '2027-07-16', [$this->paris]))
            ->assertOk()
            ->assertJsonPath('unavailable', true);
    }

    public function test_a_trip_without_dates_makes_no_request(): void
    {
        Http::fake();

        $this->holidays($this->makeTrip(null, null, [$this->paris]))
            ->assertOk()
            ->assertJsonPath('holidays', [])
            ->assertJsonPath('unavailable', false);

        Http::assertNothingSent();
    }

    public function test_a_destination_without_a_country_code_is_skipped(): void
    {
        Http::fake();
        $this->paris->update(['country_code' => null]);

        $this->holidays($this->makeTrip('2027-07-10', '2027-07-16', [$this->paris]))->assertOk();

        Http::assertNothingSent();
    }

    public function test_only_the_owner_can_see_the_holidays(): void
    {
        Http::fake();
        $trip = $this->makeTrip('2027-07-10', '2027-07-16', [$this->paris]);
        Sanctum::actingAs(User::factory()->create());

        $this->holidays($trip)->assertForbidden();
    }

    public function test_it_requires_login(): void
    {
        $trip = $this->makeTrip('2027-07-10', '2027-07-16', [$this->paris]);
        $this->app['auth']->forgetGuards();

        $this->holidays($trip)->assertUnauthorized();
    }
}
