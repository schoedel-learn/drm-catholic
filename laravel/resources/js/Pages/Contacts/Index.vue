<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FilterBar from '@/Components/FilterBar.vue';
import Pagination from '@/Components/Pagination.vue';
import debounce from 'lodash/debounce';

const props = defineProps({
    contacts: Object,
    filters: {
        type: Object,
        default: () => ({}),
    },
    organizations: {
        type: Array,
        default: () => [],
    },
    userPermissions: {
        type: Object,
        default: () => ({ canCreate: false, canUpdate: false, canDelete: false }),
    },
});

const search = ref(props.filters.search || '');
const organizationId = ref(props.filters.organization_id ? String(props.filters.organization_id) : '');
const type = ref(props.filters.type || '');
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
    both: 'Email & Phone',
};

const activeChips = computed(() => {
    const chips = [];
    if (organizationId.value) {
        const org = props.organizations.find((o) => String(o.id) === organizationId.value);
        chips.push({ key: 'organization_id', label: 'Organization', value: org?.name || organizationId.value });
    }
    if (type.value) {
        chips.push({ key: 'type', label: 'Type', value: type.value === 'clergy' ? 'Clergy' : 'Laity' });
    }
    if (hasContact.value) {
        chips.push({ key: 'has_contact', label: 'Contact Info', value: hasContactLabels[hasContact.value] || hasContact.value });
    }
    return chips;
});

const applyFilters = () => {
    router.get(
        route('contacts.index'),
        {
            search: search.value || undefined,
            organization_id: organizationId.value || undefined,
            type: type.value || undefined,
            has_contact: hasContact.value || undefined,
            sort: sort.value && sort.value !== 'name_asc' ? sort.value : undefined,
        },
        { preserveState: true, replace: true },
    );
};

watch(
    [search, organizationId, type, hasContact, sort],
    debounce(() => applyFilters(), 250),
);

const removeFilter = (key) => {
    if (key === 'organization_id') organizationId.value = '';
    if (key === 'type') type.value = '';
    if (key === 'has_contact') hasContact.value = '';
};

const clearAll = () => {
    search.value = '';
    organizationId.value = '';
    type.value = '';
    hasContact.value = '';
    sort.value = 'name_asc';
};

const deleteContact = (id) => {
    if (confirm('Are you sure you want to delete this contact?')) {
        router.delete(route('contacts.destroy', id));
    }
};
</script>

<template>
    <AppLayout title="Contacts">
        <template #header>
            <div class="flex flex-col justify-between gap-4 py-1 sm:flex-row sm:items-center">
                <div class="min-w-0">
                    <h2 class="text-2xl leading-tight font-bold tracking-tight text-slate-900">Contacts</h2>
                    <p class="mt-1 text-sm font-medium text-slate-600">
                        Browse and filter diocesan contacts, clergy, and affiliated staff.
                    </p>
                </div>
                <div class="flex shrink-0 items-center sm:ml-auto sm:justify-end">
                    <Link
                        v-if="userPermissions.canCreate"
                        :href="route('contacts.create')"
                        class="inline-flex min-h-[42px] items-center rounded-lg bg-indigo-700 px-4 py-2.5 text-xs font-semibold tracking-wider whitespace-nowrap text-white uppercase shadow-sm transition hover:bg-indigo-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-700"
                    >
                        + Add Contact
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
                        search-placeholder="Search name, email, role, or organization..."
                        :sort-options="sortOptions"
                        :active-chips="activeChips"
                        :result-count="contacts.total"
                        @remove-filter="removeFilter"
                        @clear-all="clearAll"
                    >
                        <template #filters>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">
                                    Organization
                                </label>
                                <select
                                    v-model="organizationId"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">All Organizations</option>
                                    <option v-for="org in organizations" :key="org.id" :value="String(org.id)">
                                        {{ org.name }}
                                    </option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">
                                    Person Type
                                </label>
                                <select
                                    v-model="type"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">All Contacts</option>
                                    <option value="clergy">Clergy</option>
                                    <option value="laity">Laity</option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">
                                    Contact Info
                                </label>
                                <select
                                    v-model="hasContact"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">Any</option>
                                    <option value="email">Has Email</option>
                                    <option value="phone">Has Phone</option>
                                    <option value="both">Email &amp; Phone</option>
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
                                        Role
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
                                <tr v-for="contact in contacts.data" :key="contact.id" class="hover:bg-slate-50">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center gap-2">
                                            <Link
                                                :href="route('contacts.show', contact.id)"
                                                class="text-sm font-semibold text-indigo-700 hover:text-indigo-900 hover:underline"
                                            >
                                                {{ contact.title ? `${contact.title} ` : '' }}{{ contact.first_name }}
                                                {{ contact.last_name }}
                                            </Link>
                                            <span
                                                v-if="contact.clergy"
                                                class="rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-800 uppercase"
                                            >
                                                Clergy
                                            </span>
                                        </div>
                                        <div v-if="contact.organization" class="mt-0.5 text-xs font-medium text-slate-600">
                                            {{ contact.organization.name }}
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-sm whitespace-nowrap text-slate-700">
                                        {{ contact.role }}
                                    </td>
                                    <td class="px-6 py-4 text-sm whitespace-nowrap text-slate-600">
                                        {{ contact.email || '—' }}
                                    </td>
                                    <td class="px-6 py-4 text-sm whitespace-nowrap text-slate-600">
                                        {{ contact.phone || '—' }}
                                    </td>
                                    <td class="px-6 py-4 text-right text-sm font-medium whitespace-nowrap">
                                        <Link
                                            :href="route('contacts.show', contact.id)"
                                            class="mr-4 text-slate-700 hover:text-slate-900 hover:underline"
                                        >
                                            View
                                        </Link>
                                        <Link
                                            v-if="userPermissions.canUpdate"
                                            :href="route('contacts.edit', contact.id)"
                                            class="mr-4 text-indigo-700 hover:text-indigo-900 hover:underline"
                                        >
                                            Edit
                                        </Link>
                                        <button
                                            v-if="userPermissions.canDelete"
                                            @click="deleteContact(contact.id)"
                                            class="text-red-700 hover:text-red-900 hover:underline"
                                        >
                                            Delete
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="contacts.data.length === 0">
                                    <td colspan="5" class="px-6 py-10 text-center text-sm text-slate-600">
                                        No contacts match your current filters.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <Pagination :paginator="contacts" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
