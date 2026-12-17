@props(['title' => ''])

@php
    $u = auth()->user();
    $initials = collect(explode(' ', $u->name))->map(fn ($part) => mb_substr($part, 0, 1))->take(2)->implode('');
    $roleLabel = str($u->role)->replace('_', ' ')->title();
@endphp

<header class="sticky top-0 z-20 flex items-center justify-between gap-4 border-b border-line bg-white/85 px-4 py-3 backdrop-blur-md sm:px-6">
    <div class="flex min-w-0 items-center gap-3">
        <button type="button" @click="mobileOpen=true" aria-label="Open menu"
                class="flex h-9 w-9 flex-none items-center justify-center rounded-lg text-body transition hover:bg-canvas lg:hidden">
            <i data-lucide="menu" class="h-5 w-5"></i>
        </button>
        <button type="button" @click="toggle()" aria-label="Toggle sidebar"
                class="hidden h-9 w-9 flex-none items-center justify-center rounded-lg text-body transition hover:bg-canvas lg:flex">
            <i data-lucide="panel-left" class="h-5 w-5"></i>
        </button>
        @if (trim((string) $title) !== '')
            <h1 class="truncate text-[18px] font-bold leading-tight text-ink">{{ $title }}</h1>
        @endif
    </div>

    <div class="flex flex-none items-center gap-2.5" x-data="{ open: false }">
        <button type="button" @click="open = !open"
                class="flex items-center gap-2.5 rounded-full border border-line bg-white py-1 pl-1 pr-2.5 transition hover:bg-canvas">
            <span class="flex h-[30px] w-[30px] flex-none items-center justify-center rounded-full bg-primary-500 text-[13px] font-semibold text-white">{{ $initials ?: '?' }}</span>
            <span class="hidden text-left leading-tight sm:block">
                <span class="block max-w-[150px] truncate text-[13px] font-semibold text-ink">{{ $u->name }}</span>
                <span class="block text-[11px] text-muted">{{ $roleLabel }}</span>
            </span>
            <i data-lucide="chevron-down" class="h-4 w-4 flex-none text-muted"></i>
        </button>
        <div x-show="open" x-cloak @click.outside="open=false" x-transition.origin.top.right
             class="absolute right-4 top-14 w-60 overflow-hidden rounded-xl border border-line bg-white shadow-lg sm:right-6">
            <div class="flex items-center gap-3 border-b border-line px-4 py-3">
                <span class="flex h-10 w-10 flex-none items-center justify-center rounded-full bg-primary-500 text-sm font-semibold text-white">{{ $initials ?: '?' }}</span>
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-ink">{{ $u->name }}</p>
                    <p class="truncate text-xs text-muted">{{ $u->email }}</p>
                </div>
            </div>
            <div class="border-t border-line py-1.5">
                <form method="POST" action="{{ route('portal.logout') }}">
                    @csrf
                    <button type="submit" class="flex w-full items-center gap-2.5 px-4 py-2 text-sm font-medium text-danger transition hover:bg-red-50">
                        <i data-lucide="log-out" class="h-4 w-4"></i> Log out
                    </button>
                </form>
            </div>
        </div>
    </div>
</header>
