<script setup>
import { computed, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import AsyncContactPicker from '@/Components/AsyncContactPicker.vue';
import Pagination from '@/Components/Pagination.vue';
import { formatUsDate, todayIsoLocal } from '@/utils/dates';
import { confirmAction } from '@/composables/useConfirm';

const props = defineProps({
    tab: {
        type: String,
        default: 'programs',
    },
    programs: {
        type: Array,
        default: () => [],
    },
    certifications: Object,
    certCounts: {
        type: Object,
        default: () => ({ total: 0, active: 0, expiring_soon: 0, expired: 0 }),
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
    typeOptions: {
        type: Array,
        default: () => [],
    },
    userPermissions: {
        type: Object,
        default: () => ({ canCreate: false, canUpdate: false, canDelete: false }),
    },
});

const search = ref(typeof props.filters?.search === 'string' ? props.filters.search : '');
const type = ref(typeof props.filters?.type === 'string' ? props.filters.type : '');
const certStatus = ref(typeof props.filters?.cert_status === 'string' ? props.filters.cert_status : 'all');
const showCreateProgram = ref(false);
const showAwardCert = ref(false);

const certExportUrl = computed(() => {
    const params = new URLSearchParams();
    if (search.value) params.set('search', search.value);
    if (certStatus.value && certStatus.value !== 'all') params.set('cert_status', certStatus.value);
    const qs = params.toString();
    return qs ? `${route('formation.certifications.export')}?${qs}` : route('formation.certifications.export');
});

const programForm = useForm({
    title: '',
    code: '',
    type: 'certification_program',
    category: '',
    description: '',
    credit_hours: '',
    validity_months: 36,
    grants_certification_name: '',
    default_location: '',
    sponsoring_office: '',
    is_active: true,
});

const certForm = useForm({
    contact_id: '',
    formation_program_id: '',
    name: '',
    category: '',
    issuing_body: '',
    certificate_number: '',
    issued_at: todayIsoLocal(),
    expires_at: '',
    credit_hours: '',
    notes: '',
});

const switchTab = (nextTab) => {
    router.get(
        route('formation.index'),
        {
            tab: nextTab,
            search: search.value || undefined,
            type: nextTab === 'programs' && type.value ? type.value : undefined,
            cert_status: nextTab === 'certifications' && certStatus.value !== 'all' ? certStatus.value : undefined,
        },
        { preserveState: true, replace: true },
    );
};

const applyFilters = () => switchTab(props.tab);

const setCertStatus = (next) => {
    certStatus.value = next;
    switchTab('certifications');
};

const onSelectProgramForCert = () => {
    const selected = props.programs.find((p) => p.id === certForm.formation_program_id);
    if (!selected) return;
    if (!certForm.name) certForm.name = selected.grants_certification_name || selected.title;
    if (!certForm.category && selected.category) certForm.category = selected.category;
    if (!certForm.issuing_body && selected.sponsoring_office) certForm.issuing_body = selected.sponsoring_office;
    if (!certForm.credit_hours && selected.credit_hours) certForm.credit_hours = selected.credit_hours;
    if (selected.validity_months && certForm.issued_at) {
        const d = new Date(certForm.issued_at + 'T00:00:00');
        d.setMonth(d.getMonth() + Number(selected.validity_months));
        certForm.expires_at = d.toISOString().slice(0, 10);
    }
};

const submitProgram = () => {
    programForm.post(route('formation.store'), {
        onSuccess: () => {
            programForm.reset();
            showCreateProgram.value = false;
        },
    });
};

const submitCertification = () => {
    certForm.post(route('formation.certifications.store'), {
        preserveScroll: true,
        onSuccess: () => {
            certForm.reset(
                'contact_id',
                'formation_program_id',
                'name',
                'category',
                'issuing_body',
                'certificate_number',
                'expires_at',
                'credit_hours',
                'notes',
            );
            showAwardCert.value = false;
        },
    });
};

const statusBadge = (status) => {
    const map = {
        active: { label: 'Active', cls: 'bg-emerald-100 text-emerald-800' },
        expiring_soon: { label: 'Expiring Soon', cls: 'bg-amber-100 text-amber-800' },
        expired: { label: 'Expired', cls: 'bg-red-100 text-red-800' },
        pending_renewal: { label: 'Pending Renewal', cls: 'bg-blue-100 text-blue-800' },
        revoked: { label: 'Revoked', cls: 'bg-slate-200 text-slate-700' },
    };
    return map[status] || { label: status, cls: 'bg-slate-100 text-slate-700' };
};

const revokeCert = async (cert) => {
    const ok = await confirmAction({
        title: 'Revoke Certification',
        message: `Revoke "${cert.name}" for ${cert.contact?.name || 'this contact'}?`,
        confirmText: 'Revoke',
    });
    if (ok) {
        router.patch(
            route('formation.certifications.update', cert.id),
            { status: 'revoked' },
            { preserveScroll: true },
        );
    }
};

const deleteCert = async (cert) => {
    const ok = await confirmAction({
        title: 'Delete Certification',
        message: `Permanently delete "${cert.name}"?`,
        confirmText: 'Delete',
    });
    if (ok) {
        router.delete(route('formation.certifications.destroy', cert.id), { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout title="Formation & Certifications">
        <template #header>
            <div class="flex flex-col justify-between gap-4 py-1 sm:flex-row sm:items-center">
                <div class="min-w-0">
                    <h2 class="text-2xl leading-tight font-bold tracking-tight text-slate-900">
                        Formation &amp; Certifications
                    </h2>
                    <p class="mt-1 text-sm font-medium text-slate-600">
                        Track diocesan courses, workshops, continuing education credits, and staff/volunteer
                        certifications.
                    </p>
                </div>
                <div class="flex shrink-0 flex-wrap items-center gap-2 sm:ml-auto sm:justify-end">
                    <button
                        v-if="userPermissions.canCreate && tab === 'certifications'"
                        type="button"
                        @click="showAwardCert = !showAwardCert"
                        class="inline-flex min-h-[42px] items-center rounded-lg bg-indigo-700 px-4 py-2.5 text-xs font-semibold tracking-wider whitespace-nowrap text-white uppercase shadow-sm transition hover:bg-indigo-800"
                    >
                        {{ showAwardCert ? 'Cancel' : '+ Award Certification' }}
                    </button>
                    <button
                        v-else-if="userPermissions.canCreate"
                        type="button"
                        @click="showCreateProgram = !showCreateProgram"
                        class="inline-flex min-h-[42px] items-center rounded-lg bg-indigo-700 px-4 py-2.5 text-xs font-semibold tracking-wider whitespace-nowrap text-white uppercase shadow-sm transition hover:bg-indigo-800"
                    >
                        {{ showCreateProgram ? 'Cancel' : '+ New Program' }}
                    </button>
                </div>
            </div>
        </template>

        <div class="py-10 sm:py-12">
            <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
                <!-- Tab Switcher + Quick Cert KPIs -->
                <div
                    class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-300/80 bg-white p-4 shadow-sm"
                >
                    <div class="flex gap-2">
                        <button
                            type="button"
                            @click="switchTab('programs')"
                            :class="[
                                'rounded-lg px-4 py-2 text-xs font-semibold transition',
                                tab === 'programs'
                                    ? 'bg-indigo-700 text-white'
                                    : 'bg-slate-100 text-slate-700 hover:bg-slate-200',
                            ]"
                        >
                            Programs &amp; Courses ({{ programs.length }})
                        </button>
                        <button
                            type="button"
                            @click="switchTab('certifications')"
                            :class="[
                                'inline-flex items-center gap-1.5 rounded-lg px-4 py-2 text-xs font-semibold transition',
                                tab === 'certifications'
                                    ? 'bg-indigo-700 text-white'
                                    : 'bg-slate-100 text-slate-700 hover:bg-slate-200',
                            ]"
                        >
                            <span>Certifications Registry ({{ certCounts.total }})</span>
                            <span
                                v-if="certCounts.expiring_soon > 0"
                                :class="[
                                    'rounded-full px-1.5 py-0.5 text-[10px] font-bold tabular-nums',
                                    tab === 'certifications'
                                        ? 'bg-amber-300 text-amber-950'
                                        : 'bg-amber-100 text-amber-800',
                                ]"
                            >
                                {{ certCounts.expiring_soon }} soon
                            </span>
                        </button>
                    </div>

                    <a
                        v-if="tab === 'certifications'"
                        :href="certExportUrl"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 shadow-sm hover:bg-slate-50"
                    >
                        Export CSV
                    </a>
                </div>

                <!-- Create Program Form -->
                <form
                    v-if="showCreateProgram && tab === 'programs'"
                    @submit.prevent="submitProgram"
                    class="grid grid-cols-1 gap-4 rounded-xl border border-indigo-200 bg-white p-6 shadow-sm sm:grid-cols-2 lg:grid-cols-3"
                >
                    <h3 class="text-base font-semibold text-slate-900 sm:col-span-2 lg:col-span-3">
                        Create Course, Workshop, or Certification Program
                    </h3>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Title *</label>
                        <input
                            v-model="programForm.title"
                            type="text"
                            required
                            placeholder="e.g., Basic Catechist Certification"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Code</label>
                        <input
                            v-model="programForm.code"
                            type="text"
                            placeholder="e.g., CAT-101"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Type *</label>
                        <select
                            v-model="programForm.type"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option v-for="opt in typeOptions" :key="opt.value" :value="opt.value">
                                {{ opt.label }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Category</label>
                        <input
                            v-model="programForm.category"
                            type="text"
                            placeholder="e.g., Catechesis, Safe Environment"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                            >Sponsoring Office</label
                        >
                        <input
                            v-model="programForm.sponsoring_office"
                            type="text"
                            placeholder="e.g., Office of Catholic Schools"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                            >Credit / CEU Hours</label
                        >
                        <input
                            v-model="programForm.credit_hours"
                            type="number"
                            step="0.25"
                            min="0"
                            placeholder="e.g., 12"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                            >Validity (Months)</label
                        >
                        <input
                            v-model="programForm.validity_months"
                            type="number"
                            min="1"
                            placeholder="e.g., 36"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                            >Certificate Granted</label
                        >
                        <input
                            v-model="programForm.grants_certification_name"
                            type="text"
                            placeholder="e.g., Basic Catechist Certificate"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div class="sm:col-span-2 lg:col-span-3">
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Description</label>
                        <textarea
                            v-model="programForm.description"
                            rows="2"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div class="flex justify-end gap-2 sm:col-span-2 lg:col-span-3">
                        <button
                            type="button"
                            @click="showCreateProgram = false"
                            class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="programForm.processing"
                            class="rounded-lg bg-indigo-700 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-800"
                        >
                            Create Program
                        </button>
                    </div>
                </form>

                <!-- Award Certification Form -->
                <form
                    v-if="showAwardCert && tab === 'certifications'"
                    @submit.prevent="submitCertification"
                    class="grid grid-cols-1 gap-4 rounded-xl border border-indigo-200 bg-white p-6 shadow-sm sm:grid-cols-2 lg:grid-cols-3"
                >
                    <h3 class="text-base font-semibold text-slate-900 sm:col-span-2 lg:col-span-3">
                        Award / Record Certification
                    </h3>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Contact *</label>
                        <AsyncContactPicker
                            v-model="certForm.contact_id"
                            required
                            placeholder="Search employee or volunteer..."
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                            >Linked Program (Optional)</label
                        >
                        <select
                            v-model="certForm.formation_program_id"
                            @change="onSelectProgramForCert"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option value="">External / Manual entry</option>
                            <option v-for="p in programs" :key="p.id" :value="p.id">{{ p.title }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                            >Certification Name *</label
                        >
                        <input
                            v-model="certForm.name"
                            type="text"
                            required
                            placeholder="e.g., Basic Catechist Certificate"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Issued Date *</label>
                        <input
                            v-model="certForm.issued_at"
                            type="date"
                            required
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Expiration Date</label>
                        <input
                            v-model="certForm.expires_at"
                            type="date"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Certificate #</label>
                        <input
                            v-model="certForm.certificate_number"
                            type="text"
                            placeholder="Optional ID"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                            >Credit / CEU Hours</label
                        >
                        <input
                            v-model="certForm.credit_hours"
                            type="number"
                            step="0.25"
                            min="0"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div class="flex items-end justify-end gap-2 sm:col-span-2">
                        <button
                            type="button"
                            @click="showAwardCert = false"
                            class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="certForm.processing"
                            class="rounded-lg bg-indigo-700 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-800"
                        >
                            Issue Certification
                        </button>
                    </div>
                </form>

                <!-- PROGRAMS TAB -->
                <template v-if="tab === 'programs'">
                    <form
                        @submit.prevent="applyFilters"
                        class="flex flex-col gap-3 rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm sm:flex-row sm:items-center"
                    >
                        <input
                            v-model="search"
                            type="search"
                            placeholder="Search courses, codes, or certificates..."
                            class="min-w-0 flex-1 rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                        <select
                            v-model="type"
                            @change="applyFilters"
                            class="rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option value="">All Program Types</option>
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

                    <div v-if="programs.length" class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        <Link
                            v-for="p in programs"
                            :key="p.id"
                            :href="route('formation.show', p.id)"
                            class="group flex flex-col justify-between rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-400 hover:shadow-md"
                        >
                            <div>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span
                                        class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-[11px] font-semibold text-indigo-800"
                                    >
                                        {{ p.type_label }}
                                    </span>
                                    <span v-if="p.code" class="font-mono text-xs font-semibold text-slate-500">
                                        {{ p.code }}
                                    </span>
                                </div>
                                <h3 class="mt-3 text-base font-bold text-slate-900 group-hover:text-indigo-700">
                                    {{ p.title }}
                                </h3>
                                <p v-if="p.description" class="mt-1.5 line-clamp-2 text-sm text-slate-600">
                                    {{ p.description }}
                                </p>
                                <div class="mt-3 flex flex-wrap gap-2 text-xs text-slate-600">
                                    <span v-if="p.credit_hours" class="rounded bg-slate-100 px-2 py-0.5 font-medium">
                                        {{ p.credit_hours }} CEU hrs
                                    </span>
                                    <span v-if="p.validity_months" class="rounded bg-slate-100 px-2 py-0.5 font-medium">
                                        Valid {{ p.validity_months }} mo
                                    </span>
                                </div>
                            </div>
                            <div
                                class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3 text-xs font-medium text-slate-600"
                            >
                                <span>{{ p.sessions_count }} sessions · {{ p.enrollments_count }} enrolled</span>
                                <span class="text-indigo-700 group-hover:underline">Manage →</span>
                            </div>
                        </Link>
                    </div>
                    <div
                        v-else
                        class="rounded-xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center"
                    >
                        <p class="text-sm font-medium text-slate-700">No formation programs found.</p>
                    </div>
                </template>

                <!-- CERTIFICATIONS TAB -->
                <template v-else>
                    <div
                        class="flex flex-col gap-4 rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm lg:flex-row lg:items-center lg:justify-between"
                    >
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="pill in [
                                    { key: 'all', label: 'All', count: certCounts.total },
                                    { key: 'active', label: 'Active', count: certCounts.active },
                                    { key: 'expiring_soon', label: 'Expiring Soon', count: certCounts.expiring_soon },
                                    { key: 'expired', label: 'Expired', count: certCounts.expired },
                                    { key: 'revoked', label: 'Revoked', count: null },
                                ]"
                                :key="pill.key"
                                type="button"
                                @click="setCertStatus(pill.key)"
                                :class="[
                                    'rounded-full px-3 py-1 text-xs font-semibold transition',
                                    certStatus === pill.key
                                        ? 'bg-indigo-700 text-white'
                                        : 'bg-slate-100 text-slate-700 hover:bg-slate-200',
                                ]"
                            >
                                {{ pill.label }}<span v-if="pill.count !== null"> ({{ pill.count }})</span>
                            </button>
                        </div>

                        <form @submit.prevent="applyFilters" class="flex gap-2">
                            <input
                                v-model="search"
                                type="search"
                                placeholder="Search person, certificate, or #..."
                                class="min-w-[200px] flex-1 rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                            <button
                                type="submit"
                                class="rounded-lg bg-slate-900 px-3.5 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                            >
                                Search
                            </button>
                        </form>
                    </div>

                    <div class="overflow-hidden rounded-xl border border-slate-300/80 bg-white shadow-sm">
                        <template v-if="certifications.data?.length">
                            <!-- Mobile Card List -->
                            <div class="divide-y divide-slate-200 md:hidden">
                                <div v-for="cert in certifications.data" :key="`card-${cert.id}`" class="space-y-2 p-4">
                                    <div class="flex flex-wrap items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <Link
                                                v-if="cert.contact"
                                                :href="route('contacts.show', cert.contact.id)"
                                                class="text-sm font-semibold text-indigo-700 hover:underline"
                                            >
                                                {{ cert.contact.name }}
                                            </Link>
                                            <div v-if="cert.contact?.organization_name" class="text-xs text-slate-500">
                                                {{ cert.contact.organization_name }}
                                            </div>
                                        </div>
                                        <span
                                            :class="[
                                                'shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-semibold',
                                                statusBadge(cert.effective_status).cls,
                                            ]"
                                        >
                                            {{ statusBadge(cert.effective_status).label }}
                                        </span>
                                    </div>
                                    <div class="text-sm font-semibold text-slate-900">{{ cert.name }}</div>
                                    <div class="text-xs text-slate-600">
                                        Issued {{ cert.issued_at ? formatUsDate(cert.issued_at) : '—' }} · Expires
                                        {{ cert.expires_at ? formatUsDate(cert.expires_at) : 'Never' }}
                                        <span v-if="cert.credit_hours"> · {{ cert.credit_hours }} hrs</span>
                                    </div>
                                    <div
                                        v-if="
                                            (userPermissions.canUpdate && cert.status !== 'revoked') ||
                                            userPermissions.canDelete
                                        "
                                        class="flex flex-wrap gap-3 pt-1 text-xs font-semibold"
                                    >
                                        <button
                                            v-if="userPermissions.canUpdate && cert.status !== 'revoked'"
                                            type="button"
                                            @click="revokeCert(cert)"
                                            class="min-h-[34px] text-amber-700 hover:underline"
                                        >
                                            Revoke
                                        </button>
                                        <button
                                            v-if="userPermissions.canDelete"
                                            type="button"
                                            @click="deleteCert(cert)"
                                            class="min-h-[34px] text-red-600 hover:underline"
                                        >
                                            Delete
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="hidden overflow-x-auto md:block">
                                <table class="min-w-full divide-y divide-slate-200">
                                    <thead class="bg-slate-50">
                                        <tr>
                                            <th
                                                class="px-4 py-3 text-left text-xs font-semibold tracking-wider text-slate-600 uppercase"
                                            >
                                                Person
                                            </th>
                                            <th
                                                class="px-4 py-3 text-left text-xs font-semibold tracking-wider text-slate-600 uppercase"
                                            >
                                                Certification
                                            </th>
                                            <th
                                                class="px-4 py-3 text-left text-xs font-semibold tracking-wider text-slate-600 uppercase"
                                            >
                                                Issued
                                            </th>
                                            <th
                                                class="px-4 py-3 text-left text-xs font-semibold tracking-wider text-slate-600 uppercase"
                                            >
                                                Expires
                                            </th>
                                            <th
                                                class="px-4 py-3 text-left text-xs font-semibold tracking-wider text-slate-600 uppercase"
                                            >
                                                Status
                                            </th>
                                            <th
                                                class="px-4 py-3 text-right text-xs font-semibold tracking-wider text-slate-600 uppercase"
                                            >
                                                Actions
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-200 bg-white">
                                        <tr
                                            v-for="cert in certifications.data"
                                            :key="cert.id"
                                            class="hover:bg-slate-50"
                                        >
                                            <td class="px-4 py-3.5">
                                                <Link
                                                    v-if="cert.contact"
                                                    :href="route('contacts.show', cert.contact.id)"
                                                    class="font-semibold text-indigo-700 hover:underline"
                                                >
                                                    {{ cert.contact.name }}
                                                </Link>
                                                <div
                                                    v-if="cert.contact?.organization_name"
                                                    class="text-xs text-slate-500"
                                                >
                                                    {{ cert.contact.organization_name }}
                                                </div>
                                            </td>
                                            <td class="px-4 py-3.5">
                                                <div class="text-sm font-semibold text-slate-900">{{ cert.name }}</div>
                                                <div class="text-xs text-slate-500">
                                                    {{
                                                        [
                                                            cert.certificate_number,
                                                            cert.credit_hours ? `${cert.credit_hours} hrs` : null,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(' · ') || '—'
                                                    }}
                                                </div>
                                            </td>
                                            <td class="px-4 py-3.5 text-sm whitespace-nowrap text-slate-700">
                                                {{ cert.issued_at ? formatUsDate(cert.issued_at) : '—' }}
                                            </td>
                                            <td class="px-4 py-3.5 text-sm whitespace-nowrap text-slate-700">
                                                {{ cert.expires_at ? formatUsDate(cert.expires_at) : 'Never' }}
                                            </td>
                                            <td class="px-4 py-3.5 whitespace-nowrap">
                                                <span
                                                    :class="[
                                                        'rounded-full px-2.5 py-0.5 text-xs font-semibold',
                                                        statusBadge(cert.effective_status).cls,
                                                    ]"
                                                >
                                                    {{ statusBadge(cert.effective_status).label }}
                                                </span>
                                            </td>
                                            <td
                                                class="space-x-3 px-4 py-3.5 text-right text-xs font-medium whitespace-nowrap"
                                            >
                                                <button
                                                    v-if="userPermissions.canUpdate && cert.status !== 'revoked'"
                                                    type="button"
                                                    @click="revokeCert(cert)"
                                                    class="text-amber-700 hover:underline"
                                                >
                                                    Revoke
                                                </button>
                                                <button
                                                    v-if="userPermissions.canDelete"
                                                    type="button"
                                                    @click="deleteCert(cert)"
                                                    class="text-red-600 hover:underline"
                                                >
                                                    Delete
                                                </button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </template>
                        <div v-else class="p-8 text-center text-sm text-slate-600">
                            No certifications match this filter.
                        </div>
                        <div class="p-4">
                            <Pagination :paginator="certifications" />
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </AppLayout>
</template>
