@props(['items' => []])

<nav aria-label="Breadcrumb" class="flex items-center space-x-1.5 text-xs text-neutral-400">
    <a href="{{ route('app.dashboard') }}" class="hover:text-white transition flex items-center space-x-1">
        <i data-lucide="home" class="w-3.5 h-3.5"></i>
        <span class="sr-only">{{ __('app.nav_dashboard') }}</span>
    </a>
    @foreach($items as $item)
        <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-neutral-600 flex-shrink-0"></i>
        @if(!empty($item['url']) && !$loop->last)
            <a href="{{ $item['url'] }}" class="hover:text-white transition truncate max-w-[160px]">
                {{ $item['label'] }}
            </a>
        @else
            <span class="text-neutral-200 font-medium truncate max-w-[200px]">
                {{ $item['label'] }}
            </span>
        @endif
    @endforeach
</nav>
