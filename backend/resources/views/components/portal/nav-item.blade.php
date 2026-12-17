@props(['label' => '', 'icon' => 'circle', 'url' => '#', 'active' => false])

<a href="{{ $url }}"
   x-bind:title="collapsed ? @js($label) : null"
   @class([
       'group relative flex items-center gap-3 rounded-lg px-3 py-3 text-sm transition-colors',
       'bg-primary-50 font-semibold text-primary-600' => $active,
       'font-medium text-muted hover:bg-canvas hover:text-ink' => ! $active,
   ])
   :class="collapsed ? 'lg:justify-center lg:px-2.5' : ''">

    @if ($active)
        <span class="absolute left-0 top-2 bottom-2 w-[3px] rounded-r-full bg-primary-500"
              :class="collapsed ? 'lg:hidden' : ''"></span>
    @endif

    <i data-lucide="{{ $icon }}" class="h-[18px] w-[18px] flex-none {{ $active ? 'text-primary-600' : 'text-muted group-hover:text-ink' }}"></i>

    <span class="truncate" :class="collapsed ? 'lg:hidden' : ''">{{ $label }}</span>
</a>
