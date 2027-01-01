<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import debounce from 'lodash/debounce';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['close']);

const query = ref('');
const groups = ref([]);
const loading = ref(false);
const activeIndex = ref(0);
const inputRef = ref(null);
let activeController = null;

const abortPendingSearch = () => {
    if (activeController) {
        activeController.abort();
        activeController = null;
    }
};

const flatItems = computed(() =>
    groups.value.flatMap((group) =>
        group.items.map((item) => ({
            ...item,
            groupLabel: group.label,
        })),
    ),
);

const runSearch = debounce(async (term) => {
    const trimmed = term.trim();
    if (trimmed.length < 2) {
        abortPendingSearch();
        groups.value = [];
        loading.value = false;
        return;
    }

    abortPendingSearch();
    const controller = new AbortController();
    activeController = controller;
    loading.value = true;
    try {
        const res = await fetch(`${route('global-search')}?q=${encodeURIComponent(trimmed)}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            signal: controller.signal,
        });
        if (res.ok && activeController === controller) {
            const payload = await res.json();
            groups.value = payload.groups || [];
            activeIndex.value = 0;
        }
    } catch (error) {
        if (error?.name !== 'AbortError') {
            console.error('Global search failed:', error);
        }
    } finally {
        if (activeController === controller) {
            activeController = null;
            loading.value = false;
        }
    }
}, 200);

watch(query, (val) => {
    if (val.trim().length < 2) {
        groups.value = [];
        loading.value = false;
        return;
    }
    loading.value = true;
    runSearch(val);
});

watch(
    () => props.open,
    async (isOpen) => {
        if (isOpen) {
            await nextTick();
            inputRef.value?.focus();
        } else {
            abortPendingSearch();
            query.value = '';
            groups.value = [];
            activeIndex.value = 0;
        }
    },
);

const close = () => emit('close');

const navigate = (item) => {
    if (!item?.url) return;
    close();
    router.visit(item.url);
};

const onKeydown = (e) => {
    if (!props.open) return;
    if (e.key === 'Escape') {
        e.preventDefault();
        close();
    } else if (e.key === 'ArrowDown') {
        e.preventDefault();
        if (flatItems.value.length) {
            activeIndex.value = (activeIndex.value + 1) % flatItems.value.length;
        }
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        if (flatItems.value.length) {
            activeIndex.value = (activeIndex.value - 1 + flatItems.value.length) % flatItems.value.length;
        }
    } else if (e.key === 'Enter' && flatItems.value[activeIndex.value]) {
        e.preventDefault();
        navigate(flatItems.value[activeIndex.value]);
    }
};

const itemFlatIndex = (groupKey, itemId) =>
    flatItems.value.findIndex(
        (i) => i.id === itemId && groups.value.find((g) => g.key === groupKey)?.items.some((x) => x.id === itemId),
    );

onMounted(() => document.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => {
    abortPendingSearch();
    runSearch.cancel();
    document.removeEventListener('keydown', onKeydown);
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-start justify-center bg-slate-900/50 px-3 pt-14 backdrop-blur-[1px] sm:pt-20"
            role="dialog"
            aria-modal="true"
            aria-label="Global directory search"
            @click.self="close"
        >
            <div class="w-full max-w-2xl overflow-hidden rounded-2xl border border-slate-300 bg-white shadow-2xl">
                <!-- Search Input Header -->
                <div class="flex items-center gap-3 border-b border-slate-200 px-4 py-3.5">
                    <svg
                        class="h-5 w-5 shrink-0 text-slate-500"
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
                        ref="inputRef"
                        v-model="query"
                        type="search"
                        placeholder="Search contacts, parishes, clergy, groups, roles, Holy See..."
                        class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 placeholder-slate-500 focus:ring-0 focus:outline-none sm:text-base"
                    />
                    <button
                        type="button"
                        @click="close"
                        class="shrink-0 rounded-md border border-slate-200 bg-slate-100 px-2 py-1 text-xs font-medium text-slate-600 hover:bg-slate-200"
                    >
                        Esc
                    </button>
                </div>

                <!-- Results Body -->
                <div class="max-h-[65vh] overflow-y-auto p-2 sm:p-3">
                    <div v-if="query.trim().length < 2" class="px-4 py-8 text-center">
                        <p class="text-sm font-medium text-slate-700">Jump straight to any record</p>
                        <p class="mt-1 text-xs text-slate-500">
                            Type at least 2 characters to search across Contacts, Organizations, Clergy, Groups, Roles,
                            and the Holy See.
                        </p>
                    </div>

                    <div v-else-if="loading && !groups.length" class="px-4 py-8 text-center text-sm text-slate-500">
                        Searching…
                    </div>

                    <div v-else-if="!groups.length" class="px-4 py-8 text-center">
                        <p class="text-sm font-medium text-slate-700">No matches for “{{ query }}”</p>
                        <p class="mt-1 text-xs text-slate-500">Try a surname, parish name, email, or canonical role.</p>
                    </div>

                    <div v-else class="space-y-3">
                        <div v-for="group in groups" :key="group.key">
                            <div class="px-3 py-1 text-[11px] font-bold tracking-wider text-slate-500 uppercase">
                                {{ group.label }}
                            </div>
                            <ul class="mt-1 space-y-0.5">
                                <li v-for="item in group.items" :key="`${group.key}-${item.id}`">
                                    <button
                                        type="button"
                                        @click="navigate(item)"
                                        @mouseenter="activeIndex = itemFlatIndex(group.key, item.id)"
                                        :class="[
                                            'flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2.5 text-left transition',
                                            itemFlatIndex(group.key, item.id) === activeIndex
                                                ? 'bg-indigo-50 text-indigo-900'
                                                : 'text-slate-800 hover:bg-slate-100',
                                        ]"
                                    >
                                        <div class="min-w-0">
                                            <div class="truncate text-sm font-semibold">{{ item.title }}</div>
                                            <div class="truncate text-xs text-slate-500">{{ item.subtitle }}</div>
                                        </div>
                                        <span class="shrink-0 text-xs font-medium text-slate-400">Open →</span>
                                    </button>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- Footer Hint -->
                <div
                    class="hidden items-center justify-between border-t border-slate-200 bg-slate-50 px-4 py-2 text-[11px] text-slate-500 sm:flex"
                >
                    <span>Use ↑ ↓ to navigate, Enter to open</span>
                    <span>Shortcut: ⌘K / Ctrl+K</span>
                </div>
            </div>
        </div>
    </Teleport>
</template>
