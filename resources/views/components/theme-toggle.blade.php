<div x-data="{
        isDark: document.documentElement.classList.contains('dark'),
        toggleTheme() {
            this.isDark = !this.isDark;
            if (this.isDark) {
                document.documentElement.classList.add('dark');
                localStorage.setItem('ct_theme', 'dark');
            } else {
                document.documentElement.classList.remove('dark');
                localStorage.setItem('ct_theme', 'light');
            }
        }
     }"
     class="inline-flex items-center">
    <button type="button"
            @click="toggleTheme()"
            class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-neutral-800 bg-neutral-900 text-neutral-300 hover:text-white hover:bg-neutral-800 transition"
            :title="isDark ? '{{ __('app.theme_light') }}' : '{{ __('app.theme_dark') }}'"
            :aria-label="isDark ? '{{ __('app.theme_light') }}' : '{{ __('app.theme_dark') }}'">
        <i x-show="isDark" data-lucide="sun" class="w-4 h-4 text-amber-400" style="display: none;"></i>
        <i x-show="!isDark" data-lucide="moon" class="w-4 h-4"></i>
    </button>
</div>
