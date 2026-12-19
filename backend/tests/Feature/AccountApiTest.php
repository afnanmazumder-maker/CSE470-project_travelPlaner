<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AccountApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->user = User::factory()->create([
            'name' => 'Tahmid',
            'email' => 'tahmid@example.com',
            'password' => Hash::make('old-password'),
        ]);
        Sanctum::actingAs($this->user);
    }

    public function test_account_routes_require_login(): void
    {
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/account', ['name' => 'X'])->assertUnauthorized();
        $this->putJson('/api/account/password', [])->assertUnauthorized();
    }

    public function test_name_can_be_changed(): void
    {
        $this->postJson('/api/account', ['name' => 'Tahmid Islam'])
            ->assertOk()
            ->assertJsonPath('name', 'Tahmid Islam');

        $this->assertSame('Tahmid Islam', $this->user->fresh()->name);
    }

    public function test_name_is_required(): void
    {
        $this->postJson('/api/account', ['name' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_email_is_locked_even_if_sent(): void
    {
        $this->postJson('/api/account', ['name' => 'Tahmid', 'email' => 'hacker@example.com'])
            ->assertOk()
            ->assertJsonPath('email', 'tahmid@example.com');

        $this->assertSame('tahmid@example.com', $this->user->fresh()->email);
    }

    public function test_photo_can_be_uploaded_replaced_and_removed(): void
    {
        $first = $this->post('/api/account', [
            'name' => 'Tahmid',
            'avatar' => UploadedFile::fake()->image('me.jpg', 300, 300),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertNotNull($first->json('avatar_url'));
        $this->assertArrayNotHasKey('avatar_path', $first->json());
        $firstPath = $this->user->fresh()->avatar_path;
        Storage::disk('public')->assertExists($firstPath);

        $this->post('/api/account', [
            'name' => 'Tahmid',
            'avatar' => UploadedFile::fake()->image('new.png', 300, 300),
        ], ['Accept' => 'application/json'])->assertOk();

        Storage::disk('public')->assertMissing($firstPath);
        $secondPath = $this->user->fresh()->avatar_path;
        Storage::disk('public')->assertExists($secondPath);

        $this->postJson('/api/account', ['name' => 'Tahmid', 'remove_avatar' => true])
            ->assertOk()
            ->assertJsonPath('avatar_url', null);

        Storage::disk('public')->assertMissing($secondPath);
    }

    public function test_photo_must_be_a_small_image(): void
    {
        $this->post('/api/account', [
            'name' => 'Tahmid',
            'avatar' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('avatar');

        $this->post('/api/account', [
            'name' => 'Tahmid',
            'avatar' => UploadedFile::fake()->image('huge.jpg')->size(5000),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('avatar');
    }

    public function test_password_can_be_changed_with_the_current_one(): void
    {
        $this->putJson('/api/account/password', [
            'current_password' => 'old-password',
            'password' => 'new-password-1',
            'password_confirmation' => 'new-password-1',
        ])->assertOk();

        $this->assertTrue(Hash::check('new-password-1', $this->user->fresh()->password));
    }

    public function test_password_change_needs_the_right_current_password(): void
    {
        $this->putJson('/api/account/password', [
            'current_password' => 'wrong',
            'password' => 'new-password-1',
            'password_confirmation' => 'new-password-1',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->assertTrue(Hash::check('old-password', $this->user->fresh()->password));
    }

    public function test_new_password_must_be_confirmed_and_long_enough(): void
    {
        $this->putJson('/api/account/password', [
            'current_password' => 'old-password',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_user_endpoint_includes_the_photo_link_but_not_the_stored_path(): void
    {
        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('avatar_url', null)
            ->assertJsonMissingPath('avatar_path');
    }
}
