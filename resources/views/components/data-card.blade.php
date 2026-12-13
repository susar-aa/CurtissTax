@props([
    'title',
    'icon' => 'layers',
    'actionUrl' => null,
    'actionLabel' => null,
])

<div {{ $attributes->merge(['class' => 'rounded-xl bg-neutral-900/80 border border-neutral-800 p-5 sm:p-6 space-y-4']) }}>
    <div class="flex items-center justify-between border-b border-neutral-800 pb-3">
        <h3 class="text-sm font-semibold text-white flex items-center space-x-2">
            <i data-lucide="{{ $icon }}" class="w-4 h-4 text-neutral-400"></i>
            <span>{{ $title }}</span>
        </h3>
        @if($actionUrl && $actionLabel)
            <a href="{{ $actionUrl }}" class="text-xs text-neutral-400 hover:text-white transition">
                {{ $actionLabel }} &rarr;
            </a>
        @endif
    </div>
    <div>
        {{ $slot }}
    </div>
</div>
