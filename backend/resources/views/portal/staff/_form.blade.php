@php
    $staff ??= null;
    $old = fn ($key, $default = '') => old($key, $staff?->{$key} ?? $default);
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

<div class="space-y-6 rounded-xl border border-line bg-white p-6 shadow-xs">
    <div>
        <h2 class="text-sm font-semibold text-ink mb-3">Personal</h2>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-muted">First name</label>
                <input type="text" name="first_name" value="{{ $old('first_name') }}" required
                       class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
            <div>
                <label class="block text-xs font-medium text-muted">Last name</label>
                <input type="text" name="last_name" value="{{ $old('last_name') }}" required
                       class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
            <div>
                <label class="block text-xs font-medium text-muted">Phone</label>
                <input type="text" name="phone" value="{{ $old('phone') }}" required placeholder="04XXXXXXXX"
                       class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
            <div>
                <label class="block text-xs font-medium text-muted">Email</label>
                <input type="email" name="email" value="{{ $old('email') }}"
                       class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
        </div>
    </div>

    <div>
        <h2 class="text-sm font-semibold text-ink mb-3">Locations</h2>
        <div class="flex flex-wrap gap-3">
            @foreach ($locationOptions as $location)
                @php $assigned = $staff?->locations->contains('id', $location->id) ?? false; @endphp
                <label class="inline-flex items-center gap-2 text-sm border border-line rounded-lg px-3 py-1.5">
                    <input type="checkbox" name="location_ids[]" value="{{ $location->id }}"
                           @checked(old('location_ids') !== null ? in_array($location->id, old('location_ids', [])) : $assigned)>
                    {{ $location->name }}
                </label>
            @endforeach
        </div>
    </div>

    <div>
        <h2 class="text-sm font-semibold text-ink mb-3">Employment</h2>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-muted">Employment type</label>
                <select name="employment_type" class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
                    @foreach (['Full-time', 'Part-time', 'Casual', 'Other'] as $type)
                        <option value="{{ $type }}" @selected($old('employment_type', 'Full-time') === $type)>{{ $type }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-muted">Job title</label>
                <input type="text" name="job_title" value="{{ $old('job_title') }}"
                       class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
            <div>
                <label class="block text-xs font-medium text-muted">Joining date</label>
                <input type="date" name="joining_date" value="{{ $old('joining_date', $staff?->joining_date?->toDateString()) }}" required
                       class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
        </div>
    </div>

    <div>
        <h2 class="text-sm font-semibold text-ink mb-3">Compensation</h2>
        <div class="grid grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-medium text-muted">Salary type</label>
                <select name="salary_type" class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
                    @foreach (['Hourly', 'Daily', 'Weekly', 'Monthly'] as $type)
                        <option value="{{ $type }}" @selected($old('salary_type', 'Hourly') === $type)>{{ $type }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-muted">Salary rate</label>
                <input type="number" step="0.01" name="salary_rate" value="{{ $old('salary_rate') }}" required
                       class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
            <div>
                <label class="block text-xs font-medium text-muted">Daily hour limit</label>
                <input type="number" step="0.01" name="daily_hour_limit" value="{{ $old('daily_hour_limit') }}"
                       class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
            <div>
                <label class="block text-xs font-medium text-muted">Weekly hour limit</label>
                <input type="number" step="0.01" name="weekly_hour_limit" value="{{ $old('weekly_hour_limit') }}"
                       class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
            <div>
                <label class="block text-xs font-medium text-muted">Monthly hour limit</label>
                <input type="number" step="0.01" name="monthly_hour_limit" value="{{ $old('monthly_hour_limit') }}"
                       class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
        </div>

        <div x-data="{ overtimeType: @js($old('overtime_rate_type', 'not_eligible')) }" class="mt-4 grid grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-medium text-muted">Overtime pay rate</label>
                <select name="overtime_rate_type" x-model="overtimeType"
                        class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
                    @foreach (['not_eligible' => 'Not Eligible', '1x' => '1x', '1.5x' => '1.5x', '2x' => '2x', 'custom' => 'Custom'] as $value => $label)
                        <option value="{{ $value }}" @selected($old('overtime_rate_type', 'not_eligible') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-muted">How overtime hours are paid relative to the regular rate.</p>
            </div>
            <div x-show="overtimeType === 'custom'" x-cloak>
                <label class="block text-xs font-medium text-muted">Custom overtime type</label>
                <select name="overtime_custom_type" class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
                    <option value="multiplier" @selected($old('overtime_custom_type', 'multiplier') === 'multiplier')>Multiplier</option>
                    <option value="fixed_rate" @selected($old('overtime_custom_type') === 'fixed_rate')>Fixed Rate</option>
                </select>
            </div>
            <div x-show="overtimeType === 'custom'" x-cloak>
                <label class="block text-xs font-medium text-muted">Custom overtime rate</label>
                <input type="number" step="0.01" name="overtime_custom_rate" value="{{ $old('overtime_custom_rate') }}"
                       class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
        </div>
    </div>

    <div>
        <h2 class="text-sm font-semibold text-ink mb-3">Shift &amp; Attendance PIN</h2>
        <div class="grid grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-medium text-muted">Shift schedule{{ $staff ? '' : ' *' }}</label>
                <select name="shift_id" @required(! $staff)
                        class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
                    <option value="">{{ $staff ? 'No shift' : 'Select…' }}</option>
                    @foreach ($shiftOptions as $shift)
                        <option value="{{ $shift->id }}" @selected((int) $old('shift_id', $staff?->shift_id) === $shift->id)>{{ $shift->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-muted">
                    {{ $staff ? 'New PIN (leave blank to keep current)' : 'Attendance PIN (6 digits) *' }}
                </label>
                <input type="text" inputmode="numeric" pattern="\d{6}" maxlength="6" name="pin" value="{{ $old('pin') }}" @required(! $staff)
                       placeholder="{{ $staff?->pin_hash ? 'PIN is set' : '6-digit PIN' }}"
                       class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
            <div>
                <label class="block text-xs font-medium text-muted">Confirm PIN{{ $staff ? '' : ' *' }}</label>
                <input type="text" inputmode="numeric" pattern="\d{6}" maxlength="6" name="pin_confirmation" value="{{ $old('pin_confirmation') }}" @required(! $staff)
                       class="mt-1 w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
            </div>
        </div>
        <p class="mt-2 text-xs text-muted">The PIN verifies clock-ins and breaks on the shared kiosk tablet and is stored as a secure one-way hash.</p>
    </div>

    <div>
        <h2 class="text-sm font-semibold text-ink mb-3">Notes</h2>
        <textarea name="notes" rows="3" class="w-full rounded-lg border border-line px-3 py-1.5 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">{{ $old('notes') }}</textarea>
    </div>
</div>
