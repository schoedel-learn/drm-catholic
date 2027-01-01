<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FilterBar from '@/Components/FilterBar.vue';
import Pagination from '@/Components/Pagination.vue';
import SavedViewsBar from '@/Components/SavedViewsBar.vue';
import { confirmAction } from '@/composables/useConfirm';
import { copyToClipboard } from '@/utils/clipboard';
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
    groups: {
        type: Array,
        default: () => [],
    },
    roleDefinitions: {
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
const organizationId = ref(props.filters?.organization_id ? String(props.filters.organization_id) : '');
const groupId = ref(props.filters?.group_id ? String(props.filters.group_id) : '');
const roleDefinitionId = ref(props.filters?.role_definition_id ? String(props.filters.role_definition_id) : '');
const certificationStatus = ref(
    typeof props.filters?.certification_status === 'string' ? props.filters.certification_status : '',
);
const type = ref(typeof props.filters?.type === 'string' ? props.filters.type : '');
const hasContact = ref(typeof props.filters?.has_contact === 'string' ? props.filters.has_contact : '');
const sort = ref(typeof props.filters?.sort === 'string' ? props.filters.sort : 'name_asc');

const selectedIds = ref([]);
const showBulkGroupModal = ref(false);
const showBulkActivityModal = ref(false);
const bulkGroupId = ref('');
const bulkMemberRole = ref('');
const bulkActivityType = ref('note');
const bulkActivityTitle = ref('');
const bulkActivityBody = ref('');
const copiedBulkEmails = ref(false);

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

const certificationStatusLabels = {
    active: 'Active Certification',
    expiring_soon: 'Expiring Soon (60d)',
    expired: 'Expired Certification',
};

const currentFilters = computed(() => ({
    search: search.value || undefined,
    organization_id: organizationId.value || undefined,
    group_id: groupId.value || undefined,
    role_definition_id: roleDefinitionId.value || undefined,
    certification_status: certificationStatus.value || undefined,
    type: type.value || undefined,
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
    return qs ? `${route('contacts.export')}?${qs}` : route('contacts.export');
});

const allOnPageSelected = computed(
    () => props.contacts.data.length > 0 && props.contacts.data.every((c) => selectedIds.value.includes(c.id)),
);

const toggleSelectAll = () => {
    if (allOnPageSelected.value) {
        selectedIds.value = [];
    } else {
        selectedIds.value = props.contacts.data.map((c) => c.id);
    }
};

const copySelectedEmails = async () => {
    const emails = [
        ...new Set(
            props.contacts.data
                .filter((c) => selectedIds.value.includes(c.id))
                .map((c) => c.email)
                .filter(Boolean),
        ),
    ];
    if (!emails.length) return;
    await copyToClipboard(emails.join('; '));
    copiedBulkEmails.value = true;
    setTimeout(() => (copiedBulkEmails.value = false), 2000);
};

const submitBulkGroup = () => {
    if (!bulkGroupId.value || !selectedIds.value.length) return;
    router.post(
        route('contacts.bulk-action'),
        {
            action: 'add_to_group',
            contact_ids: selectedIds.value,
            group_id: bulkGroupId.value,
            member_role: bulkMemberRole.value || null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                showBulkGroupModal.value = false;
                bulkGroupId.value = '';
                bulkMemberRole.value = '';
                selectedIds.value = [];
            },
        },
    );
};

const submitBulkActivity = () => {
    if (!bulkActivityBody.value.trim() || !selectedIds.value.length) return;
    router.post(
        route('contacts.bulk-action'),
        {
            action: 'log_activity',
            contact_ids: selectedIds.value,
            activity_type: bulkActivityType.value,
            title: bulkActivityTitle.value || null,
            body: bulkActivityBody.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                showBulkActivityModal.value = false;
                bulkActivityTitle.value = '';
                bulkActivityBody.value = '';
                selectedIds.value = [];
            },
        },
    );
};

