<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PortalAuthTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->business = Business::factory()->create();
    }

    public function test_a_shop_admin_can_log_in_with_valid_credentials(): void
    {
        User::factory()->for($this->business)->create([
            'email' => 'admin@example.com',
            'password' => Hash::make('password123'),
            'role' => User::ROLE_SHOP_ADMIN,
        ]);

        $response = $this->post('/login', [
            'email' => 'admin@example.com',
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('portal.dashboard'));
        $this->assertAuthenticated();
    }

    public function test_login_fails_with_an_incorrect_password(): void
    {
        User::factory()->for($this->business)->create([
            'email' => 'admin@example.com',
            'password' => Hash::make('password123'),
            'role' => User::ROLE_SHOP_ADMIN,
        ]);

        $response = $this->post('/login', [
            'email' => 'admin@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_logout_clears_the_session(): void
    {
        $user = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);

        $response = $this->actingAs($user)->post('/logout');

        $response->assertRedirect(route('portal.login'));
        $this->assertGuest();
    }

    public function test_an_already_logged_in_user_is_redirected_away_from_the_login_page(): void
    {
        $user = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);

        $response = $this->actingAs($user)->get('/login');

        $response->assertRedirect();
    }
}
