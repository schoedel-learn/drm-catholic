<script setup>
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { confirmAction } from '@/composables/useConfirm';
import { formatUsDate, formatUsDateTime } from '@/utils/dates';

const props = defineProps({
    subjectType: {
        type: String,
        required: true, // 'contact' | 'organization' | 'clergy'
    },
    subjectId: {
        type: [String, Number],
        required: true,
    },
    activities: {
        type: Array,
        default: () => [],
    },
    teamMembers: {
        type: Array,
        default: () => [],
    },
    canCreate: {
        type: Boolean,
        default: false,
    },
    canUpdate: {
        type: Boolean,
        default: false,
    },
    canDelete: {
        type: Boolean,
        default: false,
    },
});

const TYPE_META = {
    note: {
        label: 'Note',
        badge: 'bg-slate-100 text-slate-800 border-slate-300',
        dot: 'bg-slate-600 text-white',
    },
    call: {
        label: 'Call',
        badge: 'bg-blue-50 text-blue-800 border-blue-200',
        dot: 'bg-blue-600 text-white',
    },
    email: {
        label: 'Email',
        badge: 'bg-indigo-50 text-indigo-800 border-indigo-200',
        dot: 'bg-indigo-700 text-white',
    },
    meeting: {
        label: 'Meeting',
        badge: 'bg-purple-50 text-purple-800 border-purple-200',
        dot: 'bg-purple-700 text-white',
    },
    visit: {
        label: 'Visit',
        badge: 'bg-emerald-50 text-emerald-800 border-emerald-200',
        dot: 'bg-emerald-700 text-white',
    },
    task: {
        label: 'Task',
        badge: 'bg-amber-50 text-amber-900 border-amber-200',
        dot: 'bg-amber-600 text-white',
    },
};

const activeFilter = ref('all');
const showComposer = ref(false);
const editingActivityId = ref(null);
const editActivityForm = ref({
    title: '',
    body: '',
    due_at: '',
    assigned_to: '',
});
const savingEdit = ref(false);

const form = useForm({
    subject_type: props.subjectType,
    subject_id: String(props.subjectId),
    type: 'note',
    title: '',
    body: '',
    occurred_at: '',
    due_at: '',
    assigned_to: '',
    is_pinned: false,
});

const startEditActivity = (item) => {
    editingActivityId.value = item.id;
    editActivityForm.value = {
        title: item.title || '',
        body: item.body || '',
        due_at: item.due_at ? item.due_at.slice(0, 10) : '',
        assigned_to: item.assigned_to ? String(item.assigned_to) : '',
    };
};

const cancelEditActivity = () => {
    editingActivityId.value = null;
};

const saveEditActivity = (item) => {
    savingEdit.value = true;
    const payload = {
        title: editActivityForm.value.title || null,
        body: editActivityForm.value.body,
    };
    if (item.type === 'task') {
        payload.due_at = editActivityForm.value.due_at || null;
        payload.assigned_to = editActivityForm.value.assigned_to ? Number(editActivityForm.value.assigned_to) : null;
    }

    router.patch(route('activities.update', item.id), payload, {
        preserveScroll: true,
        onSuccess: () => {
            editingActivityId.value = null;
        },
        onFinish: () => {
            savingEdit.value = false;
        },
    });
};

const openComposerWithType = (type) => {
    form.type = type;
    form.subject_type = props.subjectType;
    form.subject_id = String(props.subjectId);
    showComposer.value = true;
};

const cancelComposer = () => {
    form.reset('title', 'body', 'occurred_at', 'due_at', 'assigned_to', 'is_pinned');
    form.clearErrors();
    showComposer.value = false;
};

const submitEntry = () => {
    form.post(route('activities.store'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('title', 'body', 'occurred_at', 'due_at', 'assigned_to', 'is_pinned');
            showComposer.value = false;
        },
    });
};

const toggleComplete = (activity) => {
    router.patch(
        route('activities.update', activity.id),
        { completed: !activity.completed_at },
        { preserveScroll: true },
    );
};

const togglePin = (activity) => {
    router.patch(route('activities.update', activity.id), { is_pinned: !activity.is_pinned }, { preserveScroll: true });
};

const deleteActivity = async (activity) => {
    const ok = await confirmAction({
        title: 'Delete Timeline Entry',
        message: 'Delete this timeline entry?',
        confirmText: 'Delete',
    });
    if (ok) {
        router.delete(route('activities.destroy', activity.id), { preserveScroll: true });
    }
};

