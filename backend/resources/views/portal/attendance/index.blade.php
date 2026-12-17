@extends('portal.layouts.app')

@section('title', 'Attendance')

@php
    $statusStyles = [
        'present' => ['Present', 'bg-green-50 text-success'],
        'currently_working' => ['Currently Working', 'bg-green-50 text-success'],
        'on_break' => ['On Break', 'bg-accent-50 text-accent-700'],
        'missed_punch_out' => ['Missed Punch Out', 'bg-orange-50 text-primary-700'],
        'absent' => ['Absent', 'bg-red-50 text-danger'],
        'not_checked_in' => ['Not Checked In', 'bg-canvas text-muted'],
        'not_applicable' => ['N/A', 'bg-canvas text-muted'],
    ];
@endphp

@section('content')
    <div class="mb-4 flex items-center justify-between">
        <form method="GET" class="flex items-center gap-2">
            @foreach ($filters as $key => $value)
                @if ($value)
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endif
            @endforeach
            <a href="{{ request()->fullUrlWithQuery(['date' => $selectedDate->subDay()->toDateString()]) }}"
               class="flex h-8 w-8 items-center justify-center rounded-lg border border-line bg-white text-body hover:bg-canvas">‹</a>
            <input type="date" name="date" value="{{ $selectedDate->toDateString() }}" max="{{ $today->toDateString() }}"
                   onchange="this.form.submit()"
                   class="rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            <a href="{{ request()->fullUrlWithQuery(['date' => $selectedDate->addDay()->lessThanOrEqualTo($today) ? $selectedDate->addDay()->toDateString() : $today->toDateString()]) }}"
               class="flex h-8 w-8 items-center justify-center rounded-lg border border-line bg-white text-body hover:bg-canvas">›</a>
        </form>

        <button type="button" onclick="document.getElementById('punch-panel').classList.toggle('hidden')"
                class="flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-primary-700">
            <i data-lucide="plus" class="h-4 w-4"></i> Add Missing Punch
        </button>
    </div>

    <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        <x-portal.stat-card label="Present" :value="$statusCounts['present']" icon="check-circle-2" />
        <x-portal.stat-card label="Currently Working" :value="$statusCounts['currently_working']" icon="clock" />
        <x-portal.stat-card label="On Break" :value="$statusCounts['on_break']" icon="coffee" />
        <x-portal.stat-card label="Missed Punch Out" :value="$statusCounts['missed_punch_out']" icon="alert-triangle" />
        <x-portal.stat-card label="Not Checked In" :value="$statusCounts['not_checked_in']" icon="user-x" />
        <x-portal.stat-card label="Absent" :value="$statusCounts['absent']" icon="x-circle" />
    </div>

    <form method="GET" class="mb-6 flex flex-wrap items-end gap-3 rounded-xl border border-line bg-white p-4 shadow-xs">
        <input type="hidden" name="date" value="{{ $selectedDate->toDateString() }}">
        <div>
            <label class="block text-xs font-medium text-muted">Search</label>
            <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Name or code"
                   class="mt-1 rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
        </div>
        @if ($locationOptions->count() > 1)
            <div>
                <label class="block text-xs font-medium text-muted">Location</label>
                <select name="location_id" class="mt-1 rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
                    <option value="">All</option>
                    @foreach ($locationOptions as $location)
                        <option value="{{ $location->id }}" @selected(($filters['location_id'] ?? null) == $location->id)>
                            {{ $location->name }}
                        </option>
                    @endforeach
                </select>
            </div>
        @endif
        <button type="submit" class="rounded-lg bg-ink px-4 py-1.5 text-sm font-semibold text-white hover:bg-ink/90">
            Filter
        </button>
    </form>

    <div id="punch-panel" class="mb-6 hidden rounded-xl border border-line bg-white p-4 shadow-xs">
        <div class="mb-3 flex items-center justify-between">
            <h2 class="text-sm font-semibold text-ink">Add a missing punch</h2>
            <button type="button" onclick="document.getElementById('punch-panel').classList.add('hidden')" class="text-muted hover:text-ink">
                <i data-lucide="x" class="h-4 w-4"></i>
            </button>
        </div>
        <form id="punch-form" onsubmit="return false" class="flex flex-wrap items-end gap-3">
            @csrf
            <div>
                <label class="block text-xs font-medium text-muted">Staff</label>
                <select id="punch-staff-select" class="mt-1 rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
                    @foreach ($rows as $row)
                        <option value="{{ $row['staff']->id }}">{{ $row['staff']->full_name }} ({{ $row['staff']->staff_code }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-muted">Date &amp; time</label>
                <input id="punch-recorded-at" type="datetime-local" required
                       value="{{ $selectedDate->toDateString() }}T09:00"
                       class="mt-1 rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
            <button type="button" onclick="submitPunch('check-in')"
                    class="rounded-lg bg-success px-4 py-1.5 text-sm font-semibold text-white hover:bg-green-700">
                Add Check-In
            </button>
            <button type="button" onclick="submitPunch('check-out')"
                    class="rounded-lg bg-primary-600 px-4 py-1.5 text-sm font-semibold text-white hover:bg-primary-700">
                Add Check-Out
            </button>
        </form>
        <p id="punch-feedback" class="mt-2 text-sm"></p>
    </div>

    <div class="overflow-hidden rounded-xl border border-line bg-white shadow-xs">
        <table class="w-full text-sm">
            <thead class="bg-canvas text-xs uppercase text-muted">
                <tr>
                    <th class="px-4 py-2 text-left">#</th>
                    <th class="px-4 py-2 text-left">Staff</th>
                    <th class="px-4 py-2 text-left">Check In</th>
                    <th class="px-4 py-2 text-left">Check Out</th>
                    <th class="px-4 py-2 text-left">Hours</th>
                    <th class="px-4 py-2 text-left">Break</th>
                    <th class="px-4 py-2 text-left">Status</th>
                    <th class="px-4 py-2 text-left">Photos</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-divider">
                @forelse ($rows as $row)
                    @php
                        $staff = $row['staff'];
                        $sessions = $row['sessions'];
                        $totalMinutes = $sessions->reduce(function ($carry, $session) {
                            if ($session['check_out'] === null) {
                                return $carry;
                            }
                            return $carry + $session['check_out']->recorded_at->diffInMinutes($session['check_in']->recorded_at, absolute: true);
                        }, 0);
                        [$statusLabel, $statusClasses] = $statusStyles[$row['status']] ?? [$row['status'], 'bg-canvas text-muted'];
                        $initials = collect(explode(' ', $staff->full_name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('');
                    @endphp
                    <tr class="align-top hover:bg-canvas/60">
                        <td class="px-4 py-3 text-muted">{{ $loop->iteration }}</td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <div class="flex h-8 w-8 flex-none items-center justify-center rounded-full bg-primary-50 text-xs font-semibold text-primary-600">
                                    {{ $initials ?: '?' }}
                                </div>
                                <div>
                                    <div class="font-medium text-ink">{{ $staff->full_name }}</div>
                                    <div class="text-xs text-muted">{{ $staff->staff_code }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            @forelse ($sessions as $session)
                                <div>{{ $session['check_in']->recorded_at->timezone($selectedDate->timezoneName)->format('h:i A') }}</div>
                            @empty
                                <span class="text-muted">—</span>
                            @endforelse
                        </td>
                        <td class="px-4 py-3">
                            @forelse ($sessions as $session)
                                <div>
                                    @if ($session['check_out'])
                                        {{ $session['check_out']->recorded_at->timezone($selectedDate->timezoneName)->format('h:i A') }}
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </div>
                            @empty
                                <span class="text-muted">—</span>
                            @endforelse
                        </td>
                        <td class="px-4 py-3">{{ $totalMinutes > 0 ? sprintf('%dh %dm', intdiv($totalMinutes, 60), $totalMinutes % 60) : '—' }}</td>
                        <td class="px-4 py-3">{{ $row['break_minutes'] > 0 ? sprintf('%dh %dm', intdiv($row['break_minutes'], 60), $row['break_minutes'] % 60) : '—' }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium {{ $statusClasses }}">
                                {{ $statusLabel }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex max-w-[140px] flex-wrap gap-1">
                                @forelse ($sessions as $session)
                                    @if ($session['check_in']->photo_path)
                                        <button type="button" onclick="openPhoto('{{ route('attendance-photos.show', $session['check_in']->id) }}')" class="block">
                                            <img src="{{ route('attendance-photos.show', $session['check_in']->id) }}" class="h-8 w-8 rounded border border-line object-cover" alt="Check-in photo">
                                        </button>
                                    @endif
                                    @if ($session['check_out']?->photo_path)
                                        <button type="button" onclick="openPhoto('{{ route('attendance-photos.show', $session['check_out']->id) }}')" class="block">
                                            <img src="{{ route('attendance-photos.show', $session['check_out']->id) }}" class="h-8 w-8 rounded border border-line object-cover" alt="Check-out photo">
                                        </button>
                                    @endif
                                @empty
                                    <span class="text-muted">—</span>
                                @endforelse
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-6 text-center text-muted">No staff match this filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div id="photo-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/80 p-6" onclick="closePhoto()">
        <img id="photo-modal-img" src="" alt="Attendance photo" class="max-h-full max-w-full rounded-lg shadow-lg">
        <button type="button" onclick="closePhoto()" class="absolute right-4 top-4 text-3xl leading-none text-white">&times;</button>
    </div>

    <script>
        function openPhoto(url) {
            document.getElementById('photo-modal-img').src = url;
            document.getElementById('photo-modal').classList.remove('hidden');
            document.getElementById('photo-modal').classList.add('flex');
        }

        function closePhoto() {
            document.getElementById('photo-modal').classList.add('hidden');
            document.getElementById('photo-modal').classList.remove('flex');
            document.getElementById('photo-modal-img').src = '';
        }

        function submitPunch(action) {
            const staffId = document.getElementById('punch-staff-select').value;
            const recordedAt = document.getElementById('punch-recorded-at').value;
            const feedback = document.getElementById('punch-feedback');

            if (!staffId || !recordedAt) {
                return;
            }

            fetch(`/attendance/${staffId}/${action}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ recorded_at: recordedAt }),
            })
                .then((response) => response.json().then((data) => ({ ok: response.ok, data })))
                .then(({ ok, data }) => {
                    feedback.textContent = ok ? data.message : (data.errors?.recorded_at?.[0] ?? data.message ?? 'Something went wrong.');
                    feedback.className = ok ? 'text-sm mt-2 text-success' : 'text-sm mt-2 text-danger';
                    if (ok) {
                        setTimeout(() => window.location.reload(), 600);
                    }
                });
        }
    </script>
@endsection
