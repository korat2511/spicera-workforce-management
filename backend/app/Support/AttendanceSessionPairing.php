<?php

namespace App\Support;

use App\Models\AttendanceRecord;
use Illuminate\Support\Collection;

class AttendanceSessionPairing
{
    /**
     * Pairs each check-in with the check-out that follows it chronologically
     * within the given record set (normally one staff member's records for
     * one day) — a staff member can have multiple sessions in a day (split
     * shifts, multiple locations). A trailing check-in with no check-out yet
     * (still working, or forgot to punch out) is included with
     * `check_out: null`.
     *
     * Shared by `StaffReportService` (monthly/period reports) and the
     * team-access portal's attendance roster so both agree on session
     * boundaries.
     *
     * @param  Collection<int, AttendanceRecord>  $dayRecords
     * @return Collection<int, array{check_in: AttendanceRecord, check_out: ?AttendanceRecord}>
     */
    public static function pair(Collection $dayRecords): Collection
    {
        $sessions = collect();
        $openCheckIn = null;

        foreach ($dayRecords->sortBy('recorded_at') as $record) {
            if ($record->type === AttendanceRecord::TYPE_CHECK_IN) {
                if ($openCheckIn !== null) {
                    $sessions->push(['check_in' => $openCheckIn, 'check_out' => null]);
                }
                $openCheckIn = $record;
            } elseif ($record->type === AttendanceRecord::TYPE_CHECK_OUT && $openCheckIn !== null) {
                $sessions->push(['check_in' => $openCheckIn, 'check_out' => $record]);
                $openCheckIn = null;
            }
        }

        if ($openCheckIn !== null) {
            $sessions->push(['check_in' => $openCheckIn, 'check_out' => null]);
        }

        return $sessions->values();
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
    public static function breakMinutes(Collection $dayRecords, bool $isToday): int
    {
        $totalMinutes = 0;
        $openBreakStart = null;

        foreach ($dayRecords->sortBy('recorded_at') as $record) {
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

        return (int) round($totalMinutes);
    }
}
