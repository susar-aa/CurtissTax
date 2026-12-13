@props([
    'icon' => 'folder-open',
    'title',
    'description' => null,
    'badge' => null,
    'actionUrl' => null,
    'actionLabel' => null,
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center text-center py-10 px-6 rounded-xl border border-dashed border-neutral-800 bg-neutral-950/40']) }}>
    <div class="w-11 h-11 rounded-xl bg-neutral-900 border border-neutral-800 flex items-center justify-center text-neutral-400 mb-3">
        <i data-lucide="{{ $icon }}" class="w-5 h-5"></i>
    </div>
    @if($badge)
        <span class="mb-2 px-2.5 py-0.5 rounded-full text-[10px] font-semibold uppercase tracking-wider bg-neutral-900 text-neutral-400 border border-neutral-800">
            {{ $badge }}
        </span>
    @endif
    <h4 class="text-sm font-semibold text-white">{{ $title }}</h4>
    @if($description)
        <p class="text-xs text-neutral-500 max-w-md mt-1 leading-relaxed">{{ $description }}</p>
    @endif
    @if($actionUrl && $actionLabel)
        <a href="{{ $actionUrl }}"
           class="mt-4 inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-neutral-900 border border-neutral-700 text-xs font-medium text-neutral-200 hover:text-white hover:border-neutral-600 transition">
            <span>{{ $actionLabel }}</span>
            <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
        </a>
    @endif
</div>
