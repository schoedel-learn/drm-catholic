<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import axios from 'axios';

const props = defineProps({
    modelValue: {
        type: String,
        default: '',
    },
    selectedLabel: {
        type: String,
        default: '',
    },
    placeholder: {
        type: String,
        default: 'Search contacts by name or email...',
    },
    required: {
        type: Boolean,
        default: false,
    },
    id: {
        type: String,
        default: undefined,
    },
    entityType: {
        type: String,
        default: 'contacts', // 'contacts' | 'organizations' | 'clergy'
    },
    exclude: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['update:modelValue', 'select']);

const wrapper = ref(null);
const query = ref('');
const chosenLabel = ref(props.selectedLabel || '');
const results = ref([]);
const open = ref(false);
const loading = ref(false);
let debounceTimer = null;

watch(
    () => props.selectedLabel,
    (val) => {
        if (val) chosenLabel.value = val;
    },
);

watch(
    () => props.modelValue,
    (val) => {
        if (!val) {
            chosenLabel.value = '';
            query.value = '';
        }
    },
);

watch(
    () => props.entityType,
    () => {
        results.value = [];
        chosenLabel.value = '';
        query.value = '';
    },
);

const fetchContacts = async (searchText = '') => {
    loading.value = true;
    try {
        const params = { type: props.entityType, q: searchText };
        if (props.exclude) {
            params.exclude = props.exclude;
        }
        const res = await axios.get('/api/search', { params });
        results.value = res.data?.items || [];
    } catch {
        results.value = [];
    } finally {
        loading.value = false;
    }
};

const onFocus = () => {
    open.value = true;
    if (!results.value.length) {
        fetchContacts(query.value.trim());
    }
};

const onInput = () => {
    open.value = true;
    if (debounceTimer) clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => {
        fetchContacts(query.value.trim());
    }, 200);
};

const selectItem = (item) => {
    chosenLabel.value = item.title;
    query.value = '';
    open.value = false;
    emit('update:modelValue', item.id);
    emit('select', item);
};

const clearSelection = () => {
    chosenLabel.value = '';
    query.value = '';
    emit('update:modelValue', '');
    emit('select', null);
    fetchContacts('');
};

const handleClickOutside = (event) => {
    if (wrapper.value && !wrapper.value.contains(event.target)) {
        open.value = false;
    }
};

onMounted(() => document.addEventListener('click', handleClickOutside));
onBeforeUnmount(() => {
    document.removeEventListener('click', handleClickOutside);
    if (debounceTimer) clearTimeout(debounceTimer);
});
</script>

<template>
    <div ref="wrapper" class="relative w-full">
        <!-- Selected Contact Pill -->
        <div
            v-if="modelValue"
            class="flex min-h-[42px] items-center justify-between gap-2 rounded-lg border border-indigo-300 bg-indigo-50 px-3 py-2 text-sm text-indigo-950"
        >
            <span class="truncate font-semibold">{{ chosenLabel || 'Selected contact' }}</span>
            <button
                type="button"
                @click="clearSelection"
                aria-label="Clear selected contact"
                class="shrink-0 rounded p-1 text-indigo-700 hover:bg-indigo-100 hover:text-indigo-950"
            >
                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <!-- Async Search Input -->
        <div v-else class="relative">
            <svg
                class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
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
                :id="id"
                v-model="query"
                type="text"
                autocomplete="off"
                :required="required && !modelValue"
                :placeholder="placeholder"
                @focus="onFocus"
                @input="onInput"
                @keydown.esc="open = false"
                class="block min-h-[42px] w-full rounded-lg border border-slate-300 bg-white py-2 pr-3 pl-9 text-sm text-slate-900 placeholder-slate-500 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
            />

            <!-- Dropdown Results -->
            <div
                v-if="open"
                class="absolute right-0 left-0 z-50 mt-1 max-h-60 overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-lg"
            >
                <div v-if="loading" class="px-3 py-2.5 text-xs text-slate-500">Searching...</div>
                <ul v-else-if="results.length" class="divide-y divide-slate-100">
                    <li v-for="item in results" :key="item.id">
                        <button
                            type="button"
                            @click="selectItem(item)"
                            class="block w-full px-3 py-2.5 text-left transition hover:bg-indigo-50"
                        >
                            <div class="text-sm font-semibold text-slate-900">{{ item.title }}</div>
                            <div v-if="item.subtitle" class="truncate text-xs text-slate-500">{{ item.subtitle }}</div>
                        </button>
                    </li>
                </ul>
                <div v-else class="px-3 py-2.5 text-xs text-slate-500">No matching records found.</div>
            </div>
        </div>
    </div>
</template>
