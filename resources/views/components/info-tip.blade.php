@props([
    'text',
    'title' => null,
])

<span class="relative inline-flex items-center align-middle ml-1"
      x-data="{ open: false }"
      @mouseenter="open = true"
      @mouseleave="open = false"
      @click.away="open = false"
      @keydown.escape.window="open = false">
    <button type="button"
            @click.prevent.stop="open = !open"
            aria-label="{{ $title ?? 'More information' }}"
            class="inline-flex items-center justify-center w-4 h-4 rounded-full text-[10px] font-bold border border-neutral-400 dark:border-neutral-600 text-neutral-600 dark:text-neutral-300 bg-neutral-100 dark:bg-neutral-800 hover:bg-neutral-900 hover:text-white dark:hover:bg-white dark:hover:text-neutral-900 transition focus:outline-none">
        !
    </button>

    <div x-show="open"
         x-transition.opacity.duration.150ms
         style="display: none;"
         class="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 z-50 w-64 p-3 rounded-xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-700 shadow-xl text-left pointer-events-auto">
        @if($title)
            <div class="text-[11px] font-bold text-neutral-900 dark:text-white mb-1">{{ $title }}</div>
        @endif
        <div class="text-[11px] leading-relaxed text-neutral-600 dark:text-neutral-300 font-normal normal-case">
            {{ $text }}
        </div>
    </div>
</span>
