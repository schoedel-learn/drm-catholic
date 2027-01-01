<script setup>
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    groups: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
    typeOptions: {
        type: Array,
        default: () => [],
    },
    colorOptions: {
        type: Array,
        default: () => [],
    },
    userPermissions: {
        type: Object,
        default: () => ({ canCreate: false, canUpdate: false, canDelete: false }),
    },
});

const search = ref(props.filters.search || '');
const type = ref(props.filters.type || '');
const showCreateModal = ref(false);

const form = useForm({
    name: '',
    type: 'council',
    description: '',
    color: 'indigo',
    is_active: true,
});

const applyFilters = () => {
    router.get(
        route('groups.index'),
        {
            search: search.value || undefined,
            type: type.value || undefined,
        },
        { preserveState: true, replace: true },
    );
};

const submitGroup = () => {
    form.post(route('groups.store'), {
        onSuccess: () => {
            form.reset();
            showCreateModal.value = false;
        },
    });
};

const badgeColor = (color) => {
    const map = {
        indigo: 'bg-indigo-100 text-indigo-800',
        blue: 'bg-blue-100 text-blue-800',
        emerald: 'bg-emerald-100 text-emerald-800',
        amber: 'bg-amber-100 text-amber-800',
        purple: 'bg-purple-100 text-purple-800',
        rose: 'bg-rose-100 text-rose-800',
        slate: 'bg-slate-200 text-slate-800',
    };
    return map[color] || map.indigo;
};
</script>

<template>
    <AppLayout title="Groups & Councils">
        <template #header>
            <div class="flex flex-col justify-between gap-4 py-1 sm:flex-row sm:items-center">
                <div class="min-w-0">
                    <h2 class="text-2xl leading-tight font-bold tracking-tight text-slate-900">
                        Groups, Councils &amp; Deaneries
                    </h2>
                    <p class="mt-1 text-sm font-medium text-slate-600">
                        Organize deaneries, consultative councils, boards, committees, ministry lists, and formation
                        cohorts.
                    </p>
                </div>
                <div class="flex shrink-0 items-center sm:ml-auto sm:justify-end">
                    <button
                        v-if="userPermissions.canCreate"
                        type="button"
                        @click="showCreateModal = !showCreateModal"
                        class="inline-flex min-h-[42px] items-center rounded-lg bg-indigo-700 px-4 py-2.5 text-xs font-semibold tracking-wider whitespace-nowrap text-white uppercase shadow-sm transition hover:bg-indigo-800"
                    >
                        {{ showCreateModal ? 'Cancel' : '+ New Group' }}
                    </button>
                </div>
            </div>
        </template>

        <div class="py-10 sm:py-12">
            <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
                <!-- Inline Create Form -->
                <form
                    v-if="showCreateModal"
                    @submit.prevent="submitGroup"
                    class="grid grid-cols-1 gap-4 rounded-xl border border-indigo-200 bg-white p-6 shadow-sm sm:grid-cols-2"
                >
                    <h3 class="text-base font-semibold text-slate-900 sm:col-span-2">Create Group / Council</h3>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Name *</label>
                        <input
                            v-model="form.name"
                            type="text"
                            required
                            placeholder="e.g., College of Consultors"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Type *</label>
                        <select
                            v-model="form.type"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option v-for="opt in typeOptions" :key="opt.value" :value="opt.value">
                                {{ opt.label }}
                            </option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Description</label>
                        <textarea
                            v-model="form.description"
                            rows="2"
                            placeholder="Purpose, meeting cadence, or canonical mandate..."
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Accent Color</label>
                        <select
                            v-model="form.color"
                            class="block w-full rounded-lg border-slate-300 text-sm capitalize shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option v-for="c in colorOptions" :key="c" :value="c">{{ c }}</option>
                        </select>
                    </div>
                    <div class="flex items-end justify-end gap-2">
                        <button
                            type="button"
                            @click="showCreateModal = false"
                            class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="rounded-lg bg-indigo-700 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-800"
                        >
                            Create Group
                        </button>
                    </div>
                </form>

                <!-- Filter Bar -->
                <form
                    @submit.prevent="applyFilters"
                    class="flex flex-col gap-3 rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm sm:flex-row sm:items-center"
                >
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Search groups, councils, or deaneries..."
                        class="min-w-0 flex-1 rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                    />
                    <select
                        v-model="type"
                        @change="applyFilters"
                        class="rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                    >
                        <option value="">All Types</option>
                        <option v-for="opt in typeOptions" :key="opt.value" :value="opt.value">
                            {{ opt.label }}
                        </option>
                    </select>
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                    >
                        Filter
                    </button>
                </form>

                <!-- Groups Grid -->
                <div v-if="groups.length" class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    <Link
                        v-for="group in groups"
                        :key="group.id"
                        :href="route('groups.show', group.id)"
                        class="group flex flex-col justify-between rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-400 hover:shadow-md"
                    >
                        <div>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span
                                    :class="[
                                        'inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-semibold',
                                        badgeColor(group.color),
                                    ]"
                                >
                                    {{ group.type_label }}
                                </span>
                                <span
                                    v-if="!group.is_active"
                                    class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600"
                                >
                                    Inactive
                                </span>
                            </div>
                            <h3 class="mt-3 text-base font-bold text-slate-900 group-hover:text-indigo-700">
                                {{ group.name }}
                            </h3>
                            <p v-if="group.description" class="mt-1.5 line-clamp-2 text-sm text-slate-600">
                                {{ group.description }}
                            </p>
                        </div>
                        <div
                            class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3 text-xs font-medium text-slate-600"
                        >
                            <span
                                >{{ group.memberships_count }} member{{
                                    group.memberships_count === 1 ? '' : 's'
                                }}</span
                            >
                            <span class="text-indigo-700 group-hover:underline">View Roster →</span>
                        </div>
                    </Link>
                </div>

                <div v-else class="rounded-xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
                    <p class="text-sm font-medium text-slate-700">No groups found.</p>
                    <p class="mt-1 text-xs text-slate-500">
                        Create your first deanery, council, committee, board, or formation cohort above.
                    </p>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
