@extends('portal.layouts.app')

@section('title', 'Dashboard')

@section('content')
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-portal.stat-card label="Active Staff" :value="$activeStaffCount" icon="users" />
        <x-portal.stat-card label="Checked In Today" :value="$checkedInTodayCount" icon="clock" />
        <x-portal.stat-card label="Active Locations" :value="$activeLocationsCount" icon="map-pin" />
        <x-portal.stat-card label="Active Kiosk Devices" :value="$activeKioskDevicesCount" icon="tablet-smartphone" />
    </div>

    <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <a href="{{ route('portal.attendance.index') }}"
           class="flex items-center gap-3 rounded-xl border border-line bg-white p-4 shadow-xs transition hover:border-primary-200 hover:bg-primary-50">
            <span class="flex h-10 w-10 flex-none items-center justify-center rounded-lg bg-primary-50 text-primary-600">
                <i data-lucide="clock" class="h-5 w-5"></i>
            </span>
            <div>
                <p class="text-sm font-semibold text-ink">View Attendance</p>
                <p class="text-xs text-muted">Today's datewise roster</p>
            </div>
        </a>
        <a href="{{ route('portal.reports.index') }}"
           class="flex items-center gap-3 rounded-xl border border-line bg-white p-4 shadow-xs transition hover:border-primary-200 hover:bg-primary-50">
            <span class="flex h-10 w-10 flex-none items-center justify-center rounded-lg bg-primary-50 text-primary-600">
                <i data-lucide="wallet" class="h-5 w-5"></i>
            </span>
            <div>
                <p class="text-sm font-semibold text-ink">Payroll Reports</p>
                <p class="text-xs text-muted">Hours, overtime &amp; pay</p>
            </div>
        </a>
        @if (auth()->user()->isOwner() || auth()->user()->isShopAdmin())
            <a href="{{ route('portal.staff.index') }}"
               class="flex items-center gap-3 rounded-xl border border-line bg-white p-4 shadow-xs transition hover:border-primary-200 hover:bg-primary-50">
                <span class="flex h-10 w-10 flex-none items-center justify-center rounded-lg bg-primary-50 text-primary-600">
                    <i data-lucide="users" class="h-5 w-5"></i>
                </span>
                <div>
                    <p class="text-sm font-semibold text-ink">Manage Staff</p>
                    <p class="text-xs text-muted">Add or edit staff members</p>
                </div>
            </a>
        @endif
    </div>
@endsection
