<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Team Portal') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css'])
    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js" defer></script>
    <script defer src="https://unpkg.com/alpinejs@3.14.9/dist/cdn.min.js"></script>
    <style>[x-cloak]{display:none !important;}</style>
</head>
<body class="h-full bg-canvas text-ink">
    @guest
        <main>
            @if (session('status'))
                <div class="mb-4 rounded-md bg-green-50 text-green-800 px-4 py-2 text-sm">
                    {{ session('status') }}
                </div>
            @endif
            @yield('content')
        </main>
    @endguest

    @auth
        <div x-data="{
                collapsed: (localStorage.getItem('portal_collapsed') === '1'),
                mobileOpen: false,
                toggle() { this.collapsed = !this.collapsed; try { localStorage.setItem('portal_collapsed', this.collapsed ? '1' : '0'); } catch (e) {} }
             }">

            @if (session('status') || session('error'))
                @php $isErr = (bool) session('error'); @endphp
                <div x-data="{ show: true }" x-show="show" x-cloak x-transition.opacity
                     class="fixed right-4 top-4 z-[70] flex max-w-md items-start gap-2.5 rounded-lg border px-4 py-3 text-sm font-medium shadow-md {{ $isErr ? 'border-red-200 bg-red-50 text-danger' : 'border-green-200 bg-green-50 text-success' }}">
                    <i data-lucide="{{ $isErr ? 'alert-circle' : 'check-circle-2' }}" class="mt-0.5 h-4 w-4 flex-none"></i>
                    <span class="flex-1 break-words">{{ session('error') ?: session('status') }}</span>
                    <button type="button" @click="show = false" class="ml-1 flex-none opacity-60 hover:opacity-100"><i data-lucide="x" class="h-4 w-4"></i></button>
                </div>
            @endif

            <div x-show="mobileOpen" x-cloak @click="mobileOpen = false" x-transition.opacity
                 class="fixed inset-0 z-30 bg-slate-900/40 backdrop-blur-sm lg:hidden"></div>

            <x-portal.sidebar />

            <div class="flex min-h-full flex-col transition-[padding] duration-300 ease-in-out"
                 :class="collapsed ? 'lg:pl-20' : 'lg:pl-[270px]'">

                <x-portal.header :title="trim((string) \Illuminate\Support\Facades\View::yieldContent('title'))" />

                <main class="flex-1">
                    <div class="mx-auto w-full max-w-[1600px] px-4 py-6 sm:px-6 lg:px-8">
                        @yield('content')
                    </div>
                </main>
            </div>
        </div>

        <script>window.addEventListener('load', function () { if (window.lucide) lucide.createIcons(); });</script>
    @endauth
</body>
</html>
