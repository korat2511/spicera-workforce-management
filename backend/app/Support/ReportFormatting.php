<?php

namespace App\Support;

class ReportFormatting
{
    /**
     * Formats decimal hours as e.g. "8h 3m" — mirrors
     * `lib/features/staff/data/staff_report_model.dart`'s
     * `formatReportHours()` so the portal, Flutter app, and PDF export never
     * disagree.
     */
    public static function hours(float $hours): string
    {
        $totalMinutes = (int) round($hours * 60);
        $h = intdiv($totalMinutes, 60);
        $m = $totalMinutes % 60;

        if ($h > 0 && $m > 0) {
            return "{$h}h {$m}m";
        }

        if ($h > 0) {
            return "{$h}h";
        }

        return "{$m}m";
    }

    /**
     * Formats a nullable pay amount as e.g. "$240.00 AUD", or "—" when the
     * amount couldn't be calculated — mirrors `formatReportPay()` in
     * `staff_report_model.dart`.
     */
    public static function pay(?float $amount, ?string $currency): string
    {
        if ($amount === null) {
            return '—';
        }

        return trim(sprintf('$%s %s', number_format($amount, 2), $currency ?? ''));
    }

    /**
     * 'not_applicable' / 'absent' / 'incomplete' / 'overtime' / 'present' —
     * mirrors `DailyAttendanceLog.statusFor()` in `staff_report_model.dart`.
     *
     * @param  array<string, mixed>  $log
     */
    public static function statusFor(array $log, string $joiningDate): string
    {
        if ($log['date'] < $joiningDate) {
            return 'not_applicable';
        }

        if (! $log['is_working_day']) {
            return 'absent';
        }

        if (in_array(null, $log['check_outs'], true)) {
            return 'incomplete';
        }

        if ($log['overtime_hours'] > 0) {
            return 'overtime';
        }

        return 'present';
    }
}
