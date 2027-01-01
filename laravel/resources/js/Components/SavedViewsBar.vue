<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { confirmAction } from '@/composables/useConfirm';

const props = defineProps({
    entityType: {
        type: String,
        required: true, // 'contact' | 'organization' | 'clergy'
    },
    savedViews: {
        type: Array,
        default: () => [],
    },
    currentFilters: {
        type: Object,
        default: () => ({}),
    },
    hasActiveFilters: {
        type: Boolean,
        default: false,
    },
    exportUrl: {
        type: String,
        required: true,
    },
    canShare: {
        type: Boolean,
        default: false,
    },
    currentUserId: {
        type: Number,
        default: null,
    },
});

const emit = defineEmits(['apply-view', 'clear-all']);

const showSaveForm = ref(false);
const viewForm = useForm({
    entity_type: props.entityType,
    name: '',
    filters: {},
    is_shared: true,
});

const isActiveView = (view) => {
    const viewEntries = Object.entries(view.filters || {}).filter(([, v]) => v !== '' && v !== null && v !== undefined);
    const currentEntries = Object.entries(props.currentFilters || {}).filter(
        ([, v]) => v !== '' && v !== null && v !== undefined,
    );
    if (viewEntries.length !== currentEntries.length) return false;
    return viewEntries.every(([k, v]) => String(props.currentFilters?.[k] ?? '') === String(v));
};

const saveCurrentView = () => {
    const cleaned = Object.fromEntries(
        Object.entries(props.currentFilters || {}).filter(([, v]) => v !== '' && v !== null && v !== undefined),
    );
    viewForm.entity_type = props.entityType;
    viewForm.filters = cleaned;
    viewForm.post(route('saved-views.store'), {
        preserveScroll: true,
        onSuccess: () => {
            viewForm.reset('name');
            showSaveForm.value = false;
        },
    });
};

const deleteView = async (view) => {
    const ok = await confirmAction({
        title: 'Delete Saved View',
        message: `Delete saved view "${view.name}"?`,
        confirmText: 'Delete View',
    });
    if (ok) {
        router.delete(route('saved-views.destroy', view.id), { preserveScroll: true });
    }
};
</script>

<template>
    <div class="mb-4 space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <!-- Scrollable Saved View Pills -->
            <div class="flex min-w-0 flex-1 items-center gap-2 overflow-x-auto pb-1">
                <button
                    type="button"
                    @click="emit('clear-all')"
                    :class="[
                        'inline-flex shrink-0 items-center rounded-full px-3 py-1 text-xs font-semibold transition',
                        !hasActiveFilters
                            ? 'bg-slate-900 text-white'
                            : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50',
                    ]"
                >
                    All
                </button>

                <div
                    v-for="view in savedViews"
                    :key="view.id"
                    :class="[
                        'inline-flex shrink-0 items-center gap-1 rounded-full border py-1 pr-1.5 pl-3 text-xs font-semibold transition',
                        isActiveView(view)
                            ? 'border-indigo-700 bg-indigo-700 text-white'
                            : 'border-slate-300 bg-white text-slate-700 hover:border-indigo-300 hover:bg-indigo-50',
                    ]"
                >
                    <button type="button" @click="emit('apply-view', view.filters || {})" class="whitespace-nowrap">
                        {{ view.name }}
                    </button>
                    <span
                        v-if="!view.is_shared"
                        :class="['text-[10px] font-normal', isActiveView(view) ? 'text-indigo-200' : 'text-slate-400']"
                    >
                        (Private)
                    </span>
                    <button
                        v-if="canShare || view.created_by === currentUserId"
                        type="button"
                        @click.stop="deleteView(view)"
                        :aria-label="`Delete saved view ${view.name}`"
                        :class="[
                            'rounded-full px-1 text-xs leading-none hover:bg-black/10',
                            isActiveView(view) ? 'text-indigo-100' : 'text-slate-400 hover:text-slate-700',
                        ]"
                    >
                        ×
                    </button>
                </div>

                <button
                    v-if="hasActiveFilters && !showSaveForm"
                    type="button"
                    @click="showSaveForm = true"
                    class="inline-flex shrink-0 items-center gap-1 rounded-full border border-dashed border-indigo-400 bg-indigo-50/70 px-3 py-1 text-xs font-semibold text-indigo-800 hover:bg-indigo-100"
                >
                    + Save View
                </button>
            </div>

            <!-- Export CSV -->
            <a
                :href="exportUrl"
                class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50"
            >
                <svg
                    class="h-3.5 w-3.5 text-slate-500"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                    aria-hidden="true"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V4"
                    />
                </svg>
                Export CSV
            </a>
        </div>

        <!-- Inline Save View Form -->
        <form
            v-if="showSaveForm"
            @submit.prevent="saveCurrentView"
            class="flex flex-wrap items-center gap-2 rounded-lg border border-indigo-200 bg-indigo-50/60 p-3"
        >
            <input
                v-model="viewForm.name"
                type="text"
                required
                placeholder="Name this view (e.g., Spanish-Speaking Clergy)"
                class="min-w-[200px] flex-1 rounded-md border-slate-300 bg-white px-3 py-1.5 text-sm text-slate-900 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
            />
            <label v-if="canShare" class="flex items-center gap-1.5 text-xs font-medium text-slate-700">
                <input v-model="viewForm.is_shared" type="checkbox" class="rounded border-slate-300 text-indigo-700" />
                Share with diocese team
            </label>
            <button
                type="submit"
                :disabled="viewForm.processing"
                class="rounded-md bg-indigo-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-800"
            >
                Save
            </button>
            <button
                type="button"
                @click="showSaveForm = false"
                class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
            >
                Cancel
            </button>
        </form>
    </div>
</template>
