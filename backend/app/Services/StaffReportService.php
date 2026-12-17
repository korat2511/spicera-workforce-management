<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\Business;
use App\Models\Staff;
use App\Support\AttendanceSessionPairing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class StaffReportService
{
    /**
     * A fixed Monday used to align fortnight boundaries globally — any date
     * always falls into the same 14-day block regardless of which day
     * within it is used as the anchor, so prev/next navigation lands on a
     * consistent boundary.
     */
    private const FORTNIGHT_EPOCH = '1970-01-05';

    /**
     * Builds a staff member's attendance/pay report for a week, fortnight,
     * or calendar month: one entry per calendar day (plus absent days up to
     * today), and a summary of hours, overtime, and pay for the period.
     *
     * A "working day" is any calendar day with at least one check-in.
     * Overtime hours are hours worked beyond `daily_hour_limit` on a given
     * day — not shift-based, since the admin already sets this limit
     * specifically as "hours/day before overtime applies" regardless of
     * whether the staff member has a shift assigned.
     *
     * @param  'week'|'fortnight'|'month'  $period
     * @return array{period: string, period_start: string, period_end: string, currency: string, daily_logs: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    public function report(Business $business, Staff $staff, string $period, CarbonImmutable $anchorDate): array
    {
        $timezone = $business->timezone ?? 'UTC';
        $anchorDate = $anchorDate->timezone($timezone)->startOfDay();
        [$periodStart, $periodEnd] = $this->periodRange($period, $anchorDate);

        $today = CarbonImmutable::now($timezone)->startOfDay();
        $lastDay = $periodEnd->lessThan($today) ? $periodEnd : $today;

        if ($lastDay->lessThan($periodStart)) {
            // The selected period is entirely in the future — nothing to report yet.
            return $this->buildReport($staff, $period, $periodStart, $periodEnd, []);
        }

        $records = AttendanceRecord::where('business_id', $business->id)
            ->where('staff_id', $staff->id)
            ->whereBetween('recorded_at', [$periodStart->utc(), $lastDay->endOfDay()->utc()])
            ->orderBy('recorded_at')
            ->get();

        $recordsByDay = $records->groupBy(fn (AttendanceRecord $record): string => $record->recorded_at->timezone($timezone)->toDateString());

        $dailyLogs = [];
        for ($day = $periodStart; $day->lessThanOrEqualTo($lastDay); $day = $day->addDay()) {
            $dailyLogs[] = $this->buildDailyLog($day, $recordsByDay->get($day->toDateString(), collect()), $staff, $today);
        }

        return $this->buildReport($staff, $period, $periodStart, $periodEnd, $dailyLogs);
    }

    /**
     * @param  'week'|'fortnight'|'month'  $period
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function periodRange(string $period, CarbonImmutable $anchorDate): array
    {
        return match ($period) {
            'week' => [$anchorDate->startOfWeek(), $anchorDate->endOfWeek()->startOfDay()],
            'fortnight' => $this->fortnightRange($anchorDate),
            default => [$anchorDate->startOfMonth(), $anchorDate->endOfMonth()->startOfDay()],
        };
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function fortnightRange(CarbonImmutable $anchorDate): array
    {
        $epoch = CarbonImmutable::parse(self::FORTNIGHT_EPOCH, $anchorDate->timezoneName);
        $weekStart = $anchorDate->startOfWeek();
        $daysSinceEpoch = $epoch->diffInDays($weekStart);
        $blockStart = $epoch->addDays(intdiv($daysSinceEpoch, 14) * 14);

        return [$blockStart, $blockStart->addDays(13)];
    }

    /**
     * A staff member can have multiple check-in/check-out sessions in one
     * day (split shifts, multiple locations) — pairs up every check-in with
     * its following check-out chronologically, rather than assuming just
     * one pair, and sums hours across all of them.
     *
     * @param  Collection<int, AttendanceRecord>  $dayRecords
     * @return array<string, mixed>
     */
    private function buildDailyLog(CarbonImmutable $day, Collection $dayRecords, Staff $staff, CarbonImmutable $today): array
    {
        $sessions = AttendanceSessionPairing::pair($dayRecords);

        $completeMinutes = 0;
        $hasCompleteSession = false;
        foreach ($sessions as $session) {
            if ($session['check_out'] !== null) {
                $completeMinutes += $session['check_out']->recorded_at->diffInMinutes($session['check_in']->recorded_at, absolute: true);
                $hasCompleteSession = true;
            }
        }
        $hoursWorked = $hasCompleteSession ? round($completeMinutes / 60, 2) : null;

        $dailyHourLimit = $staff->daily_hour_limit !== null ? (float) $staff->daily_hour_limit : null;
        $overtimeHours = ($dailyHourLimit !== null && $hoursWorked !== null)
            ? round(max(0, $hoursWorked - $dailyHourLimit), 2)
            : 0.0;

        return [
            'date' => $day->toDateString(),
            'check_ins' => $sessions->map(fn (array $s): string => $s['check_in']->recorded_at->toIso8601String())->values()->all(),
            'check_outs' => $sessions->map(fn (array $s): ?string => $s['check_out']?->recorded_at->toIso8601String())->values()->all(),
            'hours_worked' => $hoursWorked,
            'break_minutes' => AttendanceSessionPairing::breakMinutes($dayRecords, $day->isSameDay($today)),
            'is_working_day' => $sessions->isNotEmpty(),
            'overtime_hours' => $overtimeHours,
        ];
    }

    /**
     * @param  'week'|'fortnight'|'month'  $period
     * @param  list<array<string, mixed>>  $dailyLogs
     * @return array{period: string, period_start: string, period_end: string, currency: string, daily_logs: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    private function buildReport(Staff $staff, string $period, CarbonImmutable $periodStart, CarbonImmutable $periodEnd, array $dailyLogs): array
    {
        $workingDays = count(array_filter($dailyLogs, fn (array $log): bool => $log['is_working_day']));
        $totalHours = round(array_sum(array_column($dailyLogs, 'hours_worked')), 2);
        $overtimeHours = round(array_sum(array_column($dailyLogs, 'overtime_hours')), 2);
        $regularHours = round($totalHours - $overtimeHours, 2);
        $avgHours = $workingDays > 0 ? round($totalHours / $workingDays, 2) : 0.0;

        $pay = $this->calculatePay($staff, $periodStart, $periodEnd, $workingDays, $regularHours, $overtimeHours);

        return [
            'period' => $period,
            'period_start' => $periodStart->toDateString(),
            'period_end' => $periodEnd->toDateString(),
            'currency' => $staff->business?->currency,
            'daily_logs' => $dailyLogs,
            'summary' => [
                'working_days' => $workingDays,
                'total_hours' => $totalHours,
                'avg_hours' => $avgHours,
                'regular_hours' => $regularHours,
                'overtime_hours' => $overtimeHours,
                ...$pay,
            ],
        ];
    }

    /**
     * @return array{base_pay: float, overtime_pay: ?float, total_pay: float}
     */
    private function calculatePay(Staff $staff, CarbonImmutable $periodStart, CarbonImmutable $periodEnd, int $workingDays, float $regularHours, float $overtimeHours): array
    {
        $salaryRate = (float) $staff->salary_rate;
        $periodDays = $periodStart->diffInDays($periodEnd) + 1;
        $daysInCalendarMonth = $periodStart->daysInMonth;

        $basePay = match ($staff->salary_type) {
            'Hourly' => $regularHours * $salaryRate,
            'Daily' => $workingDays * $salaryRate,
            'Weekly' => $salaryRate * ($periodDays / 7),
            'Monthly' => $salaryRate * ($periodDays / $daysInCalendarMonth),
            default => 0.0,
        };

        $overtimePay = $this->calculateOvertimePay($staff, $salaryRate, $overtimeHours, $daysInCalendarMonth);

        return [
            'base_pay' => round($basePay, 2),
            'overtime_pay' => $overtimePay !== null ? round($overtimePay, 2) : null,
            'total_pay' => round($basePay + ($overtimePay ?? 0), 2),
        ];
    }

    private function calculateOvertimePay(Staff $staff, float $salaryRate, float $overtimeHours, int $daysInCalendarMonth): ?float
    {
        if ($staff->overtime_rate_type === 'not_eligible') {
            return 0.0;
        }

        if ($staff->overtime_rate_type === 'custom' && $staff->overtime_custom_type === 'fixed_rate') {
            return (float) $staff->overtime_custom_rate * $overtimeHours;
        }

        $multiplier = $staff->overtime_rate_type === 'custom'
            ? (float) $staff->overtime_custom_rate
            : (float) str_replace('x', '', $staff->overtime_rate_type);

        $dailyHourLimit = $staff->daily_hour_limit !== null ? (float) $staff->daily_hour_limit : null;

        if ($dailyHourLimit === null) {
            // The overtime threshold itself is undefined for this staff
            // member, so there's no sound hourly-equivalent rate to derive
            // — report as "not calculable" rather than guessing at $0.
            return null;
        }

        $baseHourlyRate = match ($staff->salary_type) {
            'Hourly' => $salaryRate,
            'Daily' => $salaryRate / $dailyHourLimit,
            'Weekly' => ($salaryRate / 7) / $dailyHourLimit,
            'Monthly' => ($salaryRate / $daysInCalendarMonth) / $dailyHourLimit,
            default => null,
        };

        return $baseHourlyRate !== null ? $baseHourlyRate * $multiplier * $overtimeHours : null;
    }
}
