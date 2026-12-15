@props([
    'name',
    'options' => [], // [['value' => '', 'label' => '', 'description' => '', 'badge' => '']]
    'selected' => '',
    'placeholder' => 'Select an option',
    'required' => false,
    'disabled' => false,
])

<div class="relative"
     x-data="{
         open: false,
         value: @js((string) $selected),
         options: @js(array_values($options)),
         selectedOption() {
             return this.options.find(o => String(o.value) === String(this.value)) || null;
         },
         choose(val) {
             this.value = String(val);
             this.open = false;
             this.$nextTick(() => {
                 if (this.$refs.hiddenInput) {
                     this.$refs.hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
                 }
             });
         }
     }"
     @click.away="open = false"
     @keydown.escape.window="open = false">
    <input type="hidden" name="{{ $name }}" x-model="value" x-ref="hiddenInput" @if($required) required @endif>

    <button type="button"
            @click="if (!{{ $disabled ? 'true' : 'false' }}) open = !open"
            @disabled($disabled)
            class="w-full flex items-center justify-between gap-2 px-3 py-2 text-left text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white hover:border-neutral-400 dark:hover:border-neutral-600 focus:outline-none focus:ring-2 focus:ring-neutral-500/30 transition disabled:opacity-60">
        <span class="truncate flex items-center gap-2">
            <span x-text="selectedOption()?.label ?? @js($placeholder)"
                  :class="selectedOption() ? 'font-medium' : 'text-neutral-400'"></span>
            <template x-if="selectedOption()?.badge">
                <span class="px-1.5 py-0.5 rounded text-[10px] font-mono font-semibold bg-neutral-100 dark:bg-neutral-800 text-neutral-700 dark:text-neutral-300"
                      x-text="selectedOption().badge"></span>
            </template>
        </span>
        <svg class="w-4 h-4 shrink-0 text-neutral-400 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
        </svg>
    </button>

    <div x-show="open"
         x-transition.opacity.duration.100ms
         style="display: none;"
         class="absolute left-0 right-0 mt-1.5 z-40 max-h-64 overflow-y-auto rounded-xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-700 shadow-xl divide-y divide-neutral-100 dark:divide-neutral-800">
        <template x-for="opt in options" :key="opt.value">
            <button type="button"
                    @click="choose(opt.value)"
                    class="w-full text-left px-3 py-2.5 hover:bg-neutral-50 dark:hover:bg-neutral-800/70 transition flex items-start justify-between gap-2"
                    :class="String(opt.value) === String(value) ? 'bg-neutral-100 dark:bg-neutral-800/90' : ''">
                <div class="min-w-0">
                    <div class="text-xs font-semibold text-neutral-900 dark:text-white" x-text="opt.label"></div>
                    <template x-if="opt.description">
                        <div class="text-[11px] text-neutral-500 dark:text-neutral-400 mt-0.5 leading-snug" x-text="opt.description"></div>
                    </template>
                </div>
                <template x-if="opt.badge">
                    <span class="shrink-0 px-1.5 py-0.5 rounded text-[10px] font-mono font-semibold bg-neutral-200/70 dark:bg-neutral-700 text-neutral-800 dark:text-neutral-200"
                          x-text="opt.badge"></span>
                </template>
            </button>
        </template>
    </div>

    <template x-if="selectedOption()?.description">
        <p class="text-[11px] text-neutral-500 dark:text-neutral-400 mt-1" x-text="selectedOption().description"></p>
    </template>
</div>
