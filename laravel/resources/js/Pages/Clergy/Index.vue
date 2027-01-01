<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FilterBar from '@/Components/FilterBar.vue';
import Pagination from '@/Components/Pagination.vue';
import SavedViewsBar from '@/Components/SavedViewsBar.vue';
import { confirmAction } from '@/composables/useConfirm';
import debounce from 'lodash/debounce';

const props = defineProps({
    clergy: Object,
    filters: {
        type: Object,
        default: () => ({}),
    },
    statusOptions: {
        type: Array,
        default: () => [],
    },
    ordinationTypeOptions: {
        type: Array,
        default: () => [],
    },
    organizations: {
        type: Array,
        default: () => [],
    },
    savedViews: {
        type: Array,
        default: () => [],
    },
    userPermissions: {
        type: Object,
        default: () => ({ canCreate: false, canUpdate: false, canDelete: false }),
    },
});

const search = ref(typeof props.filters?.search === 'string' ? props.filters.search : '');
const status = ref(typeof props.filters?.status === 'string' ? props.filters.status : '');
const ordinationType = ref(typeof props.filters?.ordination_type === 'string' ? props.filters.ordination_type : '');
const organizationId = ref(props.filters?.organization_id ? String(props.filters.organization_id) : '');
const sort = ref(typeof props.filters?.sort === 'string' ? props.filters.sort : 'recent');

const currentFilters = computed(() => ({
    search: search.value || undefined,
    status: status.value || undefined,
    ordination_type: ordinationType.value || undefined,
    organization_id: organizationId.value || undefined,
    sort: sort.value && sort.value !== 'recent' ? sort.value : undefined,
}));

const hasActiveFilters = computed(() =>
    Object.values(currentFilters.value).some((v) => v !== undefined && v !== ''),
);

const exportUrl = computed(() => {
    const params = new URLSearchParams();
    Object.entries(currentFilters.value).forEach(([k, v]) => {
        if (v !== undefined && v !== '') params.set(k, v);
    });
    const qs = params.toString();
    return qs ? `${route('clergy.export')}?${qs}` : route('clergy.export');
});

const applySavedView = (filters) => {
    search.value = filters.search || '';
    status.value = filters.status || '';
    ordinationType.value = filters.ordination_type || '';
    organizationId.value = filters.organization_id ? String(filters.organization_id) : '';
    sort.value = filters.sort || 'recent';
};

const sortOptions = [
    { value: 'recent', label: 'Recently Added' },
    { value: 'name_asc', label: 'Name (A–Z)' },
    { value: 'name_desc', label: 'Name (Z–A)' },
];

const formatOrdinationType = (type) => {
    const found = props.ordinationTypeOptions?.find((o) => o.value === type);
    return found ? found.label : type || 'Unspecified';
};

const activeChips = computed(() => {
    const chips = [];
    if (ordinationType.value) {
        chips.push({
            key: 'ordination_type',
            label: 'Order',
            value: formatOrdinationType(ordinationType.value),
        });
    }
    if (status.value) {
        const found = props.statusOptions?.find((o) => o.value === status.value);
        chips.push({ key: 'status', label: 'Status', value: found?.label || status.value });
    }
    if (organizationId.value) {
        const org = props.organizations?.find((o) => String(o.id) === organizationId.value);
        chips.push({ key: 'organization_id', label: 'Assigned To', value: org?.name || organizationId.value });
    }
    return chips;
});

const applyFilters = () => {
    router.get(
        route('clergy.index'),
        {
            search: search.value || undefined,
            status: status.value || undefined,
            ordination_type: ordinationType.value || undefined,
            organization_id: organizationId.value || undefined,
            sort: sort.value && sort.value !== 'recent' ? sort.value : undefined,
        },
        { preserveState: true, replace: true },
    );
};

watch(
    [search, status, ordinationType, organizationId, sort],
    debounce(() => applyFilters(), 250),
);

const removeFilter = (key) => {
    if (key === 'ordination_type') ordinationType.value = '';
    if (key === 'status') status.value = '';
    if (key === 'organization_id') organizationId.value = '';
};

const clearAll = () => {
    search.value = '';
    status.value = '';
    ordinationType.value = '';
    organizationId.value = '';
    sort.value = 'recent';
};

