<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Notification;
use App\Models\NotificationPreference;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->user = User::factory()->create();
    }

    public function test_notifications_need_a_login(): void
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
        $this->getJson('/api/notification-settings')->assertUnauthorized();
        $this->postJson('/api/reminders/run')->assertUnauthorized();
    }

    public function test_the_inbox_lists_only_my_in_app_notifications_newest_first(): void
    {
        $this->travelTo('2026-12-01 09:00');
        $this->notification($this->user, 'Older reminder');
        $this->travelTo('2026-12-01 10:00');
        $this->notification($this->user, 'Newer reminder');
        $this->notification($this->user, 'Email only', ['in_app' => false]);
        $this->notification(User::factory()->create(), 'Someone else');
        Sanctum::actingAs($this->user);

        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', 'Newer reminder')
            ->assertJsonPath('data.0.is_read', false)
            ->assertJsonPath('data.0.type_label', 'Flight within 24 hours')
            ->assertJsonMissingPath('data.0.dedupe_key')
            ->assertJsonPath('unread_count', 2);
    }

    public function test_marking_read_and_the_unread_filter(): void
    {
        $first = $this->notification($this->user, 'First');
        $this->notification($this->user, 'Second');
        Sanctum::actingAs($this->user);

        $this->postJson("/api/notifications/{$first->id}/read")
            ->assertOk()
            ->assertJsonPath('notification.is_read', true)
            ->assertJsonPath('unread_count', 1);

        $this->getJson('/api/notifications?filter=unread')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Second');
        $this->getJson('/api/notifications/unread-count')->assertOk()->assertJsonPath('unread_count', 1);

        $this->postJson('/api/notifications/read-all')->assertOk()->assertJsonPath('marked', 1)->assertJsonPath('unread_count', 0);
        $this->getJson('/api/notifications?filter=unread')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/notifications?filter=old')->assertUnprocessable()->assertJsonValidationErrors('filter');
    }

    public function test_deleting_a_notification(): void
    {
        $notification = $this->notification($this->user, 'Delete me');
        Sanctum::actingAs($this->user);

        $this->deleteJson("/api/notifications/{$notification->id}")->assertOk()->assertJsonPath('unread_count', 0);
        $this->assertDatabaseMissing('trip_notifications', ['id' => $notification->id]);
    }

    public function test_someone_elses_notification_cannot_be_read_or_deleted(): void
    {
        $notification = $this->notification(User::factory()->create(), 'Private');
        Sanctum::actingAs($this->user);

        $this->postJson("/api/notifications/{$notification->id}/read")->assertForbidden();
        $this->deleteJson("/api/notifications/{$notification->id}")->assertForbidden();
        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_settings_start_with_the_defaults(): void
    {
        Sanctum::actingAs($this->user);

        $types = $this->getJson('/api/notification-settings')
            ->assertOk()
            ->assertJsonPath('email_enabled', true)
            ->assertJsonPath('in_app_enabled', true)
            ->assertJsonPath('daily_digest', true)
            ->assertJsonPath('digest_time', '07:00')
            ->assertJsonPath('checkin_lead_hours', 48)
            ->assertJsonPath('deadline_lead_days', 3)
            ->json('types');

        $this->assertCount(8, $types);
        $this->assertSame(['type' => 'price_drop', 'label' => 'Flight price drop', 'in_app' => true, 'email' => true, 'email_available' => false], $types[7]);
    }

    public function test_settings_are_saved_and_types_are_merged(): void
    {
        Sanctum::actingAs($this->user);

        $this->putJson('/api/notification-settings', [
            'checkin_lead_hours' => 24,
            'digest_time' => '06:30',
            'types' => ['payment_due' => ['email' => false]],
        ])->assertOk()->assertJsonPath('checkin_lead_hours', 24)->assertJsonPath('digest_time', '06:30');

        $this->putJson('/api/notification-settings', ['types' => ['payment_due' => ['in_app' => false]]])->assertOk();

        $preference = NotificationPreference::where('user_id', $this->user->id)->sole();
        $this->assertEquals(['in_app' => false, 'email' => false], $preference->types['payment_due']);
        $this->assertFalse($preference->allows('payment_due', 'in_app'));
        $this->assertTrue($preference->allows('flight_soon', 'email'));
        $this->assertFalse($preference->allows('price_drop', 'email'));
    }

    public function test_invalid_settings_are_rejected(): void
    {
        Sanctum::actingAs($this->user);

        $this->putJson('/api/notification-settings', ['checkin_lead_hours' => 100])->assertUnprocessable()->assertJsonValidationErrors('checkin_lead_hours');
        $this->putJson('/api/notification-settings', ['deadline_lead_days' => 0])->assertUnprocessable()->assertJsonValidationErrors('deadline_lead_days');
        $this->putJson('/api/notification-settings', ['digest_time' => '7am'])->assertUnprocessable()->assertJsonValidationErrors('digest_time');
        $this->putJson('/api/notification-settings', ['types' => ['birthday' => ['email' => true]]])->assertUnprocessable()->assertJsonValidationErrors('types');
    }

    public function test_running_reminders_now_only_covers_the_signed_in_traveler(): void
    {
        $this->travelTo('2026-12-01 09:00');
        $other = User::factory()->create();
        $this->flightFor($this->user, '2026-12-02 06:00');
        $this->flightFor($other, '2026-12-02 07:00');
        Sanctum::actingAs($this->user);

        $this->postJson('/api/reminders/run')
            ->assertOk()
            ->assertJsonPath('sent.flight_soon', 1)
            ->assertJsonPath('sent.checkin_open', 1)
            ->assertJsonPath('total', 2)
            ->assertJsonPath('unread_count', 2);

        $this->assertSame(0, Notification::where('user_id', $other->id)->count());
        $this->postJson('/api/reminders/run')->assertOk()->assertJsonPath('total', 0);
    }

    private function notification(User $user, string $title, array $overrides = []): Notification
    {
        $notification = new Notification(array_merge([
            'type' => 'flight_soon', 'title' => $title, 'message' => 'Departs soon.', 'url' => '/timeline',
            'dedupe_key' => 'test:'.$title.':'.$user->id, 'in_app' => true,
        ], $overrides));
        $notification->user()->associate($user);
        $notification->save();

        return $notification;
    }

    private function flightFor(User $user, string $departs): Booking
    {
        $booking = new Booking(['type' => 'flight', 'title' => 'BG388 Dhaka to Bangkok', 'start_at' => $departs, 'status' => 'confirmed']);
        $booking->user()->associate($user);
        $booking->save();

        return $booking;
    }
}
