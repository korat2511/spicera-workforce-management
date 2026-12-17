<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PortalUserApiTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->business = Business::factory()->create();
    }

    public function test_owner_can_create_a_shop_admin(): void
    {
        Sanctum::actingAs(User::factory()->for($this->business)->create(['role' => User::ROLE_OWNER]));

        $this->postJson('/api/v1/portal-users', [
            'name' => 'Jamie Admin',
            'email' => 'jamie@example.com',
            'password' => 'password123',
            'role' => 'shop_admin',
        ])
            ->assertCreated()
            ->assertJsonPath('data.role', 'shop_admin')
            ->assertJsonCount(0, 'data.locations');
    }

    public function test_owner_can_create_a_location_manager_with_locations(): void
    {
        Sanctum::actingAs(User::factory()->for($this->business)->create(['role' => User::ROLE_OWNER]));
        $location = Location::factory()->for($this->business)->create();

        $this->postJson('/api/v1/portal-users', [
            'name' => 'Jamie Manager',
            'email' => 'jamie2@example.com',
            'password' => 'password123',
            'role' => 'location_manager',
            'location_ids' => [$location->id],
        ])
            ->assertCreated()
            ->assertJsonPath('data.role', 'location_manager')
            ->assertJsonCount(1, 'data.locations');
    }

    public function test_creating_a_location_manager_without_locations_fails_validation(): void
    {
        Sanctum::actingAs(User::factory()->for($this->business)->create(['role' => User::ROLE_OWNER]));

        $this->postJson('/api/v1/portal-users', [
            'name' => 'Jamie Manager',
            'email' => 'jamie3@example.com',
            'password' => 'password123',
            'role' => 'location_manager',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['location_ids']);
    }

    public function test_duplicate_email_fails_validation(): void
    {
        Sanctum::actingAs(User::factory()->for($this->business)->create(['role' => User::ROLE_OWNER]));
        User::factory()->for($this->business)->create(['email' => 'taken@example.com']);

        $this->postJson('/api/v1/portal-users', [
            'name' => 'Jamie Admin',
            'email' => 'taken@example.com',
            'password' => 'password123',
            'role' => 'shop_admin',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_owner_can_list_and_filter_portal_users_by_role(): void
    {
        Sanctum::actingAs(User::factory()->for($this->business)->create(['role' => User::ROLE_OWNER]));
        User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);
        User::factory()->for($this->business)->create(['role' => User::ROLE_LOCATION_MANAGER]);

        $this->getJson('/api/v1/portal-users?role=shop_admin')
            ->assertOk()
            ->assertJsonCount(1, 'data.portal_users');
    }

    public function test_owner_can_update_a_portal_users_role_and_locations(): void
    {
        Sanctum::actingAs(User::factory()->for($this->business)->create(['role' => User::ROLE_OWNER]));
        $user = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);
        $location = Location::factory()->for($this->business)->create();

        $this->patchJson("/api/v1/portal-users/{$user->id}", [
            'role' => 'location_manager',
            'location_ids' => [$location->id],
        ])
            ->assertOk()
            ->assertJsonPath('data.role', 'location_manager')
            ->assertJsonCount(1, 'data.locations');
    }

    public function test_owner_can_deactivate_a_portal_user(): void
    {
        Sanctum::actingAs(User::factory()->for($this->business)->create(['role' => User::ROLE_OWNER]));
        $user = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);

        $this->patchJson("/api/v1/portal-users/{$user->id}/status", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');
    }

    public function test_a_non_owner_sanctum_user_is_forbidden_from_managing_portal_users(): void
    {
        Sanctum::actingAs(User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]));

        $this->getJson('/api/v1/portal-users')->assertForbidden();
    }

    public function test_the_owner_appears_in_the_unfiltered_list(): void
    {
        $owner = User::factory()->for($this->business)->create(['role' => User::ROLE_OWNER, 'name' => 'Business Owner']);
        Sanctum::actingAs($owner);
        User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);

        $this->getJson('/api/v1/portal-users')
            ->assertOk()
            ->assertJsonCount(2, 'data.portal_users')
            ->assertJsonFragment(['name' => 'Business Owner', 'role' => 'owner']);
    }

    public function test_the_owner_account_cannot_be_updated_or_deactivated_through_this_endpoint(): void
    {
        $owner = User::factory()->for($this->business)->create(['role' => User::ROLE_OWNER]);
        Sanctum::actingAs($owner);

        $this->patchJson("/api/v1/portal-users/{$owner->id}", ['name' => 'New Name'])->assertForbidden();
        $this->patchJson("/api/v1/portal-users/{$owner->id}/status", ['status' => 'inactive'])->assertForbidden();
    }
}