const deleteClergy = async (id) => {
    const ok = await confirmAction({
        title: 'Remove Clergy Profile',
        message: 'Remove this clergy profile? The underlying contact record will remain.',
        confirmText: 'Remove',
    });
    if (ok) {
        router.delete(route('clergy.destroy', id));
    }
};

const statusBadgeClass = (s) => {
    const map = {
        active: 'bg-emerald-100 text-emerald-800 border-emerald-200',
        retired: 'bg-blue-100 text-blue-800 border-blue-200',
        leave: 'bg-amber-100 text-amber-800 border-amber-200',
        suspended: 'bg-red-100 text-red-800 border-red-200',
        deceased: 'bg-slate-200 text-slate-700 border-slate-300',
    };
    return map[s] || 'bg-slate-100 text-slate-700 border-slate-200';
};
</script>

<template>
    <AppLayout title="Clergy">
        <template #header>
            <div class="flex flex-col justify-between gap-4 py-1 sm:flex-row sm:items-center">
                <div class="min-w-0">
                    <h2 class="text-2xl leading-tight font-bold tracking-tight text-slate-900">Clergy Directory</h2>
                    <p class="mt-1 text-sm font-medium text-slate-600">
                        Search and filter priests, deacons, bishops, and active assignments.
                    </p>
                </div>
                <div class="flex shrink-0 items-center sm:ml-auto sm:justify-end">
                    <Link
                        v-if="userPermissions.canCreate"
                        :href="route('clergy.create')"
                        class="inline-flex min-h-[42px] items-center rounded-lg bg-indigo-700 px-4 py-2.5 text-xs font-semibold tracking-wider whitespace-nowrap text-white uppercase shadow-sm transition hover:bg-indigo-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-700"
                    >
                        + Add Clergy
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-10 sm:py-12">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="overflow-hidden rounded-xl border border-slate-300/80 bg-white p-6 shadow-sm">
                    <SavedViewsBar
                        entity-type="clergy"
                        :saved-views="savedViews"
                        :current-filters="currentFilters"
                        :has-active-filters="hasActiveFilters"
                        :export-url="exportUrl"
                        :can-share="userPermissions.canUpdate"
                        :current-user-id="$page.props.auth.user?.id"
                        @apply-view="applySavedView"
                        @clear-all="clearAll"
                    />

                    <FilterBar
                        v-model="search"
                        v-model:sort="sort"
                        search-placeholder="Search name or email..."
                        :sort-options="sortOptions"
                        :active-chips="activeChips"
                        :result-count="clergy.total"
                        @remove-filter="removeFilter"
                        @clear-all="clearAll"
                    >
                        <template #filters>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Order</label>
                                <select
                                    v-model="ordinationType"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">All Ordination Types</option>
                                    <option v-for="opt in ordinationTypeOptions" :key="opt.value" :value="opt.value">
                                        {{ opt.label }}
                                    </option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Status</label>
                                <select
                                    v-model="status"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">All Statuses</option>
                                    <option v-for="opt in statusOptions" :key="opt.value" :value="opt.value">
                                        {{ opt.label }}
                                    </option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">
                                    Assigned Organization
                                </label>
                                <select
                                    v-model="organizationId"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">Any Organization</option>
                                    <option v-for="org in organizations" :key="org.id" :value="String(org.id)">
                                        {{ org.name }}
                                    </option>
                                </select>
                            </div>
                        </template>
                    </FilterBar>

                    <!-- Mobile Card List -->
                    <div class="divide-y divide-slate-200 md:hidden">
                        <div v-for="member in clergy.data" :key="`card-${member.id}`" class="space-y-2 py-4">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <Link
                                        :href="route('clergy.show', member.id)"
                                        class="text-sm font-semibold text-indigo-700 hover:underline"
                                    >
                                        {{ member.contact?.title ? `${member.contact.title} ` : '' }}
                                        {{ member.contact?.first_name }} {{ member.contact?.last_name }}
                                    </Link>
                                    <p class="mt-0.5 text-xs font-medium text-slate-600">
                                        {{ formatOrdinationType(member.ordination_type) }}
                                    </p>
                                </div>
                                <span
                                    :class="[
                                        'inline-flex shrink-0 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold capitalize',
                                        statusBadgeClass(member.status),
                                    ]"
                                >
                                    {{ member.status }}
                                </span>
                            </div>
                            <div v-if="member.current_assignments?.length" class="text-xs text-slate-700">
                                <div v-for="assignment in member.current_assignments" :key="assignment.id">
                                    <span class="font-semibold">{{ assignment.role }}</span>
                                    <span v-if="assignment.organization"> · {{ assignment.organization.name }}</span>
                                </div>
                            </div>
                            <p v-if="member.contact?.email" class="truncate text-xs text-slate-600">
                                {{ member.contact.email }}
                            </p>
                            <div class="flex flex-wrap items-center gap-2 pt-1">
                                <Link
                                    :href="route('clergy.show', member.id)"
                                    class="inline-flex min-h-[36px] items-center rounded-md border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                >
                                    View
                                </Link>
                                <Link
                                    v-if="userPermissions.canUpdate"
                                    :href="route('clergy.edit', member.id)"
                                    class="inline-flex min-h-[36px] items-center rounded-md border border-indigo-200 bg-indigo-50 px-3 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
                                >
                                    Edit
                                </Link>
                                <button
                                    v-if="userPermissions.canDelete"
                                    type="button"
                                    @click="deleteClergy(member.id)"
                                    class="inline-flex min-h-[36px] items-center rounded-md px-3 text-xs font-semibold text-red-700 hover:bg-red-50"
                                >
                                    Delete
                                </button>
                            </div>
                        </div>
                        <p v-if="clergy.data.length === 0" class="py-10 text-center text-sm text-slate-600">
                            No clergy records match your current filters.
                        </p>
                    </div>

                    <div class="hidden overflow-x-auto md:block">
                        <table class="min-w-full divide-y divide-slate-200">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-semibold tracking-wider text-slate-700 uppercase"
                                    >
                                        Name
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-semibold tracking-wider text-slate-700 uppercase"
                                    >
                                        Order
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-semibold tracking-wider text-slate-700 uppercase"
                                    >
                                        Current Assignment
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-semibold tracking-wider text-slate-700 uppercase"
                                    >
                                        Status
                                    </th>
                                    <th class="relative px-6 py-3">
                                        <span class="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 bg-white">
                                <tr v-for="member in clergy.data" :key="member.id" class="hover:bg-slate-50">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <Link
                                            :href="route('clergy.show', member.id)"
                                            class="text-sm font-semibold text-indigo-700 hover:text-indigo-900 hover:underline"
                                        >
                                            {{ member.contact?.title ? `${member.contact.title} ` : '' }}
                                            {{ member.contact?.first_name }} {{ member.contact?.last_name }}
                                        </Link>
                                        <div class="mt-0.5 text-xs text-slate-600">
                                            {{ member.contact?.email || '—' }}
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-sm whitespace-nowrap text-slate-700">
                                        {{ formatOrdinationType(member.ordination_type) }}
                                    </td>
                                    <td class="px-6 py-4 text-sm text-slate-700">
                                        <div v-if="member.current_assignments?.length">
                                            <div v-for="assignment in member.current_assignments" :key="assignment.id">
                                                <span class="font-semibold text-slate-900">{{ assignment.role }}</span>
                                                <span v-if="assignment.organization">
                                                    · {{ assignment.organization.name }}
                                                </span>
                                            </div>
                                        </div>
                                        <span v-else class="text-slate-500">No active assignment</span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span
                                            :class="[
                                                'inline-flex rounded-full border px-2.5 py-0.5 text-xs font-semibold capitalize',
                                                statusBadgeClass(member.status),
                                            ]"
                                        >
                                            {{ member.status }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-right text-sm font-medium whitespace-nowrap">
                                        <Link
                                            :href="route('clergy.show', member.id)"
                                            class="mr-4 text-slate-700 hover:text-slate-900 hover:underline"
                                        >
                                            View
                                        </Link>
                                        <Link
                                            v-if="userPermissions.canUpdate"
                                            :href="route('clergy.edit', member.id)"
                                            class="mr-4 text-indigo-700 hover:text-indigo-900 hover:underline"
                                        >
                                            Edit
                                        </Link>
                                        <button
                                            v-if="userPermissions.canDelete"
                                            @click="deleteClergy(member.id)"
                                            class="text-red-700 hover:text-red-900 hover:underline"
                                        >
                                            Delete
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="clergy.data.length === 0">
                                    <td colspan="5" class="px-6 py-10 text-center text-sm text-slate-600">
                                        No clergy records match your current filters.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <Pagination :paginator="clergy" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
