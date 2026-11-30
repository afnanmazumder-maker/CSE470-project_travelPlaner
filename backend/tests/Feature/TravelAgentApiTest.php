<?php

namespace Tests\Feature;

use App\Models\Accommodation;
use App\Models\Destination;
use App\Models\TravelAgent;
use App\Models\User;
use Database\Seeders\DestinationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TravelAgentApiTest extends TestCase
{
    use RefreshDatabase;

    private Destination $tokyo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DestinationSeeder::class);
        $this->travelTo('2026-12-01 10:00');
        Mail::fake();
        $this->tokyo = Destination::where('name', 'Tokyo')->firstOrFail();
    }

    public function test_a_traveler_becomes_a_travel_agent(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/agent/profile')->assertOk()->assertJsonPath('is_agent', false);
        $this->postJson('/api/agent/profile', ['agency_name' => 'Dhaka Trails', 'license_no' => 'BTA-1024'])
            ->assertCreated()
            ->assertJsonPath('profile.agency_name', 'Dhaka Trails');

        $this->assertSame(TravelAgent::ROLE, $user->fresh()->role);
        $this->getJson('/api/agent/profile')->assertOk()->assertJsonPath('is_agent', true);
    }

    public function test_an_admin_cannot_become_an_agent_and_travelers_cannot_manage_listings(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        Sanctum::actingAs($admin);
        $this->postJson('/api/agent/profile', ['agency_name' => 'X', 'license_no' => 'Y'])->assertUnprocessable();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/agent/stays')->assertForbidden();
        $this->postJson('/api/agent/stays', $this->listing())->assertForbidden();
    }

    public function test_an_agent_lists_a_stay_that_travelers_can_find_and_price(): void
    {
        $agent = $this->agent();
        Sanctum::actingAs($agent);

        $id = $this->postJson('/api/agent/stays', $this->listing())
            ->assertCreated()
            ->assertJsonPath('agent_id', $agent->id)
            ->assertJsonPath('rating', 0.0)
            ->assertJsonPath('policy.total_rooms', 6)
            ->assertJsonPath('policy.free_cancellation_days', 3)
            ->assertJsonPath('upcoming_bookings', 0)
            ->json('id');

        Sanctum::actingAs(User::factory()->create());
        $found = $this->getJson("/api/stays/search?destination_id={$this->tokyo->id}")->assertOk()->json('results');
        $this->assertContains($id, array_column($found, 'id'));

        $this->getJson("/api/stays/{$id}/quote?check_in=2026-12-10&check_out=2026-12-12&guests=2")
            ->assertOk()
            ->assertJsonPath('total', 264.0)
            ->assertJsonPath('rooms_left', 6)
            ->assertJsonPath('check_in_at', '2026-12-10T15:00');
    }

    public function test_a_listing_must_be_near_its_destination(): void
    {
        Sanctum::actingAs($this->agent());

        $this->postJson('/api/agent/stays', $this->listing(['latitude' => 34.6937, 'longitude' => 135.5023]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('latitude');
    }

    public function test_agents_manage_only_their_own_listings(): void
    {
        Sanctum::actingAs($this->agent());
        $id = $this->postJson('/api/agent/stays', $this->listing())->json('id');

        Sanctum::actingAs($this->agent());
        $this->putJson("/api/agent/stays/{$id}", $this->listing(['price_per_night' => 1]))->assertUnprocessable();
        $this->putJson("/api/agent/stays/{$id}", $this->listing())->assertForbidden();
        $this->deleteJson("/api/agent/stays/{$id}")->assertForbidden();
        $this->getJson('/api/agent/stays')->assertOk()->assertJsonCount(0);
    }

    public function test_rooms_cannot_drop_below_bookings_and_a_booked_stay_cannot_be_removed(): void
    {
        $agent = $this->agent();
        Sanctum::actingAs($agent);
        $id = $this->postJson('/api/agent/stays', $this->listing())->json('id');

        $traveler = User::factory()->create(['name' => 'Ashik']);
        Sanctum::actingAs($traveler);
        $this->postJson("/api/stays/{$id}/book", ['check_in' => '2026-12-10', 'check_out' => '2026-12-12', 'guests' => 8, 'status' => 'confirmed'])
            ->assertCreated()
            ->assertJsonPath('quote.rooms', 4);

        Sanctum::actingAs($agent);
        $this->putJson("/api/agent/stays/{$id}", $this->listing(['total_rooms' => 3]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('total_rooms');
        $this->putJson("/api/agent/stays/{$id}", $this->listing(['total_rooms' => 4, 'price_per_night' => 140]))
            ->assertOk()
            ->assertJsonPath('price_per_night', 140.0);
        $this->deleteJson("/api/agent/stays/{$id}")->assertUnprocessable()->assertJsonValidationErrors('listing');

        $this->getJson('/api/agent/bookings')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.guest_name', 'Ashik')
            ->assertJsonPath('0.rooms', 4)
            ->assertJsonPath('0.status', 'confirmed');
    }

    public function test_a_stay_without_bookings_can_be_removed(): void
    {
        Sanctum::actingAs($this->agent());
        $id = $this->postJson('/api/agent/stays', $this->listing())->json('id');

        $this->deleteJson("/api/agent/stays/{$id}")->assertOk();
        $this->assertNull(Accommodation::find($id));
    }

    private function agent(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => TravelAgent::ROLE])->save();

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function listing(array $overrides = []): array
    {
        return array_merge([
            'destination_id' => $this->tokyo->id, 'name' => 'Nakameguro River Inn', 'property_type' => 'guesthouse',
            'price_per_night' => 120, 'latitude' => 35.6440, 'longitude' => 139.6990, 'address' => 'Nakameguro, Tokyo',
            'amenities' => ['wifi', 'breakfast'], 'description' => 'Quiet rooms by the river.',
            'total_rooms' => 6, 'max_guests_per_room' => 2, 'free_cancellation_days' => 3, 'tax_percent' => 10,
            'cleaning_fee' => 0, 'check_in_time' => '15:00', 'check_out_time' => '11:00', 'pay_at_property' => true,
        ], $overrides);
    }
}
