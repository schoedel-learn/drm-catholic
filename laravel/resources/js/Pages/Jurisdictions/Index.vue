<script setup>
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';

const props = defineProps({
    jurisdictions: Object,
    regions: {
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

const search = ref(props.filters.search || '');
const region = ref(props.filters.region || '');
const type = ref(props.filters.type || '');
const editing = ref(null);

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
        },
        { preserveState: true, replace: true },
    );
};

const clearFilters = () => {
    search.value = '';
    region.value = '';
    type.value = '';
    applyFilters();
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
    return map[t] || 'bg-gray-100 text-gray-800';
};
</script>

<template>
    <AppLayout title="Dioceses & Jurisdictions">
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="text-xl leading-tight font-semibold text-gray-800">
                        Dioceses, Archdioceses &amp; Eparchies
                    </h2>
                    <p class="mt-0.5 text-sm text-gray-500">
                        {{ counts.total }} total · {{ counts.archdiocese }} Archdioceses · {{ counts.diocese }} Dioceses
                        · {{ counts.archeparchy }} Archeparchies · {{ counts.eparchy }} Eparchies
                    </p>
                </div>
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
                                placeholder="Search diocese, bishop, province, city, or state..."
                            />
                        </div>
                        <div class="md:col-span-3">
                            <select
                                v-model="region"
                                @change="applyFilters"
                                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                            >
                                <option value="">All USCCB Regions</option>
                                <option v-for="r in regions" :key="r" :value="r">{{ r }}</option>
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <select
                                v-model="type"
                                @change="applyFilters"
                                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                            >
                                <option value="">All Types</option>
                                <option value="archdiocese">Archdiocese</option>
                                <option value="diocese">Diocese</option>
                                <option value="archeparchy">Archeparchy</option>
                                <option value="eparchy">Eparchy</option>
                            </select>
                        </div>
                        <div class="flex items-center gap-2 md:col-span-2">
                            <PrimaryButton type="submit" class="w-full justify-center">Filter</PrimaryButton>
                            <button
                                v-if="search || region || type"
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
                                        Jurisdiction
                                    </th>
                                    <th class="px-4 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                        Region / Province
                                    </th>
                                    <th class="px-4 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                        Emails
                                    </th>
                                    <th class="px-4 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                        Phones
                                    </th>
                                    <th class="px-4 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase">
                                        Address
                                    </th>
                                    <th v-if="userPermissions.canUpdate" class="px-4 py-3 text-right text-xs font-medium tracking-wider text-gray-500 uppercase">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 bg-white">
                                <tr v-for="j in jurisdictions.data" :key="j.id" class="hover:bg-gray-50">
                                    <td class="px-4 py-3 align-top">
                                        <div class="font-medium text-gray-900">{{ j.name }}</div>
                                        <div class="mt-1 flex flex-wrap items-center gap-2">
                                            <span
                                                :class="[
                                                    'inline-flex rounded-full px-2 py-0.5 text-[11px] font-medium capitalize',
                                                    typeBadge(j.type),
                                                ]"
                                            >
                                                {{ j.type }}
                                            </span>
                                            <span v-if="j.bishop" class="text-xs text-gray-500">{{ j.bishop }}</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 align-top text-sm text-gray-700">
                                        <div class="font-medium">{{ j.region || '—' }}</div>
                                        <div class="text-xs text-gray-500">{{ j.province || '—' }}</div>
                                    </td>
                                    <td class="px-4 py-3 align-top text-xs text-gray-700">
                                        <div v-if="j.email">{{ j.email }}</div>
                                        <div v-if="j.secondary_email" class="mt-0.5 text-gray-500">
                                            {{ j.secondary_email }}
                                        </div>
                                        <span v-if="!j.email && !j.secondary_email" class="text-gray-400">—</span>
                                    </td>
                                    <td class="px-4 py-3 align-top text-xs text-gray-700 whitespace-nowrap">
                                        <div v-if="j.phone">{{ j.phone }}</div>
                                        <div v-if="j.secondary_phone" class="mt-0.5 text-gray-500">
                                            {{ j.secondary_phone }}
                                        </div>
                                        <span v-if="!j.phone && !j.secondary_phone" class="text-gray-400">—</span>
                                    </td>
                                    <td class="px-4 py-3 align-top text-xs text-gray-700">
                                        <a
                                            v-if="googleMapsUrl(j)"
                                            :href="googleMapsUrl(j)"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="text-indigo-600 hover:text-indigo-800 hover:underline"
                                        >
                                            {{ formatAddress(j) }} ↗
                                        </a>
                                        <div v-else>{{ formatAddress(j) }}</div>
                                        <a
                                            v-if="j.website"
                                            :href="j.website"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="mt-0.5 block text-gray-500 hover:text-indigo-700"
                                        >
                                            {{ j.website }}
                                        </a>
                                    </td>
                                    <td v-if="userPermissions.canUpdate" class="px-4 py-3 text-right align-top">
                                        <button
                                            type="button"
                                            @click="openEdit(j)"
                                            class="text-xs font-semibold text-indigo-600 hover:text-indigo-800"
                                        >
                                            Edit
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="!jurisdictions.data.length">
                                    <td :colspan="userPermissions.canUpdate ? 6 : 5" class="px-4 py-10 text-center text-sm text-gray-500">
                                        No jurisdictions matched your filters.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div
                        v-if="jurisdictions.links?.length > 3"
                        class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-200 px-4 py-3"
                    >
                        <div class="text-xs text-gray-500">
                            Showing {{ jurisdictions.from }}–{{ jurisdictions.to }} of {{ jurisdictions.total }}
                        </div>
                        <div class="flex flex-wrap gap-1">
                            <template v-for="(link, idx) in jurisdictions.links" :key="idx">
                                <Link
                                    v-if="link.url"
                                    :href="link.url"
                                    preserve-state
                                    v-html="link.label"
                                    :class="[
                                        'rounded px-2.5 py-1 text-xs',
                                        link.active
                                            ? 'bg-indigo-600 font-semibold text-white'
                                            : 'border border-gray-200 text-gray-700 hover:bg-gray-50',
                                    ]"
                                />
                                <span
                                    v-else
                                    v-html="link.label"
                                    class="rounded border border-gray-100 px-2.5 py-1 text-xs text-gray-400"
                                />
                            </template>
                        </div>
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
                        <h3 class="text-lg font-semibold text-gray-900">{{ editing.name }}</h3>
                        <p class="text-xs text-gray-500">{{ editing.region }} · {{ editing.province }}</p>
                    </div>
                    <button type="button" @click="closeEdit" class="text-gray-400 hover:text-gray-600">✕</button>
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

                    <div class="sm:col-span-2 border-t border-gray-100 pt-3">
                        <h4 class="text-xs font-semibold tracking-wider text-gray-500 uppercase">Mailing Address</h4>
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

                    <div class="sm:col-span-2 mt-2 flex justify-end gap-2 border-t border-gray-100 pt-4">
                        <SecondaryButton type="button" @click="closeEdit">Cancel</SecondaryButton>
                        <PrimaryButton type="submit" :disabled="editForm.processing">Save Changes</PrimaryButton>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
