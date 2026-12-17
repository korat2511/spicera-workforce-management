<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Business;
use App\Models\Location;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalAttendanceScopingTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Location $locationA;

    private Location $locationB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->business = Business::factory()->create();
        $this->locationA = Location::factory()->for($this->business)->create(['name' => 'Location A']);
        $this->locationB = Location::factory()->for($this->business)->create(['name' => 'Location B']);
    }

    public function test_a_location_manager_only_sees_staff_assigned_to_their_locations(): void
    {
        $manager = User::factory()->for($this->business)->create(['role' => User::ROLE_LOCATION_MANAGER]);
        $manager->locations()->attach($this->locationA);

        $staffA = Staff::factory()->for($this->business)->create(['first_name' => 'Staffer', 'last_name' => 'Alpha']);
        $staffA->locations()->attach($this->locationA);
        $staffB = Staff::factory()->for($this->business)->create(['first_name' => 'Staffer', 'last_name' => 'Beta']);
        $staffB->locations()->attach($this->locationB);

        $response = $this->actingAs($manager)->get('/attendance');

        $response->assertOk();
        $response->assertSee('Staffer Alpha');
        $response->assertDontSee('Staffer Beta');
    }

    public function test_a_shop_admin_sees_staff_from_every_location(): void
    {
        $shopAdmin = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);

        $staffA = Staff::factory()->for($this->business)->create(['first_name' => 'Staffer', 'last_name' => 'Alpha']);
        $staffA->locations()->attach($this->locationA);
        $staffB = Staff::factory()->for($this->business)->create(['first_name' => 'Staffer', 'last_name' => 'Beta']);
        $staffB->locations()->attach($this->locationB);

        $response = $this->actingAs($shopAdmin)->get('/attendance');

        $response->assertOk();
        $response->assertSee('Staffer Alpha');
        $response->assertSee('Staffer Beta');
    }

    public function test_a_location_manager_cannot_add_a_punch_for_staff_outside_their_locations(): void
    {
        $manager = User::factory()->for($this->business)->create(['role' => User::ROLE_LOCATION_MANAGER]);
        $manager->locations()->attach($this->locationA);

        $staff = Staff::factory()->for($this->business)->create();
        $staff->locations()->attach($this->locationB);

        $response = $this->actingAs($manager)->postJson("/attendance/{$staff->id}/check-in", [
            'recorded_at' => '2026-06-15T09:00',
        ]);

        $response->assertForbidden();
    }

    public function test_a_location_manager_can_add_a_punch_for_staff_in_their_location(): void
    {
        $manager = User::factory()->for($this->business)->create(['role' => User::ROLE_LOCATION_MANAGER]);
        $manager->locations()->attach($this->locationA);

        $staff = Staff::factory()->for($this->business)->create();
        $staff->locations()->attach($this->locationA);

        $response = $this->actingAs($manager)->postJson("/attendance/{$staff->id}/check-in", [
            'recorded_at' => now()->subHour()->format('Y-m-d\TH:i'),
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $this->assertDatabaseHas('attendance_records', [
            'staff_id' => $staff->id,
            'type' => AttendanceRecord::TYPE_CHECK_IN,
        ]);
    }

    public function test_a_staff_member_from_another_business_returns_404(): void
    {
        $manager = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);
        $otherBusiness = Business::factory()->create();
        $staff = Staff::factory()->for($otherBusiness)->create();

        $response = $this->actingAs($manager)->postJson("/attendance/{$staff->id}/check-in", [
            'recorded_at' => now()->subHour()->format('Y-m-d\TH:i'),
        ]);

        $response->assertNotFound();
    }
}
