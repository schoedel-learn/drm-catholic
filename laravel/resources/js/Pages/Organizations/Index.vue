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
    organizations: Object,
    filters: {
        type: Object,
        default: () => ({}),
    },
    entityTypes: {
        type: Array,
        default: () => [],
    },
    states: {
        type: Array,
        default: () => [],
    },
    groups: {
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
const entityTypeId = ref(props.filters?.entity_type_id ? String(props.filters.entity_type_id) : '');
const groupId = ref(props.filters?.group_id ? String(props.filters.group_id) : '');
const state = ref(typeof props.filters?.state === 'string' ? props.filters.state : '');
const hasContact = ref(typeof props.filters?.has_contact === 'string' ? props.filters.has_contact : '');
const sort = ref(typeof props.filters?.sort === 'string' ? props.filters.sort : 'name_asc');

const currentFilters = computed(() => ({
    search: search.value || undefined,
    entity_type_id: entityTypeId.value || undefined,
    group_id: groupId.value || undefined,
    state: state.value || undefined,
    has_contact: hasContact.value || undefined,
    sort: sort.value && sort.value !== 'name_asc' ? sort.value : undefined,
}));

const hasActiveFilters = computed(() => Object.values(currentFilters.value).some((v) => v !== undefined && v !== ''));

const exportUrl = computed(() => {
    const params = new URLSearchParams();
    Object.entries(currentFilters.value).forEach(([k, v]) => {
        if (v !== undefined && v !== '') params.set(k, v);
    });
    const qs = params.toString();
    return qs ? `${route('organizations.export')}?${qs}` : route('organizations.export');
});

const sortOptions = [
    { value: 'name_asc', label: 'Name (A–Z)' },
    { value: 'name_desc', label: 'Name (Z–A)' },
    { value: 'recent', label: 'Recently Added' },
];

const hasContactLabels = {
    email: 'Has Email',
    phone: 'Has Phone',
    website: 'Has Website',
};

const activeChips = computed(() => {
    const chips = [];
    if (entityTypeId.value) {
        const et = props.entityTypes.find((t) => String(t.id) === entityTypeId.value);
        chips.push({ key: 'entity_type_id', label: 'Type', value: et?.name || entityTypeId.value });
    }
    if (groupId.value) {
        const g = props.groups.find((x) => String(x.id) === groupId.value);
        chips.push({ key: 'group_id', label: 'Deanery / Group', value: g?.name || groupId.value });
    }
    if (state.value) {
        chips.push({ key: 'state', label: 'State', value: state.value });
    }
    if (hasContact.value) {
        chips.push({
            key: 'has_contact',
            label: 'Has Info',
            value: hasContactLabels[hasContact.value] || hasContact.value,
        });
    }
    return chips;
});

const applyFilters = () => {
    router.get(route('organizations.index'), currentFilters.value, { preserveState: true, replace: true });
};

const applySavedView = (filters) => {
    search.value = filters.search || '';
    entityTypeId.value = filters.entity_type_id ? String(filters.entity_type_id) : '';
    groupId.value = filters.group_id ? String(filters.group_id) : '';
    state.value = filters.state || '';
    hasContact.value = filters.has_contact || '';
    sort.value = filters.sort || 'name_asc';
};

watch(
    [search, entityTypeId, groupId, state, hasContact, sort],
    debounce(() => applyFilters(), 250),
);

const removeFilter = (key) => {
    if (key === 'entity_type_id') entityTypeId.value = '';
    if (key === 'group_id') groupId.value = '';
    if (key === 'state') state.value = '';
    if (key === 'has_contact') hasContact.value = '';
};

const clearAll = () => {
    search.value = '';
    entityTypeId.value = '';
    groupId.value = '';
    state.value = '';
    hasContact.value = '';
    sort.value = 'name_asc';
};

const deleteOrganization = async (id) => {
    const ok = await confirmAction({
        title: 'Delete Organization',
        message: 'Are you sure you want to delete this organization?',
        confirmText: 'Delete',
    });
    if (ok) {
        router.delete(route('organizations.destroy', id));
    }
};
</script>

<template>
    <AppLayout title="Organizations">
        <template #header>
            <div class="flex flex-col justify-between gap-4 py-1 sm:flex-row sm:items-center">
                <div class="min-w-0">
                    <h2 class="text-2xl leading-tight font-bold tracking-tight text-slate-900">Organizations</h2>
                    <p class="mt-1 text-sm font-medium text-slate-600">
                        Filter parishes, schools, diocesan offices, and ministries.
                    </p>
                </div>
                <div class="flex shrink-0 items-center sm:ml-auto sm:justify-end">
                    <Link
                        v-if="userPermissions.canCreate"
                        :href="route('organizations.create')"
                        class="inline-flex min-h-[42px] items-center rounded-lg bg-indigo-700 px-4 py-2.5 text-xs font-semibold tracking-wider whitespace-nowrap text-white uppercase shadow-sm transition hover:bg-indigo-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-700"
                    >
                        + Add Organization
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-10 sm:py-12">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="overflow-hidden rounded-xl border border-slate-300/80 bg-white p-6 shadow-sm">
                    <SavedViewsBar
                        entity-type="organization"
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
                        search-placeholder="Search organization name or email..."
                        :sort-options="sortOptions"
                        :active-chips="activeChips"
                        :result-count="organizations.total"
                        @remove-filter="removeFilter"
                        @clear-all="clearAll"
                    >
                        <template #filters>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">
                                    Entity Type
                                </label>
                                <select
                                    v-model="entityTypeId"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">All Types</option>
                                    <option
                                        v-for="entityType in entityTypes"
                                        :key="entityType.id"
                                        :value="String(entityType.id)"
                                    >
                                        {{ entityType.name }}
                                    </option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"> State </label>
                                <select
                                    v-model="state"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">All States</option>
                                    <option v-for="st in states" :key="st" :value="st">
                                        {{ st }}
                                    </option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">
                                    Contact Details
                                </label>
                                <select
                                    v-model="hasContact"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">Any</option>
                                    <option value="email">Has Email</option>
                                    <option value="phone">Has Phone</option>
                                    <option value="website">Has Website</option>
                                </select>
                            </div>
                            <div v-if="groups.length">
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">
                                    Deanery / Group
                                </label>
                                <select
                                    v-model="groupId"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">All Groups</option>
                                    <option v-for="g in groups" :key="g.id" :value="String(g.id)">
                                        {{ g.name }}
                                    </option>
                                </select>
                            </div>
                        </template>
                    </FilterBar>

                    <!-- Mobile Card List -->
                    <div class="divide-y divide-slate-200 md:hidden">
                        <div v-for="org in organizations.data" :key="`card-${org.id}`" class="space-y-2 py-4">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <Link
                                        :href="route('organizations.show', org.id)"
                                        class="text-sm font-semibold text-indigo-700 hover:underline"
                                    >
                                        {{ org.name }}
                                    </Link>
                                    <p
                                        v-if="org.address?.city || org.address?.state"
                                        class="mt-0.5 text-xs font-medium text-slate-600"
                                    >
                                        {{ [org.address?.city, org.address?.state].filter(Boolean).join(', ') }}
                                    </p>
                                </div>
                                <span
                                    class="shrink-0 rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-700 capitalize"
                                >
                                    {{ org.entity_type?.name || 'Unspecified' }}
                                </span>
                            </div>
                            <p v-if="org.email" class="truncate text-xs text-slate-600">{{ org.email }}</p>
                            <p v-if="org.phone" class="text-xs text-slate-600">{{ org.phone }}</p>
                            <div class="flex flex-wrap items-center gap-2 pt-1">
                                <Link
                                    :href="route('organizations.show', org.id)"
                                    class="inline-flex min-h-[36px] items-center rounded-md border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                >
                                    View
                                </Link>
                                <Link
                                    v-if="userPermissions.canUpdate"
                                    :href="route('organizations.edit', org.id)"
                                    class="inline-flex min-h-[36px] items-center rounded-md border border-indigo-200 bg-indigo-50 px-3 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
                                >
                                    Edit
                                </Link>
                                <button
                                    v-if="userPermissions.canDelete"
                                    type="button"
                                    @click="deleteOrganization(org.id)"
                                    class="inline-flex min-h-[36px] items-center rounded-md px-3 text-xs font-semibold text-red-700 hover:bg-red-50"
                                >
                                    Delete
                                </button>
                            </div>
                        </div>
                        <p v-if="organizations.data.length === 0" class="py-10 text-center text-sm text-slate-600">
                            No organizations match your current filters.
                        </p>
                    </div>

                    <div class="hidden overflow-x-auto md:block">
                        <table class="min-w-full divide-y divide-slate-200">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th
                                        scope="col"
                                        class="px-6 py-3 text-left text-xs font-semibold tracking-wider text-slate-700 uppercase"
                                    >
                                        Name
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-6 py-3 text-left text-xs font-semibold tracking-wider text-slate-700 uppercase"
                                    >
                                        Type
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-6 py-3 text-left text-xs font-semibold tracking-wider text-slate-700 uppercase"
                                    >
                                        Email
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-6 py-3 text-left text-xs font-semibold tracking-wider text-slate-700 uppercase"
                                    >
                                        Phone
                                    </th>
                                    <th scope="col" class="relative px-6 py-3">
                                        <span class="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 bg-white">
                                <tr v-for="org in organizations.data" :key="org.id" class="hover:bg-slate-50">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <Link
                                            :href="route('organizations.show', org.id)"
                                            class="text-sm font-semibold text-indigo-700 hover:text-indigo-900 hover:underline"
                                        >
                                            {{ org.name }}
                                        </Link>
                                        <div
                                            v-if="org.address?.city || org.address?.state"
                                            class="mt-0.5 text-xs font-medium text-slate-600"
                                        >
                                            {{ [org.address?.city, org.address?.state].filter(Boolean).join(', ') }}
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-sm whitespace-nowrap text-slate-700 capitalize">
                                        {{ org.entity_type?.name || 'Unspecified' }}
                                    </td>
                                    <td class="px-6 py-4 text-sm whitespace-nowrap text-slate-600">
                                        {{ org.email || '—' }}
                                    </td>
                                    <td class="px-6 py-4 text-sm whitespace-nowrap text-slate-600">
                                        {{ org.phone || '—' }}
                                    </td>
                                    <td class="px-6 py-4 text-right text-sm font-medium whitespace-nowrap">
                                        <Link
                                            :href="route('organizations.show', org.id)"
                                            class="mr-4 text-slate-700 hover:text-slate-900 hover:underline"
                                        >
                                            View
                                        </Link>
                                        <Link
                                            v-if="userPermissions.canUpdate"
                                            :href="route('organizations.edit', org.id)"
                                            class="mr-4 text-indigo-700 hover:text-indigo-900 hover:underline"
                                        >
                                            Edit
                                        </Link>
                                        <button
                                            v-if="userPermissions.canDelete"
                                            @click="deleteOrganization(org.id)"
                                            class="text-red-700 hover:text-red-900 hover:underline"
                                        >
                                            Delete
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="organizations.data.length === 0">
                                    <td colspan="5" class="px-6 py-10 text-center text-sm text-slate-600">
                                        No organizations match your current filters.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <Pagination :paginator="organizations" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
