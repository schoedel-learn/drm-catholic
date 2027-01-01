<script setup>
import { computed, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import AsyncContactPicker from '@/Components/AsyncContactPicker.vue';
import { formatUsDate, formatUsDateTime, todayIsoLocal } from '@/utils/dates';
import { confirmAction } from '@/composables/useConfirm';

const props = defineProps({
    program: Object,
    sessions: {
        type: Array,
        default: () => [],
    },
    enrollments: {
        type: Array,
        default: () => [],
    },
    groups: {
        type: Array,
        default: () => [],
    },
    organizations: {
        type: Array,
        default: () => [],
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

const showSessionForm = ref(false);
const showEnrollForm = ref(false);
const showEdit = ref(false);
const enrollMode = ref('single'); // 'single' | 'group' | 'organization'
const selectedEnrollmentIds = ref([]);

const allEnrollmentsSelected = computed(
    () => props.enrollments.length > 0 && props.enrollments.every((e) => selectedEnrollmentIds.value.includes(e.id)),
);

const toggleSelectAllEnrollments = () => {
    if (allEnrollmentsSelected.value) {
        selectedEnrollmentIds.value = [];
    } else {
        selectedEnrollmentIds.value = props.enrollments.map((e) => e.id);
    }
};

const bulkForm = useForm({
    group_id: '',
    organization_id: '',
    formation_session_id: '',
    status: 'registered',
    issue_certification: false,
});

const editForm = useForm({
    title: props.program.title,
    code: props.program.code || '',
    type: props.program.type,
    category: props.program.category || '',
    description: props.program.description || '',
    credit_hours: props.program.credit_hours ?? '',
    validity_months: props.program.validity_months ?? '',
    grants_certification_name: props.program.grants_certification_name || '',
    default_location: props.program.default_location || '',
    sponsoring_office: props.program.sponsoring_office || '',
    is_active: Boolean(props.program.is_active),
});

const sessionForm = useForm({
    title: '',
    start_at: '',
    end_at: '',
    location: props.program.default_location || '',
    instructor: '',
    capacity: '',
    notes: '',
    add_to_calendar: true,
});

const enrollForm = useForm({
    contact_id: '',
    formation_session_id: '',
    status: 'registered',
    completed_at: '',
    hours_earned: props.program.credit_hours ?? '',
    issue_certification: false,
});

const submitEdit = () => {
    editForm.put(route('formation.update', props.program.id), {
        preserveScroll: true,
        onSuccess: () => (showEdit.value = false),
    });
};

const deleteProgram = async () => {
    const ok = await confirmAction({
        title: 'Delete Program',
        message: `Delete "${props.program.title}" and its sessions/enrollments?`,
        confirmText: 'Delete',
    });
    if (ok) {
        router.delete(route('formation.destroy', props.program.id));
    }
};

const submitSession = () => {
    sessionForm.post(route('formation.sessions.store', props.program.id), {
        preserveScroll: true,
        onSuccess: () => {
            sessionForm.reset('title', 'start_at', 'end_at', 'instructor', 'capacity', 'notes');
            showSessionForm.value = false;
        },
    });
};

const removeSession = async (session) => {
    const ok = await confirmAction({
        title: 'Remove Session',
        message: `Remove session "${session.title}"?`,
        confirmText: 'Remove',
    });
    if (ok) {
        router.delete(route('formation.sessions.destroy', [props.program.id, session.id]), { preserveScroll: true });
    }
};

const submitEnroll = () => {
    if (enrollMode.value === 'single') {
        enrollForm.post(route('formation.enrollments.store', props.program.id), {
            preserveScroll: true,
            onSuccess: () => {
                enrollForm.reset('contact_id', 'formation_session_id', 'completed_at', 'issue_certification');
                enrollForm.status = 'registered';
                showEnrollForm.value = false;
            },
        });
        return;
    }

    const payload = {
        formation_session_id: bulkForm.formation_session_id || null,
        status: bulkForm.status,
        issue_certification: bulkForm.issue_certification,
        group_id: enrollMode.value === 'group' ? bulkForm.group_id : null,
        organization_id: enrollMode.value === 'organization' ? bulkForm.organization_id : null,
    };

    router.post(route('formation.enrollments.bulk', props.program.id), payload, {
        preserveScroll: true,
        onSuccess: () => {
            bulkForm.reset('group_id', 'organization_id', 'formation_session_id', 'issue_certification');
            bulkForm.status = 'registered';
            showEnrollForm.value = false;
        },
    });
};

const runBulkStatus = (status, issueCertification = false) => {
    if (!selectedEnrollmentIds.value.length) return;
    router.post(
        route('formation.enrollments.bulk-status', props.program.id),
        {
            enrollment_ids: selectedEnrollmentIds.value,
            status,
            issue_certification: issueCertification,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedEnrollmentIds.value = [];
            },
        },
    );
};

const completeAndCertify = (enrollment) => {
    router.patch(
        route('formation.enrollments.update', [props.program.id, enrollment.id]),
        {
            status: 'completed',
            completed_at: todayIsoLocal(),
            issue_certification: true,
        },
        { preserveScroll: true },
    );
};

const updateEnrollmentStatus = (enrollment, status) => {
    router.patch(
        route('formation.enrollments.update', [props.program.id, enrollment.id]),
        { status },
        { preserveScroll: true },
    );
};

const removeEnrollment = async (enrollment) => {
    const ok = await confirmAction({
        title: 'Remove Participant',
        message: `Remove ${enrollment.contact_name} from this program?`,
        confirmText: 'Remove',
    });
    if (ok) {
        router.delete(route('formation.enrollments.destroy', [props.program.id, enrollment.id]), {
            preserveScroll: true,
        });
    }
};

const formatDateTime = (iso) => formatUsDateTime(iso, '—');
</script>

<template>
    <AppLayout :title="program.title">
        <template #header>
            <div class="flex flex-col justify-between gap-4 py-1 sm:flex-row sm:items-center">
                <div class="min-w-0">
                    <Link :href="route('formation.index')" class="text-sm text-indigo-700 hover:underline">
                        ← Formation &amp; Certifications
                    </Link>
                    <div class="mt-1 flex flex-wrap items-center gap-2.5">
                        <h2 class="text-2xl leading-tight font-bold tracking-tight text-slate-900">
                            {{ program.title }}
                        </h2>
                        <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-semibold text-indigo-800">
                            {{ program.type_label }}
                        </span>
                        <span
                            v-if="program.code"
                            class="rounded bg-slate-100 px-2 py-0.5 font-mono text-xs font-semibold text-slate-600"
                        >
                            {{ program.code }}
                        </span>
                    </div>
                    <p v-if="program.description" class="mt-1 text-sm text-slate-600">{{ program.description }}</p>
                    <div class="mt-2 flex flex-wrap gap-3 text-xs font-medium text-slate-600">
                        <span v-if="program.credit_hours">Credit: {{ program.credit_hours }} hrs</span>
                        <span v-if="program.validity_months">Validity: {{ program.validity_months }} months</span>
                        <span v-if="program.grants_certification_name"
                            >Grants: {{ program.grants_certification_name }}</span
                        >
                        <span v-if="program.sponsoring_office">Office: {{ program.sponsoring_office }}</span>
                    </div>
                </div>
                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    <a
                        v-if="enrollments.length"
                        :href="route('formation.export', program.id)"
                        class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        Export Roster CSV
                    </a>
                    <button
                        v-if="userPermissions.canUpdate"
                        type="button"
                        @click="showEdit = !showEdit"
                        class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        {{ showEdit ? 'Close Edit' : 'Edit' }}
                    </button>
                    <button
                        v-if="userPermissions.canDelete"
                        type="button"
                        @click="deleteProgram"
                        class="rounded-lg bg-red-100 px-3.5 py-2 text-xs font-semibold text-red-700 hover:bg-red-200"
                    >
                        Delete
                    </button>
                </div>
            </div>
        </template>

        <div class="py-10 sm:py-12">
            <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
                <!-- Edit Program Form -->
                <form
                    v-if="showEdit"
                    @submit.prevent="submitEdit"
                    class="grid grid-cols-1 gap-4 rounded-xl border border-slate-300/80 bg-white p-6 shadow-sm sm:grid-cols-2 lg:grid-cols-3"
                >
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Title</label>
                        <input
                            v-model="editForm.title"
                            type="text"
                            required
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Code</label>
                        <input
                            v-model="editForm.code"
                            type="text"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Type</label>
                        <select
                            v-model="editForm.type"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option v-for="opt in typeOptions" :key="opt.value" :value="opt.value">
                                {{ opt.label }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Credit Hours</label>
                        <input
                            v-model="editForm.credit_hours"
                            type="number"
                            step="0.25"
                            min="0"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                            >Validity (Months)</label
                        >
                        <input
                            v-model="editForm.validity_months"
                            type="number"
                            min="1"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                            >Certificate Name</label
                        >
                        <input
                            v-model="editForm.grants_certification_name"
                            type="text"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div class="flex items-end justify-end">
                        <button
                            type="submit"
                            :disabled="editForm.processing"
                            class="rounded-lg bg-indigo-700 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-800"
                        >
                            Save Changes
                        </button>
                    </div>
                </form>

                <!-- Sessions Card -->
                <div class="overflow-hidden rounded-xl border border-slate-300/80 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-6">
                        <h3 class="text-base font-semibold text-slate-900">
                            Scheduled Sessions ({{ sessions.length }})
                        </h3>
                        <button
                            v-if="userPermissions.canUpdate"
                            type="button"
                            @click="showSessionForm = !showSessionForm"
                            class="rounded-lg bg-indigo-50 px-3.5 py-2 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
                        >
                            {{ showSessionForm ? 'Cancel' : '+ Schedule Session' }}
                        </button>
                    </div>

                    <form
                        v-if="showSessionForm"
                        @submit.prevent="submitSession"
                        class="grid grid-cols-1 gap-3 border-b border-slate-200 bg-indigo-50/40 p-5 sm:grid-cols-2 lg:grid-cols-3"
                    >
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                                >Session Title *</label
                            >
                            <input
                                v-model="sessionForm.title"
                                type="text"
                                required
                                placeholder="e.g., Fall 2027 Cohort"
                                class="block w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                                >Start Date/Time *</label
                            >
                            <input
                                v-model="sessionForm.start_at"
                                type="datetime-local"
                                required
                                class="block w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                                >End Date/Time</label
                            >
                            <input
                                v-model="sessionForm.end_at"
                                type="datetime-local"
                                class="block w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Location</label>
                            <input
                                v-model="sessionForm.location"
                                type="text"
                                class="block w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Instructor</label>
                            <input
                                v-model="sessionForm.instructor"
                                type="text"
                                class="block w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Capacity</label>
                            <input
                                v-model="sessionForm.capacity"
                                type="number"
                                min="1"
                                class="block w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3 sm:col-span-2 lg:col-span-3">
                            <label class="flex items-center gap-2 text-xs font-medium text-slate-700">
                                <input
                                    v-model="sessionForm.add_to_calendar"
                                    type="checkbox"
                                    class="rounded border-slate-300 text-indigo-700"
                                />
                                Also add to Diocesan Calendar (category: Formation)
                            </label>
                            <button
                                type="submit"
                                :disabled="sessionForm.processing"
                                class="rounded-lg bg-indigo-700 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-800"
                            >
                                Save Session
                            </button>
                        </div>
                    </form>

                    <div v-if="sessions.length" class="divide-y divide-slate-200">
                        <div
                            v-for="s in sessions"
                            :key="s.id"
                            class="flex flex-wrap items-center justify-between gap-3 px-6 py-4"
                        >
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-semibold text-slate-900">{{ s.title }}</span>
                                    <span
                                        v-if="s.calendar_event_id"
                                        class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700"
                                    >
                                        On Calendar
                                    </span>
                                </div>
                                <p class="mt-0.5 text-xs text-slate-600">
                                    {{ formatDateTime(s.start_at) }}
                                    <span v-if="s.location"> · {{ s.location }}</span>
                                    <span v-if="s.instructor"> · {{ s.instructor }}</span>
                                    <span> · {{ s.enrollments_count }} enrolled</span>
                                    <span v-if="s.capacity"> / {{ s.capacity }}</span>
                                </p>
                            </div>
                            <button
                                v-if="userPermissions.canUpdate"
                                type="button"
                                @click="removeSession(s)"
                                class="text-xs font-medium text-red-600 hover:underline"
                            >
                                Remove
                            </button>
                        </div>
                    </div>
                    <p v-else class="p-6 text-sm text-slate-500">No sessions scheduled yet.</p>
                </div>

                <!-- Enrollments & Attendance Card -->
                <div class="overflow-hidden rounded-xl border border-slate-300/80 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-6">
                        <h3 class="text-base font-semibold text-slate-900">
                            Participants &amp; Attendance ({{ enrollments.length }})
                        </h3>
                        <button
                            v-if="userPermissions.canUpdate"
                            type="button"
                            @click="showEnrollForm = !showEnrollForm"
                            class="rounded-lg bg-indigo-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-indigo-800"
                        >
                            {{ showEnrollForm ? 'Cancel' : '+ Enroll Participant' }}
                        </button>
                    </div>

                    <form
                        v-if="showEnrollForm"
                        @submit.prevent="submitEnroll"
                        class="space-y-4 border-b border-slate-200 bg-indigo-50/40 p-5"
                    >
                        <!-- Mode Tabs -->
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="m in [
                                    { key: 'single', label: 'Single Person' },
                                    { key: 'group', label: 'By Group / Council' },
                                    { key: 'organization', label: 'By Parish / Organization' },
                                ]"
                                :key="m.key"
                                type="button"
                                @click="enrollMode = m.key"
                                :class="[
                                    'rounded-full px-3 py-1 text-xs font-semibold transition',
                                    enrollMode === m.key
                                        ? 'bg-indigo-700 text-white'
                                        : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50',
                                ]"
                            >
                                {{ m.label }}
                            </button>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <div v-if="enrollMode === 'single'">
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                                    >Contact *</label
                                >
                                <AsyncContactPicker
                                    v-model="enrollForm.contact_id"
                                    required
                                    placeholder="Search person..."
                                />
                            </div>
                            <div v-else-if="enrollMode === 'group'">
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                                    >Group / Council *</label
                                >
                                <select
                                    v-model="bulkForm.group_id"
                                    required
                                    class="block min-h-[42px] w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">Select group...</option>
                                    <option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option>
                                </select>
                            </div>
                            <div v-else>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                                    >Parish / Organization *</label
                                >
                                <select
                                    v-model="bulkForm.organization_id"
                                    required
                                    class="block min-h-[42px] w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">Select organization...</option>
                                    <option v-for="o in organizations" :key="o.id" :value="o.id">{{ o.name }}</option>
                                </select>
                            </div>

                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                                    >Session (Optional)</label
                                >
                                <select
                                    v-if="enrollMode === 'single'"
                                    v-model="enrollForm.formation_session_id"
                                    class="block min-h-[42px] w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">No specific session</option>
                                    <option v-for="s in sessions" :key="s.id" :value="s.id">{{ s.title }}</option>
                                </select>
                                <select
                                    v-else
                                    v-model="bulkForm.formation_session_id"
                                    class="block min-h-[42px] w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">No specific session</option>
                                    <option v-for="s in sessions" :key="s.id" :value="s.id">{{ s.title }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Status</label>
                                <select
                                    v-if="enrollMode === 'single'"
                                    v-model="enrollForm.status"
                                    class="block min-h-[42px] w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="registered">Registered</option>
                                    <option value="attended">Attended</option>
                                    <option value="completed">Completed</option>
                                    <option value="withdrawn">Withdrawn</option>
                                    <option value="no_show">No Show</option>
                                </select>
                                <select
                                    v-else
                                    v-model="bulkForm.status"
                                    class="block min-h-[42px] w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="registered">Registered</option>
                                    <option value="attended">Attended</option>
                                    <option value="completed">Completed</option>
                                </select>
                            </div>
                            <div v-if="enrollMode === 'single'">
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                                    >Hours Earned</label
                                >
                                <input
                                    v-model="enrollForm.hours_earned"
                                    type="number"
                                    step="0.25"
                                    min="0"
                                    class="block min-h-[42px] w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                />
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <label
                                v-if="enrollMode === 'single'"
                                class="flex items-center gap-2 text-xs font-medium text-slate-700"
                            >
                                <input
                                    v-model="enrollForm.issue_certification"
                                    type="checkbox"
                                    class="rounded border-slate-300 text-indigo-700"
                                />
                                Issue certification immediately if marked Completed
                            </label>
                            <label v-else class="flex items-center gap-2 text-xs font-medium text-slate-700">
                                <input
                                    v-model="bulkForm.issue_certification"
                                    type="checkbox"
                                    class="rounded border-slate-300 text-indigo-700"
                                />
                                Issue certifications for all enrolled members if marked Completed
                            </label>
                            <button
                                type="submit"
                                :disabled="enrollForm.processing"
                                class="rounded-lg bg-indigo-700 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-800"
                            >
                                {{ enrollMode === 'single' ? 'Save Enrollment' : 'Enroll All Members' }}
                            </button>
                        </div>
                    </form>

                    <!-- Bulk Action Bar -->
                    <div
                        v-if="userPermissions.canUpdate && selectedEnrollmentIds.length > 0"
                        class="flex flex-wrap items-center justify-between gap-2 border-b border-indigo-200 bg-indigo-50 px-6 py-3"
                    >
                        <span class="text-xs font-semibold text-indigo-900">
                            {{ selectedEnrollmentIds.length }} participant(s) selected
                        </span>
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                @click="runBulkStatus('attended', false)"
                                class="rounded-md border border-indigo-300 bg-white px-3 py-1.5 text-xs font-semibold text-indigo-800 hover:bg-indigo-100"
                            >
                                Mark Attended
                            </button>
                            <button
                                type="button"
                                @click="runBulkStatus('completed', true)"
                                class="rounded-md bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-800"
                            >
                                Complete &amp; Issue Certs
                            </button>
                        </div>
                    </div>

                    <template v-if="enrollments.length">
                        <!-- Mobile Card List -->
                        <div class="divide-y divide-slate-200 md:hidden">
                            <div v-for="e in enrollments" :key="`card-${e.id}`" class="space-y-2.5 p-4">
                                <div class="flex items-start gap-2.5">
                                    <input
                                        v-if="userPermissions.canUpdate"
                                        v-model="selectedEnrollmentIds"
                                        :value="e.id"
                                        type="checkbox"
                                        :aria-label="`Select ${e.contact_name}`"
                                        class="mt-1 rounded border-slate-300 text-indigo-700 focus:ring-indigo-600"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <Link
                                            :href="route('contacts.show', e.contact_id)"
                                            class="text-sm font-semibold text-indigo-700 hover:underline"
                                        >
                                            {{ e.contact_name }}
                                        </Link>
                                        <p v-if="e.organization_name" class="text-xs text-slate-500">
                                            {{ e.organization_name }}
                                        </p>
                                        <p class="mt-0.5 text-xs text-slate-600">
                                            {{ e.session_title || 'No specific session' }}
                                            <span v-if="e.hours_earned"> · {{ e.hours_earned }} hrs</span>
                                        </p>
                                    </div>
                                </div>
                                <div class="flex flex-wrap items-center gap-2 pl-6">
                                    <select
                                        v-if="userPermissions.canUpdate"
                                        :value="e.status"
                                        @change="updateEnrollmentStatus(e, $event.target.value)"
                                        class="min-h-[36px] rounded-md border-slate-300 py-1 pr-7 pl-2 text-xs font-medium capitalize focus:border-indigo-600 focus:ring-indigo-600"
                                    >
                                        <option value="registered">Registered</option>
                                        <option value="attended">Attended</option>
                                        <option value="completed">Completed</option>
                                        <option value="withdrawn">Withdrawn</option>
                                        <option value="no_show">No Show</option>
                                    </select>
                                    <span v-else class="text-xs font-medium text-slate-700 capitalize">{{
                                        e.status
                                    }}</span>
                                    <span
                                        v-if="e.certification"
                                        class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-800"
                                    >
                                        Issued {{ formatUsDate(e.certification.issued_at) }}
                                    </span>
                                </div>
                                <div v-if="userPermissions.canUpdate" class="flex flex-wrap items-center gap-2 pl-6">
                                    <button
                                        v-if="!e.certification"
                                        type="button"
                                        @click="completeAndCertify(e)"
                                        class="inline-flex min-h-[34px] items-center rounded bg-emerald-50 px-2.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100"
                                    >
                                        Complete &amp; Issue Cert
                                    </button>
                                    <button
                                        type="button"
                                        @click="removeEnrollment(e)"
                                        class="inline-flex min-h-[34px] items-center px-2 text-xs font-medium text-red-600 hover:underline"
                                    >
                                        Remove
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="hidden overflow-x-auto md:block">
                            <table class="min-w-full divide-y divide-slate-200">
                                <thead class="bg-slate-50">
                                    <tr>
                                        <th v-if="userPermissions.canUpdate" class="w-10 px-4 py-3 text-left">
                                            <input
                                                type="checkbox"
                                                :checked="allEnrollmentsSelected"
                                                @change="toggleSelectAllEnrollments"
                                                aria-label="Select all participants"
                                                class="rounded border-slate-300 text-indigo-700 focus:ring-indigo-600"
                                            />
                                        </th>
                                        <th
                                            class="px-4 py-3 text-left text-xs font-semibold tracking-wider text-slate-600 uppercase"
                                        >
                                            Participant
                                        </th>
                                        <th
                                            class="px-4 py-3 text-left text-xs font-semibold tracking-wider text-slate-600 uppercase"
                                        >
                                            Session
                                        </th>
                                        <th
                                            class="px-4 py-3 text-left text-xs font-semibold tracking-wider text-slate-600 uppercase"
                                        >
                                            Status
                                        </th>
                                        <th
                                            class="px-4 py-3 text-left text-xs font-semibold tracking-wider text-slate-600 uppercase"
                                        >
                                            Hours
                                        </th>
                                        <th
                                            class="px-4 py-3 text-left text-xs font-semibold tracking-wider text-slate-600 uppercase"
                                        >
                                            Certification
                                        </th>
                                        <th
                                            class="px-4 py-3 text-right text-xs font-semibold tracking-wider text-slate-600 uppercase"
                                        >
                                            Actions
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200 bg-white">
                                    <tr v-for="e in enrollments" :key="e.id" class="hover:bg-slate-50">
                                        <td v-if="userPermissions.canUpdate" class="px-4 py-3.5">
                                            <input
                                                v-model="selectedEnrollmentIds"
                                                :value="e.id"
                                                type="checkbox"
                                                :aria-label="`Select ${e.contact_name}`"
                                                class="rounded border-slate-300 text-indigo-700 focus:ring-indigo-600"
                                            />
                                        </td>
                                        <td class="px-4 py-3.5">
                                            <Link
                                                :href="route('contacts.show', e.contact_id)"
                                                class="font-semibold text-indigo-700 hover:underline"
                                            >
                                                {{ e.contact_name }}
                                            </Link>
                                            <div v-if="e.organization_name" class="text-xs text-slate-500">
                                                {{ e.organization_name }}
                                            </div>
                                        </td>
                                        <td class="px-4 py-3.5 text-sm text-slate-600">{{ e.session_title || '—' }}</td>
                                        <td class="px-4 py-3.5 whitespace-nowrap">
                                            <select
                                                v-if="userPermissions.canUpdate"
                                                :value="e.status"
                                                @change="updateEnrollmentStatus(e, $event.target.value)"
                                                class="rounded-md border-slate-300 py-1 pr-7 pl-2 text-xs font-medium capitalize focus:border-indigo-600 focus:ring-indigo-600"
                                            >
                                                <option value="registered">Registered</option>
                                                <option value="attended">Attended</option>
                                                <option value="completed">Completed</option>
                                                <option value="withdrawn">Withdrawn</option>
                                                <option value="no_show">No Show</option>
                                            </select>
                                            <span v-else class="text-xs font-medium text-slate-700 capitalize">{{
                                                e.status
                                            }}</span>
                                        </td>
                                        <td class="px-4 py-3.5 text-sm whitespace-nowrap text-slate-700">
                                            {{ e.hours_earned ?? '—' }}
                                        </td>
                                        <td class="px-4 py-3.5 text-xs whitespace-nowrap">
                                            <span
                                                v-if="e.certification"
                                                class="rounded-full bg-emerald-100 px-2.5 py-0.5 font-semibold text-emerald-800"
                                            >
                                                Issued {{ formatUsDate(e.certification.issued_at) }}
                                                <span v-if="e.certification.expires_at">
                                                    (exp. {{ formatUsDate(e.certification.expires_at) }})</span
                                                >
                                            </span>
                                            <span v-else class="text-slate-400">Not issued</span>
                                        </td>
                                        <td
                                            class="space-x-2 px-4 py-3.5 text-right text-xs font-medium whitespace-nowrap"
                                        >
                                            <button
                                                v-if="userPermissions.canUpdate && !e.certification"
                                                type="button"
                                                @click="completeAndCertify(e)"
                                                class="rounded bg-emerald-50 px-2.5 py-1 font-semibold text-emerald-800 hover:bg-emerald-100"
                                            >
                                                Complete &amp; Issue Cert
                                            </button>
                                            <button
                                                v-if="userPermissions.canUpdate"
                                                type="button"
                                                @click="removeEnrollment(e)"
                                                class="text-red-600 hover:underline"
                                            >
                                                Remove
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </template>
                    <p v-else class="p-6 text-sm text-slate-500">No participants enrolled yet.</p>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
