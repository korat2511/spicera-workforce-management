<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\KioskDevice;
use App\Models\Location;
use App\Models\Shift;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PortalAdminPagesTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Location $location;

    private Shift $shift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->business = Business::factory()->create();
        $this->location = Location::factory()->for($this->business)->create();
        $this->shift = Shift::factory()->for($this->business)->create(['status' => 'active']);
    }

    private function validStaffPayload(array $overrides = []): array
    {
        return array_merge([
            'location_ids' => [$this->location->id],
            'first_name' => 'John',
            'last_name' => 'Smith',
            'phone' => '0412345678',
            'employment_type' => 'Full-time',
            'joining_date' => '2026-01-10',
            'salary_type' => 'Hourly',
            'salary_rate' => 28.50,
            'shift_id' => $this->shift->id,
            'pin' => '123456',
            'pin_confirmation' => '123456',
        ], $overrides);
    }

    public function test_a_shop_admin_can_access_staff_locations_shifts_and_kiosk_pages(): void
    {
        $shopAdmin = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);

        $this->actingAs($shopAdmin)->get('/staff')->assertOk();
        $this->actingAs($shopAdmin)->get('/staff/create')->assertOk();
        $this->actingAs($shopAdmin)->get('/locations')->assertOk();
        $this->actingAs($shopAdmin)->get('/kiosk-devices')->assertOk();
        $this->actingAs($shopAdmin)->get('/shifts')->assertOk();
    }

    public function test_a_location_manager_is_forbidden_from_editing_staff_and_from_locations_shifts_and_kiosk_pages(): void
    {
        $manager = User::factory()->for($this->business)->create(['role' => User::ROLE_LOCATION_MANAGER]);
        $staff = Staff::factory()->for($this->business)->create();
        $staff->locations()->attach($this->location);
        $manager->locations()->attach($this->location);

        $this->actingAs($manager)->get(route('portal.staff.edit', $staff))->assertForbidden();
        $this->actingAs($manager)->get('/locations')->assertForbidden();
        $this->actingAs($manager)->get('/kiosk-devices')->assertForbidden();
        $this->actingAs($manager)->get('/shifts')->assertForbidden();
    }

    public function test_a_location_manager_can_view_staff_scoped_to_all_of_their_locations(): void
    {
        $secondLocation = Location::factory()->for($this->business)->create();
        $otherLocation = Location::factory()->for($this->business)->create();
        $manager = User::factory()->for($this->business)->create(['role' => User::ROLE_LOCATION_MANAGER]);
        $manager->locations()->attach([$this->location->id, $secondLocation->id]);

        $inScope = Staff::factory()->for($this->business)->create(['first_name' => 'Inscope']);
        $inScope->locations()->attach($this->location);
        $alsoInScope = Staff::factory()->for($this->business)->create(['first_name' => 'Alsoinscope']);
        $alsoInScope->locations()->attach($secondLocation);
        $outOfScope = Staff::factory()->for($this->business)->create(['first_name' => 'Outofscope']);
        $outOfScope->locations()->attach($otherLocation);

        $response = $this->actingAs($manager)->get('/staff');

        $response->assertOk();
        $response->assertSee('Inscope');
        $response->assertSee('Alsoinscope');
        $response->assertDontSee('Outofscope');
        $response->assertSee('Add Staff');
    }

    public function test_a_location_manager_can_create_a_staff_member_scoped_to_their_locations(): void
    {
        $otherLocation = Location::factory()->for($this->business)->create();
        $manager = User::factory()->for($this->business)->create(['role' => User::ROLE_LOCATION_MANAGER]);
        $manager->locations()->attach($this->location);

        $this->actingAs($manager)
            ->post('/staff', $this->validStaffPayload(['location_ids' => [$this->location->id, $otherLocation->id]]))
            ->assertRedirect(route('portal.staff.index'));

        $staff = Staff::where('first_name', 'John')->firstOrFail();
        $this->assertEqualsCanonicalizing([$this->location->id], $staff->locations->pluck('id')->all());
    }

    public function test_a_location_manager_cannot_create_a_staff_member_in_a_location_they_dont_manage(): void
    {
        $otherLocation = Location::factory()->for($this->business)->create();
        $manager = User::factory()->for($this->business)->create(['role' => User::ROLE_LOCATION_MANAGER]);
        $manager->locations()->attach($this->location);

        $this->actingAs($manager)
            ->post('/staff', $this->validStaffPayload(['location_ids' => [$otherLocation->id]]))
            ->assertStatus(422);
    }

    public function test_dashboard_is_accessible_to_all_portal_roles_with_scoped_stats(): void
    {
        $owner = User::factory()->for($this->business)->create(['role' => User::ROLE_OWNER]);
        $manager = User::factory()->for($this->business)->create(['role' => User::ROLE_LOCATION_MANAGER]);
        $manager->locations()->attach($this->location);
        Staff::factory()->for($this->business)->create(['status' => 'active'])->locations()->attach($this->location);

        $this->actingAs($owner)->get('/dashboard')->assertOk()->assertSee('Active Staff');
        $this->actingAs($manager)->get('/dashboard')->assertOk()->assertSee('Active Staff');
    }

    public function test_a_shop_admin_can_create_a_staff_member(): void
    {
        $shopAdmin = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);

        $this->actingAs($shopAdmin)
            ->post('/staff', $this->validStaffPayload())
            ->assertRedirect();

        $this->assertDatabaseHas('staff', [
            'business_id' => $this->business->id,
            'first_name' => 'John',
            'last_name' => 'Smith',
        ]);
    }

    public function test_a_shop_admin_can_update_a_staff_member(): void
    {
        $shopAdmin = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);
        $staff = Staff::factory()->for($this->business)->create(['first_name' => 'Old']);
        $staff->locations()->attach($this->location);

        $this->actingAs($shopAdmin)
            ->put("/staff/{$staff->id}", $this->validStaffPayload(['first_name' => 'New']))
            ->assertRedirect();

        $this->assertDatabaseHas('staff', ['id' => $staff->id, 'first_name' => 'New']);
    }

    public function test_creating_a_staff_member_requires_a_shift_and_pin(): void
    {
        $shopAdmin = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);

        $this->actingAs($shopAdmin)
            ->post('/staff', $this->validStaffPayload(['shift_id' => null, 'pin' => null, 'pin_confirmation' => null]))
            ->assertSessionHasErrors(['shift_id', 'pin', 'pin_confirmation']);

        $this->assertDatabaseMissing('staff', ['phone' => '0412345678']);
    }

    public function test_creating_a_staff_member_assigns_the_shift_and_sets_the_pin(): void
    {
        $shopAdmin = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);

        $this->actingAs($shopAdmin)
            ->post('/staff', $this->validStaffPayload())
            ->assertRedirect(route('portal.staff.index'));

        $staff = Staff::where('phone', '0412345678')->firstOrFail();
        $this->assertSame($this->shift->id, $staff->shift_id);
        $this->assertNotNull($staff->pin_hash);
        $this->assertTrue(Hash::check('123456', $staff->pin_hash));
    }

    public function test_a_shop_admin_can_reset_a_staff_members_pin_without_knowing_the_old_one(): void
    {
        $shopAdmin = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);
        $staff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('999999')]);
        $staff->locations()->attach($this->location);

        $this->actingAs($shopAdmin)
            ->put("/staff/{$staff->id}", $this->validStaffPayload(['pin' => '111222', 'pin_confirmation' => '111222']))
            ->assertRedirect();

        $this->assertTrue(Hash::check('111222', $staff->fresh()->pin_hash));
    }

    public function test_a_shop_admin_can_deactivate_a_staff_member(): void
    {
        $shopAdmin = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);
        $staff = Staff::factory()->for($this->business)->create(['status' => 'active']);

        $this->actingAs($shopAdmin)
            ->patch("/staff/{$staff->id}/status", ['status' => 'inactive'])
            ->assertRedirect();

        $this->assertDatabaseHas('staff', ['id' => $staff->id, 'status' => 'inactive']);
    }

    public function test_a_shop_admin_can_create_a_location(): void
    {
        $shopAdmin = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);

        $this->actingAs($shopAdmin)
            ->post('/locations', ['name' => 'Kitchen 2'])
            ->assertRedirect();

        $this->assertDatabaseHas('locations', [
            'business_id' => $this->business->id,
            'name' => 'Kitchen 2',
        ]);
    }

    public function test_a_shop_admin_can_register_a_kiosk_device(): void
    {
        $shopAdmin = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);

        $this->actingAs($shopAdmin)
            ->post('/kiosk-devices', [
                'name' => 'Front Counter iPad',
                'location_id' => $this->location->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('kiosk_devices', [
            'business_id' => $this->business->id,
            'name' => 'Front Counter iPad',
        ]);
    }

    public function test_a_shop_admin_can_revoke_then_delete_a_kiosk_device(): void
    {
        $shopAdmin = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);
        $device = KioskDevice::factory()->for($this->business)->for($this->location)->create();

        $this->actingAs($shopAdmin)->delete("/kiosk-devices/{$device->id}")->assertRedirect();
        $this->assertDatabaseHas('kiosk_devices', ['id' => $device->id]);
        $this->assertNotNull($device->fresh()->revoked_at);

        $this->actingAs($shopAdmin)->delete("/kiosk-devices/{$device->id}")->assertRedirect();
        $this->assertDatabaseMissing('kiosk_devices', ['id' => $device->id]);
    }

    public function test_the_report_download_returns_a_pdf_file(): void
    {
        $shopAdmin = User::factory()->for($this->business)->create(['role' => User::ROLE_SHOP_ADMIN]);
        $staff = Staff::factory()->for($this->business)->create();

        $response = $this->actingAs($shopAdmin)->get("/reports/{$staff->id}/download");

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }
}
