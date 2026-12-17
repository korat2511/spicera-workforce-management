@extends('portal.layouts.app')

@section('title', 'Locations')

@section('content')
    <div class="mb-6 rounded-xl border border-line bg-white p-4 shadow-xs">
        <h2 class="mb-3 text-sm font-semibold text-ink">Add a location</h2>
        <form method="POST" action="{{ route('portal.locations.store') }}" class="grid grid-cols-5 items-end gap-3">
            @csrf
            <div class="col-span-2">
                <label class="block text-xs font-medium text-muted">Name</label>
                <input type="text" name="name" required class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
            <div>
                <label class="block text-xs font-medium text-muted">Suburb</label>
                <input type="text" name="suburb" class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
            <div>
                <label class="block text-xs font-medium text-muted">State</label>
                <input type="text" name="state" class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
            <button type="submit" class="flex items-center justify-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-primary-700">
                <i data-lucide="plus" class="h-4 w-4"></i> Add
            </button>
        </form>
        @error('name')
            <p class="mt-2 text-sm text-danger">{{ $message }}</p>
        @enderror
    </div>

    <form method="GET" class="mb-6 flex flex-wrap items-end gap-3 rounded-xl border border-line bg-white p-4 shadow-xs">
        <div>
            <label class="block text-xs font-medium text-muted">Search</label>
            <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Location name"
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
        <button type="submit" class="rounded-lg bg-ink px-4 py-1.5 text-sm font-semibold text-white hover:bg-ink/90">
            Filter
        </button>
    </form>

    <div class="overflow-hidden rounded-xl border border-line bg-white shadow-xs">
        <table class="w-full text-sm">
            <thead class="bg-canvas text-xs uppercase text-muted">
                <tr>
                    <th class="px-4 py-2 text-left">#</th>
                    <th class="px-4 py-2 text-left">Location</th>
                    <th class="px-4 py-2 text-left">Address</th>
                    <th class="px-4 py-2 text-left">Staff</th>
                    <th class="px-4 py-2 text-left">Status</th>
                    <th class="px-4 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-divider">
                @forelse ($locations as $location)
                    @php
                        $initials = collect(explode(' ', $location->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('');
                    @endphp
                    <tr>
                        <td class="px-4 py-3 text-muted">{{ $loop->iteration }}</td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <div class="flex h-8 w-8 flex-none items-center justify-center rounded-full bg-primary-50 text-xs font-semibold text-primary-600">
                                    {{ $initials ?: '?' }}
                                </div>
                                <div class="font-medium text-ink">{{ $location->name }}</div>
                            </div>
                        </td>
                        <td class="px-4 py-3">{{ $location->addressLabel ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $location->staff()->count() }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium {{ $location->isActive ? 'bg-green-50 text-success' : 'bg-canvas text-muted' }}">
                                {{ ucfirst($location->status) }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <form method="POST" action="{{ route('portal.locations.status', $location) }}" class="inline">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="{{ $location->isActive ? 'inactive' : 'active' }}">
                                <button type="submit" class="text-sm font-medium text-primary-600 hover:underline">
                                    {{ $location->isActive ? 'Deactivate' : 'Activate' }}
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-muted">No locations match this filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
