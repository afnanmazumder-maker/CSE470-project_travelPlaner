<?php

namespace Tests\Feature;

use App\Models\Accommodation;
use App\Models\Budget;
use App\Models\Destination;
use App\Models\StayShortlistItem;
use App\Models\TripMember;
use App\Models\User;
use Database\Seeders\DestinationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StayShortlistApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Budget $trip;

    private Accommodation $stay;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DestinationSeeder::class);
        $this->travelTo('2026-12-01 10:00');

        $tokyo = Destination::where('name', 'Tokyo')->firstOrFail();
        $this->owner = User::factory()->create(['name' => 'Ramisa']);
        $this->trip = $this->owner->budgets()->create([
            'title' => 'Tokyo trip', 'destination_id' => $tokyo->id,
            'days' => 3, 'travelers' => 4, 'comfort' => 'moderate', 'planned' => ['stay' => 400],
        ]);
        $this->stay = Accommodation::create([
            'destination_id' => $tokyo->id, 'name' => 'Shinjuku Hotel', 'property_type' => 'hotel', 'price_per_night' => 150,
            'rating' => 4.4, 'review_count' => 210, 'latitude' => 35.69, 'longitude' => 139.70,
            'address' => 'Shinjuku, Tokyo', 'amenities' => ['wifi', 'breakfast'],
        ]);
    }

    public function test_adding_a_stay_shows_it_with_a_price_quote(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/stay-shortlist', $this->payload())
            ->assertCreated()
            ->assertJsonPath('accommodation.name', 'Shinjuku Hotel')
            ->assertJsonPath('check_in', '2026-12-10')
            ->assertJsonPath('can_edit', true)
            ->assertJsonPath('dates_passed', false)
            ->assertJsonPath('quote.nights', 3)
            ->assertJsonPath('quote.total', 495.0);

        $this->getJson('/api/stay-shortlist')->assertOk()->assertJsonCount(1)->assertJsonPath('0.user.name', 'Ramisa');
    }

    public function test_adding_the_same_stay_again_updates_it(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/stay-shortlist', $this->payload())->assertCreated();
        $this->postJson('/api/stay-shortlist', $this->payload(['check_out' => '2026-12-15', 'guests' => 3]))
            ->assertOk()
            ->assertJsonPath('check_out', '2026-12-15')
            ->assertJsonPath('quote.rooms', 2);

        $this->assertSame(1, StayShortlistItem::count());
    }

    public function test_my_shortlist_is_private(): void
    {
        Sanctum::actingAs($this->owner);
        $item = $this->postJson('/api/stay-shortlist', $this->payload())->json('id');

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/stay-shortlist')->assertOk()->assertJsonCount(0);
        $this->putJson("/api/stay-shortlist/{$item}", $this->payload())->assertForbidden();
        $this->deleteJson("/api/stay-shortlist/{$item}")->assertForbidden();
    }

    public function test_changing_dates_and_guests_reprices_the_stay(): void
    {
        Sanctum::actingAs($this->owner);
        $item = $this->postJson('/api/stay-shortlist', $this->payload())->json('id');

        $this->putJson("/api/stay-shortlist/{$item}", $this->payload(['check_out' => '2026-12-11', 'guests' => 4, 'note' => 'Near the station']))
            ->assertOk()
            ->assertJsonPath('quote.nights', 1)
            ->assertJsonPath('quote.rooms', 2)
            ->assertJsonPath('quote.total', 330.0)
            ->assertJsonPath('note', 'Near the station');
    }

    public function test_a_trip_shortlist_is_shared_with_members_and_editable_by_editors(): void
    {
        $editor = TripMember::factory()->for($this->trip)->role('editor')->create()->user;
        $viewer = TripMember::factory()->for($this->trip)->role('viewer')->create()->user;
        $tripPayload = $this->payload(['budget_id' => $this->trip->id]);

        Sanctum::actingAs($viewer);
        $this->postJson('/api/stay-shortlist', $tripPayload)->assertForbidden();

        Sanctum::actingAs($editor);
        $item = $this->postJson('/api/stay-shortlist', $tripPayload)->assertCreated()->json('id');

        Sanctum::actingAs($viewer);
        $this->getJson("/api/stay-shortlist?budget_id={$this->trip->id}")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.budget.title', 'Tokyo trip')
            ->assertJsonPath('0.can_edit', false);
        $this->deleteJson("/api/stay-shortlist/{$item}")->assertForbidden();

        Sanctum::actingAs($this->owner);
        $this->getJson("/api/stay-shortlist?budget_id={$this->trip->id}")->assertOk()->assertJsonPath('0.can_edit', true);
        $this->deleteJson("/api/stay-shortlist/{$item}")->assertOk();
        $this->assertSame(0, StayShortlistItem::count());
    }

    public function test_strangers_cannot_see_a_trip_shortlist(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/stay-shortlist?budget_id={$this->trip->id}")->assertForbidden();
    }

    public function test_past_dates_show_without_a_price(): void
    {
        $item = new StayShortlistItem([
            'accommodation_id' => $this->stay->id, 'check_in' => '2026-11-20', 'check_out' => '2026-11-22', 'guests' => 2, 'rooms' => 1,
        ]);
        $item->user()->associate($this->owner);
        $item->save();
        Sanctum::actingAs($this->owner);

        $this->getJson('/api/stay-shortlist')->assertOk()->assertJsonPath('0.dates_passed', true)->assertJsonPath('0.quote', null);
        $this->postJson('/api/stay-shortlist', $this->payload(['check_in' => '2026-11-25']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('check_in');
    }

    public function test_the_shortlist_needs_a_login(): void
    {
        $this->getJson('/api/stay-shortlist')->assertUnauthorized();
        $this->postJson('/api/stay-shortlist', $this->payload())->assertUnauthorized();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'accommodation_id' => $this->stay->id, 'check_in' => '2026-12-10', 'check_out' => '2026-12-13', 'guests' => 2,
        ], $overrides);
    }
}
