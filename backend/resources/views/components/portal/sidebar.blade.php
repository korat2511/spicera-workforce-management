@php
    $u = auth()->user();
    $isAdmin = $u->isOwner() || $u->isShopAdmin();

    // Mirrors the Flutter app's bottom nav (lib/features/shell/main_shell_screen.dart):
    // Dashboard, Staff, Shifts, Attendance, Payroll, More.
    $sections = [
        [
            'label' => null,
            'items' => [
                ['route' => 'portal.dashboard', 'pattern' => 'portal.dashboard', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'visible' => true],
                ['route' => 'portal.staff.index', 'pattern' => 'portal.staff.*', 'label' => 'Staff', 'icon' => 'users', 'visible' => true],
                ['route' => 'portal.shifts.index', 'pattern' => 'portal.shifts.*', 'label' => 'Shifts', 'icon' => 'calendar-clock', 'visible' => $isAdmin],
                ['route' => 'portal.attendance.index', 'pattern' => 'portal.attendance.*', 'label' => 'Attendance', 'icon' => 'clock', 'visible' => true],
                ['route' => 'portal.reports.index', 'pattern' => 'portal.reports.*', 'label' => 'Payroll', 'icon' => 'wallet', 'visible' => true],
            ],
        ],
        [
            'label' => 'More',
            'items' => [
                ['route' => 'portal.locations.index', 'pattern' => 'portal.locations.*', 'label' => 'Locations', 'icon' => 'map-pin', 'visible' => $isAdmin],
                ['route' => 'portal.kiosk-devices.index', 'pattern' => 'portal.kiosk-devices.*', 'label' => 'Kiosk Devices', 'icon' => 'tablet-smartphone', 'visible' => $isAdmin],
                ['route' => 'portal.team-members.index', 'pattern' => 'portal.team-members.*', 'label' => 'Team Members', 'icon' => 'user-cog', 'visible' => $u->isOwner()],
            ],
        ],
    ];
@endphp

<aside
    class="fixed inset-y-0 left-0 z-40 flex w-[270px] flex-col border-r border-line bg-white transition-[width,transform] duration-300 ease-in-out lg:translate-x-0"
    :class="{ '-translate-x-full': !mobileOpen, 'lg:w-20': collapsed }">

    <div class="flex h-[72px] flex-none items-center gap-3 px-5"
         :class="collapsed ? 'lg:justify-center lg:px-0' : ''">
        <div class="flex h-[38px] w-[38px] flex-none items-center justify-center rounded-[10px] bg-primary-500 text-[15px] font-bold text-white">SW</div>
        <div class="min-w-0 flex-1 leading-tight" :class="collapsed ? 'lg:hidden' : ''">
            <p class="truncate text-[16px] font-bold text-ink">{{ config('app.name') }}</p>
            <p class="truncate text-[11px] font-semibold uppercase tracking-[0.14em] text-accent-600">Team Portal</p>
        </div>
        <button type="button" @click="mobileOpen=false" title="Close menu"
                class="flex h-8 w-8 flex-none items-center justify-center rounded-lg text-muted hover:bg-canvas lg:hidden">
            <i data-lucide="x" class="h-[18px] w-[18px]"></i>
        </button>
    </div>

    <nav id="sidebarNav" class="flex-1 overflow-y-auto px-3 pb-6 pt-2">
        @foreach ($sections as $section)
            @php $visibleItems = array_filter($section['items'], fn ($item) => $item['visible']); @endphp
            @if (! empty($visibleItems))
                <div @class(['mt-4' => ! $loop->first, 'mt-1' => $loop->first])>
                    @if ($section['label'])
                        <p class="mb-1.5 px-3 text-[11px] font-semibold uppercase tracking-[0.06em] text-muted"
                           :class="collapsed ? 'lg:sr-only' : ''">{{ $section['label'] }}</p>
                    @endif
                    <div class="space-y-1">
                        @foreach ($visibleItems as $item)
                            <x-portal.nav-item :label="$item['label']" :icon="$item['icon']" :url="route($item['route'])" :active="request()->routeIs($item['pattern'])" />
                        @endforeach
                    </div>
                </div>
            @endif
        @endforeach
    </nav>
</aside>
