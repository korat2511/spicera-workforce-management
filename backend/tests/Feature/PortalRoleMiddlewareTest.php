<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalRoleMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->business = Business::factory()->create();
    }

    public function test_a_guest_is_redirected_to_login(): void
    {
        $response = $this->get('/attendance');

        $response->assertRedirect(route('portal.login'));
    }

    public function test_the_business_owner_can_access_the_portal(): void
    {
        $owner = User::factory()->for($this->business)->create(['role' => User::ROLE_OWNER]);

        $response = $this->actingAs($owner)->get('/attendance');

        $response->assertOk();
    }

    public function test_a_shop_admin_can_access_the_portal(): void
    {
        $shopAdmin = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);

        $response = $this->actingAs($shopAdmin)->get('/attendance');

        $response->assertOk();
    }

    public function test_a_location_manager_can_access_the_portal(): void
    {
        $manager = User::factory()->for($this->business)->create(['role' => User::ROLE_LOCATION_MANAGER]);

        $response = $this->actingAs($manager)->get('/attendance');

        $response->assertOk();
    }
}