const filteredActivities = computed(() => {
    if (activeFilter.value === 'all') return props.activities;
    if (activeFilter.value === 'open_tasks') {
        return props.activities.filter((a) => a.type === 'task' && !a.completed_at);
    }
    return props.activities.filter((a) => a.type === activeFilter.value);
});

const openTaskCount = computed(() => props.activities.filter((a) => a.type === 'task' && !a.completed_at).length);

const formatDateTime = (iso) => formatUsDateTime(iso);

const formatDateOnly = (iso) => formatUsDate(iso);

const typeMeta = (type) => TYPE_META[type] || TYPE_META.note;
</script>

<template>
    <section
        aria-label="Activity timeline"
        class="overflow-hidden rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm sm:p-6"
    >
        <!-- Header -->
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-4">
            <div>
                <h3 class="text-base font-bold text-slate-900">Activity Timeline</h3>
                <p class="mt-0.5 text-xs font-medium text-slate-600">
                    {{ activities.length }} {{ activities.length === 1 ? 'entry' : 'entries' }}
                    <span v-if="openTaskCount > 0" class="text-amber-800">
                        · {{ openTaskCount }} open {{ openTaskCount === 1 ? 'task' : 'tasks' }}
                    </span>
                </p>
            </div>

            <button
                v-if="canCreate && !showComposer"
                type="button"
                @click="openComposerWithType('note')"
                class="inline-flex min-h-[40px] items-center rounded-lg bg-indigo-700 px-4 py-2 text-xs font-semibold tracking-wider text-white uppercase shadow-sm transition hover:bg-indigo-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-700"
            >
                + Log Activity
            </button>
        </div>

        <!-- Mobile-First Quick-Log Buttons -->
        <div v-if="canCreate" class="mt-4 flex flex-wrap gap-2">
            <button
                v-for="(meta, key) in TYPE_META"
                :key="key"
                type="button"
                @click="openComposerWithType(key)"
                :class="[
                    'inline-flex min-h-[40px] items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600',
                    showComposer && form.type === key
                        ? 'border-indigo-700 bg-indigo-700 text-white shadow-sm'
                        : 'border-slate-300 bg-slate-50 text-slate-800 hover:border-indigo-400 hover:bg-indigo-50',
                ]"
            >
                <span>+ {{ meta.label }}</span>
            </button>
        </div>

        <!-- Inline Composer -->
        <form
            v-if="canCreate && showComposer"
            @submit.prevent="submitEntry"
            class="mt-4 space-y-4 rounded-xl border border-indigo-200 bg-slate-50 p-4 sm:p-5"
        >
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-bold tracking-wider text-indigo-800 uppercase">
                    New {{ typeMeta(form.type).label }}
                </span>
                <button
                    type="button"
                    @click="cancelComposer"
                    class="text-xs font-semibold text-slate-600 hover:text-slate-900"
                >
                    Cancel
                </button>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                    <label for="act_title" class="mb-1 block text-xs font-semibold text-slate-700 uppercase">
                        Summary (optional)
                    </label>
                    <input
                        id="act_title"
                        v-model="form.title"
                        type="text"
                        placeholder="Short subject or topic..."
                        class="block min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                    />
                    <InputError :message="form.errors.title" class="mt-1" />
                </div>

                <div v-if="form.type === 'task'">
                    <label for="act_due" class="mb-1 block text-xs font-semibold text-slate-700 uppercase">
                        Due Date
                    </label>
                    <input
                        id="act_due"
                        v-model="form.due_at"
                        type="date"
                        class="block min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                    />
                    <InputError :message="form.errors.due_at" class="mt-1" />
                </div>
                <div v-else>
                    <label for="act_occurred" class="mb-1 block text-xs font-semibold text-slate-700 uppercase">
                        Date &amp; Time (optional)
                    </label>
                    <input
                        id="act_occurred"
                        v-model="form.occurred_at"
                        type="datetime-local"
                        class="block min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                    />
                    <InputError :message="form.errors.occurred_at" class="mt-1" />
                </div>
            </div>

            <div v-if="form.type === 'task' && teamMembers.length" class="sm:max-w-xs">
                <label for="act_assigned_to" class="mb-1 block text-xs font-semibold text-slate-700 uppercase">
                    Assign To (optional)
                </label>
                <select
                    id="act_assigned_to"
                    v-model="form.assigned_to"
                    class="block min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                >
                    <option value="">Unassigned</option>
                    <option v-for="member in teamMembers" :key="member.id" :value="member.id">
                        {{ member.name }}
                    </option>
                </select>
            </div>

            <div>
                <label for="act_body" class="mb-1 block text-xs font-semibold text-slate-700 uppercase">
                    Details *
                </label>
                <textarea
                    id="act_body"
                    v-model="form.body"
                    rows="3"
                    required
                    placeholder="Document conversation notes, pastoral visit details, or follow-up instructions..."
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                />
                <InputError :message="form.errors.body" class="mt-1" />
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <label
                    class="inline-flex min-h-[40px] cursor-pointer items-center gap-2 text-xs font-semibold text-slate-700"
                >
                    <input
                        v-model="form.is_pinned"
                        type="checkbox"
                        class="h-4 w-4 rounded border-slate-400 text-indigo-700 focus:ring-indigo-600"
                    />
                    Pin to top of timeline
                </label>

                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="cancelComposer"
                        class="min-h-[40px] rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 uppercase hover:bg-slate-100"
                    >
                        Cancel
                    </button>
                    <PrimaryButton :disabled="form.processing" class="min-h-[40px]">
                        {{ form.processing ? 'Saving...' : 'Save Entry' }}
                    </PrimaryButton>
                </div>
            </div>
        </form>

        <!-- Filter Chips -->
        <div
            v-if="activities.length > 0"
            class="mt-5 flex items-center gap-2 overflow-x-auto pb-1"
            role="tablist"
            aria-label="Filter timeline entries"
        >
            <button
                v-for="tab in [
                    { key: 'all', label: 'All' },
                    { key: 'open_tasks', label: `Open Tasks (${openTaskCount})` },
                    { key: 'note', label: 'Notes' },
                    { key: 'call', label: 'Calls' },
                    { key: 'email', label: 'Emails' },
                    { key: 'meeting', label: 'Meetings' },
                    { key: 'visit', label: 'Visits' },
                    { key: 'task', label: 'All Tasks' },
                ]"
                :key="tab.key"
                type="button"
                @click="activeFilter = tab.key"
                :class="[
                    'shrink-0 rounded-full border px-3 py-1.5 text-xs font-semibold whitespace-nowrap transition',
                    activeFilter === tab.key
                        ? 'border-slate-900 bg-slate-900 text-white'
                        : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-100',
                ]"
            >
                {{ tab.label }}
            </button>
        </div>

        <!-- Vertical Timeline List -->
        <ol v-if="filteredActivities.length > 0" class="relative mt-6 space-y-5 border-s-2 border-slate-200 ps-6">
            <li v-for="item in filteredActivities" :key="item.id" class="relative">
                <!-- Timeline Marker Dot -->
                <span
                    :class="[
                        'absolute -start-[33px] top-1.5 flex h-4 w-4 items-center justify-center rounded-full ring-4 ring-white',
                        item.completed_at ? 'bg-emerald-600 text-white' : typeMeta(item.type).dot,
                    ]"
                    aria-hidden="true"
                />

                <div
                    :class="[
                        'rounded-xl border p-4 shadow-sm transition',
                        item.is_pinned
                            ? 'border-indigo-300 bg-indigo-50/40'
                            : item.is_overdue
                              ? 'border-red-300 bg-red-50/40'
                              : 'border-slate-200 bg-white',
                    ]"
                >
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                :class="[
                                    'inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-semibold uppercase',
                                    typeMeta(item.type).badge,
                                ]"
                            >
                                {{ typeMeta(item.type).label }}
                            </span>
                            <span
                                v-if="item.is_pinned"
                                class="inline-flex items-center rounded-full border border-indigo-200 bg-indigo-100 px-2 py-0.5 text-[11px] font-semibold text-indigo-800"
                            >
                                Pinned
                            </span>
                            <span
                                v-if="item.type === 'task' && item.completed_at"
                                class="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800"
                            >
                                Completed
                            </span>
                            <span
                                v-else-if="item.is_overdue"
                                class="inline-flex items-center rounded-full border border-red-200 bg-red-100 px-2 py-0.5 text-[11px] font-semibold text-red-800"
                            >
                                Overdue
                            </span>
                        </div>

                        <div class="flex items-center gap-2">
                            <button
                                v-if="canUpdate && item.type === 'task'"
                                type="button"
                                @click="toggleComplete(item)"
                                class="min-h-[32px] rounded-md border border-slate-300 bg-white px-2.5 py-1 text-xs font-semibold text-slate-800 hover:bg-slate-100"
                            >
                                {{ item.completed_at ? 'Reopen' : 'Mark Done' }}
                            </button>
                            <button
                                v-if="canUpdate"
                                type="button"
                                @click="startEditActivity(item)"
                                class="min-h-[32px] rounded-md border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
                            >
                                Edit
                            </button>
                            <button
                                v-if="canUpdate"
                                type="button"
                                @click="togglePin(item)"
                                class="min-h-[32px] rounded-md border border-slate-300 bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                            >
                                {{ item.is_pinned ? 'Unpin' : 'Pin' }}
                            </button>
                            <button
                                v-if="canDelete"
                                type="button"
                                @click="deleteActivity(item)"
                                class="min-h-[32px] rounded-md px-2 py-1 text-xs font-semibold text-red-700 hover:bg-red-50"
                            >
                                Delete
                            </button>
                        </div>
                    </div>

                    <div v-if="editingActivityId === item.id" class="mt-3 space-y-3">
                        <input
                            v-model="editActivityForm.title"
                            type="text"
                            placeholder="Title (optional)"
                            class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                        <textarea
                            v-model="editActivityForm.body"
                            rows="3"
                            required
                            class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                        <div v-if="item.type === 'task'" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold text-slate-600 uppercase"
                                    >Due Date</label
                                >
                                <input
                                    v-model="editActivityForm.due_at"
                                    type="date"
                                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                />
                            </div>
                            <div v-if="teamMembers.length">
                                <label class="mb-1 block text-[11px] font-semibold text-slate-600 uppercase"
                                    >Assign To</label
                                >
                                <select
                                    v-model="editActivityForm.assigned_to"
                                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">Unassigned</option>
                                    <option v-for="member in teamMembers" :key="member.id" :value="String(member.id)">
                                        {{ member.name }}
                                    </option>
                                </select>
                            </div>
                        </div>
                        <div class="flex justify-end gap-2">
                            <button
                                type="button"
                                @click="cancelEditActivity"
                                class="min-h-[34px] rounded-md border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                :disabled="savingEdit"
                                @click="saveEditActivity(item)"
                                class="min-h-[34px] rounded-md bg-indigo-700 px-3.5 text-xs font-semibold text-white hover:bg-indigo-800 disabled:opacity-50"
                            >
                                {{ savingEdit ? 'Saving...' : 'Save' }}
                            </button>
                        </div>
                    </div>

                    <template v-else>
                        <h4
                            v-if="item.title"
                            :class="[
                                'mt-2 text-sm font-bold',
                                item.completed_at ? 'text-slate-500 line-through' : 'text-slate-900',
                            ]"
                        >
                            {{ item.title }}
                        </h4>

                        <p
                            :class="[
                                'mt-1.5 text-sm leading-relaxed whitespace-pre-wrap',
                                item.completed_at ? 'text-slate-500 line-through' : 'text-slate-800',
                            ]"
                        >
                            {{ item.body }}
                        </p>

                        <div
                            class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs font-medium text-slate-600"
                        >
                            <span>{{ formatDateTime(item.occurred_at) }}</span>
                            <span v-if="item.creator_name">by {{ item.creator_name }}</span>
                            <span v-if="item.assignee_name" class="text-indigo-800">
                                Assigned to {{ item.assignee_name }}
                            </span>
                            <span v-if="item.due_at && item.type === 'task'" class="font-semibold text-amber-800">
                                Due {{ formatDateOnly(item.due_at) }}
                            </span>
                        </div>
                    </template>
                </div>
            </li>
        </ol>

        <!-- Empty State -->
        <div v-else class="mt-6 rounded-xl border border-dashed border-slate-300 bg-slate-50 px-6 py-8 text-center">
            <p class="text-sm font-semibold text-slate-800">
                {{ activities.length === 0 ? 'No timeline entries yet.' : 'No entries match this filter.' }}
            </p>
            <p class="mt-1 text-xs text-slate-600">
                {{
                    activities.length === 0
                        ? 'Log a note, phone call, email, meeting, pastoral visit, or follow-up task above.'
                        : 'Select another filter chip to view more entries.'
                }}
            </p>
        </div>
    </section>
</template>