const activeChips = computed(() => {
    const chips = [];
    if (organizationId.value) {
        const org = props.organizations.find((o) => String(o.id) === organizationId.value);
        chips.push({ key: 'organization_id', label: 'Organization', value: org?.name || organizationId.value });
    }
    if (groupId.value) {
        const g = props.groups.find((x) => String(x.id) === groupId.value);
        chips.push({ key: 'group_id', label: 'Group', value: g?.name || groupId.value });
    }
    if (roleDefinitionId.value) {
        const r = props.roleDefinitions.find((x) => String(x.id) === roleDefinitionId.value);
        chips.push({ key: 'role_definition_id', label: 'Role', value: r?.common_name || roleDefinitionId.value });
    }
    if (certificationStatus.value) {
        chips.push({
            key: 'certification_status',
            label: 'Certification',
            value: certificationStatusLabels[certificationStatus.value] || certificationStatus.value,
        });
    }
    if (type.value) {
        chips.push({ key: 'type', label: 'Type', value: type.value === 'clergy' ? 'Clergy' : 'Laity' });
    }
    if (hasContact.value) {
        chips.push({
            key: 'has_contact',
            label: 'Contact Info',
            value: hasContactLabels[hasContact.value] || hasContact.value,
        });
    }
    return chips;
});

const applyFilters = () => {
    router.get(route('contacts.index'), currentFilters.value, { preserveState: true, replace: true });
};

const applySavedView = (filters) => {
    search.value = filters.search || '';
    organizationId.value = filters.organization_id ? String(filters.organization_id) : '';
    groupId.value = filters.group_id ? String(filters.group_id) : '';
    roleDefinitionId.value = filters.role_definition_id ? String(filters.role_definition_id) : '';
    certificationStatus.value = filters.certification_status || '';
    type.value = filters.type || '';
    hasContact.value = filters.has_contact || '';
    sort.value = filters.sort || 'name_asc';
};

watch(
    [search, organizationId, groupId, roleDefinitionId, certificationStatus, type, hasContact, sort],
    debounce(() => applyFilters(), 250),
);

const removeFilter = (key) => {
    if (key === 'organization_id') organizationId.value = '';
    if (key === 'group_id') groupId.value = '';
    if (key === 'role_definition_id') roleDefinitionId.value = '';
    if (key === 'certification_status') certificationStatus.value = '';
    if (key === 'type') type.value = '';
    if (key === 'has_contact') hasContact.value = '';
};

const clearAll = () => {
    search.value = '';
    organizationId.value = '';
    groupId.value = '';
    roleDefinitionId.value = '';
    certificationStatus.value = '';
    type.value = '';
    hasContact.value = '';
    sort.value = 'name_asc';
};

