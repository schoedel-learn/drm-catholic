<script setup>
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import ActivityTimeline from '@/Components/ActivityTimeline.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatUsDate, todayIsoLocal } from '@/utils/dates';
import { confirmAction } from '@/composables/useConfirm';

const props = defineProps({
    contact: Object,
    customFields: {
        type: Array,
        default: () => [],
    },
    organizations: {
        type: Array,
        default: () => [],
    },
    roleDefinitions: {
        type: Array,
        default: () => [],
    },
    groupMemberships: {
        type: Array,
        default: () => [],
    },
    availableGroups: {
        type: Array,
        default: () => [],
    },
    certifications: {
        type: Array,
        default: () => [],
    },
    formationEnrollments: {
        type: Array,
        default: () => [],
    },
    availablePrograms: {
        type: Array,
        default: () => [],
    },
    totalFormationHours: {
        type: Number,
        default: 0,
    },
    eventAttendances: {
        type: Array,
        default: () => [],
    },
    activities: {
        type: Array,
        default: () => [],
    },
    teamMembers: {
        type: Array,
        default: () => [],
    },
    userPermissions: {
        type: Object,
        default: () => ({ canCreate: false, canUpdate: false, canDelete: false }),
    },
});

const showAddCert = ref(false);
const certForm = useForm({
    contact_id: props.contact.id,
    formation_program_id: '',
    name: '',
    category: '',
    issuing_body: '',
    certificate_number: '',
    issued_at: todayIsoLocal(),
    expires_at: '',
    credit_hours: '',
});

