@extends('portal.layouts.app')

@section('title', $staff->first_name.' '.$staff->last_name.' · Payroll')

@php
    $statusStyles = [
        'present' => ['Present', 'bg-green-50 text-success'],
        'overtime' => ['Overtime', 'bg-blue-50 text-info'],
        'incomplete' => ['Incomplete', 'bg-accent-50 text-accent-700'],
        'absent' => ['Absent', 'bg-red-50 text-danger'],
        'not_applicable' => ['N/A', 'bg-canvas text-muted'],
    ];
    $initials = collect(explode(' ', $staff->first_name.' '.$staff->last_name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('');
@endphp

@section('content')
    <a href="{{ route('portal.reports.index') }}" class="text-sm text-muted hover:text-ink hover:underline">&larr; All staff</a>
    <div class="mb-4 mt-2 flex items-center justify-between">
        <div class="flex items-center gap-3">
            <div class="flex h-10 w-10 flex-none items-center justify-center rounded-full bg-primary-50 text-sm font-semibold text-primary-600">
                {{ $initials ?: '?' }}
            </div>
            <div>
                <h1 class="text-xl font-bold leading-tight text-ink">{{ $staff->first_name }} {{ $staff->last_name }}</h1>
                <div class="text-xs text-muted">{{ $staff->staff_code }}</div>
            </div>
        </div>
        <a href="{{ route('portal.reports.download', ['staff' => $staff, 'period' => $period, 'date' => $date]) }}"
           class="flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-xs transition hover:bg-primary-700">
            <i data-lucide="download" class="h-4 w-4"></i> Download PDF
        </a>
    </div>

    <form method="GET" class="mb-6 flex flex-wrap items-end gap-3 rounded-xl border border-line bg-white p-4 shadow-xs">
        <div>
            <label class="block text-xs font-medium text-muted">Period</label>
            <select name="period" class="mt-1 rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
                @foreach (['week' => 'Week', 'fortnight' => 'Fortnight', 'month' => 'Month'] as $value => $label)
                    <option value="{{ $value }}" @selected($period === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-muted">Any date in the period</label>
            <input type="date" name="date" value="{{ $date }}" class="mt-1 rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
        </div>
        <button type="submit" class="rounded-lg bg-ink px-4 py-1.5 text-sm font-semibold text-white hover:bg-ink/90">
            Go
        </button>
    </form>

    <div class="mb-6 grid grid-cols-2 gap-3 md:grid-cols-4">
        @foreach ([
            'Working Days' => $report['summary']['working_days'],
            'Total Hours' => \App\Support\ReportFormatting::hours($report['summary']['total_hours']),
            'Avg Hours/Day' => \App\Support\ReportFormatting::hours($report['summary']['avg_hours']),
            'Overtime Hours' => \App\Support\ReportFormatting::hours($report['summary']['overtime_hours']),
            'Base Pay' => \App\Support\ReportFormatting::pay($report['summary']['base_pay'], $report['currency']),
            'Overtime Pay' => \App\Support\ReportFormatting::pay($report['summary']['overtime_pay'], $report['currency']),
            'Total Pay' => \App\Support\ReportFormatting::pay($report['summary']['total_pay'], $report['currency']),
        ] as $label => $value)
            <div class="rounded-xl border border-line bg-white p-3 shadow-xs">
                <div class="text-xs text-muted">{{ $label }}</div>
                <div class="text-lg font-bold text-ink">{{ $value }}</div>
            </div>
        @endforeach
    </div>

    <div class="overflow-hidden rounded-xl border border-line bg-white shadow-xs">
        <table class="w-full text-sm">
            <thead class="bg-canvas text-xs uppercase text-muted">
                <tr>
                    <th class="px-4 py-2 text-left">#</th>
                    <th class="px-4 py-2 text-left">Date</th>
                    <th class="px-4 py-2 text-left">Check-in</th>
                    <th class="px-4 py-2 text-left">Check-out</th>
                    <th class="px-4 py-2 text-left">Hours</th>
                    <th class="px-4 py-2 text-left">Break</th>
                    <th class="px-4 py-2 text-left">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-divider">
                @forelse ($report['daily_logs'] as $log)
                    @php
                        [$statusLabel, $statusClasses] = $statusStyles[\App\Support\ReportFormatting::statusFor($log, $staff->joining_date->toDateString())] ?? ['Present', 'bg-green-50 text-success'];
                    @endphp
                    <tr class="{{ $log['is_working_day'] ? '' : 'text-muted' }}">
                        <td class="px-4 py-3 text-muted">{{ $loop->iteration }}</td>
                        <td class="px-4 py-3">{{ \Illuminate\Support\Carbon::parse($log['date'])->format('D, d M Y') }}</td>
                        <td class="px-4 py-3">
                            @forelse ($log['check_ins'] as $time)
                                <div>{{ \Illuminate\Support\Carbon::parse($time)->timezone($staff->business->timezone ?? 'UTC')->format('h:i A') }}</div>
                            @empty
                                <span class="text-muted">—</span>
                            @endforelse
                        </td>
                        <td class="px-4 py-3">
                            @forelse ($log['check_outs'] as $time)
                                <div>{{ $time ? \Illuminate\Support\Carbon::parse($time)->timezone($staff->business->timezone ?? 'UTC')->format('h:i A') : '—' }}</div>
                            @empty
                                <span class="text-muted">—</span>
                            @endforelse
                        </td>
                        <td class="px-4 py-3">{{ $log['hours_worked'] !== null ? \App\Support\ReportFormatting::hours($log['hours_worked']) : '—' }}</td>
                        <td class="px-4 py-3">{{ $log['break_minutes'] > 0 ? sprintf('%dh %dm', intdiv($log['break_minutes'], 60), $log['break_minutes'] % 60) : '—' }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium {{ $statusClasses }}">
                                {{ $statusLabel }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-6 text-center text-muted">No days to show for this period.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
