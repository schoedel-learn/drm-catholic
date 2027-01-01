<script setup>
import { computed, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import AsyncContactPicker from '@/Components/AsyncContactPicker.vue';
import Pagination from '@/Components/Pagination.vue';
import { formatUsDate } from '@/utils/dates';
import { confirmAction } from '@/composables/useConfirm';

const props = defineProps({
    tasks: Object,
    view: {
        type: String,
        default: 'all_open',
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
    counts: {
        type: Object,
        default: () => ({ all_open: 0, my_open: 0, overdue: 0, due_this_week: 0, completed: 0 }),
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

const search = ref(props.filters.search || '');
const assigneeId = ref(props.filters.assignee_id ? String(props.filters.assignee_id) : '');
const showNewTask = ref(false);
const editingTaskId = ref(null);
const editTaskForm = ref({
    title: '',
    body: '',
    due_at: '',
    assigned_to: '',
});
const savingEdit = ref(false);

const startEditTask = (task) => {
    editingTaskId.value = task.id;
    editTaskForm.value = {
        title: task.title || '',
        body: task.body || '',
        due_at: task.due_at ? task.due_at.slice(0, 10) : '',
        assigned_to: task.assigned_to ? String(task.assigned_to) : '',
    };
};

const cancelEditTask = () => {
    editingTaskId.value = null;
};

const saveEditTask = (task) => {
    savingEdit.value = true;
    router.patch(
        route('activities.update', task.id),
        {
            title: editTaskForm.value.title || null,
            body: editTaskForm.value.body,
            due_at: editTaskForm.value.due_at || null,
            assigned_to: editTaskForm.value.assigned_to ? Number(editTaskForm.value.assigned_to) : null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                editingTaskId.value = null;
            },
            onFinish: () => {
                savingEdit.value = false;
            },
        },
    );
};

const taskForm = useForm({
    subject_type: 'contact',
    subject_id: '',
    type: 'task',
    title: '',
    body: '',
    due_at: '',
    assigned_to: '',
});

const taskSubjectEntityType = computed(() => {
    if (taskForm.subject_type === 'organization') return 'organizations';
    if (taskForm.subject_type === 'clergy') return 'clergy';
    return 'contacts';
});

const taskSubjectPlaceholder = computed(() => {
    if (taskForm.subject_type === 'organization') return 'Search organizations...';
    if (taskForm.subject_type === 'clergy') return 'Search clergy...';
    return 'Search contacts...';
});

const tabs = computed(() => [
    { key: 'all_open', label: 'All Open', count: props.counts.all_open },
    { key: 'my_open', label: 'My Tasks', count: props.counts.my_open },
    { key: 'overdue', label: 'Overdue', count: props.counts.overdue },
    { key: 'due_this_week', label: 'Due This Week', count: props.counts.due_this_week },
    { key: 'completed', label: 'Completed', count: props.counts.completed },
]);

const switchView = (nextView) => {
    router.get(
        route('tasks.index'),
        {
            view: nextView,
            search: search.value || undefined,
            assignee_id: assigneeId.value || undefined,
        },
        { preserveState: true, replace: true },
    );
};

const applyFilters = () => switchView(props.view);

const toggleComplete = (task) => {
    router.patch(route('activities.update', task.id), { completed: !task.completed_at }, { preserveScroll: true });
};

const deleteTask = async (task) => {
    const ok = await confirmAction({
        title: 'Delete Task',
        message: 'Delete this follow-up task?',
        confirmText: 'Delete',
    });
    if (ok) {
        router.delete(route('activities.destroy', task.id), { preserveScroll: true });
    }
};

const submitTask = () => {
    taskForm.post(route('activities.store'), {
        preserveScroll: true,
        onSuccess: () => {
            taskForm.reset('title', 'body', 'due_at', 'assigned_to', 'subject_id');
            showNewTask.value = false;
        },
    });
};

const formatDate = (iso) => formatUsDate(iso, 'No due date');
</script>

<template>
    <AppLayout title="Tasks">
        <template #header>
            <div class="flex flex-col justify-between gap-4 py-1 sm:flex-row sm:items-center">
                <div class="min-w-0">
                    <h2 class="text-2xl leading-tight font-bold tracking-tight text-slate-900">
                        Tasks &amp; Follow-Ups
                    </h2>
                    <p class="mt-1 text-sm font-medium text-slate-600">
                        Track pastoral follow-ups, phone calls, and administrative action items across your diocese.
                    </p>
                </div>
                <div class="flex shrink-0 items-center sm:ml-auto sm:justify-end">
                    <button
                        v-if="userPermissions.canCreate"
                        type="button"
                        @click="showNewTask = !showNewTask"
                        class="inline-flex min-h-[42px] items-center rounded-lg bg-indigo-700 px-4 py-2.5 text-xs font-semibold tracking-wider whitespace-nowrap text-white uppercase shadow-sm transition hover:bg-indigo-800"
                    >
                        {{ showNewTask ? 'Cancel' : '+ New Task' }}
                    </button>
                </div>
            </div>
        </template>

        <div class="py-10 sm:py-12">
            <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
                <!-- Inline New Task Form -->
                <form
                    v-if="showNewTask"
                    @submit.prevent="submitTask"
                    class="grid grid-cols-1 gap-4 rounded-xl border border-indigo-200 bg-white p-6 shadow-sm sm:grid-cols-2"
                >
                    <h3 class="text-base font-semibold text-slate-900 sm:col-span-2">Create Follow-Up Task</h3>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Record Type</label>
                        <select
                            v-model="taskForm.subject_type"
                            @change="taskForm.subject_id = ''"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option value="contact">Contact</option>
                            <option value="organization">Organization</option>
                            <option value="clergy">Clergy</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                            >Link to Record *</label
                        >
                        <AsyncContactPicker
                            v-model="taskForm.subject_id"
                            :entity-type="taskSubjectEntityType"
                            :placeholder="taskSubjectPlaceholder"
                            required
                        />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Task Title</label>
                        <input
                            v-model="taskForm.title"
                            type="text"
                            placeholder="e.g., Confirm pastor installation date"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Details *</label>
                        <textarea
                            v-model="taskForm.body"
                            rows="2"
                            required
                            placeholder="Notes or next steps..."
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Due Date</label>
                        <input
                            v-model="taskForm.due_at"
                            type="date"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Assign To</label>
                        <select
                            v-model="taskForm.assigned_to"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        >
                            <option value="">Unassigned</option>
                            <option v-for="member in teamMembers" :key="member.id" :value="member.id">
                                {{ member.name }}
                            </option>
                        </select>
                    </div>
                    <div class="flex justify-end gap-2 sm:col-span-2">
                        <button
                            type="button"
                            @click="showNewTask = false"
                            class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="taskForm.processing"
                            class="rounded-lg bg-indigo-700 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-800"
                        >
                            Save Task
                        </button>
                    </div>
                </form>

                <!-- Tabs & Filters -->
                <div class="rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm">
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                        <div class="flex gap-2 overflow-x-auto pb-1">
                            <button
                                v-for="tab in tabs"
                                :key="tab.key"
                                type="button"
                                @click="switchView(tab.key)"
                                :class="[
                                    'inline-flex shrink-0 items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-semibold transition',
                                    view === tab.key
                                        ? 'bg-indigo-700 text-white'
                                        : 'bg-slate-100 text-slate-700 hover:bg-slate-200',
                                ]"
                            >
                                <span>{{ tab.label }}</span>
                                <span
                                    :class="[
                                        'rounded-full px-1.5 py-0.5 text-[10px] tabular-nums',
                                        view === tab.key
                                            ? 'bg-white/20 text-white'
                                            : tab.key === 'overdue' && tab.count > 0
                                              ? 'bg-red-100 text-red-800'
                                              : 'bg-white text-slate-700',
                                    ]"
                                >
                                    {{ tab.count }}
                                </span>
                            </button>
                        </div>

                        <form @submit.prevent="applyFilters" class="flex flex-wrap items-center gap-2">
                            <input
                                v-model="search"
                                type="search"
                                placeholder="Search tasks..."
                                class="min-w-[180px] flex-1 rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600 sm:flex-none"
                            />
                            <select
                                v-model="assigneeId"
                                @change="applyFilters"
                                class="rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            >
                                <option value="">All Assignees</option>
                                <option v-for="member in teamMembers" :key="member.id" :value="String(member.id)">
                                    {{ member.name }}
                                </option>
                            </select>
                            <button
                                type="submit"
                                class="rounded-lg bg-slate-900 px-3.5 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                            >
                                Filter
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Tasks List -->
                <div class="space-y-3">
                    <div
                        v-for="task in tasks.data"
                        :key="task.id"
                        class="flex items-start gap-4 rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm transition hover:border-indigo-200"
                    >
                        <button
                            v-if="userPermissions.canUpdate"
                            type="button"
                            @click="toggleComplete(task)"
                            :aria-label="task.completed_at ? 'Reopen task' : 'Mark task complete'"
                            :class="[
                                'mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded border transition',
                                task.completed_at
                                    ? 'border-emerald-600 bg-emerald-600 text-white'
                                    : 'border-slate-300 bg-white hover:border-indigo-600',
                            ]"
                        >
                            <svg
                                v-if="task.completed_at"
                                class="h-3.5 w-3.5"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="3"
                                    d="M5 13l4 4L19 7"
                                />
                            </svg>
                        </button>

                        <div v-if="editingTaskId === task.id" class="min-w-0 flex-1 space-y-3">
                            <input
                                v-model="editTaskForm.title"
                                type="text"
                                placeholder="Task title"
                                class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                            <textarea
                                v-model="editTaskForm.body"
                                rows="2"
                                required
                                class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold text-slate-600 uppercase"
                                        >Due Date</label
                                    >
                                    <input
                                        v-model="editTaskForm.due_at"
                                        type="date"
                                        class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                    />
                                </div>
                                <div>
                                    <label class="mb-1 block text-[11px] font-semibold text-slate-600 uppercase"
                                        >Assign To</label
                                    >
                                    <select
                                        v-model="editTaskForm.assigned_to"
                                        class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                    >
                                        <option value="">Unassigned</option>
                                        <option
                                            v-for="member in teamMembers"
                                            :key="member.id"
                                            :value="String(member.id)"
                                        >
                                            {{ member.name }}
                                        </option>
                                    </select>
                                </div>
                            </div>
                            <div class="flex justify-end gap-2">
                                <button
                                    type="button"
                                    @click="cancelEditTask"
                                    class="min-h-[36px] rounded-lg border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="button"
                                    :disabled="savingEdit"
                                    @click="saveEditTask(task)"
                                    class="min-h-[36px] rounded-lg bg-indigo-700 px-3.5 text-xs font-semibold text-white hover:bg-indigo-800 disabled:opacity-50"
                                >
                                    {{ savingEdit ? 'Saving...' : 'Save' }}
                                </button>
                            </div>
                        </div>

                        <div v-else class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <p
                                    :class="[
                                        'text-sm font-semibold',
                                        task.completed_at ? 'text-slate-500 line-through' : 'text-slate-900',
                                    ]"
                                >
                                    {{ task.title || task.body }}
                                </p>
                                <span
                                    v-if="task.is_overdue"
                                    class="rounded-full bg-red-100 px-2 py-0.5 text-[11px] font-semibold text-red-800"
                                >
                                    Overdue
                                </span>
                                <span
                                    v-else-if="task.completed_at"
                                    class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800"
                                >
                                    Completed
                                </span>
                            </div>
                            <p v-if="task.title && task.body" class="mt-1 text-sm text-slate-600">
                                {{ task.body }}
                            </p>
                            <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
                                <Link
                                    v-if="task.subject_url"
                                    :href="task.subject_url"
                                    class="font-medium text-indigo-700 hover:underline"
                                >
                                    {{ task.subject_type_label }}: {{ task.subject_label }}
                                </Link>
                                <span>Due: {{ formatDate(task.due_at) }}</span>
                                <span v-if="task.assignee_name">Assigned to: {{ task.assignee_name }}</span>
                                <span v-else-if="task.creator_name">Created by: {{ task.creator_name }}</span>
                            </div>
                        </div>

                        <div v-if="editingTaskId !== task.id" class="flex shrink-0 items-center gap-2">
                            <button
                                v-if="userPermissions.canUpdate"
                                type="button"
                                @click="startEditTask(task)"
                                class="min-h-[34px] rounded-md px-2 text-xs font-semibold text-indigo-700 hover:bg-indigo-50"
                            >
                                Edit
                            </button>
                            <button
                                v-if="userPermissions.canDelete"
                                type="button"
                                @click="deleteTask(task)"
                                class="min-h-[34px] rounded-md px-2 text-xs font-semibold text-red-600 hover:bg-red-50"
                            >
                                Delete
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="!tasks.data?.length"
                        class="rounded-xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center"
                    >
                        <p class="text-sm font-medium text-slate-700">No tasks in this view.</p>
                        <p class="mt-1 text-xs text-slate-500">
                            Create a task above or log follow-up tasks from any Contact, Organization, or Clergy
                            profile.
                        </p>
                    </div>
                </div>

                <Pagination v-if="tasks.links?.length > 3" :paginator="tasks" />
            </div>
        </div>
    </AppLayout>
</template>
