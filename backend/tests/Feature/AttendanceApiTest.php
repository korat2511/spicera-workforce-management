<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Business;
use App\Models\KioskDevice;
use App\Models\Location;
use App\Models\Shift;
use App\Models\Staff;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceApiTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private string $kioskToken;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->business = Business::factory()->create(['timezone' => 'Australia/Sydney']);
        $this->kioskToken = KioskDevice::generateToken();
        KioskDevice::factory()->for($this->business)->create([
            'token_hash' => KioskDevice::hashToken($this->kioskToken),
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function recordAt(Staff $staff, string $type, string $localDateTime): AttendanceRecord
    {
        return AttendanceRecord::factory()->for($this->business)->for($staff)->create([
            'type' => $type,
            'recorded_at' => CarbonImmutable::parse($localDateTime, 'Australia/Sydney')->utc(),
        ]);
    }

    private function adminCheckout(Staff $staff, string $recordedAt): TestResponse
    {
        return $this->postJson("/api/v1/staff/{$staff->id}/attendance/checkout", [
            'recorded_at' => $recordedAt,
        ]);
    }

    private function punch(string $pin): TestResponse
    {
        return $this->withHeader('X-Kiosk-Token', $this->kioskToken)
            ->post('/api/v1/attendance/punch', [
                'pin' => $pin,
                'photo' => UploadedFile::fake()->image('selfie.jpg'),
            ], ['Accept' => 'application/json']);
    }

    private function breakStart(string $pin): TestResponse
    {
        return $this->withHeader('X-Kiosk-Token', $this->kioskToken)
            ->postJson('/api/v1/attendance/break/start', ['pin' => $pin]);
    }

    private function breakEnd(string $pin): TestResponse
    {
        return $this->withHeader('X-Kiosk-Token', $this->kioskToken)
            ->postJson('/api/v1/attendance/break/end', ['pin' => $pin]);
    }

    public function test_it_checks_in_a_staff_member_on_the_first_punch_of_the_day(): void
    {
        Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);

        $this->punch('123456')
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.type', 'check_in');

        $this->assertDatabaseCount('attendance_records', 1);
    }

    public function test_it_checks_out_a_staff_member_on_the_second_punch_of_the_day(): void
    {
        $staff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);
        $this->punch('123456')->assertCreated();

        $this->punch('123456')
            ->assertCreated()
            ->assertJsonPath('data.type', 'check_out')
            ->assertJsonPath('data.staff.id', $staff->id);

        $this->assertDatabaseCount('attendance_records', 2);
    }

    public function test_a_third_punch_the_same_day_starts_a_new_session(): void
    {
        Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);
        $this->punch('123456')->assertCreated()->assertJsonPath('data.type', 'check_in');
        $this->punch('123456')->assertCreated()->assertJsonPath('data.type', 'check_out');

        $this->punch('123456')
            ->assertCreated()
            ->assertJsonPath('data.type', 'check_in');

        $this->assertDatabaseCount('attendance_records', 3);
    }

    public function test_a_dangling_check_in_from_a_previous_day_is_auto_closed_at_end_of_that_day(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-16 09:00', 'Australia/Sydney'));
        $staff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);
        $this->recordAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-15 09:00');

        $response = $this->punch('123456')->assertCreated();
        $response->assertJsonPath('data.type', 'check_out');

        $recordedAt = CarbonImmutable::parse($response->json('data.recorded_at'))->timezone('Australia/Sydney');
        $this->assertSame('2026-06-15', $recordedAt->toDateString());
        $this->assertSame(23, $recordedAt->hour);
        $this->assertSame(59, $recordedAt->minute);

        $this->assertDatabaseCount('attendance_records', 2);

        // A second tap now checks in for today, unaffected by the closed session.
        $this->punch('123456')->assertCreated()->assertJsonPath('data.type', 'check_in');
    }

    public function test_a_dangling_open_break_from_a_previous_day_auto_closes_the_break_then_checks_out(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-16 09:00', 'Australia/Sydney'));
        $staff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);
        $this->recordAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-15 09:00');
        $this->recordAt($staff, AttendanceRecord::TYPE_BREAK_START, '2026-06-15 12:00');

        $this->punch('123456')
            ->assertCreated()
            ->assertJsonPath('data.type', 'check_out');

        $this->assertDatabaseCount('attendance_records', 4);
        $this->assertDatabaseHas('attendance_records', [
            'staff_id' => $staff->id,
            'type' => AttendanceRecord::TYPE_BREAK_END,
        ]);
    }

    public function test_punch_is_unaffected_when_the_last_record_is_already_a_check_out(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-16 09:00', 'Australia/Sydney'));
        $staff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);
        $this->recordAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-15 09:00');
        $this->recordAt($staff, AttendanceRecord::TYPE_CHECK_OUT, '2026-06-15 17:00');

        $this->punch('123456')
            ->assertCreated()
            ->assertJsonPath('data.type', 'check_in');
    }

    public function test_it_rejects_an_unknown_pin(): void
    {
        Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);

        $this->punch('999999')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['pin']);
    }

    public function test_it_rejects_a_pin_belonging_to_an_inactive_staff_member(): void
    {
        Staff::factory()->inactive()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);

        $this->punch('123456')->assertStatus(422);
    }

    public function test_it_requires_a_photo(): void
    {
        Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);

        $this->withHeader('X-Kiosk-Token', $this->kioskToken)
            ->postJson('/api/v1/attendance/punch', ['pin' => '123456'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['photo']);
    }

    public function test_it_rejects_punch_without_a_kiosk_token(): void
    {
        Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);

        $this->postJson('/api/v1/attendance/punch', [
            'pin' => '123456',
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
        ])->assertStatus(401);
    }

    public function test_it_rejects_punch_with_a_revoked_kiosk_token(): void
    {
        $revokedToken = KioskDevice::generateToken();
        KioskDevice::factory()->for($this->business)->create([
            'token_hash' => KioskDevice::hashToken($revokedToken),
            'revoked_at' => now(),
        ]);
        Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);

        $this->withHeader('X-Kiosk-Token', $revokedToken)
            ->post('/api/v1/attendance/punch', [
                'pin' => '123456',
                'photo' => UploadedFile::fake()->image('selfie.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(401);
    }

    public function test_pin_lookup_is_scoped_to_the_kiosk_devices_business(): void
    {
        $otherBusiness = Business::factory()->create();
        Staff::factory()->for($otherBusiness)->create(['pin_hash' => Hash::make('123456')]);
        // No staff with this PIN in $this->business.

        $this->punch('123456')->assertStatus(422);
    }

    public function test_a_kiosk_device_only_matches_staff_at_its_own_location(): void
    {
        $locationA = Location::factory()->for($this->business)->create();
        $locationB = Location::factory()->for($this->business)->create();

        $deviceAToken = KioskDevice::generateToken();
        KioskDevice::factory()->for($this->business)->create([
            'location_id' => $locationA->id,
            'token_hash' => KioskDevice::hashToken($deviceAToken),
        ]);

        $staff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('654321')]);
        $staff->locations()->attach($locationB->id);

        $this->withHeader('X-Kiosk-Token', $deviceAToken)
            ->post('/api/v1/attendance/punch', [
                'pin' => '654321',
                'photo' => UploadedFile::fake()->image('selfie.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['pin']);
    }

    public function test_a_kiosk_device_matches_staff_at_the_same_location(): void
    {
        $location = Location::factory()->for($this->business)->create();

        $deviceToken = KioskDevice::generateToken();
        KioskDevice::factory()->for($this->business)->create([
            'location_id' => $location->id,
            'token_hash' => KioskDevice::hashToken($deviceToken),
        ]);

        $staff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('654321')]);
        $staff->locations()->attach($location->id);

        $this->withHeader('X-Kiosk-Token', $deviceToken)
            ->post('/api/v1/attendance/punch', [
                'pin' => '654321',
                'photo' => UploadedFile::fake()->image('selfie.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertCreated();
    }

    public function test_a_staff_member_assigned_to_both_locations_can_punch_at_either_device(): void
    {
        $locationA = Location::factory()->for($this->business)->create();
        $locationB = Location::factory()->for($this->business)->create();

        $deviceAToken = KioskDevice::generateToken();
        KioskDevice::factory()->for($this->business)->create([
            'location_id' => $locationA->id,
            'token_hash' => KioskDevice::hashToken($deviceAToken),
        ]);

        $deviceBToken = KioskDevice::generateToken();
        KioskDevice::factory()->for($this->business)->create([
            'location_id' => $locationB->id,
            'token_hash' => KioskDevice::hashToken($deviceBToken),
        ]);

        $staff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('654321')]);
        $staff->locations()->attach([$locationA->id, $locationB->id]);

        $this->withHeader('X-Kiosk-Token', $deviceAToken)
            ->post('/api/v1/attendance/punch', [
                'pin' => '654321',
                'photo' => UploadedFile::fake()->image('selfie.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->withHeader('X-Kiosk-Token', $deviceBToken)
            ->post('/api/v1/attendance/punch', [
                'pin' => '654321',
                'photo' => UploadedFile::fake()->image('selfie.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.type', 'check_out');
    }

    public function test_it_marks_a_late_check_in_based_on_shift_grace_period(): void
    {
        $shift = Shift::factory()->for($this->business)->create([
            'start_time' => now()->subHours(2)->format('H:i'),
            'end_time' => now()->addHours(6)->format('H:i'),
            'grace_period_minutes' => 10,
        ]);
        Staff::factory()->for($this->business)->create([
            'pin_hash' => Hash::make('123456'),
            'shift_id' => $shift->id,
        ]);

        $this->punch('123456')
            ->assertCreated()
            ->assertJsonPath('data.status', 'late');
    }

    public function test_it_starts_a_break_after_checking_in(): void
    {
        Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);
        $this->punch('123456')->assertCreated();

        $this->breakStart('123456')
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.type', 'break_start')
            ->assertJsonPath('data.status', null)
            ->assertJsonPath('data.photo_url', null);
    }

    public function test_it_rejects_starting_a_break_before_checking_in(): void
    {
        Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);

        $this->breakStart('123456')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['pin']);
    }

    public function test_it_rejects_starting_a_break_when_already_on_one(): void
    {
        Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);
        $this->punch('123456')->assertCreated();
        $this->breakStart('123456')->assertCreated();

        $this->breakStart('123456')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['pin']);
    }

    public function test_it_ends_a_break_and_allows_resuming_work(): void
    {
        $staff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);
        $this->punch('123456')->assertCreated();
        $this->breakStart('123456')->assertCreated();

        $this->breakEnd('123456')
            ->assertCreated()
            ->assertJsonPath('data.type', 'break_end')
            ->assertJsonPath('data.staff.id', $staff->id);

        // Resuming work and then checking out should still work.
        $this->punch('123456')->assertCreated()->assertJsonPath('data.type', 'check_out');
    }

    public function test_it_rejects_ending_a_break_when_not_on_one(): void
    {
        Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);
        $this->punch('123456')->assertCreated();

        $this->breakEnd('123456')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['pin']);
    }

    public function test_it_blocks_checkout_while_on_an_open_break(): void
    {
        Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);
        $this->punch('123456')->assertCreated();
        $this->breakStart('123456')->assertCreated();

        $this->punch('123456')
            ->assertStatus(422)
            ->assertJsonPath('errors.pin.0', 'End your break before checking out.');

        $this->assertDatabaseCount('attendance_records', 2);
    }

    public function test_admin_can_list_attendance_records(): void
    {
        Sanctum::actingAs(User::factory()->for($this->business)->create());
        Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);
        $this->punch('123456')->assertCreated();

        $this->getJson('/api/v1/attendance')
            ->assertOk()
            ->assertJsonCount(1, 'data.attendance');
    }

    public function test_attendance_records_report_the_location_the_punch_was_made_at(): void
    {
        Sanctum::actingAs(User::factory()->for($this->business)->create());
        $location = Location::factory()->for($this->business)->create(['name' => 'Kitchen']);
        $token = KioskDevice::generateToken();
        KioskDevice::factory()->for($this->business)->for($location)->create([
            'token_hash' => KioskDevice::hashToken($token),
        ]);
        $staff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('123456')]);
        $staff->locations()->attach($location);

        $this->withHeader('X-Kiosk-Token', $token)
            ->post('/api/v1/attendance/punch', [
                'pin' => '123456',
                'photo' => UploadedFile::fake()->image('selfie.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->getJson('/api/v1/attendance')
            ->assertOk()
            ->assertJsonPath('data.attendance.0.location.name', 'Kitchen');
    }

    public function test_admin_date_filter_includes_morning_check_ins_in_business_timezone(): void
    {
        Sanctum::actingAs(User::factory()->for($this->business)->create());
        $staff = Staff::factory()->for($this->business)->create();

        // 9am Sydney on the 17th is still the 16th in UTC (Sydney is
        // UTC+11 in December) — a naive UTC-date comparison on date_from/
        // date_to would wrongly exclude this record from the 17th's list.
        $this->recordAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-12-17 09:00');

        $this->getJson('/api/v1/attendance?date_from=2026-12-17&date_to=2026-12-17')
            ->assertOk()
            ->assertJsonCount(1, 'data.attendance');
    }

    public function test_admin_location_filter_matches_where_the_punch_happened_not_the_staff_members_full_location_list(): void
    {
        Sanctum::actingAs(User::factory()->for($this->business)->create());

        $locationA = Location::factory()->for($this->business)->create();
        $locationB = Location::factory()->for($this->business)->create();

        $deviceAToken = KioskDevice::generateToken();
        KioskDevice::factory()->for($this->business)->create([
            'location_id' => $locationA->id,
            'token_hash' => KioskDevice::hashToken($deviceAToken),
        ]);

        $deviceBToken = KioskDevice::generateToken();
        KioskDevice::factory()->for($this->business)->create([
            'location_id' => $locationB->id,
            'token_hash' => KioskDevice::hashToken($deviceBToken),
        ]);

        $staff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('654321')]);
        $staff->locations()->attach([$locationA->id, $locationB->id]);

        // Punches in at location A only.
        $this->withHeader('X-Kiosk-Token', $deviceAToken)
            ->post('/api/v1/attendance/punch', [
                'pin' => '654321',
                'photo' => UploadedFile::fake()->image('selfie.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->getJson("/api/v1/attendance?location_id={$locationA->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.attendance');

        // Even though the staff member is also assigned to location B,
        // they never punched there, so it shouldn't show up.
        $this->getJson("/api/v1/attendance?location_id={$locationB->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data.attendance');
    }

    public function test_both_locations_filter_matches_punches_by_staff_assigned_to_2_or_more_locations(): void
    {
        Sanctum::actingAs(User::factory()->for($this->business)->create());

        $locationA = Location::factory()->for($this->business)->create();
        $locationB = Location::factory()->for($this->business)->create();

        $deviceAToken = KioskDevice::generateToken();
        KioskDevice::factory()->for($this->business)->create([
            'location_id' => $locationA->id,
            'token_hash' => KioskDevice::hashToken($deviceAToken),
        ]);

        $multiLocationStaff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('654321')]);
        $multiLocationStaff->locations()->attach([$locationA->id, $locationB->id]);

        $singleLocationStaff = Staff::factory()->for($this->business)->create(['pin_hash' => Hash::make('111222')]);
        $singleLocationStaff->locations()->attach($locationA->id);

        $this->withHeader('X-Kiosk-Token', $deviceAToken)
            ->post('/api/v1/attendance/punch', [
                'pin' => '654321',
                'photo' => UploadedFile::fake()->image('selfie.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->withHeader('X-Kiosk-Token', $deviceAToken)
            ->post('/api/v1/attendance/punch', [
                'pin' => '111222',
                'photo' => UploadedFile::fake()->image('selfie.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->getJson('/api/v1/attendance?location_id=-1')
            ->assertOk()
            ->assertJsonCount(1, 'data.attendance')
            ->assertJsonPath('data.attendance.0.staff.id', $multiLocationStaff->id);
    }

    public function test_admin_can_search_attendance_records_by_staff_name(): void
    {
        Sanctum::actingAs(User::factory()->for($this->business)->create());
        Staff::factory()->for($this->business)->create([
            'first_name' => 'Jonathan',
            'last_name' => 'Taylor',
            'pin_hash' => Hash::make('123456'),
        ]);
        Staff::factory()->for($this->business)->create([
            'first_name' => 'Priya',
            'last_name' => 'Nair',
            'pin_hash' => Hash::make('654321'),
        ]);
        $this->punch('123456')->assertCreated();
        $this->punch('654321')->assertCreated();

        $this->getJson('/api/v1/attendance?search=Jonathan')
            ->assertOk()
            ->assertJsonCount(1, 'data.attendance')
            ->assertJsonPath('data.attendance.0.staff.full_name', 'Jonathan Taylor');
    }

    public function test_admin_can_close_a_past_missed_punch_out(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15 12:00', 'Australia/Sydney'));
        Sanctum::actingAs(User::factory()->for($this->business)->create());
        $staff = Staff::factory()->for($this->business)->create();
        $this->recordAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-10 09:00');

        $this->adminCheckout($staff, '2026-06-10 17:00')
            ->assertCreated()
            ->assertJsonPath('data.type', 'check_out');

        $this->assertDatabaseCount('attendance_records', 2);
    }

    public function test_admin_can_close_todays_open_session(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15 18:00', 'Australia/Sydney'));
        Sanctum::actingAs(User::factory()->for($this->business)->create());
        $staff = Staff::factory()->for($this->business)->create();
        $this->recordAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-15 09:00');

        $this->adminCheckout($staff, '2026-06-15 17:30')
            ->assertCreated()
            ->assertJsonPath('data.type', 'check_out');
    }

    public function test_admin_checkout_auto_closes_an_open_break(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15 18:00', 'Australia/Sydney'));
        Sanctum::actingAs(User::factory()->for($this->business)->create());
        $staff = Staff::factory()->for($this->business)->create();
        $this->recordAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-15 09:00');
        $this->recordAt($staff, AttendanceRecord::TYPE_BREAK_START, '2026-06-15 12:00');

        $this->adminCheckout($staff, '2026-06-15 17:30')->assertCreated();

        $this->assertDatabaseCount('attendance_records', 4);
        $this->assertDatabaseHas('attendance_records', [
            'staff_id' => $staff->id,
            'type' => AttendanceRecord::TYPE_BREAK_END,
        ]);
    }

    public function test_it_rejects_checkout_when_there_is_no_open_session(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15 18:00', 'Australia/Sydney'));
        Sanctum::actingAs(User::factory()->for($this->business)->create());
        $staff = Staff::factory()->for($this->business)->create();

        $this->adminCheckout($staff, '2026-06-15 17:30')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['recorded_at']);
    }

    public function test_it_rejects_a_checkout_time_before_the_check_in(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15 18:00', 'Australia/Sydney'));
        Sanctum::actingAs(User::factory()->for($this->business)->create());
        $staff = Staff::factory()->for($this->business)->create();
        $this->recordAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-10 09:00');

        $this->adminCheckout($staff, '2026-06-10 08:00')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['recorded_at']);
    }

    public function test_it_rejects_a_future_checkout_time(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15 10:00', 'Australia/Sydney'));
        Sanctum::actingAs(User::factory()->for($this->business)->create());
        $staff = Staff::factory()->for($this->business)->create();
        $this->recordAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-15 09:00');

        $this->adminCheckout($staff, '2026-06-16 09:00')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['recorded_at']);
    }

    public function test_admin_checkout_returns_404_for_a_staff_member_from_another_business(): void
    {
        Sanctum::actingAs(User::factory()->for($this->business)->create());
        $otherBusiness = Business::factory()->create();
        $staff = Staff::factory()->for($otherBusiness)->create();

        $this->adminCheckout($staff, '2026-06-10 17:00')->assertNotFound();
    }

    public function test_admin_add_check_in_inserts_a_missing_check_in(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15 18:00', 'Australia/Sydney'));
        $staff = Staff::factory()->for($this->business)->create();
        $this->recordAt($staff, AttendanceRecord::TYPE_CHECK_OUT, '2026-06-10 17:00');

        $record = app(AttendanceService::class)->adminAddCheckIn(
            $this->business,
            $staff,
            CarbonImmutable::parse('2026-06-15 09:00', 'Australia/Sydney'),
        );

        $this->assertSame(AttendanceRecord::TYPE_CHECK_IN, $record->type);
        $this->assertDatabaseCount('attendance_records', 2);
    }

    public function test_admin_add_check_in_rejects_a_future_time(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15 08:00', 'Australia/Sydney'));
        $staff = Staff::factory()->for($this->business)->create();

        $this->expectException(ValidationException::class);

        app(AttendanceService::class)->adminAddCheckIn(
            $this->business,
            $staff,
            CarbonImmutable::parse('2026-06-15 09:00', 'Australia/Sydney'),
        );
    }

    public function test_admin_add_check_in_rejects_overlap_with_an_open_session_before_it(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15 18:00', 'Australia/Sydney'));
        $staff = Staff::factory()->for($this->business)->create();
        $this->recordAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-15 09:00');

        $this->expectException(ValidationException::class);

        app(AttendanceService::class)->adminAddCheckIn(
            $this->business,
            $staff,
            CarbonImmutable::parse('2026-06-15 12:00', 'Australia/Sydney'),
        );
    }

    public function test_admin_add_check_in_rejects_overlap_with_a_session_after_it(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15 18:00', 'Australia/Sydney'));
        $staff = Staff::factory()->for($this->business)->create();
        $this->recordAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-15 12:00');

        $this->expectException(ValidationException::class);

        app(AttendanceService::class)->adminAddCheckIn(
            $this->business,
            $staff,
            CarbonImmutable::parse('2026-06-15 09:00', 'Australia/Sydney'),
        );
    }

    public function test_admin_add_check_in_works_for_a_staff_member_with_no_history_at_all(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15 18:00', 'Australia/Sydney'));
        $staff = Staff::factory()->for($this->business)->create();

        $record = app(AttendanceService::class)->adminAddCheckIn(
            $this->business,
            $staff,
            CarbonImmutable::parse('2026-06-15 09:00', 'Australia/Sydney'),
        );

        $this->assertSame(AttendanceRecord::TYPE_CHECK_IN, $record->type);
        $this->assertDatabaseCount('attendance_records', 1);
    }
}
