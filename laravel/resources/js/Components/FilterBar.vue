<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
    modelValue: {
        type: String,
        default: '',
    },
    searchPlaceholder: {
        type: String,
        default: 'Search...',
    },
    activeChips: {
        type: Array,
        default: () => [],
        // [{ key: 'status', label: 'Status', value: 'Active' }]
    },
    sort: {
        type: String,
        default: '',
    },
    sortOptions: {
        type: Array,
        default: () => [],
        // [{ value: 'name_asc', label: 'Name (A–Z)' }]
    },
    resultCount: {
        type: Number,
        default: null,
    },
    defaultOpen: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['update:modelValue', 'update:sort', 'remove-filter', 'clear-all']);

const panelOpen = ref(props.defaultOpen);

const activeFilterCount = computed(() => props.activeChips.length);

const onSearchInput = (event) => {
    emit('update:modelValue', event.target.value);
};

const clearSearch = () => {
    emit('update:modelValue', '');
};

const onSortChange = (event) => {
    emit('update:sort', event.target.value);
};
</script>

<template>
    <div class="mb-6 space-y-3">
        <!-- Main Compact Toolbar -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-1 flex-wrap items-center gap-2.5">
                <!-- Search Input -->
                <div class="relative min-w-[220px] flex-1 sm:max-w-sm">
                    <svg
                        class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-500"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                        aria-hidden="true"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"
                        />
                    </svg>
                    <input
                        :value="modelValue"
                        @input="onSearchInput"
                        type="search"
                        :placeholder="searchPlaceholder"
                        class="block w-full rounded-lg border border-slate-300 bg-white py-2 pr-8 pl-9 text-sm text-slate-900 placeholder-slate-500 shadow-sm transition focus:border-indigo-600 focus:ring-2 focus:ring-indigo-600/20 focus:outline-none"
                    />
                    <button
                        v-if="modelValue"
                        type="button"
                        @click="clearSearch"
                        aria-label="Clear search"
                        class="absolute top-1/2 right-2.5 -translate-y-1/2 rounded p-0.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                    >
                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Filters Toggle Button -->
                <button
                    v-if="$slots.filters"
                    type="button"
                    @click="panelOpen = !panelOpen"
                    :aria-expanded="panelOpen"
                    :class="[
                        'inline-flex items-center gap-2 rounded-lg border px-3.5 py-2 text-sm font-semibold shadow-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-1',
                        panelOpen || activeFilterCount > 0
                            ? 'border-indigo-300 bg-indigo-50 text-indigo-800 hover:bg-indigo-100'
                            : 'border-slate-300 bg-white text-slate-700 hover:border-slate-400 hover:bg-slate-50',
                    ]"
                >
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"
                        />
                    </svg>
                    <span>Filters</span>
                    <span
                        v-if="activeFilterCount > 0"
                        class="inline-flex h-5 min-w-[20px] items-center justify-center rounded-full bg-indigo-700 px-1.5 text-[11px] font-bold text-white tabular-nums"
                    >
                        {{ activeFilterCount }}
                    </span>
                </button>

                <!-- Sort Selector -->
                <select
                    v-if="sortOptions.length"
                    :value="sort"
                    @change="onSortChange"
                    aria-label="Sort results"
                    class="rounded-lg border border-slate-300 bg-white py-2 pr-8 pl-3 text-sm font-medium text-slate-700 shadow-sm transition hover:border-slate-400 focus:border-indigo-600 focus:ring-2 focus:ring-indigo-600/20 focus:outline-none"
                >
                    <option v-for="opt in sortOptions" :key="opt.value" :value="opt.value">
                        {{ opt.label }}
                    </option>
                </select>

                <!-- Result Count -->
                <span
                    v-if="resultCount !== null"
                    class="hidden text-xs font-medium text-slate-600 tabular-nums lg:inline"
                >
                    {{ resultCount }} {{ resultCount === 1 ? 'result' : 'results' }}
                </span>
            </div>

            <!-- Right-side Actions Slot -->
            <div v-if="$slots.actions" class="flex shrink-0 items-center gap-2">
                <slot name="actions" />
            </div>
        </div>

        <!-- Smooth Collapsible Filter Panel -->
        <div
            v-if="$slots.filters"
            :class="[
                'grid transition-[grid-template-rows,opacity] duration-200 ease-out',
                panelOpen ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0',
            ]"
            :aria-hidden="!panelOpen"
        >
            <div class="overflow-hidden">
                <div class="rounded-xl border border-slate-300/80 bg-slate-50 p-4 sm:p-5">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <slot name="filters" />
                    </div>
                    <div
                        v-if="activeFilterCount > 0 || modelValue"
                        class="mt-4 flex items-center justify-end border-t border-slate-200 pt-3"
                    >
                        <button
                            type="button"
                            @click="emit('clear-all')"
                            class="text-xs font-semibold text-indigo-700 hover:text-indigo-900 hover:underline"
                        >
                            Reset all filters
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Active Filter Chips -->
        <div v-if="activeChips.length > 0" class="flex flex-wrap items-center gap-2">
            <span class="text-xs font-semibold text-slate-600">Active:</span>
            <button
                v-for="chip in activeChips"
                :key="chip.key"
                type="button"
                @click="emit('remove-filter', chip.key)"
                class="inline-flex items-center gap-1.5 rounded-full border border-indigo-200 bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-800 transition hover:border-indigo-300 hover:bg-indigo-100"
            >
                <span class="text-indigo-600">{{ chip.label }}:</span>
                <span>{{ chip.value }}</span>
                <svg class="h-3 w-3 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
            <button
                type="button"
                @click="emit('clear-all')"
                class="ml-1 text-xs font-semibold text-slate-600 hover:text-slate-900 hover:underline"
            >
                Clear all
            </button>
        </div>
    </div>
</template>
