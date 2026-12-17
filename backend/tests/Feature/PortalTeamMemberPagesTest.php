<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalTeamMemberPagesTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->business = Business::factory()->create();
    }

    public function test_only_the_owner_can_access_team_members_pages(): void
    {
        $owner = User::factory()->for($this->business)->create(['role' => User::ROLE_OWNER]);
        $shopAdmin = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);
        $manager = User::factory()->for($this->business)->create(['role' => User::ROLE_LOCATION_MANAGER]);

        $this->actingAs($owner)->get('/team-members')->assertOk();
        $this->actingAs($owner)->get('/team-members/create')->assertOk();
        $this->actingAs($shopAdmin)->get('/team-members')->assertForbidden();
        $this->actingAs($manager)->get('/team-members')->assertForbidden();
    }

    public function test_the_owner_appears_in_the_list_alongside_delegated_team_members(): void
    {
        $owner = User::factory()->for($this->business)->create(['role' => User::ROLE_OWNER, 'name' => 'Business Owner']);
        User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN, 'name' => 'Jamie Admin']);

        $response = $this->actingAs($owner)->get('/team-members');

        $response->assertOk();
        $response->assertSee('Business Owner');
        $response->assertSee('(You)');
        $response->assertSee('Jamie Admin');
    }

    public function test_owner_can_create_a_shop_admin_team_member(): void
    {
        $owner = User::factory()->for($this->business)->create(['role' => User::ROLE_OWNER]);

        $this->actingAs($owner)
            ->post('/team-members', [
                'name' => 'Jamie Admin',
                'email' => 'jamie@example.com',
                'password' => 'password123',
                'role' => 'shop_admin',
            ])
            ->assertRedirect(route('portal.team-members.index'));

        $this->assertDatabaseHas('users', [
            'business_id' => $this->business->id,
            'email' => 'jamie@example.com',
            'role' => 'shop_admin',
        ]);
    }

    public function test_owner_can_create_a_location_manager_team_member_with_locations(): void
    {
        $owner = User::factory()->for($this->business)->create(['role' => User::ROLE_OWNER]);
        $location = Location::factory()->for($this->business)->create();

        $this->actingAs($owner)
            ->post('/team-members', [
                'name' => 'Jamie Manager',
                'email' => 'jamie2@example.com',
                'password' => 'password123',
                'role' => 'location_manager',
                'location_ids' => [$location->id],
            ])
            ->assertRedirect(route('portal.team-members.index'));

        $user = User::where('email', 'jamie2@example.com')->firstOrFail();
        $this->assertSame([$location->id], $user->locations->pluck('id')->all());
    }

    public function test_owner_can_update_and_deactivate_a_team_member(): void
    {
        $owner = User::factory()->for($this->business)->create(['role' => User::ROLE_OWNER]);
        $teamMember = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN, 'name' => 'Old Name']);

        $this->actingAs($owner)
            ->put("/team-members/{$teamMember->id}", [
                'name' => 'New Name',
                'email' => $teamMember->email,
                'role' => 'shop_admin',
            ])
            ->assertRedirect();
        $this->assertDatabaseHas('users', ['id' => $teamMember->id, 'name' => 'New Name']);

        $this->actingAs($owner)
            ->patch("/team-members/{$teamMember->id}/status", ['status' => 'inactive'])
            ->assertRedirect();
        $this->assertDatabaseHas('users', ['id' => $teamMember->id, 'status' => 'inactive']);
    }

    public function test_the_owner_account_cannot_be_edited_or_deactivated_through_this_page(): void
    {
        $owner = User::factory()->for($this->business)->create(['role' => User::ROLE_OWNER]);

        $this->actingAs($owner)->get("/team-members/{$owner->id}/edit")->assertForbidden();
        $this->actingAs($owner)->put("/team-members/{$owner->id}", ['name' => 'New Name', 'email' => $owner->email])->assertForbidden();
        $this->actingAs($owner)->patch("/team-members/{$owner->id}/status", ['status' => 'inactive'])->assertForbidden();
    }
}
