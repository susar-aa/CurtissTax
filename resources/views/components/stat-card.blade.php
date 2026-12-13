@props([
    'label',
    'value' => '—',
    'subtext' => null,
    'icon' => 'bar-chart-3',
    'badge' => null,
    'badgeClass' => 'bg-neutral-800 text-neutral-400 border-neutral-700',
])

<div {{ $attributes->merge(['class' => 'p-5 rounded-xl bg-neutral-900/80 border border-neutral-800 flex flex-col justify-between space-y-3']) }}>
    <div class="flex items-center justify-between gap-2">
        <span class="text-xs font-medium uppercase tracking-wider text-neutral-400">{{ $label }}</span>
        <div class="w-8 h-8 rounded-lg bg-neutral-800/80 border border-neutral-700/60 flex items-center justify-center text-neutral-400 flex-shrink-0">
            <i data-lucide="{{ $icon }}" class="w-4 h-4"></i>
        </div>
    </div>

    <div class="space-y-1">
        <div class="flex items-baseline justify-between gap-2">
            <div class="text-xl font-bold tracking-tight text-white">
                {{ $value }}
            </div>
            @if($badge)
                <span class="px-2 py-0.5 rounded text-[10px] font-medium border {{ $badgeClass }} flex-shrink-0">
                    {{ $badge }}
                </span>
            @endif
        </div>
        @if($subtext)
            <div class="text-[11px] text-neutral-500">
                {{ $subtext }}
            </div>
        @endif
    </div>
</div>
