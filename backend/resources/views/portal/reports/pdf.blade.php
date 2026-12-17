<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: sans-serif; font-size: 12px; color: #111; }
        h1 { font-size: 18px; margin: 0; }
        .subtitle { margin: 4px 0 0; font-size: 12px; }
        h2 { font-size: 14px; margin: 20px 0 8px; }
        table { width: 100%; border-collapse: collapse; }
        .summary td { border: 1px solid #9ca3af; padding: 4px 6px; }
        .summary td:first-child { font-weight: bold; width: 180px; }
        .log th, .log td { border: 1px solid #9ca3af; padding: 4px 6px; text-align: left; vertical-align: top; }
        .log th { background-color: #e5e7eb; font-weight: bold; }
    </style>
</head>
<body>
    <h1>Attendance &amp; Pay Report</h1>
    <p class="subtitle">{{ $staff->full_name }} ({{ $staff->staff_code }}) &mdash; {{ $periodLabel }}</p>

    <table class="summary">
        <tr><td>Working Days</td><td>{{ $report['summary']['working_days'] }}</td></tr>
        <tr><td>Total Hours</td><td>{{ \App\Support\ReportFormatting::hours($report['summary']['total_hours']) }}</td></tr>
        <tr><td>Avg Hours/Day</td><td>{{ \App\Support\ReportFormatting::hours($report['summary']['avg_hours']) }}</td></tr>
        <tr><td>Overtime Hours</td><td>{{ \App\Support\ReportFormatting::hours($report['summary']['overtime_hours']) }}</td></tr>
        <tr><td>Base Pay</td><td>{{ \App\Support\ReportFormatting::pay($report['summary']['base_pay'], $report['currency']) }}</td></tr>
        <tr><td>Overtime Pay</td><td>{{ \App\Support\ReportFormatting::pay($report['summary']['overtime_pay'], $report['currency']) }}</td></tr>
        <tr><td>Total Pay</td><td>{{ \App\Support\ReportFormatting::pay($report['summary']['total_pay'], $report['currency']) }}</td></tr>
    </table>

    <h2>Daily Time Log</h2>
    <table class="log">
        <thead>
            <tr>
                <th>Date</th>
                <th>Check-in</th>
                <th>Check-out</th>
                <th>Hours</th>
                <th>Break</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($report['daily_logs'] as $log)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($log['date'])->format('D, d M Y') }}</td>
                    <td>
                        @forelse ($log['check_ins'] as $time)
                            {{ \Illuminate\Support\Carbon::parse($time)->timezone($timezone)->format('h:i A') }}<br>
                        @empty
                            &mdash;
                        @endforelse
                    </td>
                    <td>
                        @forelse ($log['check_outs'] as $time)
                            {{ $time ? \Illuminate\Support\Carbon::parse($time)->timezone($timezone)->format('h:i A') : '—' }}<br>
                        @empty
                            &mdash;
                        @endforelse
                    </td>
                    <td>{{ $log['hours_worked'] !== null ? \App\Support\ReportFormatting::hours($log['hours_worked']) : '—' }}</td>
                    <td>{{ $log['break_minutes'] > 0 ? sprintf('%dh %dm', intdiv($log['break_minutes'], 60), $log['break_minutes'] % 60) : '—' }}</td>
                    <td>{{ $statusLabels[\App\Support\ReportFormatting::statusFor($log, $joiningDate)] ?? 'Present' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
