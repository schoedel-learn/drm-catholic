<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FilterBar from '@/Components/FilterBar.vue';
import Pagination from '@/Components/Pagination.vue';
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
    userPermissions: {
        type: Object,
        default: () => ({ canCreate: false, canUpdate: false, canDelete: false }),
    },
});

const search = ref(props.filters.search || '');
const entityTypeId = ref(props.filters.entity_type_id ? String(props.filters.entity_type_id) : '');
const state = ref(props.filters.state || '');
const hasContact = ref(props.filters.has_contact || '');
const sort = ref(props.filters.sort || 'name_asc');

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
    if (state.value) {
        chips.push({ key: 'state', label: 'State', value: state.value });
    }
    if (hasContact.value) {
        chips.push({ key: 'has_contact', label: 'Has Info', value: hasContactLabels[hasContact.value] || hasContact.value });
    }
    return chips;
});

const applyFilters = () => {
    router.get(
        route('organizations.index'),
        {
            search: search.value || undefined,
            entity_type_id: entityTypeId.value || undefined,
            state: state.value || undefined,
            has_contact: hasContact.value || undefined,
            sort: sort.value && sort.value !== 'name_asc' ? sort.value : undefined,
        },
        { preserveState: true, replace: true },
    );
};

watch(
    [search, entityTypeId, state, hasContact, sort],
    debounce(() => applyFilters(), 250),
);

const removeFilter = (key) => {
    if (key === 'entity_type_id') entityTypeId.value = '';
    if (key === 'state') state.value = '';
    if (key === 'has_contact') hasContact.value = '';
};

const clearAll = () => {
    search.value = '';
    entityTypeId.value = '';
    state.value = '';
    hasContact.value = '';
    sort.value = 'name_asc';
};

const deleteOrganization = (id) => {
    if (confirm('Are you sure you want to delete this organization?')) {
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
                                    <option v-for="entityType in entityTypes" :key="entityType.id" :value="String(entityType.id)">
                                        {{ entityType.name }}
                                    </option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">
                                    State
                                </label>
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
                        </template>
                    </FilterBar>

                    <div class="overflow-x-auto">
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
