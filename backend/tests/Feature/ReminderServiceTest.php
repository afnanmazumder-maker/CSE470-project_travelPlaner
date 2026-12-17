<?php

namespace Tests\Feature;

use App\Events\FlightPriceDropped;
use App\Mail\TripReminderMail;
use App\Models\Booking;
use App\Models\Budget;
use App\Models\Destination;
use App\Models\Notification;
use App\Models\NotificationPreference;
use App\Models\PriceAlert;
use App\Models\TripMember;
use App\Models\User;
use App\Services\ReminderService;
use App\Services\VisaDatasetImporter;
use Database\Seeders\DestinationSeeder;
use Database\Seeders\VisaOfficialRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReminderServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Budget $trip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DestinationSeeder::class);
        $this->travelTo('2026-12-01 09:00');
        Mail::fake();

        $this->owner = User::factory()->create(['email' => 'ramisa@example.com']);
        $this->trip = $this->tripFor($this->owner, 'Tokyo');
    }

    public function test_check_in_reminder_is_sent_once_when_check_in_opens(): void
    {
        $this->flight('2026-12-03 08:00');

        $first = $this->scan();
        $second = $this->scan();

        $this->assertSame(1, $first['checkin_open']);
        $this->assertSame(0, $first['flight_soon']);
        $this->assertSame(0, $second['checkin_open']);

        $notification = Notification::where('type', 'checkin_open')->sole();
        $this->assertSame($this->owner->id, $notification->user_id);
        $this->assertStringContainsString('BG088 Dhaka to Tokyo', $notification->title);
        $this->assertNotNull($notification->sent_at);
        Mail::assertSent(TripReminderMail::class, fn (TripReminderMail $mail): bool => $mail->hasTo('ramisa@example.com'));
    }

    public function test_check_in_reminder_waits_for_the_travelers_lead_time(): void
    {
        $this->flight('2026-12-03 12:00');

        $this->assertSame(0, $this->scan()['checkin_open']);

        $this->travelTo('2026-12-01 12:00');
        $this->assertSame(1, $this->scan()['checkin_open']);
    }

    public function test_a_longer_lead_time_reminds_earlier(): void
    {
        $this->flight('2026-12-04 08:00');
        NotificationPreference::for($this->owner)->update(['checkin_lead_hours' => 72]);

        $this->assertSame(1, $this->scan()['checkin_open']);
    }

    public function test_flights_within_24_hours_are_announced(): void
    {
        $this->flight('2026-12-02 06:00');

        $sent = $this->scan();

        $this->assertSame(1, $sent['flight_soon']);
        $this->assertSame(1, $sent['checkin_open']);
        $this->assertStringContainsString('ref VY7K2Q', Notification::where('type', 'flight_soon')->sole()->message);
    }

    public function test_cancelled_and_past_bookings_get_no_reminders(): void
    {
        $this->flight('2026-12-02 06:00', ['status' => 'cancelled']);
        $this->flight('2026-11-30 06:00');

        $this->assertSame(0, array_sum($this->scan()));
    }

    public function test_payment_and_cancellation_deadlines_are_reminded_a_few_days_ahead(): void
    {
        $this->booking([
            'type' => 'stay', 'title' => 'Shinjuku Granbell Hotel', 'start_at' => '2026-12-15 15:00', 'end_at' => '2026-12-18 11:00',
            'price' => 420, 'payment_due_at' => '2026-12-03 18:00', 'cancellation_deadline' => '2026-12-10 12:00',
        ]);

        $sent = $this->scan();
        $this->assertSame(1, $sent['payment_due']);
        $this->assertSame(0, $sent['cancellation_deadline']);
        $this->assertStringContainsString('$420.00', Notification::where('type', 'payment_due')->sole()->message);

        $this->travelTo('2026-12-07 13:00');
        $sent = $this->scan();
        $this->assertSame(1, $sent['cancellation_deadline']);
        $this->assertSame(0, $sent['payment_due']);
    }

    public function test_group_trip_members_are_reminded_but_not_strangers_or_pending_invites(): void
    {
        $member = TripMember::factory()->for($this->trip)->create()->user;
        TripMember::factory()->for($this->trip)->invited()->create();
        $stranger = User::factory()->create();
        $this->flight('2026-12-02 06:00');

        $this->assertSame(2, $this->scan()['flight_soon']);
        $this->assertDatabaseHas('trip_notifications', ['user_id' => $member->id, 'type' => 'flight_soon', 'budget_id' => $this->trip->id]);
        $this->assertDatabaseMissing('trip_notifications', ['user_id' => $stranger->id]);
    }

    public function test_a_scan_for_one_traveler_sends_only_their_reminders(): void
    {
        $other = User::factory()->create();
        $this->flight('2026-12-02 06:00');
        $this->flight('2026-12-02 07:00', [], $other, $this->tripFor($other, 'Bangkok'));

        $sent = app(ReminderService::class)->scanUpcomingEvents($other);

        $this->assertSame(1, $sent['flight_soon']);
        $this->assertSame(0, Notification::where('user_id', $this->owner->id)->count());
    }

    public function test_preferences_turn_off_a_type_or_the_email_copy(): void
    {
        NotificationPreference::for($this->owner)->update([
            'email_enabled' => false,
            'types' => ['flight_soon' => ['in_app' => false, 'email' => false]],
        ]);
        $this->flight('2026-12-02 06:00');

        $sent = $this->scan();

        $this->assertSame(0, $sent['flight_soon']);
        $this->assertSame(1, $sent['checkin_open']);
        $this->assertNull(Notification::where('type', 'checkin_open')->sole()->sent_at);
        Mail::assertNothingSent();
    }

    public function test_email_only_reminders_stay_out_of_the_inbox(): void
    {
        NotificationPreference::for($this->owner)->update(['types' => ['checkin_open' => ['in_app' => false]]]);
        $this->flight('2026-12-03 08:00');

        $this->assertSame(1, $this->scan()['checkin_open']);
        $this->assertFalse(Notification::where('type', 'checkin_open')->sole()->in_app);
        Mail::assertSent(TripReminderMail::class);
    }

    public function test_visa_deadline_is_reminded_before_the_suggested_apply_by_date(): void
    {
        app(VisaDatasetImporter::class)->importCountries(config('visa.dataset.countries_csv'));
        $this->seed(VisaOfficialRuleSeeder::class);
        $this->owner->forceFill(['passport_country' => 'BD'])->save();
        $this->flight('2027-01-05 10:00');

        // Japan needs an embassy visa: apply by 30 days before (Sun 6 Dec), remind 3 days before that.
        $this->assertSame(0, $this->scan()['visa_deadline']);

        $this->travelTo('2026-12-03 08:00');
        $this->assertSame(1, $this->scan()['visa_deadline']);

        $notification = Notification::where('type', 'visa_deadline')->sole();
        $this->assertSame('Visa needed for Tokyo trip', $notification->title);
        $this->assertStringContainsString('Apply by Sun 6 Dec 2026', $notification->message);
        $this->assertSame('/visa?passport=BD&destination=JP', $notification->url);
        $this->assertSame(0, $this->scan()['visa_deadline']);
    }

    public function test_no_visa_reminder_without_a_saved_passport_or_when_no_visa_is_needed(): void
    {
        app(VisaDatasetImporter::class)->importCountries(config('visa.dataset.countries_csv'));
        $this->seed(VisaOfficialRuleSeeder::class);
        $this->flight('2026-12-20 10:00');

        $this->assertSame(0, $this->scan()['visa_deadline']);

        $this->owner->forceFill(['passport_country' => 'JP'])->save();
        $this->assertSame(0, $this->scan()['visa_deadline']);
    }

    public function test_daily_digest_on_a_travel_day_at_the_digest_time(): void
    {
        $this->travelTo('2026-12-05 06:00');
        $this->booking(['type' => 'stay', 'title' => 'Shinjuku Granbell Hotel', 'start_at' => '2026-12-04 15:00', 'end_at' => '2026-12-07 11:00']);
        $this->booking(['type' => 'activity', 'title' => 'teamLab Planets', 'start_at' => '2026-12-05 10:00', 'end_at' => '2026-12-05 12:00']);

        $this->assertSame(0, $this->scan()['daily_digest']);

        $this->travelTo('2026-12-05 07:30');
        $this->assertSame(1, $this->scan()['daily_digest']);
        $this->assertSame(0, $this->scan()['daily_digest']);

        $digest = Notification::where('type', 'daily_digest')->sole();
        $this->assertSame('Your travel plan for Sat 5 Dec', $digest->title);
        $this->assertSame("Staying at Shinjuku Granbell Hotel\n10:00  teamLab Planets", $digest->message);
    }

    public function test_no_digest_on_a_day_without_travel_or_when_turned_off(): void
    {
        $this->travelTo('2026-12-05 08:00');
        $this->booking(['type' => 'activity', 'title' => 'teamLab Planets', 'start_at' => '2026-12-09 10:00']);
        $this->assertSame(0, $this->scan()['daily_digest']);

        $this->booking(['type' => 'activity', 'title' => 'Tsukiji food tour', 'start_at' => '2026-12-05 11:00']);
        NotificationPreference::for($this->owner)->update(['daily_digest' => false]);
        $this->assertSame(0, $this->scan()['daily_digest']);
    }

    public function test_document_expiry_waits_for_the_document_vault(): void
    {
        $this->assertSame(0, $this->scan()['document_expiry']);
    }

    public function test_price_drops_from_flights_are_stored_in_the_inbox_without_a_second_email(): void
    {
        $alert = new PriceAlert(['origin' => 'DAC', 'destination' => 'NRT', 'cabin_class' => 'economy', 'last_seen_price' => 650]);
        $alert->user()->associate($this->owner);
        $alert->save();

        FlightPriceDropped::dispatch($alert, 590.0, 650.0);

        $notification = Notification::where('type', 'price_drop')->sole();
        $this->assertSame('DAC → NRT fares dropped to $590.00', $notification->title);
        $this->assertStringContainsString('(was $650.00)', $notification->message);
        $this->assertTrue($notification->in_app);
        $this->assertNull($notification->sent_at);
        Mail::assertNotSent(TripReminderMail::class);
    }

    /**
     * @return array<string, int>
     */
    private function scan(): array
    {
        return app(ReminderService::class)->scanUpcomingEvents();
    }

    private function tripFor(User $user, string $city): Budget
    {
        return $user->budgets()->create([
            'title' => "{$city} trip", 'destination_id' => Destination::where('name', $city)->value('id'),
            'days' => 5, 'travelers' => 2, 'comfort' => 'moderate', 'planned' => ['stay' => 500],
        ]);
    }

    private function flight(string $departs, array $overrides = [], ?User $user = null, ?Budget $trip = null): Booking
    {
        return $this->booking(array_merge([
            'type' => 'flight', 'title' => 'BG088 Dhaka to Tokyo', 'confirmation_number' => 'VY7K2Q',
            'start_at' => $departs,
        ], $overrides), $user, $trip);
    }

    private function booking(array $attributes, ?User $user = null, ?Budget $trip = null): Booking
    {
        $booking = new Booking(array_merge(['status' => 'confirmed'], $attributes));
        $booking->user()->associate($user ?? $this->owner);
        $booking->budget()->associate($trip ?? $this->trip);
        $booking->save();

        return $booking;
    }
}
