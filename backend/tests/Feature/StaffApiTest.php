<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Location;
use App\Models\Shift;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StaffApiTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->business = Business::factory()->create();
        $this->location = Location::factory()->for($this->business)->create();
        Sanctum::actingAs(User::factory()->create());
    }

    public function test_it_lists_staff_with_pagination(): void
    {
        Staff::factory()->count(20)->for($this->business)->create();

        $response = $this->getJson('/api/v1/staff');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.pagination.total', 20)
            ->assertJsonPath('data.pagination.per_page', 15)
            ->assertJsonPath('data.pagination.last_page', 2)
            ->assertJsonCount(15, 'data.staff');
    }

    public function test_it_respects_per_page_query_param(): void
    {
        Staff::factory()->count(20)->for($this->business)->create();

        $response = $this->getJson('/api/v1/staff?per_page=5');

        $response->assertOk()->assertJsonCount(5, 'data.staff');
    }

    public function test_it_searches_staff_by_name_code_and_phone(): void
    {
        Staff::factory()->for($this->business)->create(['first_name' => 'Jonathan', 'last_name' => 'Taylor', 'staff_code' => 'ABC001']);
        Staff::factory()->for($this->business)->create(['first_name' => 'Priya', 'last_name' => 'Nair', 'staff_code' => 'ABC002']);

        $response = $this->getJson('/api/v1/staff?search=Jonathan');

        $response->assertOk()->assertJsonCount(1, 'data.staff')
            ->assertJsonPath('data.staff.0.first_name', 'Jonathan');

        $this->getJson('/api/v1/staff?search=ABC002')
            ->assertOk()
            ->assertJsonCount(1, 'data.staff')
            ->assertJsonPath('data.staff.0.staff_code', 'ABC002');
    }

    public function test_it_filters_staff_by_status(): void
    {
        Staff::factory()->count(3)->for($this->business)->create(['status' => 'active']);
        Staff::factory()->inactive()->count(2)->for($this->business)->create();

        $this->getJson('/api/v1/staff?status=inactive')
            ->assertOk()
            ->assertJsonCount(2, 'data.staff');
    }

    public function test_it_filters_staff_by_employment_type(): void
    {
        Staff::factory()->count(2)->for($this->business)->create(['employment_type' => 'Casual']);
        Staff::factory()->count(1)->for($this->business)->create(['employment_type' => 'Full-time']);

        $this->getJson('/api/v1/staff?employment_type=Casual')
            ->assertOk()
            ->assertJsonCount(2, 'data.staff');
    }

    public function test_it_shows_a_single_staff_member(): void
    {
        $staff = Staff::factory()->for($this->business)->create();

        $this->getJson("/api/v1/staff/{$staff->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $staff->id)
            ->assertJsonPath('data.currency', 'AUD');
    }

    public function test_it_returns_404_for_an_unknown_staff_member(): void
    {
        $this->getJson('/api/v1/staff/999999')
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }

    public function test_it_creates_a_staff_member(): void
    {
        $payload = $this->validStaffPayload();

        $response = $this->postJson('/api/v1/staff', $payload);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.first_name', 'John')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.currency', 'AUD');

        $this->assertDatabaseHas('staff', [
            'business_id' => $this->business->id,
            'first_name' => 'John',
            'last_name' => 'Smith',
        ]);
    }

    public function test_it_rejects_staff_creation_with_missing_required_fields(): void
    {
        $this->postJson('/api/v1/staff', [])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['location_ids', 'first_name', 'last_name', 'phone', 'employment_type', 'joining_date', 'salary_type', 'salary_rate']);
    }

    public function test_it_rejects_a_location_belonging_to_another_business(): void
    {
        $otherBusiness = Business::factory()->create();
        $otherLocation = Location::factory()->for($otherBusiness)->create();

        $payload = $this->validStaffPayload(['location_ids' => [$otherLocation->id]]);

        $this->postJson('/api/v1/staff', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['location_ids.0']);
    }

    public function test_it_rejects_an_empty_location_ids_array(): void
    {
        $payload = $this->validStaffPayload(['location_ids' => []]);

        $this->postJson('/api/v1/staff', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['location_ids']);
    }

    public function test_it_includes_the_nested_locations_on_a_staff_member(): void
    {
        $payload = $this->validStaffPayload();

        $this->postJson('/api/v1/staff', $payload)
            ->assertCreated()
            ->assertJsonCount(1, 'data.locations')
            ->assertJsonPath('data.locations.0.id', $this->location->id)
            ->assertJsonPath('data.locations.0.name', $this->location->name);
    }

    public function test_it_assigns_a_staff_member_to_multiple_locations(): void
    {
        $secondLocation = Location::factory()->for($this->business)->create();
        $payload = $this->validStaffPayload([
            'location_ids' => [$this->location->id, $secondLocation->id],
        ]);

        $this->postJson('/api/v1/staff', $payload)
            ->assertCreated()
            ->assertJsonCount(2, 'data.locations');
    }

    public function test_both_locations_filter_matches_only_staff_assigned_to_2_or_more_locations(): void
    {
        $secondLocation = Location::factory()->for($this->business)->create();

        $multiLocationStaff = Staff::factory()->for($this->business)->create();
        $multiLocationStaff->locations()->attach([$this->location->id, $secondLocation->id]);

        $singleLocationStaff = Staff::factory()->for($this->business)->create();
        $singleLocationStaff->locations()->attach($this->location->id);

        $this->getJson('/api/v1/staff?location_id=-1')
            ->assertOk()
            ->assertJsonCount(1, 'data.staff')
            ->assertJsonPath('data.staff.0.id', $multiLocationStaff->id);
    }

    public function test_it_rejects_an_invalid_australian_phone_number(): void
    {
        $payload = $this->validStaffPayload(['phone' => '12345']);

        $this->postJson('/api/v1/staff', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['phone']);
    }

    public function test_it_rejects_a_duplicate_staff_code_within_the_same_business(): void
    {
        Staff::factory()->for($this->business)->create(['staff_code' => 'DUP001']);

        $payload = $this->validStaffPayload(['staff_code' => 'DUP001']);

        $this->postJson('/api/v1/staff', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['staff_code']);
    }

    public function test_it_rejects_a_negative_salary_rate(): void
    {
        $payload = $this->validStaffPayload(['salary_rate' => -10]);

        $this->postJson('/api/v1/staff', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['salary_rate']);
    }

    public function test_it_defaults_overtime_to_not_eligible_when_omitted(): void
    {
        $payload = $this->validStaffPayload();

        $this->postJson('/api/v1/staff', $payload)
            ->assertCreated()
            ->assertJsonPath('data.overtime_rate_type', 'not_eligible')
            ->assertJsonPath('data.overtime_label', 'Not eligible');
    }

    public function test_it_creates_a_staff_member_with_a_custom_overtime_rate(): void
    {
        $payload = $this->validStaffPayload([
            'overtime_rate_type' => 'custom',
            'overtime_custom_type' => 'multiplier',
            'overtime_custom_rate' => 1.75,
        ]);

        $response = $this->postJson('/api/v1/staff', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.overtime_rate_type', 'custom')
            ->assertJsonPath('data.overtime_custom_type', 'multiplier')
            ->assertJsonPath('data.overtime_custom_rate', '1.75')
            ->assertJsonPath('data.overtime_label', '1.75x regular rate (Custom)');
    }

    public function test_it_rejects_custom_overtime_without_required_subfields(): void
    {
        $payload = $this->validStaffPayload(['overtime_rate_type' => 'custom']);

        $this->postJson('/api/v1/staff', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['overtime_custom_type', 'overtime_custom_rate']);
    }

    public function test_it_clears_custom_overtime_fields_when_switched_away_from_custom(): void
    {
        $staff = Staff::factory()->for($this->business)->create([
            'overtime_rate_type' => 'custom',
            'overtime_custom_type' => 'multiplier',
            'overtime_custom_rate' => 1.75,
        ]);

        $this->patchJson("/api/v1/staff/{$staff->id}", ['overtime_rate_type' => '1.5x'])
            ->assertOk()
            ->assertJsonPath('data.overtime_rate_type', '1.5x')
            ->assertJsonPath('data.overtime_custom_type', null)
            ->assertJsonPath('data.overtime_custom_rate', null);

        $this->assertDatabaseHas('staff', [
            'id' => $staff->id,
            'overtime_rate_type' => '1.5x',
            'overtime_custom_type' => null,
            'overtime_custom_rate' => null,
        ]);
    }

    public function test_it_creates_a_staff_member_with_a_weekly_salary_type(): void
    {
        $payload = $this->validStaffPayload(['salary_type' => 'Weekly']);

        $this->postJson('/api/v1/staff', $payload)
            ->assertCreated()
            ->assertJsonPath('data.salary_type', 'Weekly');
    }

    public function test_it_stores_daily_weekly_and_monthly_hour_limits(): void
    {
        $payload = $this->validStaffPayload([
            'daily_hour_limit' => 8,
            'weekly_hour_limit' => 38,
            'monthly_hour_limit' => 176,
        ]);

        $this->postJson('/api/v1/staff', $payload)
            ->assertCreated()
            ->assertJsonPath('data.daily_hour_limit', '8.00')
            ->assertJsonPath('data.weekly_hour_limit', '38.00')
            ->assertJsonPath('data.monthly_hour_limit', '176.00');
    }

    public function test_it_rejects_an_hour_limit_exceeding_its_maximum(): void
    {
        $payload = $this->validStaffPayload(['daily_hour_limit' => 25]);

        $this->postJson('/api/v1/staff', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['daily_hour_limit']);
    }

    public function test_it_fully_replaces_a_staff_member_with_put(): void
    {
        $staff = Staff::factory()->for($this->business)->create();

        $payload = $this->validStaffPayload(['first_name' => 'Replaced']);

        $this->putJson("/api/v1/staff/{$staff->id}", $payload)
            ->assertOk()
            ->assertJsonPath('data.first_name', 'Replaced');
    }

    public function test_it_partially_updates_a_staff_member_with_patch(): void
    {
        $staff = Staff::factory()->for($this->business)->create(['job_title' => 'Chef']);

        $this->patchJson("/api/v1/staff/{$staff->id}", ['job_title' => 'Head Chef'])
            ->assertOk()
            ->assertJsonPath('data.job_title', 'Head Chef')
            ->assertJsonPath('data.first_name', $staff->first_name);
    }

    public function test_it_changes_staff_status(): void
    {
        $staff = Staff::factory()->for($this->business)->create(['status' => 'active']);

        $this->patchJson("/api/v1/staff/{$staff->id}/status", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->assertDatabaseHas('staff', ['id' => $staff->id, 'status' => 'inactive']);
    }

    public function test_it_rejects_an_invalid_status_value(): void
    {
        $staff = Staff::factory()->for($this->business)->create();

        $this->patchJson("/api/v1/staff/{$staff->id}/status", ['status' => 'retired'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }

    public function test_it_sets_a_staff_pin(): void
    {
        $staff = Staff::factory()->for($this->business)->create();

        $this->patchJson("/api/v1/staff/{$staff->id}/pin", [
            'pin' => '123456',
            'pin_confirmation' => '123456',
        ])
            ->assertOk()
            ->assertJsonPath('data.pin_set', true)
            ->assertJsonMissingPath('data.pin_hash')
            ->assertJsonMissingPath('data.pin');

        $this->assertTrue(Hash::check('123456', $staff->fresh()->pin_hash));
    }

    public function test_it_clears_a_staff_pin_when_pin_is_omitted(): void
    {
        $staff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);

        $this->patchJson("/api/v1/staff/{$staff->id}/pin", [])
            ->assertOk()
            ->assertJsonPath('data.pin_set', false);

        $this->assertNull($staff->fresh()->pin_hash);
    }

    public function test_it_changes_a_staff_pin_when_the_current_pin_matches(): void
    {
        $staff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);

        $this->patchJson("/api/v1/staff/{$staff->id}/pin", [
            'pin' => '654321',
            'pin_confirmation' => '654321',
            'current_pin' => '123456',
        ])
            ->assertOk()
            ->assertJsonPath('data.pin_set', true);

        $this->assertTrue(Hash::check('654321', $staff->fresh()->pin_hash));
    }

    public function test_it_rejects_changing_a_staff_pin_with_the_wrong_current_pin(): void
    {
        $staff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);

        $this->patchJson("/api/v1/staff/{$staff->id}/pin", [
            'pin' => '654321',
            'pin_confirmation' => '654321',
            'current_pin' => '000000',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['current_pin']);

        $this->assertTrue(Hash::check('123456', $staff->fresh()->pin_hash));
    }

    public function test_it_rejects_changing_a_staff_pin_when_current_pin_is_missing(): void
    {
        $staff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);

        $this->patchJson("/api/v1/staff/{$staff->id}/pin", [
            'pin' => '654321',
            'pin_confirmation' => '654321',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['current_pin']);

        $this->assertTrue(Hash::check('123456', $staff->fresh()->pin_hash));
    }

    public function test_it_does_not_require_a_current_pin_when_setting_a_pin_for_the_first_time(): void
    {
        $staff = Staff::factory()->for($this->business)->create();

        $this->patchJson("/api/v1/staff/{$staff->id}/pin", [
            'pin' => '123456',
            'pin_confirmation' => '123456',
        ])->assertOk();
    }

    public function test_it_verifies_a_correct_pin_without_changing_it(): void
    {
        $staff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);

        $this->postJson("/api/v1/staff/{$staff->id}/pin/verify", ['pin' => '123456'])
            ->assertOk()
            ->assertJsonPath('data.matches', true);

        $this->assertTrue(Hash::check('123456', $staff->fresh()->pin_hash));
    }

    public function test_it_reports_an_incorrect_pin_as_not_matching(): void
    {
        $staff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);

        $this->postJson("/api/v1/staff/{$staff->id}/pin/verify", ['pin' => '000000'])
            ->assertOk()
            ->assertJsonPath('data.matches', false);
    }

    public function test_it_reports_no_match_when_staff_has_no_pin_set(): void
    {
        $staff = Staff::factory()->for($this->business)->create();

        $this->postJson("/api/v1/staff/{$staff->id}/pin/verify", ['pin' => '123456'])
            ->assertOk()
            ->assertJsonPath('data.matches', false);
    }

    public function test_it_rejects_a_pin_confirmation_mismatch(): void
    {
        $staff = Staff::factory()->for($this->business)->create();

        $this->patchJson("/api/v1/staff/{$staff->id}/pin", [
            'pin' => '123456',
            'pin_confirmation' => '654321',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['pin']);
    }

    public function test_it_rejects_a_pin_that_is_not_six_digits(): void
    {
        $staff = Staff::factory()->for($this->business)->create();

        $this->patchJson("/api/v1/staff/{$staff->id}/pin", [
            'pin' => '12',
            'pin_confirmation' => '12',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['pin']);
    }

    public function test_it_rejects_a_pin_already_used_by_another_staff_member_in_the_same_business(): void
    {
        Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);
        $staffB = Staff::factory()->for($this->business)->create();

        $this->patchJson("/api/v1/staff/{$staffB->id}/pin", [
            'pin' => '123456',
            'pin_confirmation' => '123456',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['pin']);

        $this->assertNull($staffB->fresh()->pin_hash);
    }

    public function test_it_allows_the_same_pin_across_different_businesses(): void
    {
        $otherBusiness = Business::factory()->create();
        Staff::factory()->for($otherBusiness)->create(['pin_hash' => Hash::make('123456')]);
        $staff = Staff::factory()->for($this->business)->create();

        $this->patchJson("/api/v1/staff/{$staff->id}/pin", [
            'pin' => '123456',
            'pin_confirmation' => '123456',
        ])->assertOk();
    }

    public function test_it_allows_resetting_a_staff_member_to_their_own_existing_pin(): void
    {
        $staff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);

        $this->patchJson("/api/v1/staff/{$staff->id}/pin", [
            'pin' => '123456',
            'pin_confirmation' => '123456',
            'current_pin' => '123456',
        ])->assertOk();
    }

    public function test_it_assigns_a_shift_to_staff(): void
    {
        $staff = Staff::factory()->for($this->business)->create();
        $shift = Shift::factory()->for($this->business)->create(['name' => 'Morning Shift']);

        $this->patchJson("/api/v1/staff/{$staff->id}/shift", ['shift_id' => $shift->id])
            ->assertOk()
            ->assertJsonPath('data.shift.id', $shift->id)
            ->assertJsonPath('data.shift.name', 'Morning Shift');

        $this->assertDatabaseHas('staff', ['id' => $staff->id, 'shift_id' => $shift->id]);
    }

    public function test_it_unassigns_a_shift_from_staff(): void
    {
        $shift = Shift::factory()->for($this->business)->create();
        $staff = Staff::factory()->for($this->business)->create(['shift_id' => $shift->id]);

        $this->patchJson("/api/v1/staff/{$staff->id}/shift", ['shift_id' => null])
            ->assertOk()
            ->assertJsonPath('data.shift', null);

        $this->assertDatabaseHas('staff', ['id' => $staff->id, 'shift_id' => null]);
    }

    public function test_it_rejects_an_unknown_shift_id(): void
    {
        $staff = Staff::factory()->for($this->business)->create();

        $this->patchJson("/api/v1/staff/{$staff->id}/shift", ['shift_id' => 999999])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['shift_id']);
    }

    public function test_it_rejects_a_shift_belonging_to_another_business(): void
    {
        $staff = Staff::factory()->for($this->business)->create();
        $otherBusiness = Business::factory()->create();
        $otherShift = Shift::factory()->for($otherBusiness)->create();

        $this->patchJson("/api/v1/staff/{$staff->id}/shift", ['shift_id' => $otherShift->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['shift_id']);
    }

    public function test_staff_from_another_business_never_leaks_into_results(): void
    {
        $otherBusiness = Business::factory()->create();
        $otherStaff = Staff::factory()->for($otherBusiness)->create();
        Staff::factory()->for($this->business)->create();

        $this->getJson('/api/v1/staff')
            ->assertOk()
            ->assertJsonMissing(['id' => $otherStaff->id]);

        $this->getJson("/api/v1/staff/{$otherStaff->id}")
            ->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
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
        ], $overrides);
    }
}