const deleteContact = async (id) => {
    const ok = await confirmAction({
        title: 'Delete Contact',
        message: 'Are you sure you want to delete this contact?',
        confirmText: 'Delete',
    });
    if (ok) {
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
                    <SavedViewsBar
                        entity-type="contact"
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
                            <div v-if="groups.length">
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">
                                    Group / Council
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
                            <div v-if="roleDefinitions.length">
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">
                                    Role / Ministry
                                </label>
                                <select
                                    v-model="roleDefinitionId"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">All Roles</option>
                                    <option v-for="r in roleDefinitions" :key="r.id" :value="String(r.id)">
                                        {{ r.common_name }}
                                    </option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">
                                    Certification Status
                                </label>
                                <select
                                    v-model="certificationStatus"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">All</option>
                                    <option value="active">Active Certification</option>
                                    <option value="expiring_soon">Expiring Soon (60d)</option>
                                    <option value="expired">Expired</option>
                                </select>
                            </div>
                        </template>
                    </FilterBar>

                    <!-- Bulk Action Bar -->
                    <div
                        v-if="selectedIds.length > 0"
                        class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-indigo-200 bg-indigo-50 px-4 py-2.5"
                    >
                        <span class="text-xs font-semibold text-indigo-900"> {{ selectedIds.length }} selected </span>
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                @click="copySelectedEmails"
                                class="rounded-md border border-indigo-300 bg-white px-2.5 py-1 text-xs font-semibold text-indigo-800 hover:bg-indigo-100"
                            >
                                {{ copiedBulkEmails ? 'Copied!' : 'Copy Emails' }}
                            </button>
                            <button
                                v-if="userPermissions.canUpdate && groups.length"
                                type="button"
                                @click="
                                    showBulkGroupModal = !showBulkGroupModal;
                                    showBulkActivityModal = false;
                                "
                                class="rounded-md bg-indigo-700 px-2.5 py-1 text-xs font-semibold text-white hover:bg-indigo-800"
                            >
                                Add to Group
                            </button>
                            <button
                                v-if="userPermissions.canUpdate"
                                type="button"
                                @click="
                                    showBulkActivityModal = !showBulkActivityModal;
                                    showBulkGroupModal = false;
                                "
                                class="rounded-md bg-slate-800 px-2.5 py-1 text-xs font-semibold text-white hover:bg-slate-900"
                            >
                                Log Activity
                            </button>
                            <button
                                type="button"
                                @click="
                                    selectedIds = [];
                                    showBulkGroupModal = false;
                                    showBulkActivityModal = false;
                                "
                                class="text-xs font-medium text-slate-600 hover:text-slate-900"
                            >
                                Clear
                            </button>
                        </div>
                    </div>

                    <form
                        v-if="showBulkGroupModal && selectedIds.length > 0"
                        @submit.prevent="submitBulkGroup"
                        class="mb-4 grid grid-cols-1 gap-3 rounded-lg border border-indigo-200 bg-white p-4 sm:grid-cols-3"
                    >
                        <select
                            v-model="bulkGroupId"
                            required
                            class="rounded-lg border-slate-300 text-sm focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option value="">Select group...</option>
                            <option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option>
                        </select>
                        <input
                            v-model="bulkMemberRole"
                            type="text"
                            placeholder="Optional role (e.g., Member)"
                            class="rounded-lg border-slate-300 text-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                        <button
                            type="submit"
                            class="rounded-lg bg-indigo-700 px-3 py-2 text-xs font-semibold text-white hover:bg-indigo-800"
                        >
                            Apply to {{ selectedIds.length }}
                        </button>
                    </form>

                    <form
                        v-if="showBulkActivityModal && selectedIds.length > 0"
                        @submit.prevent="submitBulkActivity"
                        class="mb-4 grid grid-cols-1 gap-3 rounded-lg border border-slate-300 bg-white p-4 sm:grid-cols-2"
                    >
                        <select
                            v-model="bulkActivityType"
                            class="rounded-lg border-slate-300 text-sm focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option value="note">Note</option>
                            <option value="email">Email</option>
                            <option value="call">Phone Call</option>
                            <option value="meeting">Meeting</option>
                            <option value="task">Follow-Up Task</option>
                        </select>
                        <input
                            v-model="bulkActivityTitle"
                            type="text"
                            placeholder="Title (optional)"
                            class="rounded-lg border-slate-300 text-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                        <textarea
                            v-model="bulkActivityBody"
                            rows="2"
                            required
                            placeholder="Activity summary..."
                            class="rounded-lg border-slate-300 text-sm focus:border-indigo-600 focus:ring-indigo-600 sm:col-span-2"
                        />
                        <div class="flex justify-end sm:col-span-2">
                            <button
                                type="submit"
                                class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                            >
                                Log on {{ selectedIds.length }} Contacts
                            </button>
                        </div>
                    </form>

                    <!-- Mobile Card List -->
                    <div class="divide-y divide-slate-200 md:hidden">
                        <div v-for="contact in contacts.data" :key="`card-${contact.id}`" class="space-y-2 py-4">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex min-w-0 items-start gap-2.5">
                                    <input
                                        v-model="selectedIds"
                                        :value="contact.id"
                                        type="checkbox"
                                        :aria-label="`Select ${contact.first_name} ${contact.last_name}`"
                                        class="mt-1 rounded border-slate-300 text-indigo-700 focus:ring-indigo-600"
                                    />
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <Link
                                                :href="route('contacts.show', contact.id)"
                                                class="text-sm font-semibold text-indigo-700 hover:underline"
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
                                        <p class="mt-0.5 text-xs font-medium text-slate-700">
                                            {{
                                                [contact.role, contact.organization?.name]
                                                    .filter(Boolean)
                                                    .join(' · ') || '—'
                                            }}
                                        </p>
                                        <p v-if="contact.email" class="mt-1 truncate text-xs text-slate-600">
                                            {{ contact.email }}
                                        </p>
                                        <p v-if="contact.phone" class="text-xs text-slate-600">{{ contact.phone }}</p>
                                    </div>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 pl-6">
                                <Link
                                    :href="route('contacts.show', contact.id)"
                                    class="inline-flex min-h-[36px] items-center rounded-md border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                >
                                    View
                                </Link>
                                <Link
                                    v-if="userPermissions.canUpdate"
                                    :href="route('contacts.edit', contact.id)"
                                    class="inline-flex min-h-[36px] items-center rounded-md border border-indigo-200 bg-indigo-50 px-3 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
                                >
                                    Edit
                                </Link>
                                <button
                                    v-if="userPermissions.canDelete"
                                    type="button"
                                    @click="deleteContact(contact.id)"
                                    class="inline-flex min-h-[36px] items-center rounded-md px-3 text-xs font-semibold text-red-700 hover:bg-red-50"
                                >
                                    Delete
                                </button>
                            </div>
                        </div>
                        <p v-if="contacts.data.length === 0" class="py-10 text-center text-sm text-slate-600">
                            No contacts match your current filters.
                        </p>
                    </div>

                    <div class="hidden overflow-x-auto md:block">
                        <table class="min-w-full divide-y divide-slate-200">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th scope="col" class="w-10 px-3 py-3 text-left">
                                        <input
                                            type="checkbox"
                                            :checked="allOnPageSelected"
                                            @change="toggleSelectAll"
                                            aria-label="Select all contacts on page"
                                            class="rounded border-slate-300 text-indigo-700 focus:ring-indigo-600"
                                        />
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 text-left text-xs font-semibold tracking-wider text-slate-700 uppercase"
                                    >
                                        Name
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 text-left text-xs font-semibold tracking-wider text-slate-700 uppercase"
                                    >
                                        Role
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 text-left text-xs font-semibold tracking-wider text-slate-700 uppercase"
                                    >
                                        Email
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 text-left text-xs font-semibold tracking-wider text-slate-700 uppercase"
                                    >
                                        Phone
                                    </th>
                                    <th scope="col" class="relative px-4 py-3">
                                        <span class="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 bg-white">
                                <tr v-for="contact in contacts.data" :key="contact.id" class="hover:bg-slate-50">
                                    <td class="px-3 py-3.5">
                                        <input
                                            v-model="selectedIds"
                                            :value="contact.id"
                                            type="checkbox"
                                            :aria-label="`Select ${contact.first_name} ${contact.last_name}`"
                                            class="rounded border-slate-300 text-indigo-700 focus:ring-indigo-600"
                                        />
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <div class="flex items-center gap-2">
                                            <Link
                                                :href="route('contacts.show', contact.id)"
                                                class="text-sm font-semibold whitespace-nowrap text-indigo-700 hover:text-indigo-900 hover:underline"
                                            >
                                                {{ contact.title ? `${contact.title} ` : '' }}{{ contact.first_name }}
                                                {{ contact.last_name }}
                                            </Link>
                                            <span
                                                v-if="contact.clergy"
                                                class="shrink-0 rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-800 uppercase"
                                            >
                                                Clergy
                                            </span>
                                        </div>
                                        <div
                                            v-if="contact.organization"
                                            class="mt-0.5 max-w-[210px] truncate text-xs font-medium text-slate-600"
                                        >
                                            {{ contact.organization.name }}
                                        </div>
                                    </td>
                                    <td class="max-w-[160px] truncate px-4 py-3.5 text-sm text-slate-700">
                                        {{ contact.role }}
                                    </td>
                                    <td
                                        class="max-w-[210px] truncate px-4 py-3.5 text-sm text-slate-600"
                                        :title="contact.email || ''"
                                    >
                                        {{ contact.email || '—' }}
                                    </td>
                                    <td class="px-4 py-3.5 text-sm whitespace-nowrap text-slate-600">
                                        {{ contact.phone || '—' }}
                                    </td>
                                    <td class="px-4 py-3.5 text-right text-sm font-medium whitespace-nowrap">
                                        <Link
                                            :href="route('contacts.show', contact.id)"
                                            class="mr-3 text-slate-700 hover:text-slate-900 hover:underline"
                                        >
                                            View
                                        </Link>
                                        <Link
                                            v-if="userPermissions.canUpdate"
                                            :href="route('contacts.edit', contact.id)"
                                            class="mr-3 text-indigo-700 hover:text-indigo-900 hover:underline"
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
                                    <td colspan="6" class="px-6 py-10 text-center text-sm text-slate-600">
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
