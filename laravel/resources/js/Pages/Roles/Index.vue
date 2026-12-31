<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';

const props = defineProps({
    roles: {
        type: Array,
        default: () => [],
    },
    filters: {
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

const search = ref(props.filters.search || '');
const scope = ref(props.filters.scope || '');
const category = ref(props.filters.category || '');
const showModal = ref(false);
const editingRole = ref(null);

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

const deleteRole = (role) => {
    if (confirm(`Delete custom role "${role.common_name}"?`)) {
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
        },
        { preserveState: true, replace: true },
    );
};

const clearFilters = () => {
    search.value = '';
    scope.value = '';
    category.value = '';
    applyFilters();
};

const scopeBadge = (s) =>
    s === 'dual_org' ? 'bg-amber-100 text-amber-800' : 'bg-indigo-100 text-indigo-800';
</script>

<template>
    <AppLayout title="Diocesan Roles Catalog">
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="text-xl leading-tight font-semibold text-gray-800">Canonical Diocesan Roles</h2>
                    <p class="mt-0.5 text-sm text-gray-500">
                        {{ counts.total }} total · {{ counts.diocesan }} Diocesan · {{ counts.dual_org }} Dual-Org ·
                        {{ counts.custom || 0 }} Custom
                    </p>
                </div>
                <PrimaryButton v-if="userPermissions.canCreate" type="button" @click="openCreate">
                    + New Custom Role
                </PrimaryButton>
            </div>
        </template>

        <div class="py-10">
            <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                <!-- Filters -->
                <div class="rounded-lg bg-white p-4 shadow-sm">
                    <form @submit.prevent="applyFilters" class="grid grid-cols-1 gap-3 md:grid-cols-12">
                        <div class="md:col-span-5">
                            <TextInput
                                v-model="search"
                                type="text"
                                class="block w-full"
                                placeholder="Search role name, Latin name, or parent office..."
                            />
                        </div>
                        <div class="md:col-span-2">
                            <select
                                v-model="scope"
                                @change="applyFilters"
                                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                            >
                                <option value="">All Scopes</option>
                                <option value="diocesan">Diocesan</option>
                                <option value="dual_org">Dual-Org</option>
                            </select>
                        </div>
                        <div class="md:col-span-3">
                            <select
                                v-model="category"
                                @change="applyFilters"
                                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                            >
                                <option value="">All Categories</option>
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
                        </div>
                        <div class="flex items-center gap-2 md:col-span-2">
                            <PrimaryButton type="submit" class="w-full justify-center">Filter</PrimaryButton>
                            <button
                                v-if="search || scope || category"
                                type="button"
                                @click="clearFilters"
                                class="text-xs text-gray-500 hover:text-gray-800"
                            >
                                Clear
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Table -->
                <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                        Rank
                                    </th>
                                    <th class="px-4 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                        Common Name
                                    </th>
                                    <th class="px-4 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                        Scope / Office
                                    </th>
                                    <th class="px-4 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                        Canon / Latin
                                    </th>
                                    <th class="px-4 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                        Aliases &amp; Affiliated Org
                                    </th>
                                    <th class="px-4 py-3 text-right text-xs font-medium tracking-wider text-gray-500 uppercase">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 bg-white">
                                <tr v-for="role in roles" :key="role.id" class="hover:bg-gray-50">
                                    <td class="px-4 py-3 align-top text-xs font-semibold text-gray-500">
                                        {{ role.importance_rank ?? '—' }}
                                    </td>
                                    <td class="px-4 py-3 align-top">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-medium text-gray-900">{{ role.common_name }}</span>
                                            <span
                                                v-if="!role.is_system"
                                                class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-800"
                                            >
                                                Custom
                                            </span>
                                        </div>
                                        <div v-if="role.description" class="mt-0.5 text-xs text-gray-500">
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
                                        <div class="mt-1 text-xs text-gray-600">{{ role.parent_office || '—' }}</div>
                                    </td>
                                    <td class="px-4 py-3 align-top text-xs text-gray-700">
                                        <div v-if="role.canonical_name" class="italic">{{ role.canonical_name }}</div>
                                        <div v-if="role.canon_reference" class="text-gray-500">
                                            {{ role.canon_reference }}
                                        </div>
                                        <span v-if="!role.canonical_name && !role.canon_reference" class="text-gray-400">
                                            —
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 align-top text-xs text-gray-600">
                                        <div v-if="role.typical_affiliated_org" class="font-medium text-amber-800">
                                            {{ role.typical_affiliated_org }}
                                        </div>
                                        <div v-if="role.aliases?.length" class="mt-0.5">
                                            {{ role.aliases.join(', ') }}
                                        </div>
                                        <span
                                            v-if="!role.typical_affiliated_org && !role.aliases?.length"
                                            class="text-gray-400"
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
                                                class="mr-3 text-xs font-semibold text-indigo-600 hover:text-indigo-800"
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
                                        <span v-else class="text-[11px] text-gray-400">System</span>
                                    </td>
                                </tr>
                                <tr v-if="!roles.length">
                                    <td colspan="6" class="px-4 py-10 text-center text-sm text-gray-500">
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
                    <h3 class="text-lg font-semibold text-gray-900">
                        {{ editingRole ? 'Edit Custom Role' : 'New Custom Role' }}
                    </h3>
                    <button type="button" @click="closeModal" class="text-gray-400 hover:text-gray-600">✕</button>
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
                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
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
                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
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
                            placeholder="e.g., Chancery"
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
                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        ></textarea>
                    </div>

                    <div class="sm:col-span-2 mt-2 flex justify-end gap-2 border-t border-gray-100 pt-4">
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
