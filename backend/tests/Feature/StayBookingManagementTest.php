<?php

namespace Tests\Feature;

use App\Models\Accommodation;
use App\Models\Booking;
use App\Models\Destination;
use App\Models\StayBookingDetail;
use App\Models\StayPolicy;
use App\Models\User;
use Database\Seeders\DestinationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StayBookingManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Accommodation $stay;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DestinationSeeder::class);
        $this->travelTo('2026-12-01 10:00');
        Mail::fake();

        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);

        // Hotel: 2 rooms, $150 a night, 10% tax, free cancellation until 2 days before the 14:00 check-in.
        $this->stay = Accommodation::create([
            'destination_id' => Destination::where('name', 'Tokyo')->value('id'), 'name' => 'Shinjuku Hotel',
            'property_type' => 'hotel', 'price_per_night' => 150, 'rating' => 4.4, 'review_count' => 210,
            'latitude' => 35.69, 'longitude' => 139.70, 'address' => 'Shinjuku, Tokyo', 'amenities' => ['wifi'],
        ]);
        StayPolicy::create(['accommodation_id' => $this->stay->id, 'total_rooms' => 2] + StayPolicy::defaultsFor('hotel'));
    }

    public function test_rooms_run_out_and_the_check_out_day_is_free_again(): void
    {
        $this->book('2026-12-10', '2026-12-12', rooms: 2)->assertCreated();

        $this->getJson($this->quoteUrl('2026-12-11', '2026-12-13'))->assertOk()->assertJsonPath('rooms_left', 0)->assertJsonPath('available', false);
        $this->book('2026-12-11', '2026-12-13')->assertUnprocessable()->assertJsonPath('errors.rooms.0', 'This stay is fully booked for these dates.');
        $this->book('2026-12-12', '2026-12-14')->assertCreated();
    }

    public function test_too_few_rooms_left_for_a_group(): void
    {
        $this->book('2026-12-10', '2026-12-12')->assertCreated();

        $this->book('2026-12-10', '2026-12-11', guests: 4)
            ->assertUnprocessable()
            ->assertJsonPath('errors.rooms.0', 'Only 1 room is left for these dates; you need 2.');
    }

    public function test_cancelling_before_the_deadline_is_free_and_frees_the_room(): void
    {
        $booking = $this->book('2026-12-10', '2026-12-12', rooms: 2)->json('booking.id');

        $this->getJson("/api/stay-bookings/{$booking}/cancellation")
            ->assertOk()
            ->assertJsonPath('rule', 'free')
            ->assertJsonPath('fee', 0.0)
            ->assertJsonPath('deadline', '2026-12-08T14:00')
            ->assertJsonPath('can_change_dates', true);

        $this->postJson("/api/stay-bookings/{$booking}/cancel")
            ->assertOk()
            ->assertJsonPath('booking.status', 'cancelled')
            ->assertJsonPath('charged', 0.0)
            ->assertJsonPath('refund', 660.0);

        $this->assertNotNull(StayBookingDetail::where('booking_id', $booking)->value('cancelled_at'));
        $this->getJson($this->quoteUrl('2026-12-10', '2026-12-12'))->assertJsonPath('rooms_left', 2);
        $this->postJson("/api/stay-bookings/{$booking}/cancel")->assertUnprocessable();
    }

    public function test_cancelling_after_the_deadline_costs_the_first_night_with_tax(): void
    {
        $booking = $this->book('2026-12-05', '2026-12-08')->json('booking.id');
        $this->travelTo('2026-12-04 09:00');

        $this->getJson("/api/stay-bookings/{$booking}/cancellation")
            ->assertOk()
            ->assertJsonPath('rule', 'first_night')
            ->assertJsonPath('fee', 165.0)
            ->assertJsonPath('can_change_dates', false);

        $this->postJson("/api/stay-bookings/{$booking}/cancel")->assertOk()->assertJsonPath('charged', 165.0)->assertJsonPath('refund', 330.0);
        $this->assertStringContainsString('fee $165.00', Booking::find($booking)->notes);
    }

    public function test_non_refundable_stays_cost_the_full_price_to_cancel(): void
    {
        StayPolicy::where('accommodation_id', $this->stay->id)->update(['free_cancellation_days' => null]);
        $booking = $this->book('2026-12-10', '2026-12-12')->json('booking.id');

        $this->getJson("/api/stay-bookings/{$booking}/cancellation")
            ->assertOk()
            ->assertJsonPath('rule', 'non_refundable')
            ->assertJsonPath('fee', 330.0)
            ->assertJsonPath('refund', 0.0);
    }

    public function test_a_stay_that_has_started_cannot_be_cancelled(): void
    {
        $booking = $this->book('2026-12-02', '2026-12-04')->json('booking.id');
        $this->travelTo('2026-12-02 15:00');

        $this->getJson("/api/stay-bookings/{$booking}/cancellation")->assertOk()->assertJsonPath('can_cancel', false);
        $this->postJson("/api/stay-bookings/{$booking}/cancel")->assertUnprocessable();
    }

    public function test_changing_dates_reprices_and_moves_the_deadlines(): void
    {
        $booking = $this->book('2026-12-10', '2026-12-12', rooms: 2)->json('booking.id');

        $this->putJson("/api/stay-bookings/{$booking}/dates", ['check_in' => '2026-12-11', 'check_out' => '2026-12-14', 'guests' => 2, 'rooms' => 2])
            ->assertOk()
            ->assertJsonPath('quote.total', 990.0)
            ->assertJsonPath('booking.start_at', '2026-12-11T14:00')
            ->assertJsonPath('booking.cancellation_deadline', '2026-12-09T14:00')
            ->assertJsonPath('booking.price', 990.0);

        $detail = StayBookingDetail::where('booking_id', $booking)->sole();
        $this->assertSame('2026-12-14', $detail->check_out->format('Y-m-d'));
        $this->assertSame(990.0, $detail->total);
    }

    public function test_dates_cannot_change_after_free_cancellation_ends(): void
    {
        $booking = $this->book('2026-12-05', '2026-12-08')->json('booking.id');
        $this->travelTo('2026-12-04 09:00');

        $this->putJson("/api/stay-bookings/{$booking}/dates", ['check_in' => '2026-12-06', 'check_out' => '2026-12-08', 'guests' => 2])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('check_in');
    }

    public function test_only_the_traveler_manages_their_booking_and_only_r10_stay_bookings(): void
    {
        $booking = $this->book('2026-12-10', '2026-12-12')->json('booking.id');
        $plain = $this->postJson('/api/bookings', [
            'type' => 'stay', 'title' => 'Typed by hand', 'start_at' => '2026-12-20 15:00', 'status' => 'planned',
        ])->assertCreated()->json('id');

        $this->getJson("/api/stay-bookings/{$plain}/cancellation")->assertUnprocessable();
        $this->getJson('/api/stay-bookings')->assertOk()->assertJsonCount(1)->assertJsonPath('0.terms.rule', 'free');

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/stay-bookings/{$booking}/cancellation")->assertForbidden();
        $this->postJson("/api/stay-bookings/{$booking}/cancel")->assertForbidden();
        $this->getJson('/api/stay-bookings')->assertOk()->assertJsonCount(0);
    }

    private function book(string $checkIn, string $checkOut, int $guests = 2, int $rooms = 1): \Illuminate\Testing\TestResponse
    {
        return $this->postJson("/api/stays/{$this->stay->id}/book", [
            'check_in' => $checkIn, 'check_out' => $checkOut, 'guests' => $guests, 'rooms' => $rooms, 'status' => 'confirmed',
        ]);
    }

    private function quoteUrl(string $checkIn, string $checkOut): string
    {
        return "/api/stays/{$this->stay->id}/quote?check_in={$checkIn}&check_out={$checkOut}&guests=2";
    }
}
