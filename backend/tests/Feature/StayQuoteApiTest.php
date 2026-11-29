<?php

namespace Tests\Feature;

use App\Models\Accommodation;
use App\Models\Booking;
use App\Models\Budget;
use App\Models\Destination;
use App\Models\StayPolicy;
use App\Models\TripMember;
use App\Models\User;
use App\Services\ReminderService;
use Database\Seeders\DestinationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StayQuoteApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Destination $tokyo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DestinationSeeder::class);
        $this->travelTo('2026-12-01 10:00');
        Mail::fake();

        $this->tokyo = Destination::where('name', 'Tokyo')->firstOrFail();
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    public function test_quote_adds_rooms_for_the_group_cleaning_and_taxes(): void
    {
        $stay = $this->stay('Shibuya Loft', 'apartment', 100, [
            'max_guests_per_room' => 4, 'cleaning_fee' => 35, 'tax_percent' => 8, 'free_cancellation_days' => 5,
            'check_in_time' => '16:00', 'check_out_time' => '10:00', 'pay_at_property' => false,
        ]);

        $this->getJson("/api/stays/{$stay->id}/quote?check_in=2026-12-10&check_out=2026-12-13&guests=6")
            ->assertOk()
            ->assertJsonPath('nights', 3)
            ->assertJsonPath('rooms', 2)
            ->assertJsonPath('rooms_needed', 2)
            ->assertJsonPath('room_cost', 600.0)
            ->assertJsonPath('cleaning_fee', 70.0)
            ->assertJsonPath('taxes', 53.6)
            ->assertJsonPath('total', 723.6)
            ->assertJsonPath('average_per_night', 241.2)
            ->assertJsonPath('per_person', 120.6)
            ->assertJsonPath('check_in_at', '2026-12-10T16:00')
            ->assertJsonPath('check_out_at', '2026-12-13T10:00')
            ->assertJsonPath('cancellation', 'free_until')
            ->assertJsonPath('cancellation_deadline', '2026-12-05T16:00')
            ->assertJsonPath('payment_due_at', '2026-12-05T16:00');
    }

    public function test_asking_for_more_rooms_than_needed_is_kept(): void
    {
        $stay = $this->stay('Shinjuku Hotel', 'hotel', 150);

        $this->getJson("/api/stays/{$stay->id}/quote?check_in=2026-12-10&check_out=2026-12-12&guests=2&rooms=2")
            ->assertOk()
            ->assertJsonPath('rooms', 2)
            ->assertJsonPath('rooms_needed', 1)
            ->assertJsonPath('room_cost', 600.0);
    }

    public function test_non_refundable_stays_are_paid_within_a_day(): void
    {
        $stay = $this->stay('Ginza Grand', 'hotel', 290, ['free_cancellation_days' => null, 'pay_at_property' => false]);

        $this->getJson("/api/stays/{$stay->id}/quote?check_in=2026-12-20&check_out=2026-12-22&guests=2")
            ->assertOk()
            ->assertJsonPath('cancellation', 'non_refundable')
            ->assertJsonPath('cancellation_deadline', null)
            ->assertJsonPath('payment_due_at', '2026-12-02T10:00');
    }

    public function test_free_cancellation_that_already_ended_is_reported(): void
    {
        $stay = $this->stay('Odaiba Bay Resort', 'resort', 240, ['free_cancellation_days' => 7, 'pay_at_property' => false]);

        $this->getJson("/api/stays/{$stay->id}/quote?check_in=2026-12-04&check_out=2026-12-06&guests=2")
            ->assertOk()
            ->assertJsonPath('cancellation', 'no_longer_free')
            ->assertJsonPath('cancellation_deadline', null)
            ->assertJsonPath('payment_due_at', '2026-12-02T10:00');
    }

    public function test_pay_at_property_is_due_at_check_in(): void
    {
        $stay = $this->stay('Ueno Guesthouse', 'guesthouse', 72, ['pay_at_property' => true, 'check_in_time' => '14:00']);

        $this->getJson("/api/stays/{$stay->id}/quote?check_in=2026-12-10&check_out=2026-12-11&guests=1")
            ->assertOk()
            ->assertJsonPath('pay_at_property', true)
            ->assertJsonPath('payment_due_at', '2026-12-10T14:00');
    }

    public function test_a_stay_without_its_own_policy_uses_its_types_defaults(): void
    {
        $stay = $this->stay('Asakusa Hostel', 'hostel', 38, null);

        $this->getJson("/api/stays/{$stay->id}/quote?check_in=2026-12-10&check_out=2026-12-12&guests=3")
            ->assertOk()
            ->assertJsonPath('rooms', 3)
            ->assertJsonPath('room_cost', 228.0)
            ->assertJsonPath('tax_percent', 7.0)
            ->assertJsonPath('check_in_at', '2026-12-10T15:00')
            ->assertJsonPath('policy.max_guests_per_room', 1);
    }

    public function test_invalid_dates_and_party_are_rejected(): void
    {
        $stay = $this->stay('Shinjuku Hotel', 'hotel', 150);
        $url = "/api/stays/{$stay->id}/quote";

        $this->getJson("{$url}?check_in=2026-11-30&check_out=2026-12-02&guests=2")->assertUnprocessable()->assertJsonValidationErrors('check_in');
        $this->getJson("{$url}?check_in=2026-12-10&check_out=2026-12-10&guests=2")->assertUnprocessable()->assertJsonValidationErrors('check_out');
        $this->getJson("{$url}?check_in=2026-12-10&check_out=2027-01-20&guests=2")->assertUnprocessable()->assertJsonValidationErrors('check_out');
        $this->getJson("{$url}?check_in=2026-12-10&check_out=2026-12-12&guests=0")->assertUnprocessable()->assertJsonValidationErrors('guests');
    }

    public function test_compare_shows_stays_side_by_side_with_highlights(): void
    {
        $a = $this->stay('Ginza Grand', 'hotel', 200, [], ['rating' => 4.8, 'review_count' => 50, 'latitude' => 35.70, 'longitude' => 139.80, 'amenities' => ['wifi', 'pool']]);
        $b = $this->stay('Akihabara Inn', 'hotel', 80, [], ['rating' => 4.1, 'latitude' => 35.66, 'longitude' => 139.72, 'amenities' => ['wifi', 'breakfast', 'gym', 'parking']]);
        $c = $this->stay('Shinjuku Hotel', 'hotel', 120, [], ['rating' => 4.8, 'review_count' => 300, 'latitude' => $this->tokyo->latitude, 'longitude' => $this->tokyo->longitude, 'amenities' => ['wifi']]);

        $response = $this->getJson('/api/stay-compare?'.http_build_query([
            'ids' => [$a->id, $b->id, $c->id], 'check_in' => '2026-12-10', 'check_out' => '2026-12-13', 'guests' => 2,
        ]))
            ->assertOk()
            ->assertJsonPath('stays.0.id', $a->id)
            ->assertJsonPath('stays.1.quote.total', 264.0)
            ->assertJsonPath('stays.2.distance_km', 0.0)
            ->assertJsonPath('highlights.cheapest', $b->id)
            ->assertJsonPath('highlights.best_rated', $c->id)
            ->assertJsonPath('highlights.closest', $c->id)
            ->assertJsonPath('highlights.most_amenities', $b->id)
            ->assertJsonCount(5, 'amenities')
            ->assertJsonPath('amenities.2.amenity', 'pool')
            ->assertJsonPath("amenities.2.stays.{$a->id}", true)
            ->assertJsonPath("amenities.2.stays.{$b->id}", false);

        $this->assertSame(['wifi', 'breakfast', 'pool', 'gym', 'parking'], array_column($response->json('amenities'), 'amenity'));
    }

    public function test_compare_needs_two_to_four_different_stays(): void
    {
        $stays = collect(range(1, 5))->map(fn (int $n): Accommodation => $this->stay("Stay {$n}", 'hotel', 100 + $n));
        $query = fn (array $ids): string => '/api/stay-compare?'.http_build_query(['ids' => $ids, 'check_in' => '2026-12-10', 'check_out' => '2026-12-12', 'guests' => 2]);

        $this->getJson($query([$stays[0]->id]))->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->getJson($query($stays->pluck('id')->all()))->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->getJson($query([$stays[0]->id, $stays[0]->id]))->assertUnprocessable()->assertJsonValidationErrors('ids.1');
        $this->getJson($query([$stays[0]->id, 999999]))->assertUnprocessable()->assertJsonValidationErrors('ids.1');
    }

    public function test_booking_a_stay_saves_the_total_and_its_deadlines(): void
    {
        $stay = $this->stay('Shibuya Loft', 'apartment', 100, [
            'max_guests_per_room' => 4, 'cleaning_fee' => 35, 'tax_percent' => 8, 'free_cancellation_days' => 5,
            'check_in_time' => '16:00', 'check_out_time' => '10:00', 'pay_at_property' => false,
        ]);

        $this->postJson("/api/stays/{$stay->id}/book", [
            'check_in' => '2026-12-10', 'check_out' => '2026-12-13', 'guests' => 6, 'status' => 'confirmed', 'confirmation_number' => 'SHB-4471',
        ])
            ->assertCreated()
            ->assertJsonPath('booking.type', 'stay')
            ->assertJsonPath('booking.accommodation_id', $stay->id)
            ->assertJsonPath('booking.title', 'Shibuya Loft')
            ->assertJsonPath('booking.start_at', '2026-12-10T16:00')
            ->assertJsonPath('booking.end_at', '2026-12-13T10:00')
            ->assertJsonPath('booking.price', 723.6)
            ->assertJsonPath('booking.party_size', 6)
            ->assertJsonPath('booking.status', 'confirmed')
            ->assertJsonPath('booking.confirmation_number', 'SHB-4471')
            ->assertJsonPath('booking.cancellation_deadline', '2026-12-05T16:00')
            ->assertJsonPath('booking.payment_due_at', '2026-12-05T16:00')
            ->assertJsonPath('booking.notes', '2 rooms, 3 nights, 6 guests. Room $600.00 + cleaning $70.00 + taxes 8% $53.60.');

        $this->assertSame($this->user->id, Booking::sole()->user_id);
    }

    public function test_a_booked_stay_gets_r18_deadline_reminders(): void
    {
        $stay = $this->stay('Shinjuku Hotel', 'hotel', 150, ['free_cancellation_days' => 3, 'pay_at_property' => false, 'check_in_time' => '14:00']);
        $this->postJson("/api/stays/{$stay->id}/book", ['check_in' => '2026-12-10', 'check_out' => '2026-12-12', 'guests' => 2, 'status' => 'planned'])
            ->assertCreated()
            ->assertJsonPath('booking.cancellation_deadline', '2026-12-07T14:00');

        $this->travelTo('2026-12-04 15:00');
        $sent = app(ReminderService::class)->scanUpcomingEvents();

        $this->assertSame(1, $sent['cancellation_deadline']);
        $this->assertSame(1, $sent['payment_due']);
    }

    public function test_booking_into_a_trip_needs_edit_rights(): void
    {
        $owner = User::factory()->create();
        $trip = $this->tripFor($owner);
        TripMember::factory()->for($trip)->role('viewer')->create(['user_id' => $this->user->id]);
        $stay = $this->stay('Shinjuku Hotel', 'hotel', 150);
        $payload = ['check_in' => '2026-12-10', 'check_out' => '2026-12-12', 'guests' => 2, 'status' => 'planned', 'budget_id' => $trip->id];

        $this->postJson("/api/stays/{$stay->id}/book", $payload)->assertForbidden();

        Sanctum::actingAs($owner);
        $this->postJson("/api/stays/{$stay->id}/book", $payload)->assertCreated()->assertJsonPath('booking.budget.title', 'Tokyo trip');
    }

    /**
     * @param  array<string, mixed>|null  $policy  null = no policy row (type defaults)
     */
    private function stay(string $name, string $type, float $price, ?array $policy = [], array $overrides = []): Accommodation
    {
        $stay = Accommodation::create(array_merge([
            'destination_id' => $this->tokyo->id, 'name' => $name, 'property_type' => $type, 'price_per_night' => $price,
            'rating' => 4.2, 'review_count' => 100, 'latitude' => 35.69, 'longitude' => 139.70,
            'address' => 'Shinjuku, Tokyo', 'amenities' => ['wifi'],
        ], $overrides));

        if ($policy !== null) {
            StayPolicy::create(['accommodation_id' => $stay->id] + $policy + StayPolicy::defaultsFor($type));
        }

        return $stay;
    }

    private function tripFor(User $user): Budget
    {
        return $user->budgets()->create([
            'title' => 'Tokyo trip', 'destination_id' => $this->tokyo->id,
            'days' => 3, 'travelers' => 2, 'comfort' => 'moderate', 'planned' => ['stay' => 400],
        ]);
    }
}
