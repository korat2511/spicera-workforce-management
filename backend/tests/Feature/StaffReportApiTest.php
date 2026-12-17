<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Business;
use App\Models\Staff;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StaffReportApiTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15 12:00:00', 'Australia/Sydney'));

        $this->business = Business::factory()->create(['timezone' => 'Australia/Sydney']);
        Sanctum::actingAs(User::factory()->for($this->business)->create());
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function punchAt(Staff $staff, string $type, string $localDateTime): AttendanceRecord
    {
        return AttendanceRecord::factory()->for($this->business)->for($staff)->create([
            'type' => $type,
            'recorded_at' => CarbonImmutable::parse($localDateTime, 'Australia/Sydney')->utc(),
        ]);
    }

    private function report(Staff $staff, string $date = '2026-06-01', string $period = 'month'): TestResponse
    {
        return $this->getJson("/api/v1/staff/{$staff->id}/monthly-report?date={$date}&period={$period}");
    }

    public function test_it_computes_working_days_total_hours_and_avg_hours_for_an_hourly_staff_member(): void
    {
        $staff = Staff::factory()->for($this->business)->create([
            'salary_type' => 'Hourly',
            'salary_rate' => 20,
        ]);

        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-01 09:00');
        $this->punchAt($staff, AttendanceRecord::TYPE_BREAK_START, '2026-06-01 12:00');
        $this->punchAt($staff, AttendanceRecord::TYPE_BREAK_END, '2026-06-01 12:30');
        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_OUT, '2026-06-01 17:00');

        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-02 09:00');
        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_OUT, '2026-06-02 13:00');

        $this->report($staff)
            ->assertOk()
            ->assertJsonPath('data.summary.working_days', 2)
            ->assertJsonPath('data.summary.total_hours', 12)
            ->assertJsonPath('data.summary.avg_hours', 6)
            ->assertJsonPath('data.summary.overtime_hours', 0)
            ->assertJsonPath('data.summary.base_pay', 240)
            ->assertJsonPath('data.summary.overtime_pay', 0)
            ->assertJsonPath('data.summary.total_pay', 240)
            ->assertJsonPath('data.daily_logs.0.date', '2026-06-01')
            ->assertJsonPath('data.daily_logs.0.hours_worked', 8)
            ->assertJsonPath('data.daily_logs.0.break_minutes', 30);
    }

    public function test_a_day_with_two_sessions_sums_hours_across_both(): void
    {
        $staff = Staff::factory()->for($this->business)->create([
            'salary_type' => 'Hourly',
            'salary_rate' => 20,
        ]);

        // Morning shift at one location, evening shift at another.
        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-01 09:00');
        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_OUT, '2026-06-01 12:00');
        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-01 13:00');
        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_OUT, '2026-06-01 17:00');

        $this->report($staff)
            ->assertOk()
            ->assertJsonPath('data.summary.working_days', 1)
            ->assertJsonPath('data.summary.total_hours', 7)
            ->assertJsonCount(2, 'data.daily_logs.0.check_ins')
            ->assertJsonCount(2, 'data.daily_logs.0.check_outs')
            ->assertJsonPath('data.daily_logs.0.hours_worked', 7);
    }

    public function test_it_computes_overtime_hours_and_pay_beyond_the_daily_hour_limit(): void
    {
        $staff = Staff::factory()->for($this->business)->create([
            'salary_type' => 'Hourly',
            'salary_rate' => 20,
            'overtime_rate_type' => '1.5x',
            'daily_hour_limit' => 8,
        ]);

        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-01 09:00');
        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_OUT, '2026-06-01 19:00');

        $this->report($staff)
            ->assertOk()
            ->assertJsonPath('data.summary.overtime_hours', 2)
            ->assertJsonPath('data.summary.regular_hours', 8)
            ->assertJsonPath('data.summary.base_pay', 160)
            ->assertJsonPath('data.summary.overtime_pay', 60)
            ->assertJsonPath('data.summary.total_pay', 220);
    }

    public function test_base_pay_for_a_daily_staff_member_is_salary_rate_times_working_days(): void
    {
        $staff = Staff::factory()->for($this->business)->create([
            'salary_type' => 'Daily',
            'salary_rate' => 100,
        ]);

        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-01 09:00');
        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_OUT, '2026-06-01 17:00');
        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-02 09:00');
        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_OUT, '2026-06-02 17:00');

        $this->report($staff)
            ->assertOk()
            ->assertJsonPath('data.summary.working_days', 2)
            ->assertJsonPath('data.summary.base_pay', 200)
            ->assertJsonPath('data.summary.total_pay', 200);
    }

    public function test_base_pay_for_a_weekly_staff_member_is_fixed_regardless_of_attendance(): void
    {
        $staff = Staff::factory()->for($this->business)->create([
            'salary_type' => 'Weekly',
            'salary_rate' => 700,
        ]);

        // June 2026 has 30 days: 700 * (30 / 7) = 3000.
        $this->report($staff)
            ->assertOk()
            ->assertJsonPath('data.summary.working_days', 0)
            ->assertJsonPath('data.summary.base_pay', 3000)
            ->assertJsonPath('data.summary.total_pay', 3000);
    }

    public function test_base_pay_for_a_monthly_staff_member_is_the_flat_salary_rate(): void
    {
        $staff = Staff::factory()->for($this->business)->create([
            'salary_type' => 'Monthly',
            'salary_rate' => 5000,
        ]);

        $this->report($staff)
            ->assertOk()
            ->assertJsonPath('data.summary.base_pay', 5000)
            ->assertJsonPath('data.summary.total_pay', 5000);
    }

    public function test_not_eligible_overtime_type_pays_zero_overtime_but_still_reports_overtime_hours(): void
    {
        $staff = Staff::factory()->for($this->business)->create([
            'salary_type' => 'Hourly',
            'salary_rate' => 20,
            'overtime_rate_type' => 'not_eligible',
            'daily_hour_limit' => 8,
        ]);

        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-01 09:00');
        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_OUT, '2026-06-01 19:00');

        $this->report($staff)
            ->assertOk()
            ->assertJsonPath('data.summary.overtime_hours', 2)
            ->assertJsonPath('data.summary.overtime_pay', 0)
            ->assertJsonPath('data.summary.base_pay', 160)
            ->assertJsonPath('data.summary.total_pay', 160);
    }

    public function test_custom_fixed_rate_overtime_uses_the_custom_rate_directly_as_dollars_per_hour(): void
    {
        $staff = Staff::factory()->for($this->business)->create([
            'salary_type' => 'Hourly',
            'salary_rate' => 20,
            'overtime_rate_type' => 'custom',
            'overtime_custom_type' => 'fixed_rate',
            'overtime_custom_rate' => 50,
            'daily_hour_limit' => 8,
        ]);

        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-01 09:00');
        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_OUT, '2026-06-01 19:00');

        $this->report($staff)
            ->assertOk()
            ->assertJsonPath('data.summary.overtime_hours', 2)
            ->assertJsonPath('data.summary.overtime_pay', 100)
            ->assertJsonPath('data.summary.total_pay', 260);
    }

    public function test_overtime_pay_is_not_calculable_without_a_daily_hour_limit(): void
    {
        $staff = Staff::factory()->for($this->business)->create([
            'salary_type' => 'Monthly',
            'salary_rate' => 5000,
            'overtime_rate_type' => '1.5x',
            'daily_hour_limit' => null,
        ]);

        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-01 09:00');
        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_OUT, '2026-06-01 19:00');

        $this->report($staff)
            ->assertOk()
            ->assertJsonPath('data.summary.overtime_hours', 0)
            ->assertJsonPath('data.summary.overtime_pay', null)
            ->assertJsonPath('data.summary.base_pay', 5000);
    }

    public function test_days_without_attendance_are_not_working_days_and_future_days_are_excluded(): void
    {
        $staff = Staff::factory()->for($this->business)->create([
            'salary_type' => 'Hourly',
            'salary_rate' => 20,
        ]);

        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-01 09:00');
        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_OUT, '2026-06-01 17:00');
        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-05 09:00');
        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_OUT, '2026-06-05 17:00');

        // "Now" is fixed to 2026-06-15, so only June 1-15 (15 days) should
        // be generated — the rest of the month hasn't happened yet.
        $this->report($staff)
            ->assertOk()
            ->assertJsonCount(15, 'data.daily_logs')
            ->assertJsonPath('data.summary.working_days', 2);
    }

    public function test_it_returns_404_for_a_staff_member_from_another_business(): void
    {
        $otherBusiness = Business::factory()->create();
        $staff = Staff::factory()->for($otherBusiness)->create();

        $this->report($staff)->assertNotFound();
    }

    public function test_it_rejects_a_malformed_date_parameter(): void
    {
        $staff = Staff::factory()->for($this->business)->create();

        $this->report($staff, 'not-a-date')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['date']);
    }

    public function test_it_rejects_an_invalid_period_value(): void
    {
        $staff = Staff::factory()->for($this->business)->create();

        $this->report($staff, '2026-06-01', 'yearly')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['period']);
    }

    public function test_week_period_returns_a_monday_aligned_7_day_block(): void
    {
        $staff = Staff::factory()->for($this->business)->create([
            'salary_type' => 'Hourly',
            'salary_rate' => 20,
        ]);

        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_IN, '2026-06-08 09:00');
        $this->punchAt($staff, AttendanceRecord::TYPE_CHECK_OUT, '2026-06-08 17:00');

        $this->report($staff, '2026-06-08', 'week')
            ->assertOk()
            ->assertJsonPath('data.period', 'week')
            ->assertJsonPath('data.period_start', '2026-06-08')
            ->assertJsonPath('data.period_end', '2026-06-14')
            ->assertJsonCount(7, 'data.daily_logs')
            ->assertJsonPath('data.summary.working_days', 1);
    }

    public function test_fortnight_period_is_the_same_block_regardless_of_which_day_within_it_is_the_anchor(): void
    {
        $staff = Staff::factory()->for($this->business)->create();

        $this->report($staff, '2026-06-08', 'fortnight')
            ->assertOk()
            ->assertJsonPath('data.period_start', '2026-06-08')
            ->assertJsonPath('data.period_end', '2026-06-21');

        $this->report($staff, '2026-06-15', 'fortnight')
            ->assertOk()
            ->assertJsonPath('data.period_start', '2026-06-08')
            ->assertJsonPath('data.period_end', '2026-06-21');
    }

    public function test_monthly_salary_is_prorated_to_a_one_week_period(): void
    {
        $staff = Staff::factory()->for($this->business)->create([
            'salary_type' => 'Monthly',
            'salary_rate' => 5000,
        ]);

        // June 2026 has 30 days: 5000 * (7 / 30) = 1166.67.
        $this->report($staff, '2026-06-08', 'week')
            ->assertOk()
            ->assertJsonPath('data.summary.base_pay', 1166.67)
            ->assertJsonPath('data.summary.total_pay', 1166.67);
    }

    public function test_weekly_salary_is_doubled_over_a_fortnight_period(): void
    {
        $staff = Staff::factory()->for($this->business)->create([
            'salary_type' => 'Weekly',
            'salary_rate' => 700,
        ]);

        $this->report($staff, '2026-06-08', 'fortnight')
            ->assertOk()
            ->assertJsonPath('data.summary.base_pay', 1400)
            ->assertJsonPath('data.summary.total_pay', 1400);
    }
}
