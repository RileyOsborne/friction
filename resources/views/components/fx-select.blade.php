@props([
    'options' => [],
    'value' => null,
    'placeholder' => 'Select...',
    'onSelect' => '',
    'triggerClass' => '',
    'compact' => false,
    'searchable' => false,
    'minMenuWidth' => 200,
])

@php
    $normalizedValue = $value === null ? '' : (string) $value;
    $normalizedOptions = [];
    $selectedLabel = $placeholder;
    $hasSelection = false;

    foreach ($options as $opt) {
        $optVal = isset($opt['value']) && $opt['value'] !== null ? (string) $opt['value'] : '';
        $optLabel = (string) ($opt['label'] ?? '');
        $optTone = (string) ($opt['tone'] ?? 'default');
        $normalizedOptions[] = [
            'value' => $optVal,
            'label' => $optLabel,
            'tone' => $optTone,
        ];

        if ($optVal === $normalizedValue) {
            $selectedLabel = $optLabel;
            $hasSelection = $optVal !== '';
        }
    }
@endphp

<div x-data="{
        open: false,
        search: '',
        options: [],
        selected: @js($normalizedValue),
        menuStyle: '',
        readFreshState() {
            try {
                this.options = JSON.parse(this.$refs.optionsJson.textContent || '[]');
            } catch (e) {
                this.options = [];
            }
            this.selected = this.$refs.trigger.dataset.value ?? '';
        },
        positionMenu() {
            const rect = this.$refs.trigger.getBoundingClientRect();
            const menuWidth = Math.max(rect.width, {{ (int) $minMenuWidth }});
            const maxMenuHeight = 300;
            const spaceBelow = window.innerHeight - rect.bottom - 12;
            const spaceAbove = rect.top - 12;
            const openUp = spaceBelow < 180 && spaceAbove > spaceBelow;
            const left = Math.min(rect.left, Math.max(8, window.innerWidth - menuWidth - 8));

            if (openUp) {
                const maxH = Math.min(maxMenuHeight, Math.max(120, spaceAbove));
                this.menuStyle = `position:fixed;left:${left}px;bottom:${window.innerHeight - rect.top + 6}px;width:${menuWidth}px;max-height:${maxH}px;`;
            } else {
                const maxH = Math.min(maxMenuHeight, Math.max(120, spaceBelow));
                this.menuStyle = `position:fixed;left:${left}px;top:${rect.bottom + 6}px;width:${menuWidth}px;max-height:${maxH}px;`;
            }
        },
        toggle() {
            if (this.open) {
                this.open = false;
                return;
            }
            this.readFreshState();
            this.search = '';
            this.positionMenu();
            this.open = true;
            this.$nextTick(() => {
                if (this.$refs.searchInput) {
                    this.$refs.searchInput.focus();
                }
            });
        },
        get filteredOptions() {
            const q = this.search.trim().toLowerCase();
            if (!q) return this.options;
            return this.options.filter(o => o.label.toLowerCase().includes(q));
        },
        choose(val) {
            this.selected = val;
            this.open = false;
            this.search = '';
            const value = val;
            {!! $onSelect !!}
        }
     }"
     @keydown.escape.window="open = false"
     @resize.window="if (open) positionMenu()"
     @scroll.window="if (open) open = false"
     class="relative min-w-0 w-full">

    <script type="application/json" x-ref="optionsJson">@json($normalizedOptions)</script>

    <button type="button"
            x-ref="trigger"
            data-value="{{ $normalizedValue }}"
            @click="toggle()"
            :aria-expanded="open"
            class="{{ $compact
                ? 'w-full inline-flex items-center justify-between gap-1.5 text-left rounded-md px-2 py-1 text-xs transition cursor-pointer'
                : 'fx-input w-full flex items-center justify-between gap-2 text-left cursor-pointer' }} {{ $triggerClass }}"
            :class="open ? '!border-signal' : ''">
        <span class="truncate {{ $hasSelection ? '' : 'text-slate-400' }}">{{ $selectedLabel }}</span>
        <svg class="w-3.5 h-3.5 text-slate-400 shrink-0 transition-transform duration-150"
             :class="open ? 'rotate-180 text-signal' : ''"
             fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
        </svg>
    </button>

    <template x-teleport="body">
        <div x-show="open"
             x-cloak
             @click.outside="open = false"
             :style="menuStyle"
             class="z-[200] flex flex-col rounded-lg bg-surface-elev border border-white/18 shadow-[0_18px_48px_rgba(0,0,0,0.75)] overflow-hidden">
            @if($searchable)
                <div class="p-2 border-b border-white/10 bg-surface">
                    <input type="text"
                           x-ref="searchInput"
                           x-model="search"
                           @click.stop
                           placeholder="Search..."
                           class="w-full bg-canvas text-white text-xs rounded-md border border-white/15 px-2.5 py-1.5 placeholder:text-slate-500 focus:outline-none focus:border-signal">
                </div>
            @endif

            <div class="overflow-y-auto py-1 custom-scrollbar" @wheel.stop>
                <template x-for="(opt, idx) in filteredOptions" :key="opt.value + '-' + idx">
                    <button type="button"
                            @click="choose(opt.value)"
                            class="w-full px-3 py-2 text-left text-sm flex items-center justify-between gap-2 transition-colors cursor-pointer"
                            :class="{
                                'bg-signal/15 text-signal font-semibold': selected === opt.value && opt.tone === 'default',
                                'bg-friction/15 text-friction font-semibold': selected === opt.value && opt.tone === 'friction',
                                'bg-safe/15 text-safe font-semibold': selected === opt.value && opt.tone === 'safe',
                                'text-signal hover:bg-signal/10 font-semibold border-t border-white/10 mt-1 pt-2': opt.tone === 'action',
                                'text-friction hover:bg-friction/10': selected !== opt.value && opt.tone === 'friction',
                                'text-safe hover:bg-safe/10': selected !== opt.value && opt.tone === 'safe',
                                'text-slate-200 hover:bg-white/[0.06] hover:text-white': selected !== opt.value && opt.tone === 'default',
                            }">
                        <span class="truncate" x-text="opt.label"></span>
                        <svg x-show="selected === opt.value"
                             class="w-3.5 h-3.5 shrink-0"
                             fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                        </svg>
                    </button>
                </template>
                <div x-show="filteredOptions.length === 0" class="px-3 py-3 text-xs text-slate-500 text-center">
                    No matching options
                </div>
            </div>
        </div>
    </template>
</div>
