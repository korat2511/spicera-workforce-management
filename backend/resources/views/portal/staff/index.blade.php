@extends('portal.layouts.app')

@section('title', 'Staff')

@section('content')
    <div class="mb-4 flex items-center justify-end">
        <a href="{{ route('portal.staff.create') }}" class="flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-primary-700">
            <i data-lucide="plus" class="h-4 w-4"></i> Add Staff
        </a>
    </div>

    <form method="GET" class="mb-6 flex flex-wrap items-end gap-3 rounded-xl border border-line bg-white p-4 shadow-xs">
        <div>
            <label class="block text-xs font-medium text-muted">Search</label>
            <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Name, code, or phone"
                   class="mt-1 rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
        </div>
        <div>
            <label class="block text-xs font-medium text-muted">Status</label>
            <select name="status" class="mt-1 rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
                <option value="">All</option>
                <option value="active" @selected(($filters['status'] ?? null) === 'active')>Active</option>
                <option value="inactive" @selected(($filters['status'] ?? null) === 'inactive')>Inactive</option>
            </select>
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

    <div class="overflow-hidden rounded-xl border border-line bg-white shadow-xs">
        <table class="w-full text-sm">
            <thead class="bg-canvas text-xs uppercase text-muted">
                <tr>
                    <th class="px-4 py-2 text-left">#</th>
                    <th class="px-4 py-2 text-left">Staff</th>
                    <th class="px-4 py-2 text-left">Phone</th>
                    <th class="px-4 py-2 text-left">Locations</th>
                    <th class="px-4 py-2 text-left">Employment</th>
                    <th class="px-4 py-2 text-left">Status</th>
                    <th class="px-4 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-divider">
                @forelse ($staffMembers as $staff)
                    @php
                        $initials = collect(explode(' ', $staff->full_name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('');
                    @endphp
                    <tr>
                        <td class="px-4 py-3 text-muted">{{ $staffMembers->firstItem() + $loop->index }}</td>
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
                        <td class="px-4 py-3">{{ $staff->phone }}</td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1">
                                @forelse ($staff->locations as $location)
                                    <span class="inline-flex rounded-full bg-canvas px-2 py-0.5 text-xs text-body">{{ $location->name }}</span>
                                @empty
                                    <span class="text-muted">—</span>
                                @endforelse
                            </div>
                        </td>
                        <td class="px-4 py-3">{{ $staff->employment_type }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium {{ $staff->status === 'active' ? 'bg-green-50 text-success' : 'bg-canvas text-muted' }}">
                                {{ ucfirst($staff->status) }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            @if (auth()->user()->isOwner() || auth()->user()->isShopAdmin())
                                <a href="{{ route('portal.staff.edit', $staff) }}" class="text-sm font-medium text-primary-600 hover:underline">Edit</a>
                            @else
                                <a href="{{ route('portal.reports.show', $staff) }}" class="text-sm font-medium text-primary-600 hover:underline">View payroll</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-6 text-center text-muted">No staff match this filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $staffMembers->appends($filters)->links() }}</div>
@endsection
