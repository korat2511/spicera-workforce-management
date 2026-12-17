@extends('portal.layouts.app')

@section('title', 'Shifts')

@section('content')
    <div class="overflow-hidden rounded-xl border border-line bg-white shadow-xs">
        <table class="w-full text-sm">
            <thead class="bg-canvas text-xs uppercase text-muted">
                <tr>
                    <th class="px-4 py-2 text-left">#</th>
                    <th class="px-4 py-2 text-left">Shift</th>
                    <th class="px-4 py-2 text-left">Type</th>
                    <th class="px-4 py-2 text-left">Timing</th>
                    <th class="px-4 py-2 text-left">Break / Grace</th>
                    <th class="px-4 py-2 text-left">Staff</th>
                    <th class="px-4 py-2 text-left">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-divider">
                @forelse ($shifts as $shift)
                    @php $duration = $shift->durationHours(); @endphp
                    <tr>
                        <td class="px-4 py-3 text-muted">{{ $loop->iteration }}</td>
                        <td class="px-4 py-3">
                            <div class="font-medium text-ink">{{ $shift->name }}</div>
                            @if ($shift->description)
                                <div class="text-xs text-muted">{{ $shift->description }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ $shift->shift_type ?: '—' }}</td>
                        <td class="px-4 py-3">
                            @if ($shift->start_time && $shift->end_time)
                                {{ $shift->start_time->format('h:i A') }} – {{ $shift->end_time->format('h:i A') }}
                                <span class="text-xs text-muted">({{ $duration }}h)</span>
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            {{ $shift->break_duration_minutes ?? 0 }}m break · {{ $shift->grace_period_minutes ?? 0 }}m grace
                        </td>
                        <td class="px-4 py-3">{{ $shift->staff_count }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium {{ $shift->status === 'active' ? 'bg-green-50 text-success' : 'bg-canvas text-muted' }}">
                                {{ ucfirst($shift->status ?? 'active') }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-6 text-center text-muted">No shifts configured yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
