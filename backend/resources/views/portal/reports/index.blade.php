@extends('portal.layouts.app')

@section('title', 'Payroll')

@section('content')
    <div class="mb-4 flex items-center justify-between gap-3">
        <div class="relative w-72">
            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted"></i>
            <input type="text" id="staff-search" oninput="filterStaffRows()" placeholder="Search by name or code"
                   class="w-full rounded-lg border border-line bg-white py-2 pl-9 pr-3 text-sm text-ink placeholder:text-muted focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-line bg-white shadow-xs">
        <table class="w-full text-sm">
            <thead class="bg-canvas text-xs uppercase text-muted">
                <tr>
                    <th class="px-4 py-2 text-left">#</th>
                    <th class="px-4 py-2 text-left">Staff</th>
                    <th class="px-4 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-divider" id="staff-rows">
                @forelse ($staffOptions as $staff)
                    @php
                        $initials = collect(explode(' ', $staff->first_name.' '.$staff->last_name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('');
                    @endphp
                    <tr data-search="{{ mb_strtolower($staff->first_name.' '.$staff->last_name.' '.$staff->staff_code) }}">
                        <td class="px-4 py-3 text-muted">{{ $loop->iteration }}</td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <div class="flex h-8 w-8 flex-none items-center justify-center rounded-full bg-primary-50 text-xs font-semibold text-primary-600">
                                    {{ $initials ?: '?' }}
                                </div>
                                <div>
                                    <div class="font-medium text-ink">{{ $staff->first_name }} {{ $staff->last_name }}</div>
                                    <div class="text-xs text-muted">{{ $staff->staff_code }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('portal.reports.show', $staff) }}" class="text-sm font-medium text-primary-600 hover:underline">
                                View payroll &rarr;
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="px-4 py-6 text-center text-muted">No staff to show.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <script>
        function filterStaffRows() {
            const term = document.getElementById('staff-search').value.trim().toLowerCase();
            document.querySelectorAll('#staff-rows tr[data-search]').forEach((row) => {
                row.classList.toggle('hidden', !row.dataset.search.includes(term));
            });
        }
    </script>
@endsection
