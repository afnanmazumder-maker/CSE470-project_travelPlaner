<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\DestinationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TripApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Destination $paris;

    private Destination $rome;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DestinationSeeder::class);
        $this->user = User::factory()->create();
        $this->paris = Destination::where('name', 'Paris')->firstOrFail();
        $this->rome = Destination::where('name', 'Rome')->firstOrFail();
        Sanctum::actingAs($this->user);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Europe tour',
            'start_date' => now()->addDays(10)->toDateString(),
            'end_date' => now()->addDays(15)->toDateString(),
            'travelers' => 2,
            'destination_ids' => [$this->paris->id, $this->rome->id],
        ], $overrides);
    }

    public function test_trip_routes_require_login(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/my-trips')->assertUnauthorized();
    }

    public function test_create_saves_trip_with_ordered_stops(): void
    {
        $this->postJson('/api/my-trips', $this->payload(['destination_ids' => [$this->rome->id, $this->paris->id]]))
            ->assertCreated()
            ->assertJsonPath('title', 'Europe tour')
            ->assertJsonPath('travelers', 2)
            ->assertJsonPath('day_count', 6)
            ->assertJsonPath('destinations.0.name', 'Rome')
            ->assertJsonPath('destinations.1.name', 'Paris');
    }

    public function test_create_validates_input(): void
    {
        $this->postJson('/api/my-trips', $this->payload(['title' => '', 'destination_ids' => []]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'destination_ids']);

        $this->postJson('/api/my-trips', $this->payload(['end_date' => now()->toDateString()]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');

        $this->postJson('/api/my-trips', $this->payload(['end_date' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');

        $this->postJson('/api/my-trips', $this->payload(['destination_ids' => [$this->paris->id, $this->paris->id]]))
            ->assertUnprocessable();
    }

    public function test_trip_without_dates_is_allowed_and_is_planning(): void
    {
        $this->postJson('/api/my-trips', $this->payload(['start_date' => null, 'end_date' => null]))
            ->assertCreated()
            ->assertJsonPath('status', 'planning')
            ->assertJsonPath('day_count', null);
    }

    public function test_status_follows_the_dates(): void
    {
        $cases = [
            'upcoming' => [now()->addDays(3), now()->addDays(6)],
            'ongoing' => [now()->subDay(), now()->addDay()],
            'completed' => [now()->subDays(6), now()->subDays(3)],
        ];

        foreach ($cases as $status => [$start, $end]) {
            $this->postJson('/api/my-trips', $this->payload([
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
            ]))->assertCreated()->assertJsonPath('status', $status);
        }
    }

    public function test_index_lists_only_active_trips_of_the_user_unless_archived_is_asked_for(): void
    {
        $mine = $this->postJson('/api/my-trips', $this->payload(['title' => 'Mine']))->json('id');
        $old = $this->postJson('/api/my-trips', $this->payload(['title' => 'Old']))->json('id');
        $this->postJson("/api/my-trips/{$old}/archive")->assertOk()->assertJsonPath('archived', true);

        User::factory()->create()->trips()->create(['title' => 'Not mine', 'travelers' => 1]);

        $this->getJson('/api/my-trips')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $mine);

        $this->getJson('/api/my-trips?archived=1')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $old);
    }

    public function test_archived_trip_can_be_restored(): void
    {
        $id = $this->postJson('/api/my-trips', $this->payload())->json('id');
        $this->postJson("/api/my-trips/{$id}/archive")->assertOk();

        $this->deleteJson("/api/my-trips/{$id}/archive")
            ->assertOk()
            ->assertJsonPath('archived', false);

        $this->getJson('/api/my-trips')->assertJsonCount(1);
    }

    public function test_update_changes_details_and_replaces_stops(): void
    {
        $id = $this->postJson('/api/my-trips', $this->payload())->json('id');

        $this->putJson("/api/my-trips/{$id}", $this->payload([
            'title' => 'Rome only',
            'travelers' => 4,
            'destination_ids' => [$this->rome->id],
        ]))
            ->assertOk()
            ->assertJsonPath('title', 'Rome only')
            ->assertJsonPath('travelers', 4)
            ->assertJsonCount(1, 'destinations');

        $this->assertDatabaseCount('trip_destinations', 1);
    }

    public function test_duplicate_copies_stops_but_not_dates(): void
    {
        $id = $this->postJson('/api/my-trips', $this->payload())->json('id');

        $this->postJson("/api/my-trips/{$id}/duplicate")
            ->assertCreated()
            ->assertJsonPath('title', 'Copy of Europe tour')
            ->assertJsonPath('travelers', 2)
            ->assertJsonPath('status', 'planning')
            ->assertJsonPath('start_date', null)
            ->assertJsonPath('destinations.1.name', 'Rome');

        $this->assertSame(2, Trip::count());
    }

    public function test_trip_can_be_deleted_together_with_its_stops(): void
    {
        $id = $this->postJson('/api/my-trips', $this->payload())->json('id');

        $this->deleteJson("/api/my-trips/{$id}")->assertOk();

        $this->assertDatabaseMissing('trips', ['id' => $id]);
        $this->assertDatabaseCount('trip_destinations', 0);
        $this->getJson("/api/my-trips/{$id}")->assertNotFound();
    }

    public function test_other_users_cannot_see_or_change_a_trip(): void
    {
        $id = $this->postJson('/api/my-trips', $this->payload())->json('id');
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/my-trips/{$id}")->assertForbidden();
        $this->putJson("/api/my-trips/{$id}", $this->payload())->assertForbidden();
        $this->postJson("/api/my-trips/{$id}/duplicate")->assertForbidden();
        $this->postJson("/api/my-trips/{$id}/archive")->assertForbidden();
        $this->deleteJson("/api/my-trips/{$id}")->assertForbidden();
        $this->assertDatabaseHas('trips', ['id' => $id]);
    }
}
