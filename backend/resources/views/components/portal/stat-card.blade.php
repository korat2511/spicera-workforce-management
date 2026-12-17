@props(['label' => '', 'value' => '', 'icon' => 'circle'])

<div class="rounded-xl border border-line bg-white p-5 shadow-xs">
    <div class="flex items-center justify-between">
        <p class="text-[13px] font-semibold text-muted">{{ $label }}</p>
        <span class="flex h-9 w-9 flex-none items-center justify-center rounded-lg bg-primary-50 text-primary-600">
            <i data-lucide="{{ $icon }}" class="h-[18px] w-[18px]"></i>
        </span>
    </div>
    <p class="mt-3 text-[28px] font-bold leading-tight text-ink">{{ $value }}</p>
</div>
