<script setup>
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FilterBar from '@/Components/FilterBar.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Pagination from '@/Components/Pagination.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import debounce from 'lodash/debounce';

const props = defineProps({
    jurisdictions: Object,
    regions: {
        type: Array,
        default: () => [],
    },
    states: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
    counts: {
        type: Object,
        default: () => ({ total: 0, archdiocese: 0, diocese: 0, archeparchy: 0, eparchy: 0 }),
    },
    userPermissions: {
        type: Object,
        default: () => ({ canUpdate: false }),
    },
});

const search = ref(typeof props.filters?.search === 'string' ? props.filters.search : '');
const region = ref(typeof props.filters?.region === 'string' ? props.filters.region : '');
const type = ref(typeof props.filters?.type === 'string' ? props.filters.type : '');
const state = ref(typeof props.filters?.state === 'string' ? props.filters.state : '');
const sort = ref(typeof props.filters?.sort === 'string' ? props.filters.sort : 'name_asc');
const editing = ref(null);

const sortOptions = [
    { value: 'name_asc', label: 'Name (A–Z)' },
    { value: 'name_desc', label: 'Name (Z–A)' },
    { value: 'state', label: 'State' },
    { value: 'region', label: 'USCCB Region' },
];

const activeChips = computed(() => {
    const chips = [];
    if (region.value) chips.push({ key: 'region', label: 'Region', value: region.value });
    if (type.value)
        chips.push({ key: 'type', label: 'Type', value: type.value.charAt(0).toUpperCase() + type.value.slice(1) });
    if (state.value) chips.push({ key: 'state', label: 'State', value: state.value });
    return chips;
});

const editForm = useForm({
    bishop: '',
    email: '',
    secondary_email: '',
    phone: '',
    secondary_phone: '',
    website: '',
    city: '',
    state: '',
    address: {
        street: '',
        street2: '',
        city: '',
        state: '',
        zip: '',
    },
});

const applyFilters = () => {
    router.get(
        route('jurisdictions.index'),
        {
            search: search.value || undefined,
            region: region.value || undefined,
            type: type.value || undefined,
            state: state.value || undefined,
            sort: sort.value && sort.value !== 'name_asc' ? sort.value : undefined,
        },
        { preserveState: true, replace: true },
    );
};

watch(
    [search, region, type, state, sort],
    debounce(() => applyFilters(), 250),
);

const removeFilter = (key) => {
    if (key === 'region') region.value = '';
    if (key === 'type') type.value = '';
    if (key === 'state') state.value = '';
};

const clearFilters = () => {
    search.value = '';
    region.value = '';
    type.value = '';
    state.value = '';
    sort.value = 'name_asc';
};

const openEdit = (j) => {
    editing.value = j;
    editForm.bishop = j.bishop || '';
    editForm.email = j.email || '';
    editForm.secondary_email = j.secondary_email || '';
    editForm.phone = j.phone || '';
    editForm.secondary_phone = j.secondary_phone || '';
    editForm.website = j.website || '';
    editForm.city = j.city || '';
    editForm.state = j.state || '';
    editForm.address = {
        street: j.address?.street || '',
        street2: j.address?.street2 || '',
        city: j.address?.city || j.city || '',
        state: j.address?.state || j.state || '',
        zip: j.address?.zip || '',
    };
};

const closeEdit = () => {
    editing.value = null;
    editForm.reset();
    editForm.clearErrors();
};

const submitEdit = () => {
    if (!editing.value) return;

    editForm.put(route('jurisdictions.update', editing.value.id), {
        preserveScroll: true,
        onSuccess: () => closeEdit(),
    });
};

const formatAddress = (j) => {
    const a = j.address;
    if (a && (a.street || a.zip)) {
        const line1 = [a.street, a.street2].filter(Boolean).join(', ');
        const line2 = [a.city || j.city, a.state || j.state, a.zip].filter(Boolean).join(' ');
        return [line1, line2].filter(Boolean).join(' · ');
    }
    return [j.city, j.state].filter(Boolean).join(', ');
};

