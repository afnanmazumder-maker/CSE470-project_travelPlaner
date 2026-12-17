<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Budget;
use App\Models\Destination;
use App\Models\TripMember;
use App\Models\User;
use Database\Seeders\DestinationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TimelineApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Budget $trip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DestinationSeeder::class);
        $this->travelTo('2026-12-01 09:00');

        $this->owner = User::factory()->create();
        $this->trip = $this->owner->budgets()->create([
            'title' => 'Tokyo winter', 'destination_id' => Destination::where('name', 'Tokyo')->value('id'),
            'days' => 4, 'travelers' => 2, 'comfort' => 'moderate', 'planned' => ['stay' => 500],
        ]);

        $this->booking(['type' => 'flight', 'title' => 'BG088 Dhaka to Tokyo', 'confirmation_number' => 'VY7K2Q',
            'start_at' => '2026-12-03 08:00', 'end_at' => '2026-12-03 14:30']);
        $this->booking(['type' => 'stay', 'title' => 'Shinjuku Granbell Hotel', 'start_at' => '2026-12-03 16:00',
            'end_at' => '2026-12-06 11:00', 'cancellation_deadline' => '2026-12-02 12:00', 'price' => 420]);
        $this->booking(['type' => 'activity', 'title' => 'Sumo morning practice', 'start_at' => '2026-11-28 07:00']);
    }

    public function test_the_timeline_lists_upcoming_events_by_day_in_order(): void
    {
        Sanctum::actingAs($this->owner);

        $response = $this->getJson('/api/timeline')
            ->assertOk()
            ->assertJsonPath('count', 5)
            ->assertJsonCount(3, 'days')
            ->assertJsonPath('days.0.date', '2026-12-02')
            ->assertJsonPath('days.0.events.0.kind', 'cancellation_deadline')
            ->assertJsonPath('days.1.date', '2026-12-03')
            ->assertJsonPath('days.1.events.0.at', '2026-12-03T08:00')
            ->assertJsonPath('days.1.events.0.confirmation_number', 'VY7K2Q')
            ->assertJsonPath('days.1.events.0.trip.title', 'Tokyo winter')
            ->assertJsonPath('days.2.date', '2026-12-06')
            ->assertJsonPath('days.2.events.0.kind', 'check_out');

        $this->assertSame(['flight_departure', 'flight_arrival', 'check_in'], array_column($response->json('days.1.events'), 'kind'));
    }

    public function test_past_days_are_shown_on_request(): void
    {
        Sanctum::actingAs($this->owner);

        $this->getJson('/api/timeline?include_past=1')
            ->assertOk()
            ->assertJsonPath('count', 6)
            ->assertJsonPath('days.0.date', '2026-11-28')
            ->assertJsonPath('days.0.events.0.kind', 'activity');
    }

    public function test_cancelled_bookings_show_without_their_deadlines(): void
    {
        Booking::where('type', 'stay')->update(['status' => 'cancelled']);
        Sanctum::actingAs($this->owner);

        $this->getJson('/api/timeline')
            ->assertOk()
            ->assertJsonPath('count', 4)
            ->assertJsonPath('days.0.date', '2026-12-03')
            ->assertJsonPath('days.0.events.2.status', 'cancelled');
    }

    public function test_group_trip_members_see_the_trip_but_strangers_do_not(): void
    {
        $member = TripMember::factory()->for($this->trip)->role('viewer')->create()->user;
        $stranger = User::factory()->create();

        Sanctum::actingAs($member);
        $this->getJson('/api/timeline')->assertOk()->assertJsonPath('count', 5);
        $this->getJson("/api/budgets/{$this->trip->id}/timeline")
            ->assertOk()
            ->assertJsonPath('trip.title', 'Tokyo winter')
            ->assertJsonPath('count', 5);

        Sanctum::actingAs($stranger);
        $this->getJson('/api/timeline')->assertOk()->assertJsonPath('count', 0)->assertJsonPath('days', []);
        $this->getJson("/api/budgets/{$this->trip->id}/timeline")->assertForbidden();
    }

    public function test_the_timeline_needs_a_login(): void
    {
        $this->getJson('/api/timeline')->assertUnauthorized();
    }

    private function booking(array $attributes): Booking
    {
        $booking = new Booking(array_merge(['status' => 'confirmed'], $attributes));
        $booking->user()->associate($this->owner);
        $booking->budget()->associate($this->trip);
        $booking->save();

        return $booking;
    }
}
