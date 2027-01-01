<script setup>
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FilterBar from '@/Components/FilterBar.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { confirmAction } from '@/composables/useConfirm';
import debounce from 'lodash/debounce';

const props = defineProps({
    roles: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
    categories: {
        type: Array,
        default: () => [],
    },
    categoryLabels: {
        type: Object,
        default: () => ({}),
    },
    counts: {
        type: Object,
        default: () => ({ total: 0, diocesan: 0, dual_org: 0, custom: 0 }),
    },
    userPermissions: {
        type: Object,
        default: () => ({ canCreate: false, canUpdate: false, canDelete: false }),
    },
});

const search = ref(typeof props.filters?.search === 'string' ? props.filters.search : '');
const scope = ref(typeof props.filters?.scope === 'string' ? props.filters.scope : '');
const category = ref(typeof props.filters?.category === 'string' ? props.filters.category : '');
const origin = ref(typeof props.filters?.origin === 'string' ? props.filters.origin : '');
const sort = ref(typeof props.filters?.sort === 'string' ? props.filters.sort : 'default');
const showModal = ref(false);
const editingRole = ref(null);

const sortOptions = [
    { value: 'default', label: 'Canonical Order' },
    { value: 'name_asc', label: 'Name (A–Z)' },
    { value: 'name_desc', label: 'Name (Z–A)' },
    { value: 'category', label: 'Category' },
];

const formatCategory = (cat) => {
    if (props.categoryLabels?.[cat]) {
        return props.categoryLabels[cat];
    }
    return cat.replace(/_/g, ' ').replace(/\b\w/g, (l) => l.toUpperCase());
};

const activeChips = computed(() => {
    const chips = [];
    if (scope.value) {
        chips.push({ key: 'scope', label: 'Scope', value: scope.value === 'dual_org' ? 'Dual-Org' : 'Diocesan' });
    }
    if (category.value) {
        chips.push({ key: 'category', label: 'Category', value: formatCategory(category.value) });
    }
    if (origin.value) {
        chips.push({ key: 'origin', label: 'Source', value: origin.value === 'custom' ? 'Custom' : 'System' });
    }
    return chips;
});

const roleForm = useForm({
    common_name: '',
    scope: 'diocesan',
    category: 'administration',
    parent_office: '',
    canonical_name: '',
    canon_reference: '',
    typical_affiliated_org: '',
    aliases_text: '',
    description: '',
});

const openCreate = () => {
    editingRole.value = null;
    roleForm.reset();
    roleForm.clearErrors();
    showModal.value = true;
};

const openEdit = (role) => {
    editingRole.value = role;
    roleForm.common_name = role.common_name || '';
    roleForm.scope = role.scope || 'diocesan';
    roleForm.category = role.category || 'administration';
    roleForm.parent_office = role.parent_office || '';
    roleForm.canonical_name = role.canonical_name || '';
    roleForm.canon_reference = role.canon_reference || '';
    roleForm.typical_affiliated_org = role.typical_affiliated_org || '';
    roleForm.aliases_text = (role.aliases || []).join(', ');
    roleForm.description = role.description || '';
    roleForm.clearErrors();
    showModal.value = true;
};

const closeModal = () => {
    showModal.value = false;
    editingRole.value = null;
    roleForm.reset();
    roleForm.clearErrors();
};

const submitRole = () => {
    if (editingRole.value) {
        roleForm.put(route('roles.update', editingRole.value.id), {
            preserveScroll: true,
            onSuccess: () => closeModal(),
        });
    } else {
        roleForm.post(route('roles.store'), {
            preserveScroll: true,
            onSuccess: () => closeModal(),
        });
    }
};

const deleteRole = async (role) => {
    const ok = await confirmAction({
        title: 'Delete Custom Role',
        message: `Delete custom role "${role.common_name}"?`,
        confirmText: 'Delete Role',
    });
    if (ok) {
        router.delete(route('roles.destroy', role.id), { preserveScroll: true });
    }
};

const applyFilters = () => {
    router.get(
        route('roles.index'),
        {
            search: search.value || undefined,
            scope: scope.value || undefined,
            category: category.value || undefined,
            origin: origin.value || undefined,
            sort: sort.value && sort.value !== 'default' ? sort.value : undefined,
        },
        { preserveState: true, replace: true },
    );
};

watch(
    [search, scope, category, origin, sort],
    debounce(() => applyFilters(), 250),
);

const removeFilter = (key) => {
    if (key === 'scope') scope.value = '';
    if (key === 'category') category.value = '';
    if (key === 'origin') origin.value = '';
};

