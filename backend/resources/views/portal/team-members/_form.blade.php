@php
    $teamMember ??= null;
    $old = fn ($key, $default = '') => old($key, $teamMember?->{$key} ?? $default);
@endphp

@if ($errors->any())
    <div class="mb-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-danger">
        <ul class="list-inside list-disc">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div x-data="{ role: @js($old('role', 'shop_admin')) }" class="space-y-6 rounded-xl border border-line bg-white p-6 shadow-xs">
    <div>
        <h2 class="text-sm font-semibold text-ink mb-3">Access Details</h2>
        <p class="mb-3 text-xs text-muted">Who they are and how they log in.</p>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-muted">Full name</label>
                <input type="text" name="name" value="{{ $old('name') }}" required
                       class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
            <div>
                <label class="block text-xs font-medium text-muted">Email</label>
                <input type="email" name="email" value="{{ $old('email') }}" required
                       class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
                <p class="mt-1 text-xs text-muted">They'll use this to log into the team portal.</p>
            </div>
            <div>
                <label class="block text-xs font-medium text-muted">{{ $teamMember ? 'New password (leave blank to keep current)' : 'Password' }}</label>
                <input type="password" name="password" autocomplete="new-password" @required(! $teamMember)
                       class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
                <p class="mt-1 text-xs text-muted">Share this with them directly — it isn't emailed automatically.</p>
            </div>
        </div>
    </div>

    <div>
        <h2 class="text-sm font-semibold text-ink mb-3">Role &amp; Access</h2>
        <p class="mb-3 text-xs text-muted">What they can see and do.</p>
        <div>
            <label class="block text-xs font-medium text-muted">Role</label>
            <select name="role" x-model="role"
                    class="mt-1 w-full max-w-xs rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
                <option value="shop_admin" @selected($old('role', 'shop_admin') === 'shop_admin')>Shop Admin</option>
                <option value="location_manager" @selected($old('role') === 'location_manager')>Location Manager</option>
            </select>
        </div>
        <div x-show="role === 'location_manager'" x-cloak class="mt-4">
            <label class="block text-xs font-medium text-muted">Locations</label>
            <div class="mt-1 flex flex-wrap gap-3">
                @foreach ($locationOptions as $location)
                    @php $assigned = $teamMember?->locations->contains('id', $location->id) ?? false; @endphp
                    <label class="inline-flex items-center gap-2 rounded-lg border border-line px-3 py-1.5 text-sm">
                        <input type="checkbox" name="location_ids[]" value="{{ $location->id }}"
                               @checked(old('location_ids') !== null ? in_array($location->id, old('location_ids', [])) : $assigned)>
                        {{ $location->name }}
                    </label>
                @endforeach
            </div>
            <p class="mt-1 text-xs text-muted">They'll only see attendance, payroll, and reports for the location(s) selected here.</p>
        </div>
    </div>
</div>
