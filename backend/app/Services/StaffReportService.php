<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\Business;
use App\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class StaffReportService
{
    /**
     * Builds a staff member's monthly attendance/pay report: one entry per
     * calendar day worked (plus absent days up to today), and a summary of
     * hours, overtime, and pay for the month.
     *
     * A "working day" is any calendar day with at least one check-in.
     * Overtime hours are hours worked beyond `daily_hour_limit` on a given
     * day — not shift-based, since the admin already sets this limit
     * specifically as "hours/day before overtime applies" regardless of
     * whether the staff member has a shift assigned.
     *
     * @return array{month: string, currency: string, daily_logs: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    public function monthlyReport(Business $business, Staff $staff, CarbonImmutable $monthStart): array
    {
        $timezone = $business->timezone ?? 'UTC';
        $monthStart = $monthStart->timezone($timezone)->startOfMonth()->startOfDay();
        $monthEnd = $monthStart->endOfMonth()->startOfDay();
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $lastDay = $monthEnd->lessThan($today) ? $monthEnd : $today;

        if ($lastDay->lessThan($monthStart)) {
            // The selected month is entirely in the future — nothing to report yet.
            return $this->buildReport($staff, $monthStart, [], $timezone);
        }

        $records = AttendanceRecord::where('business_id', $business->id)
            ->where('staff_id', $staff->id)
            ->whereBetween('recorded_at', [$monthStart->utc(), $lastDay->endOfDay()->utc()])
            ->orderBy('recorded_at')
            ->get();

        $recordsByDay = $records->groupBy(fn (AttendanceRecord $record): string => $record->recorded_at->timezone($timezone)->toDateString());

        $dailyLogs = [];
        for ($day = $monthStart; $day->lessThanOrEqualTo($lastDay); $day = $day->addDay()) {
            $dailyLogs[] = $this->buildDailyLog($day, $recordsByDay->get($day->toDateString(), collect()), $staff, $today);
        }

        return $this->buildReport($staff, $monthStart, $dailyLogs, $timezone);
    }

    /**
     * @param  Collection<int, AttendanceRecord>  $dayRecords
     * @return array<string, mixed>
     */
    private function buildDailyLog(CarbonImmutable $day, Collection $dayRecords, Staff $staff, CarbonImmutable $today): array
    {
        $checkIn = $dayRecords->first(fn (AttendanceRecord $r): bool => $r->type === AttendanceRecord::TYPE_CHECK_IN);
        $checkOut = $dayRecords->first(fn (AttendanceRecord $r): bool => $r->type === AttendanceRecord::TYPE_CHECK_OUT);

        $hoursWorked = $checkIn && $checkOut
            ? round($checkOut->recorded_at->diffInMinutes($checkIn->recorded_at, absolute: true) / 60, 2)
            : null;

        $dailyHourLimit = $staff->daily_hour_limit !== null ? (float) $staff->daily_hour_limit : null;
        $overtimeHours = ($dailyHourLimit !== null && $hoursWorked !== null)
            ? round(max(0, $hoursWorked - $dailyHourLimit), 2)
            : 0.0;

        return [
            'date' => $day->toDateString(),
            'check_in' => $checkIn?->recorded_at->toIso8601String(),
            'check_out' => $checkOut?->recorded_at->toIso8601String(),
            'hours_worked' => $hoursWorked,
            'break_minutes' => $this->breakMinutesFor($dayRecords, $day->isSameDay($today)),
            'is_working_day' => $checkIn !== null,
            'overtime_hours' => $overtimeHours,
        ];
    }

    /**
     * Sums every completed break_start→break_end pair for the day, plus the
     * time elapsed so far if there's an open break and the day is today —
     * the same algorithm as the Flutter roster's breakTimeLabel
     * (lib/features/attendance/attendance_screen.dart), ported to PHP so
     * the monthly report and the daily roster agree.
     *
     * @param  Collection<int, AttendanceRecord>  $dayRecords
     */
    private function breakMinutesFor(Collection $dayRecords, bool $isToday): int
    {
        $totalMinutes = 0;
        $openBreakStart = null;

        foreach ($dayRecords as $record) {
            if ($record->type === AttendanceRecord::TYPE_BREAK_START) {
                $openBreakStart = $record->recorded_at;
            } elseif ($record->type === AttendanceRecord::TYPE_BREAK_END && $openBreakStart !== null) {
                $totalMinutes += $record->recorded_at->diffInMinutes($openBreakStart, absolute: true);
                $openBreakStart = null;
            }
        }

        if ($openBreakStart !== null && $isToday) {
            $totalMinutes += now()->diffInMinutes($openBreakStart, absolute: true);
        }

        return $totalMinutes;
    }

    /**
     * @param  list<array<string, mixed>>  $dailyLogs
     * @return array{month: string, currency: string, daily_logs: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    private function buildReport(Staff $staff, CarbonImmutable $monthStart, array $dailyLogs, string $timezone): array
    {
        $workingDays = count(array_filter($dailyLogs, fn (array $log): bool => $log['is_working_day']));
        $totalHours = round(array_sum(array_column($dailyLogs, 'hours_worked')), 2);
        $overtimeHours = round(array_sum(array_column($dailyLogs, 'overtime_hours')), 2);
        $regularHours = round($totalHours - $overtimeHours, 2);
        $avgHours = $workingDays > 0 ? round($totalHours / $workingDays, 2) : 0.0;

        $pay = $this->calculatePay($staff, $monthStart, $workingDays, $regularHours, $overtimeHours);

        return [
            'month' => $monthStart->format('Y-m'),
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
    private function calculatePay(Staff $staff, CarbonImmutable $monthStart, int $workingDays, float $regularHours, float $overtimeHours): array
    {
        $salaryRate = (float) $staff->salary_rate;
        $daysInMonth = $monthStart->daysInMonth;

        $basePay = match ($staff->salary_type) {
            'Hourly' => $regularHours * $salaryRate,
            'Daily' => $workingDays * $salaryRate,
            'Weekly' => $salaryRate * ($daysInMonth / 7),
            'Monthly' => $salaryRate,
            default => 0.0,
        };

        $overtimePay = $this->calculateOvertimePay($staff, $salaryRate, $overtimeHours);

        return [
            'base_pay' => round($basePay, 2),
            'overtime_pay' => $overtimePay !== null ? round($overtimePay, 2) : null,
            'total_pay' => round($basePay + ($overtimePay ?? 0), 2),
        ];
    }

    private function calculateOvertimePay(Staff $staff, float $salaryRate, float $overtimeHours): ?float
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
            'Monthly' => ($salaryRate / 30) / $dailyHourLimit,
            default => null,
        };

        return $baseHourlyRate !== null ? $baseHourlyRate * $multiplier * $overtimeHours : null;
    }
}