const onSelectProgramForCert = () => {
    const selected = props.availablePrograms.find((p) => p.id === certForm.formation_program_id);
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

const submitCertification = () => {
    certForm.contact_id = props.contact.id;
    certForm.post(route('formation.certifications.store'), {
        preserveScroll: true,
        onSuccess: () => {
            certForm.reset(
                'formation_program_id',
                'name',
                'category',
                'issuing_body',
                'certificate_number',
                'expires_at',
                'credit_hours',
            );
            showAddCert.value = false;
        },
    });
};

const revokeCert = async (cert) => {
    const ok = await confirmAction({
        title: 'Revoke Certification',
        message: `Revoke "${cert.name}"?`,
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

const certStatusBadge = (status) => {
    const map = {
        active: { label: 'Active', cls: 'bg-emerald-100 text-emerald-800' },
        expiring_soon: { label: 'Expiring Soon', cls: 'bg-amber-100 text-amber-800' },
        expired: { label: 'Expired', cls: 'bg-red-100 text-red-800' },
        pending_renewal: { label: 'Pending Renewal', cls: 'bg-blue-100 text-blue-800' },
        revoked: { label: 'Revoked', cls: 'bg-slate-200 text-slate-700' },
    };
    return map[status] || { label: status, cls: 'bg-slate-100 text-slate-700' };
};

const attendanceBadge = (status) => {
    const map = {
        attended: { label: 'Attended', cls: 'bg-emerald-100 text-emerald-800' },
        rsvp_yes: { label: 'RSVP Yes', cls: 'bg-indigo-100 text-indigo-800' },
        invited: { label: 'Invited', cls: 'bg-slate-100 text-slate-700' },
        absent: { label: 'Absent', cls: 'bg-rose-100 text-rose-800' },
    };
    return map[status] || { label: status, cls: 'bg-slate-100 text-slate-700' };
};

const formatEventDate = (iso) => formatUsDate(iso);

const showAddGroup = ref(false);
const groupForm = useForm({
    member_type: 'contact',
    member_id: props.contact.id,
    role: '',
    start_date: '',
});

const submitGroupMembership = () => {
    if (!selectedGroupId.value) return;
    groupForm.member_id = props.contact.id;
    groupForm.post(route('groups.members.store', selectedGroupId.value), {
        preserveScroll: true,
        onSuccess: () => {
            selectedGroupId.value = '';
            groupForm.reset('role', 'start_date');
            showAddGroup.value = false;
        },
    });
};

const selectedGroupId = ref('');

const showAddPosition = ref(false);
const positionForm = useForm({
    organization_id: '',
    role_definition_id: '',
    local_title: '',
    start_date: '',
    is_primary: false,
    is_liaison: false,
});

const submitPosition = () => {
    positionForm.post(route('contacts.positions.store', props.contact.id), {
        preserveScroll: true,
        onSuccess: () => {
            positionForm.reset();
            showAddPosition.value = false;
        },
    });
};

const onRoleChange = () => {
    const selected = props.roleDefinitions.find((r) => r.id === positionForm.role_definition_id);
    if (selected?.scope === 'dual_org') {
        positionForm.is_liaison = true;
        positionForm.is_primary = false;
    }
};

const removePosition = async (positionId) => {
    const ok = await confirmAction({
        title: 'Remove Position',
        message: 'Remove this position?',
        confirmText: 'Remove',
    });
    if (ok) {
        router.delete(route('contacts.positions.destroy', [props.contact.id, positionId]), {
            preserveScroll: true,
        });
    }
};

const deleteContact = async () => {
    const ok = await confirmAction({
        title: 'Delete Contact',
        message: 'Are you sure you want to delete this contact?',
        confirmText: 'Delete',
    });
    if (ok) {
        router.delete(route('contacts.destroy', props.contact.id));
    }
};

const formatCustomValue = (value) => {
    if (value === null || value === undefined || value === '') return '—';
    if (typeof value === 'boolean') return value ? 'Yes' : 'No';
    if (Array.isArray(value)) return value.join(', ');
    return value;
};
</script>

<template>
    <AppLayout :title="`${contact.first_name} ${contact.last_name}`">
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <Link :href="route('contacts.index')" class="text-sm text-indigo-700 hover:text-indigo-800">
                            ← Contacts
                        </Link>
                    </div>
                    <h2 class="mt-1 text-xl leading-tight font-semibold text-slate-800">
                        {{ contact.title ? `${contact.title} ` : '' }}{{ contact.first_name }} {{ contact.last_name }}
                    </h2>
                    <p class="text-sm text-slate-600">{{ contact.role }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <Link
                        v-if="contact.clergy"
                        :href="route('clergy.show', contact.clergy.id)"
                        class="rounded-md bg-amber-100 px-3 py-2 text-xs font-semibold tracking-wider text-amber-800 uppercase hover:bg-amber-200"
                    >
                        Clergy Profile
                    </Link>
                    <Link
                        v-if="userPermissions.canUpdate"
                        :href="route('contacts.edit', contact.id)"
                        class="rounded-md bg-indigo-700 px-4 py-2 text-xs font-semibold tracking-wider text-white uppercase hover:bg-indigo-800"
                    >
                        Edit
                    </Link>
                    <button
                        v-if="userPermissions.canDelete"
                        @click="deleteContact"
                        class="rounded-md bg-red-100 px-4 py-2 text-xs font-semibold tracking-wider text-red-700 uppercase hover:bg-red-200"
                    >
                        Delete
                    </button>
                </div>
            </div>
        </template>

        <div class="py-10">
            <div class="mx-auto max-w-5xl space-y-6 sm:px-6 lg:px-8">
                <!-- Core Contact Information -->
                <div class="overflow-hidden bg-white p-6 shadow-sm sm:rounded-lg">
                    <h3 class="mb-4 text-base font-semibold text-slate-900">Contact Information</h3>
                    <dl class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">Primary Email</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ contact.email || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">Secondary Email</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ contact.secondary_email || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">Primary Phone</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ contact.phone || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">Secondary Phone</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ contact.secondary_phone || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">Role</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ contact.role || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">Organization</dt>
                            <dd class="mt-1 text-sm text-slate-900">
                                <Link
                                    v-if="contact.organization"
                                    :href="route('organizations.show', contact.organization.id)"
                                    class="font-medium text-indigo-700 hover:text-indigo-800"
                                >
                                    {{ contact.organization.name }}
                                </Link>
                                <span v-else class="text-slate-500">Unassigned</span>
                            </dd>
                        </div>
                    </dl>

                    <div v-if="contact.notes" class="mt-6 border-t border-slate-200 pt-4">
                        <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">Notes</dt>
                        <dd class="mt-1 text-sm whitespace-pre-line text-slate-700">{{ contact.notes }}</dd>
                    </div>
                </div>

                <!-- Positions & Dual-Org Assignments -->
                <div class="overflow-hidden bg-white p-6 shadow-sm sm:rounded-lg">
                    <div class="mb-4 flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-semibold text-slate-900">Positions &amp; Dual-Org Roles</h3>
                            <p class="text-xs text-slate-600">
                                Supports stacked curia roles and cross-entity roles (e.g., Diocese + Catholic
                                Charities).
                            </p>
                        </div>
                        <button
                            v-if="userPermissions.canUpdate"
                            type="button"
                            @click="showAddPosition = !showAddPosition"
                            class="rounded-md bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
                        >
                            {{ showAddPosition ? 'Cancel' : '+ Add Position' }}
                        </button>
                    </div>

                    <form
                        v-if="showAddPosition"
                        @submit.prevent="submitPosition"
                        class="mb-5 grid grid-cols-1 gap-3 rounded-lg border border-indigo-100 bg-indigo-50/40 p-4 sm:grid-cols-2"
                    >
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Organization (Optional)</label>
                            <select
                                v-model="positionForm.organization_id"
                                class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            >
                                <option value="">Diocesan / Unassigned</option>
                                <option v-for="org in organizations" :key="org.id" :value="org.id">
                                    {{ org.name }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Canonical Role</label>
                            <select
                                v-model="positionForm.role_definition_id"
                                @change="onRoleChange"
                                class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            >
                                <option value="">Custom / local title only</option>
                                <option v-for="r in roleDefinitions" :key="r.id" :value="r.id">
                                    {{ r.common_name }}{{ r.scope === 'dual_org' ? ' (Dual-Org)' : '' }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Local Title Override</label>
                            <input
                                v-model="positionForm.local_title"
                                type="text"
                                placeholder="e.g., Secretariat Director for Finance"
                                class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Start Date</label>
                            <input
                                v-model="positionForm.start_date"
                                type="date"
                                class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                        </div>
                        <div class="flex items-center gap-6 sm:col-span-2">
                            <label class="flex items-center gap-2 text-xs text-slate-700">
                                <input
                                    v-model="positionForm.is_primary"
                                    type="checkbox"
                                    class="rounded border-slate-300 text-indigo-700"
                                />
                                Primary position
                            </label>
                            <label class="flex items-center gap-2 text-xs text-slate-700">
                                <input
                                    v-model="positionForm.is_liaison"
                                    type="checkbox"
                                    class="rounded border-slate-300 text-indigo-700"
                                />
                                Dual-org liaison link
                            </label>
                            <button
                                type="submit"
                                :disabled="positionForm.processing"
                                class="ms-auto rounded-md bg-indigo-700 px-4 py-1.5 text-xs font-semibold text-white hover:bg-indigo-800"
                            >
                                Save Position
                            </button>
                        </div>
                    </form>

                    <div v-if="contact.positions?.length" class="divide-y divide-slate-200">
                        <div
                            v-for="pos in contact.positions"
                            :key="pos.id"
                            class="flex flex-wrap items-start justify-between gap-3 py-3"
                        >
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-medium text-slate-900">
                                        {{ pos.local_title || pos.role_definition?.common_name || 'Position' }}
                                    </span>
                                    <span
                                        v-if="pos.is_primary"
                                        class="rounded-full bg-indigo-100 px-2 py-0.5 text-[10px] font-semibold text-indigo-800"
                                    >
                                        Primary
                                    </span>
                                    <span
                                        v-if="pos.is_liaison || pos.role_definition?.scope === 'dual_org'"
                                        class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800"
                                    >
                                        Dual-Org
                                    </span>
                                </div>
                                <div class="mt-0.5 text-xs text-slate-700">
                                    <Link
                                        v-if="pos.organization"
                                        :href="route('organizations.show', pos.organization.id)"
                                        class="font-medium text-indigo-700 hover:text-indigo-800"
                                    >
                                        {{ pos.organization.name }}
                                    </Link>
                                    <span v-else class="font-medium text-slate-600"> Diocesan / Unassigned </span>
                                    <span v-if="pos.role_definition && pos.local_title" class="text-slate-500">
                                        · Standard: {{ pos.role_definition.common_name }}
                                    </span>
                                    <span v-if="pos.start_date" class="text-slate-500">
                                        · Since {{ formatUsDate(pos.start_date) }}
                                    </span>
                                </div>
                            </div>
                            <button
                                v-if="userPermissions.canUpdate"
                                type="button"
                                @click="removePosition(pos.id)"
                                class="text-xs font-medium text-red-600 hover:text-red-800"
                            >
                                Remove
                            </button>
                        </div>
                    </div>
                    <p v-else class="text-sm text-slate-500">No positions assigned yet.</p>
                </div>

                <!-- Custom Fields -->
                <div v-if="customFields.length > 0" class="overflow-hidden bg-white p-6 shadow-sm sm:rounded-lg">
                    <h3 class="mb-4 text-base font-semibold text-slate-900">Additional Fields</h3>
                    <dl class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div v-for="field in customFields" :key="field.key">
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">
                                {{ field.label }}
                            </dt>
                            <dd class="mt-1 text-sm text-slate-900">
                                {{ formatCustomValue(contact.custom_data?.[field.key]) }}
                            </dd>
                        </div>
                    </dl>
                </div>

                <!-- Clergy Assignments (if clergy) -->
                <div
                    v-if="contact.clergy?.assignments?.length"
                    class="overflow-hidden bg-white p-6 shadow-sm sm:rounded-lg"
                >
                    <h3 class="mb-4 text-base font-semibold text-slate-900">Clergy Assignments</h3>
                    <ul class="divide-y divide-slate-200">
                        <li
                            v-for="assignment in contact.clergy.assignments"
                            :key="assignment.id"
                            class="flex items-center justify-between py-3 first:pt-0 last:pb-0"
                        >
                            <div>
                                <p class="text-sm font-medium text-slate-900">
                                    {{ assignment.role }}
                                    <span v-if="assignment.organization">
                                        at
                                        <Link
                                            :href="route('organizations.show', assignment.organization.id)"
                                            class="text-indigo-700 hover:underline"
                                        >
                                            {{ assignment.organization.name }}
                                        </Link>
                                    </span>
                                </p>
                                <p class="text-xs text-slate-600">
                                    Started {{ formatUsDate(assignment.start_date) }}
                                    <span v-if="assignment.end_date">
                                        · Ended {{ formatUsDate(assignment.end_date) }}</span
                                    >
                                </p>
                            </div>
                            <span
                                class="rounded-full px-2.5 py-0.5 text-xs font-medium capitalize"
                                :class="
                                    assignment.status === 'active'
                                        ? 'bg-emerald-100 text-emerald-800'
                                        : 'bg-slate-100 text-slate-700'
                                "
                            >
                                {{ assignment.status }}
                            </span>
                        </li>
                    </ul>
                </div>

                <!-- Groups, Councils & Deaneries -->
                <div class="overflow-hidden bg-white p-6 shadow-sm sm:rounded-lg">
                    <div class="mb-4 flex items-center justify-between gap-2">
                        <div>
                            <h3 class="text-base font-semibold text-slate-900">Groups, Councils &amp; Cohorts</h3>
                            <p class="text-xs text-slate-600">
                                Councils, committees, boards, ministry lists, and formation cohorts.
                            </p>
                        </div>
                        <button
                            v-if="userPermissions.canUpdate && availableGroups.length"
                            type="button"
                            @click="showAddGroup = !showAddGroup"
                            class="rounded-md bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
                        >
                            {{ showAddGroup ? 'Cancel' : '+ Add to Group' }}
                        </button>
                    </div>

                    <form
                        v-if="showAddGroup"
                        @submit.prevent="submitGroupMembership"
                        class="mb-4 grid grid-cols-1 gap-3 rounded-lg border border-indigo-100 bg-indigo-50/40 p-4 sm:grid-cols-3"
                    >
                        <select
                            v-model="selectedGroupId"
                            required
                            class="rounded-md border-slate-300 text-sm focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option value="">Select group...</option>
                            <option v-for="g in availableGroups" :key="g.id" :value="g.id">{{ g.name }}</option>
                        </select>
                        <input
                            v-model="groupForm.role"
                            type="text"
                            placeholder="Role (e.g., Chair, Member)"
                            class="rounded-md border-slate-300 text-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                        <button
                            type="submit"
                            :disabled="groupForm.processing"
                            class="rounded-md bg-indigo-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-800"
                        >
                            Add
                        </button>
                    </form>

                    <div v-if="groupMemberships.length" class="flex flex-wrap gap-2">
                        <Link
                            v-for="gm in groupMemberships"
                            :key="gm.id"
                            :href="route('groups.show', gm.group_id)"
                            class="inline-flex items-center gap-1.5 rounded-full border border-slate-300 bg-slate-50 px-3 py-1 text-xs font-medium text-slate-800 hover:border-indigo-300 hover:bg-indigo-50 hover:text-indigo-800"
                        >
                            <span class="font-semibold">{{ gm.group_name }}</span>
                            <span v-if="gm.role" class="text-slate-500">· {{ gm.role }}</span>
                        </Link>
                    </div>
                    <p v-else class="text-sm text-slate-500">Not a member of any groups yet.</p>
                </div>

                <!-- Formation, Continuing Ed & Certifications -->
                <div class="overflow-hidden bg-white p-6 shadow-sm sm:rounded-lg">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-base font-semibold text-slate-900">Formation &amp; Certifications</h3>
                                <span
                                    v-if="totalFormationHours > 0"
                                    class="rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-semibold text-indigo-800"
                                >
                                    {{ totalFormationHours }} CEU hrs
                                </span>
                            </div>
                            <p class="text-xs text-slate-600">
                                Diocesan courses, continuing education credits, and certification dates.
                            </p>
                        </div>
                        <button
                            v-if="userPermissions.canCreate"
                            type="button"
                            @click="showAddCert = !showAddCert"
                            class="rounded-md bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
                        >
                            {{ showAddCert ? 'Cancel' : '+ Award Certification' }}
                        </button>
                    </div>

                    <form
                        v-if="showAddCert"
                        @submit.prevent="submitCertification"
                        class="mb-5 grid grid-cols-1 gap-3 rounded-lg border border-indigo-100 bg-indigo-50/40 p-4 sm:grid-cols-2"
                    >
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Linked Program (Optional)</label>
                            <select
                                v-model="certForm.formation_program_id"
                                @change="onSelectProgramForCert"
                                class="mt-1 block w-full rounded-md border-slate-300 text-sm focus:border-indigo-600 focus:ring-indigo-600"
                            >
                                <option value="">External / Manual certification</option>
                                <option v-for="p in availablePrograms" :key="p.id" :value="p.id">{{ p.title }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Certification Name *</label>
                            <input
                                v-model="certForm.name"
                                type="text"
                                required
                                placeholder="e.g., Basic Catechist Certificate"
                                class="mt-1 block w-full rounded-md border-slate-300 text-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Issued Date *</label>
                            <input
                                v-model="certForm.issued_at"
                                type="date"
                                required
                                class="mt-1 block w-full rounded-md border-slate-300 text-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Expiration Date</label>
                            <input
                                v-model="certForm.expires_at"
                                type="date"
                                class="mt-1 block w-full rounded-md border-slate-300 text-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Certificate #</label>
                            <input
                                v-model="certForm.certificate_number"
                                type="text"
                                class="mt-1 block w-full rounded-md border-slate-300 text-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Credit Hours</label>
                            <input
                                v-model="certForm.credit_hours"
                                type="number"
                                step="0.25"
                                min="0"
                                class="mt-1 block w-full rounded-md border-slate-300 text-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                        </div>
                        <div class="flex justify-end sm:col-span-2">
                            <button
                                type="submit"
                                :disabled="certForm.processing"
                                class="rounded-md bg-indigo-700 px-4 py-1.5 text-xs font-semibold text-white hover:bg-indigo-800"
                            >
                                Save Certification
                            </button>
                        </div>
                    </form>

                    <div v-if="certifications.length" class="space-y-2.5">
                        <div
                            v-for="cert in certifications"
                            :key="cert.id"
                            class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50/70 px-4 py-3"
                        >
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-slate-900">{{ cert.name }}</span>
                                    <span
                                        :class="[
                                            'rounded-full px-2 py-0.5 text-[10px] font-semibold',
                                            certStatusBadge(cert.effective_status).cls,
                                        ]"
                                    >
                                        {{ certStatusBadge(cert.effective_status).label }}
                                    </span>
                                </div>
                                <div class="mt-0.5 text-xs text-slate-600">
                                    Issued {{ formatUsDate(cert.issued_at) }}
                                    <span v-if="cert.expires_at"> · Expires {{ formatUsDate(cert.expires_at) }}</span>
                                    <span v-if="cert.credit_hours"> · {{ cert.credit_hours }} hrs</span>
                                    <span v-if="cert.certificate_number"> · #{{ cert.certificate_number }}</span>
                                </div>
                            </div>
                            <button
                                v-if="userPermissions.canUpdate && cert.status !== 'revoked'"
                                type="button"
                                @click="revokeCert(cert)"
                                class="text-xs font-medium text-amber-700 hover:underline"
                            >
                                Revoke
                            </button>
                        </div>
                    </div>
                    <p v-else class="text-sm text-slate-500">No certifications recorded yet.</p>

                    <div v-if="formationEnrollments.length" class="mt-5 border-t border-slate-200 pt-4">
                        <h4 class="mb-2 text-xs font-bold tracking-wider text-slate-600 uppercase">
                            Course &amp; Program History
                        </h4>
                        <ul class="divide-y divide-slate-100">
                            <li
                                v-for="enr in formationEnrollments"
                                :key="enr.id"
                                class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"
                            >
                                <div>
                                    <Link
                                        v-if="enr.program_id"
                                        :href="route('formation.show', enr.program_id)"
                                        class="font-medium text-indigo-700 hover:underline"
                                    >
                                        {{ enr.program_title }}
                                    </Link>
                                    <span v-if="enr.session_title" class="text-xs text-slate-500">
                                        · {{ enr.session_title }}</span
                                    >
                                </div>
                                <div class="flex items-center gap-2 text-xs text-slate-600">
                                    <span v-if="enr.hours_earned">{{ enr.hours_earned }} hrs</span>
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 font-medium capitalize">{{
                                        enr.status
                                    }}</span>
                                </div>
                            </li>
                        </ul>
                    </div>

                    <!-- Diocesan Events Attended -->
                    <div class="mt-5 border-t border-slate-200 pt-4">
                        <div class="mb-2 flex items-center justify-between gap-2">
                            <h4 class="text-xs font-bold tracking-wider text-slate-600 uppercase">
                                Diocesan Events Attended
                            </h4>
                            <Link
                                :href="route('calendar')"
                                class="text-xs font-semibold text-indigo-700 hover:underline"
                            >
                                Open Calendar →
                            </Link>
                        </div>
                        <ul v-if="eventAttendances.length" class="divide-y divide-slate-100">
                            <li
                                v-for="ea in eventAttendances"
                                :key="ea.id"
                                class="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm"
                            >
                                <div>
                                    <div class="font-medium text-slate-900">{{ ea.title }}</div>
                                    <div class="text-xs text-slate-500">
                                        {{ formatEventDate(ea.start_at) }}
                                        <span v-if="ea.location"> · {{ ea.location }}</span>
                                    </div>
                                </div>
                                <span
                                    :class="[
                                        'rounded-full px-2.5 py-0.5 text-[11px] font-semibold',
                                        attendanceBadge(ea.status).cls,
                                    ]"
                                >
                                    {{ attendanceBadge(ea.status).label }}
                                </span>
                            </li>
                        </ul>
                        <p v-else class="text-sm text-slate-500">No diocesan events recorded yet.</p>
                    </div>
                </div>

                <!-- Constituent Activity Timeline -->
                <ActivityTimeline
                    subject-type="contact"
                    :subject-id="contact.id"
                    :activities="activities"
                    :team-members="teamMembers"
                    :can-create="userPermissions.canCreate"
                    :can-update="userPermissions.canUpdate"
                    :can-delete="userPermissions.canDelete"
                />
            </div>
        </div>
    </AppLayout>
</template>
