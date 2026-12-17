@extends('portal.layouts.app')

@section('title', 'Kiosk Devices')

@section('content')
    <div class="mb-6 rounded-xl border border-line bg-white p-4 shadow-xs">
        <h2 class="mb-3 text-sm font-semibold text-ink">Register a device</h2>
        <form method="POST" action="{{ route('portal.kiosk-devices.store') }}" class="flex flex-wrap items-end gap-3">
            @csrf
            <div>
                <label class="block text-xs font-medium text-muted">Device name</label>
                <input type="text" name="name" required placeholder="Front Counter iPad"
                       class="mt-1 rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
            <div>
                <label class="block text-xs font-medium text-muted">Location</label>
                <select name="location_id" required class="mt-1 rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
                    <option value="">Select…</option>
                    @foreach ($locationOptions as $location)
                        <option value="{{ $location->id }}">{{ $location->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-primary-700">
                <i data-lucide="plus" class="h-4 w-4"></i> Register
            </button>
        </form>
        @error('location_id')
            <p class="mt-2 text-sm text-danger">{{ $message }}</p>
        @enderror
        @error('name')
            <p class="mt-2 text-sm text-danger">{{ $message }}</p>
        @enderror
    </div>

    <div class="mb-6 flex flex-wrap items-end gap-3 rounded-xl border border-line bg-white p-4 shadow-xs">
        <div>
            <label class="block text-xs font-medium text-muted">Search</label>
            <input type="text" id="device-search" oninput="filterDeviceRows()" placeholder="Device name"
                   class="mt-1 rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
        </div>
        <div>
            <label class="block text-xs font-medium text-muted">Location</label>
            <select id="device-location-filter" onchange="filterDeviceRows()" class="mt-1 rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
                <option value="">All</option>
                @foreach ($locationOptions as $location)
                    <option value="{{ $location->name }}">{{ $location->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-muted">Status</label>
            <select id="device-status-filter" onchange="filterDeviceRows()" class="mt-1 rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
                <option value="">All</option>
                <option value="active">Active</option>
                <option value="revoked">Revoked</option>
            </select>
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-line bg-white shadow-xs">
        <table class="w-full text-sm">
            <thead class="bg-canvas text-xs uppercase text-muted">
                <tr>
                    <th class="px-4 py-2 text-left">#</th>
                    <th class="px-4 py-2 text-left">Device</th>
                    <th class="px-4 py-2 text-left">Location</th>
                    <th class="px-4 py-2 text-left">Last Seen</th>
                    <th class="px-4 py-2 text-left">Status</th>
                    <th class="px-4 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-divider" id="device-rows">
                @forelse ($devices as $device)
                    @php
                        $initials = collect(explode(' ', $device->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('');
                    @endphp
                    <tr data-search="{{ mb_strtolower($device->name) }}" data-location="{{ $device->location?->name }}" data-status="{{ $device->isRevoked() ? 'revoked' : 'active' }}">
                        <td class="px-4 py-3 text-muted">{{ $loop->iteration }}</td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <div class="flex h-8 w-8 flex-none items-center justify-center rounded-full bg-primary-50 text-xs font-semibold text-primary-600">
                                    {{ $initials ?: '?' }}
                                </div>
                                <div>
                                    <div class="font-medium text-ink">{{ $device->name }}</div>
                                    <div class="text-xs text-muted">{{ $device->platform }} {{ $device->model }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3">{{ $device->location?->name ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $device->last_seen_at?->diffForHumans() ?? 'Never' }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium {{ $device->isRevoked() ? 'bg-red-50 text-danger' : 'bg-green-50 text-success' }}">
                                {{ $device->isRevoked() ? 'Revoked' : 'Active' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <form method="POST" action="{{ route('portal.kiosk-devices.destroy', $device) }}" class="inline"
                                  onsubmit="return confirm('{{ $device->isRevoked() ? 'Permanently delete this device?' : 'Revoke this device?' }}')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-sm font-medium text-danger hover:underline">
                                    {{ $device->isRevoked() ? 'Delete' : 'Revoke' }}
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-muted">No kiosk devices yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <script>
        function filterDeviceRows() {
            const term = document.getElementById('device-search').value.trim().toLowerCase();
            const location = document.getElementById('device-location-filter').value;
            const status = document.getElementById('device-status-filter').value;

            document.querySelectorAll('#device-rows tr[data-search]').forEach((row) => {
                const matchesSearch = row.dataset.search.includes(term);
                const matchesLocation = !location || row.dataset.location === location;
                const matchesStatus = !status || row.dataset.status === status;
                row.classList.toggle('hidden', !(matchesSearch && matchesLocation && matchesStatus));
            });
        }
    </script>
@endsection