const clearFilters = () => {
    search.value = '';
    scope.value = '';
    category.value = '';
    origin.value = '';
    sort.value = 'default';
};

const scopeBadge = (s) => (s === 'dual_org' ? 'bg-amber-100 text-amber-800' : 'bg-indigo-100 text-indigo-800');
</script>

<template>
    <AppLayout title="Diocesan Roles Catalog">
        <template #header>
            <div class="flex flex-col justify-between gap-4 py-1 sm:flex-row sm:items-center">
                <div class="min-w-0">
                    <h2 class="text-2xl leading-tight font-bold tracking-tight text-slate-900">
                        Canonical Diocesan Roles
                    </h2>
                    <p class="mt-1 text-sm font-medium text-slate-600">
                        {{ counts.total }} total · {{ counts.diocesan }} Diocesan · {{ counts.dual_org }} Dual-Org ·
                        {{ counts.custom || 0 }} Custom
                    </p>
                </div>
                <div class="flex shrink-0 items-center sm:ml-auto sm:justify-end">
                    <PrimaryButton
                        v-if="userPermissions.canCreate"
                        type="button"
                        @click="openCreate"
                        class="min-h-[42px] whitespace-nowrap"
                    >
                        + New Custom Role
                    </PrimaryButton>
                </div>
            </div>
        </template>

        <div class="py-10 sm:py-12">
            <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
                <!-- Filters -->
                <div class="overflow-hidden rounded-xl border border-slate-300/80 bg-white p-6 shadow-sm">
                    <FilterBar
                        v-model="search"
                        v-model:sort="sort"
                        search-placeholder="Search role name, Latin name, or parent office..."
                        :sort-options="sortOptions"
                        :active-chips="activeChips"
                        :result-count="roles.length"
                        @remove-filter="removeFilter"
                        @clear-all="clearFilters"
                    >
                        <template #filters>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Scope</label>
                                <select
                                    v-model="scope"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">All Scopes</option>
                                    <option value="diocesan">Diocesan</option>
                                    <option value="dual_org">Dual-Org</option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">
                                    Category
                                </label>
                                <select
                                    v-model="category"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">All Categories</option>
                                    <option v-for="cat in categories" :key="cat" :value="cat">
                                        {{ formatCategory(cat) }}
                                    </option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Source</label>
                                <select
                                    v-model="origin"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">All Roles</option>
                                    <option value="system">System Catalog</option>
                                    <option value="custom">Custom (Jurisdiction)</option>
                                </select>
                            </div>
                        </template>
                    </FilterBar>
                </div>

                <!-- Table -->
                <div class="overflow-hidden rounded-xl border border-slate-300/80 bg-white shadow-sm">
                    <div class="divide-y divide-slate-200 md:hidden">
                        <div v-if="!roles.length" class="px-4 py-10 text-center text-sm text-slate-600">
                            No roles matched your filters.
                        </div>
                        <div v-for="role in roles" :key="`mobile-${role.id}`" class="space-y-2.5 p-4">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span
                                            v-if="role.importance_rank != null"
                                            class="inline-flex rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-semibold text-slate-700"
                                        >
                                            #{{ role.importance_rank }}
                                        </span>
                                        <span class="font-semibold text-slate-900">{{ role.common_name }}</span>
                                        <span
                                            v-if="!role.is_system"
                                            class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-800"
                                        >
                                            Custom
                                        </span>
                                    </div>
                                </div>
                                <span
                                    :class="[
                                        'inline-flex shrink-0 rounded-full px-2 py-0.5 text-[11px] font-medium',
                                        scopeBadge(role.scope),
                                    ]"
                                >
                                    {{ role.scope === 'dual_org' ? 'Dual-Org' : 'Diocesan' }}
                                </span>
                            </div>
                            <p v-if="role.description" class="text-xs break-words text-slate-600">
                                {{ role.description }}
                            </p>
                            <div class="space-y-1 text-xs text-slate-700">
                                <div v-if="role.parent_office">
                                    <span class="font-medium text-slate-600">Office:</span> {{ role.parent_office }}
                                </div>
                                <div v-if="role.canonical_name || role.canon_reference" class="break-words">
                                    <span v-if="role.canonical_name" class="italic">{{ role.canonical_name }}</span>
                                    <span v-if="role.canonical_name && role.canon_reference"> · </span>
                                    <span v-if="role.canon_reference" class="text-slate-600">{{
                                        role.canon_reference
                                    }}</span>
                                </div>
                                <div v-if="role.typical_affiliated_org" class="font-medium text-amber-800">
                                    {{ role.typical_affiliated_org }}
                                </div>
                                <div v-if="role.aliases?.length" class="break-words text-slate-600">
                                    <span class="font-medium text-slate-600">Aliases:</span>
                                    {{ role.aliases.join(', ') }}
                                </div>
                            </div>
                            <div class="flex items-center justify-end gap-2 pt-1">
                                <template v-if="!role.is_system">
                                    <button
                                        v-if="userPermissions.canUpdate"
                                        type="button"
                                        @click="openEdit(role)"
                                        class="inline-flex min-h-[34px] items-center rounded-lg border border-slate-300 bg-white px-3 text-xs font-semibold text-indigo-700 hover:bg-indigo-50"
                                    >
                                        Edit
                                    </button>
                                    <button
                                        v-if="userPermissions.canDelete"
                                        type="button"
                                        @click="deleteRole(role)"
                                        class="inline-flex min-h-[34px] items-center rounded-lg border border-red-200 bg-red-50 px-3 text-xs font-semibold text-red-700 hover:bg-red-100"
                                    >
                                        Delete
                                    </button>
                                </template>
                                <span
                                    v-else
                                    class="inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-500"
                                >
                                    System
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="hidden overflow-x-auto md:block">
                        <table class="min-w-full divide-y divide-slate-200">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th
                                        class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-600 uppercase"
                                    >
                                        Rank
                                    </th>
                                    <th
                                        class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-600 uppercase"
                                    >
                                        Common Name
                                    </th>
                                    <th
                                        class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-600 uppercase"
                                    >
                                        Scope / Office
                                    </th>
                                    <th
                                        class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-600 uppercase"
                                    >
                                        Canon / Latin
                                    </th>
                                    <th
                                        class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-600 uppercase"
                                    >
                                        Aliases &amp; Affiliated Org
                                    </th>
                                    <th
                                        class="px-4 py-3 text-right text-xs font-medium tracking-wider text-slate-600 uppercase"
                                    >
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 bg-white">
                                <tr v-for="role in roles" :key="role.id" class="hover:bg-slate-100/80">
                                    <td class="px-4 py-3 align-top text-xs font-semibold text-slate-600">
                                        {{ role.importance_rank ?? '—' }}
                                    </td>
                                    <td class="px-4 py-3 align-top">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-medium text-slate-900">{{ role.common_name }}</span>
                                            <span
                                                v-if="!role.is_system"
                                                class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-800"
                                            >
                                                Custom
                                            </span>
                                        </div>
                                        <div v-if="role.description" class="mt-0.5 text-xs text-slate-600">
                                            {{ role.description }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 align-top">
                                        <span
                                            :class="[
                                                'inline-flex rounded-full px-2 py-0.5 text-[11px] font-medium',
                                                scopeBadge(role.scope),
                                            ]"
                                        >
                                            {{ role.scope === 'dual_org' ? 'Dual-Org' : 'Diocesan' }}
                                        </span>
                                        <div class="mt-1 text-xs text-slate-700">{{ role.parent_office || '—' }}</div>
                                    </td>
                                    <td class="px-4 py-3 align-top text-xs text-slate-700">
                                        <div v-if="role.canonical_name" class="italic">{{ role.canonical_name }}</div>
                                        <div v-if="role.canon_reference" class="text-slate-600">
                                            {{ role.canon_reference }}
                                        </div>
                                        <span
                                            v-if="!role.canonical_name && !role.canon_reference"
                                            class="text-slate-500"
                                        >
                                            —
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 align-top text-xs text-slate-700">
                                        <div v-if="role.typical_affiliated_org" class="font-medium text-amber-800">
                                            {{ role.typical_affiliated_org }}
                                        </div>
                                        <div v-if="role.aliases?.length" class="mt-0.5">
                                            {{ role.aliases.join(', ') }}
                                        </div>
                                        <span
                                            v-if="!role.typical_affiliated_org && !role.aliases?.length"
                                            class="text-slate-500"
                                        >
                                            —
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-right align-top whitespace-nowrap">
                                        <template v-if="!role.is_system">
                                            <button
                                                v-if="userPermissions.canUpdate"
                                                type="button"
                                                @click="openEdit(role)"
                                                class="mr-3 text-xs font-semibold text-indigo-700 hover:text-indigo-800"
                                            >
                                                Edit
                                            </button>
                                            <button
                                                v-if="userPermissions.canDelete"
                                                type="button"
                                                @click="deleteRole(role)"
                                                class="text-xs font-semibold text-red-600 hover:text-red-800"
                                            >
                                                Delete
                                            </button>
                                        </template>
                                        <span v-else class="text-[11px] text-slate-500">System</span>
                                    </td>
                                </tr>
                                <tr v-if="!roles.length">
                                    <td colspan="6" class="px-4 py-10 text-center text-sm text-slate-600">
                                        No roles matched your filters.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Create / Edit Custom Role Modal -->
        <div
            v-if="showModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4"
            @click.self="closeModal"
        >
            <div class="max-h-[90vh] w-full max-w-xl overflow-y-auto rounded-xl bg-white p-6 shadow-xl">
                <div class="mb-4 flex items-center justify-between">
                    <h3 class="text-lg font-semibold text-slate-900">
                        {{ editingRole ? 'Edit Custom Role' : 'New Custom Role' }}
                    </h3>
                    <button type="button" @click="closeModal" class="text-slate-500 hover:text-gray-600">✕</button>
                </div>

                <form @submit.prevent="submitRole" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <InputLabel for="r_name" value="Role Name" />
                        <TextInput
                            id="r_name"
                            v-model="roleForm.common_name"
                            type="text"
                            class="mt-1 block w-full"
                            placeholder="e.g., Director of Synodality"
                            required
                        />
                        <InputError :message="roleForm.errors.common_name" class="mt-1" />
                    </div>

                    <div>
                        <InputLabel for="r_scope" value="Scope" />
                        <select
                            id="r_scope"
                            v-model="roleForm.scope"
                            class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option value="diocesan">Diocesan</option>
                            <option value="dual_org">Dual-Org</option>
                        </select>
                        <InputError :message="roleForm.errors.scope" class="mt-1" />
                    </div>

                    <div>
                        <InputLabel for="r_category" value="Category" />
                        <select
                            id="r_category"
                            v-model="roleForm.category"
                            class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option value="governance">Governance</option>
                            <option value="clergy_tribunal">Clergy &amp; Tribunal</option>
                            <option value="consultative">Consultative</option>
                            <option value="administration">Administration</option>
                            <option value="pastoral">Pastoral</option>
                            <option value="dual_org">Dual-Org</option>
                            <option value="national_usccb">USCCB (National)</option>
                            <option value="parish">Parish</option>
                            <option value="school">School</option>
                            <option value="religious_order">Religious Order</option>
                            <option value="seminary">Seminary</option>
                            <option value="catholic_charities">Catholic Charities</option>
                            <option value="sacred_site">Missions &amp; Shrines</option>
                            <option value="university">Catholic University</option>
                            <option value="healthcare">Catholic Healthcare</option>
                        </select>
                        <InputError :message="roleForm.errors.category" class="mt-1" />
                    </div>

                    <div>
                        <InputLabel for="r_office" value="Parent Office" />
                        <TextInput
                            id="r_office"
                            v-model="roleForm.parent_office"
                            type="text"
                            class="mt-1 block w-full"
                            placeholder="e.g., Diocesan Office"
                        />
                    </div>

                    <div>
                        <InputLabel for="r_affiliated" value="Typical Affiliated Org (Dual-Org)" />
                        <TextInput
                            id="r_affiliated"
                            v-model="roleForm.typical_affiliated_org"
                            type="text"
                            class="mt-1 block w-full"
                            placeholder="e.g., Catholic Foundation"
                        />
                    </div>

                    <div>
                        <InputLabel for="r_latin" value="Canonical / Latin Name" />
                        <TextInput
                            id="r_latin"
                            v-model="roleForm.canonical_name"
                            type="text"
                            class="mt-1 block w-full"
                        />
                    </div>

                    <div>
                        <InputLabel for="r_canon" value="Canon Reference" />
                        <TextInput
                            id="r_canon"
                            v-model="roleForm.canon_reference"
                            type="text"
                            class="mt-1 block w-full"
                            placeholder="e.g., c. 475"
                        />
                    </div>

                    <div class="sm:col-span-2">
                        <InputLabel for="r_aliases" value="Aliases (comma-separated)" />
                        <TextInput
                            id="r_aliases"
                            v-model="roleForm.aliases_text"
                            type="text"
                            class="mt-1 block w-full"
                            placeholder="Local title 1, Local title 2"
                        />
                    </div>

                    <div class="sm:col-span-2">
                        <InputLabel for="r_desc" value="Description" />
                        <textarea
                            id="r_desc"
                            v-model="roleForm.description"
                            rows="3"
                            class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        ></textarea>
                    </div>

                    <div class="mt-2 flex justify-end gap-2 border-t border-slate-200 pt-4 sm:col-span-2">
                        <SecondaryButton type="button" @click="closeModal">Cancel</SecondaryButton>
                        <PrimaryButton type="submit" :disabled="roleForm.processing">
                            {{ editingRole ? 'Save Changes' : 'Create Role' }}
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