const googleMapsUrl = (j) => {
    const a = j.address;
    const query = [a?.street, a?.street2, a?.city || j.city, a?.state || j.state, a?.zip].filter(Boolean).join(', ');
    if (!query) return null;
    return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(query)}`;
};

const typeBadge = (t) => {
    const map = {
        archdiocese: 'bg-purple-100 text-purple-800',
        diocese: 'bg-blue-100 text-blue-800',
        archeparchy: 'bg-amber-100 text-amber-800',
        eparchy: 'bg-emerald-100 text-emerald-800',
    };
    return map[t] || 'bg-slate-100 text-slate-800';
};
</script>

<template>
    <AppLayout title="Dioceses & Jurisdictions">
        <template #header>
            <div class="flex flex-col justify-between gap-4 py-1 sm:flex-row sm:items-center">
                <div class="min-w-0">
                    <h2 class="text-2xl leading-tight font-bold tracking-tight text-slate-900">
                        Dioceses, Archdioceses &amp; Eparchies
                    </h2>
                    <p class="mt-1 text-sm font-medium text-slate-600">
                        {{ counts.total }} total · {{ counts.archdiocese }} Archdioceses · {{ counts.diocese }} Dioceses
                        · {{ counts.archeparchy }} Archeparchies · {{ counts.eparchy }} Eparchies
                    </p>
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
                        search-placeholder="Search diocese, bishop, province, city, or state..."
                        :sort-options="sortOptions"
                        :active-chips="activeChips"
                        :result-count="jurisdictions.total"
                        @remove-filter="removeFilter"
                        @clear-all="clearFilters"
                    >
                        <template #filters>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">
                                    USCCB Region
                                </label>
                                <select
                                    v-model="region"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">All USCCB Regions</option>
                                    <option v-for="r in regions" :key="r" :value="r">{{ r }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Type</label>
                                <select
                                    v-model="type"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">All Types</option>
                                    <option value="archdiocese">Archdiocese</option>
                                    <option value="diocese">Diocese</option>
                                    <option value="archeparchy">Archeparchy</option>
                                    <option value="eparchy">Eparchy</option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">State</label>
                                <select
                                    v-model="state"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">All States</option>
                                    <option v-for="st in states" :key="st" :value="st">{{ st }}</option>
                                </select>
                            </div>
                        </template>
                    </FilterBar>
                </div>

                <!-- Table -->
                <div class="overflow-hidden rounded-xl border border-slate-300/80 bg-white shadow-sm">
                    <div class="divide-y divide-slate-200 md:hidden">
                        <div v-if="!jurisdictions.data.length" class="px-4 py-10 text-center text-sm text-slate-600">
                            No jurisdictions matched your filters.
                        </div>
                        <div v-for="j in jurisdictions.data" :key="`mobile-${j.id}`" class="space-y-2.5 p-4">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0 flex-1">
                                    <div class="font-semibold text-slate-900">{{ j.name }}</div>
                                    <div class="mt-1 flex flex-wrap items-center gap-2">
                                        <span
                                            :class="[
                                                'inline-flex rounded-full px-2 py-0.5 text-[11px] font-medium capitalize',
                                                typeBadge(j.type),
                                            ]"
                                        >
                                            {{ j.type }}
                                        </span>
                                        <span v-if="j.bishop" class="text-xs text-slate-600">{{ j.bishop }}</span>
                                    </div>
                                </div>
                                <button
                                    v-if="userPermissions.canUpdate"
                                    type="button"
                                    @click="openEdit(j)"
                                    class="inline-flex min-h-[34px] shrink-0 items-center rounded-lg border border-slate-300 bg-white px-3 text-xs font-semibold text-indigo-700 hover:bg-indigo-50"
                                >
                                    Edit
                                </button>
                            </div>
                            <div class="text-xs text-slate-600">{{ j.region || '—' }} · {{ j.province || '—' }}</div>
                            <div class="space-y-1 text-xs text-slate-700">
                                <div v-if="j.email" class="break-all">{{ j.email }}</div>
                                <div v-if="j.secondary_email" class="break-all text-slate-600">
                                    {{ j.secondary_email }}
                                </div>
                                <div v-if="j.phone">{{ j.phone }}</div>
                                <div v-if="j.secondary_phone" class="text-slate-600">{{ j.secondary_phone }}</div>
                                <a
                                    v-if="googleMapsUrl(j)"
                                    :href="googleMapsUrl(j)"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="block break-words text-indigo-700 hover:text-indigo-800 hover:underline"
                                >
                                    {{ formatAddress(j) }} ↗
                                </a>
                                <div v-else-if="formatAddress(j)" class="break-words">{{ formatAddress(j) }}</div>
                                <a
                                    v-if="j.website"
                                    :href="j.website"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="block break-all text-slate-600 hover:text-indigo-700"
                                >
                                    {{ j.website }}
                                </a>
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
                                        Jurisdiction
                                    </th>
                                    <th
                                        class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-600 uppercase"
                                    >
                                        Region / Province
                                    </th>
                                    <th
                                        class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-600 uppercase"
                                    >
                                        Emails
                                    </th>
                                    <th
                                        class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-600 uppercase"
                                    >
                                        Phones
                                    </th>
                                    <th
                                        class="px-4 py-3 text-left text-xs font-medium tracking-wider text-slate-600 uppercase"
                                    >
                                        Address
                                    </th>
                                    <th
                                        v-if="userPermissions.canUpdate"
                                        class="px-4 py-3 text-right text-xs font-medium tracking-wider text-slate-600 uppercase"
                                    >
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 bg-white">
                                <tr v-for="j in jurisdictions.data" :key="j.id" class="hover:bg-slate-100/80">
                                    <td class="px-4 py-3 align-top">
                                        <div class="font-medium text-slate-900">{{ j.name }}</div>
                                        <div class="mt-1 flex flex-wrap items-center gap-2">
                                            <span
                                                :class="[
                                                    'inline-flex rounded-full px-2 py-0.5 text-[11px] font-medium capitalize',
                                                    typeBadge(j.type),
                                                ]"
                                            >
                                                {{ j.type }}
                                            </span>
                                            <span v-if="j.bishop" class="text-xs text-slate-600">{{ j.bishop }}</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 align-top text-sm text-slate-700">
                                        <div class="font-medium">{{ j.region || '—' }}</div>
                                        <div class="text-xs text-slate-600">{{ j.province || '—' }}</div>
                                    </td>
                                    <td class="px-4 py-3 align-top text-xs text-slate-700">
                                        <div v-if="j.email">{{ j.email }}</div>
                                        <div v-if="j.secondary_email" class="mt-0.5 text-slate-600">
                                            {{ j.secondary_email }}
                                        </div>
                                        <span v-if="!j.email && !j.secondary_email" class="text-slate-500">—</span>
                                    </td>
                                    <td class="px-4 py-3 align-top text-xs whitespace-nowrap text-slate-700">
                                        <div v-if="j.phone">{{ j.phone }}</div>
                                        <div v-if="j.secondary_phone" class="mt-0.5 text-slate-600">
                                            {{ j.secondary_phone }}
                                        </div>
                                        <span v-if="!j.phone && !j.secondary_phone" class="text-slate-500">—</span>
                                    </td>
                                    <td class="px-4 py-3 align-top text-xs text-slate-700">
                                        <a
                                            v-if="googleMapsUrl(j)"
                                            :href="googleMapsUrl(j)"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="text-indigo-700 hover:text-indigo-800 hover:underline"
                                        >
                                            {{ formatAddress(j) }} ↗
                                        </a>
                                        <div v-else>{{ formatAddress(j) }}</div>
                                        <a
                                            v-if="j.website"
                                            :href="j.website"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="mt-0.5 block text-slate-600 hover:text-indigo-700"
                                        >
                                            {{ j.website }}
                                        </a>
                                    </td>
                                    <td v-if="userPermissions.canUpdate" class="px-4 py-3 text-right align-top">
                                        <button
                                            type="button"
                                            @click="openEdit(j)"
                                            class="text-xs font-semibold text-indigo-700 hover:text-indigo-800"
                                        >
                                            Edit
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="!jurisdictions.data.length">
                                    <td
                                        :colspan="userPermissions.canUpdate ? 6 : 5"
                                        class="px-4 py-10 text-center text-sm text-slate-600"
                                    >
                                        No jurisdictions matched your filters.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="px-4 pb-4 sm:px-6">
                        <Pagination :paginator="jurisdictions" />
                    </div>
                </div>
            </div>
        </div>

        <!-- Edit Modal -->
        <div
            v-if="editing"
            class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4"
            @click.self="closeEdit"
        >
            <div class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl bg-white p-6 shadow-xl">
                <div class="mb-4 flex items-start justify-between">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-900">{{ editing.name }}</h3>
                        <p class="text-xs text-slate-600">{{ editing.region }} · {{ editing.province }}</p>
                    </div>
                    <button type="button" @click="closeEdit" class="text-slate-500 hover:text-gray-600">✕</button>
                </div>

                <form @submit.prevent="submitEdit" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <InputLabel for="j_bishop" value="Bishop / Ordinary" />
                        <TextInput id="j_bishop" v-model="editForm.bishop" type="text" class="mt-1 block w-full" />
                        <InputError :message="editForm.errors.bishop" class="mt-1" />
                    </div>

                    <div>
                        <InputLabel for="j_email" value="Primary Email" />
                        <TextInput id="j_email" v-model="editForm.email" type="email" class="mt-1 block w-full" />
                        <InputError :message="editForm.errors.email" class="mt-1" />
                    </div>
                    <div>
                        <InputLabel for="j_secondary_email" value="Secondary Email" />
                        <TextInput
                            id="j_secondary_email"
                            v-model="editForm.secondary_email"
                            type="email"
                            class="mt-1 block w-full"
                        />
                        <InputError :message="editForm.errors.secondary_email" class="mt-1" />
                    </div>

                    <div>
                        <InputLabel for="j_phone" value="Primary Phone" />
                        <TextInput id="j_phone" v-model="editForm.phone" type="tel" class="mt-1 block w-full" />
                        <InputError :message="editForm.errors.phone" class="mt-1" />
                    </div>
                    <div>
                        <InputLabel for="j_secondary_phone" value="Secondary Phone" />
                        <TextInput
                            id="j_secondary_phone"
                            v-model="editForm.secondary_phone"
                            type="tel"
                            class="mt-1 block w-full"
                        />
                        <InputError :message="editForm.errors.secondary_phone" class="mt-1" />
                    </div>

                    <div class="sm:col-span-2">
                        <InputLabel for="j_website" value="Website" />
                        <TextInput
                            id="j_website"
                            v-model="editForm.website"
                            type="url"
                            placeholder="https://..."
                            class="mt-1 block w-full"
                        />
                        <InputError :message="editForm.errors.website" class="mt-1" />
                    </div>

                    <div class="border-t border-slate-200 pt-3 sm:col-span-2">
                        <h4 class="text-xs font-semibold tracking-wider text-slate-600 uppercase">Mailing Address</h4>
                    </div>

                    <div class="sm:col-span-2">
                        <InputLabel for="j_street" value="Street Address" />
                        <TextInput
                            id="j_street"
                            v-model="editForm.address.street"
                            type="text"
                            class="mt-1 block w-full"
                        />
                    </div>
                    <div class="sm:col-span-2">
                        <InputLabel for="j_street2" value="Suite / PO Box" />
                        <TextInput
                            id="j_street2"
                            v-model="editForm.address.street2"
                            type="text"
                            class="mt-1 block w-full"
                        />
                    </div>
                    <div>
                        <InputLabel for="j_city" value="City" />
                        <TextInput
                            id="j_city"
                            v-model="editForm.address.city"
                            @input="editForm.city = editForm.address.city"
                            type="text"
                            class="mt-1 block w-full"
                        />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <InputLabel for="j_state" value="State" />
                            <TextInput
                                id="j_state"
                                v-model="editForm.address.state"
                                @input="editForm.state = editForm.address.state"
                                type="text"
                                class="mt-1 block w-full"
                            />
                        </div>
                        <div>
                            <InputLabel for="j_zip" value="ZIP" />
                            <TextInput
                                id="j_zip"
                                v-model="editForm.address.zip"
                                type="text"
                                class="mt-1 block w-full"
                            />
                        </div>
                    </div>

                    <div class="mt-2 flex justify-end gap-2 border-t border-slate-200 pt-4 sm:col-span-2">
                        <SecondaryButton type="button" @click="closeEdit">Cancel</SecondaryButton>
                        <PrimaryButton type="submit" :disabled="editForm.processing">Save Changes</PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
