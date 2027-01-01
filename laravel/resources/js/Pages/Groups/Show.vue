<script setup>
import { computed, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import AsyncContactPicker from '@/Components/AsyncContactPicker.vue';
import { copyToClipboard } from '@/utils/clipboard';
import { formatUsDate } from '@/utils/dates';
import { confirmAction } from '@/composables/useConfirm';

const props = defineProps({
    group: Object,
    members: {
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
    colorOptions: {
        type: Array,
        default: () => [],
    },
    userPermissions: {
        type: Object,
        default: () => ({ canCreate: false, canUpdate: false, canDelete: false }),
    },
});

const showAddMember = ref(false);
const showEdit = ref(false);
const copiedEmails = ref(false);

const memberForm = useForm({
    member_type: 'contact',
    member_id: '',
    role: '',
    start_date: '',
    end_date: '',
    notes: '',
});

const editForm = useForm({
    name: props.group.name,
    type: props.group.type,
    description: props.group.description || '',
    color: props.group.color || 'indigo',
    is_active: Boolean(props.group.is_active),
});

const emailsList = computed(() => [...new Set(props.members.map((m) => m.email).filter(Boolean))]);

const copyEmails = async () => {
    const text = emailsList.value.join('; ');
    if (!text) return;
    await copyToClipboard(text);
    copiedEmails.value = true;
    setTimeout(() => (copiedEmails.value = false), 2000);
};

const submitMember = () => {
    memberForm.post(route('groups.members.store', props.group.id), {
        preserveScroll: true,
        onSuccess: () => {
            memberForm.reset('member_id', 'role', 'start_date', 'end_date', 'notes');
            showAddMember.value = false;
        },
    });
};

const removeMember = async (membership) => {
    const ok = await confirmAction({
        title: 'Remove Member',
        message: `Remove ${membership.name} from ${props.group.name}?`,
        confirmText: 'Remove',
    });
    if (ok) {
        router.delete(route('groups.members.destroy', [props.group.id, membership.id]), {
            preserveScroll: true,
        });
    }
};

const submitEdit = () => {
    editForm.put(route('groups.update', props.group.id), {
        preserveScroll: true,
        onSuccess: () => {
            showEdit.value = false;
        },
    });
};

const deleteGroup = async () => {
    const ok = await confirmAction({
        title: 'Delete Group',
        message: `Delete "${props.group.name}" and all memberships?`,
        confirmText: 'Delete',
    });
    if (ok) {
        router.delete(route('groups.destroy', props.group.id));
    }
};
</script>

<template>
    <AppLayout :title="group.name">
        <template #header>
            <div class="flex flex-col justify-between gap-4 py-1 sm:flex-row sm:items-center">
                <div class="min-w-0">
                    <Link :href="route('groups.index')" class="text-sm text-indigo-700 hover:underline">
                        ← Groups &amp; Councils
                    </Link>
                    <div class="mt-1 flex flex-wrap items-center gap-2.5">
                        <h2 class="text-2xl leading-tight font-bold tracking-tight text-slate-900">
                            {{ group.name }}
                        </h2>
                        <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-semibold text-indigo-800">
                            {{ group.type_label }}
                        </span>
                    </div>
                    <p v-if="group.description" class="mt-1 text-sm text-slate-600">
                        {{ group.description }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-if="userPermissions.canUpdate"
                        type="button"
                        @click="showEdit = !showEdit"
                        class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        {{ showEdit ? 'Close Edit' : 'Edit Group' }}
                    </button>
                    <button
                        v-if="userPermissions.canDelete"
                        type="button"
                        @click="deleteGroup"
                        class="rounded-lg bg-red-100 px-3.5 py-2 text-xs font-semibold text-red-700 hover:bg-red-200"
                    >
                        Delete
                    </button>
                </div>
            </div>
        </template>

        <div class="py-10 sm:py-12">
            <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
                <!-- Edit Group Form -->
                <form
                    v-if="showEdit"
                    @submit.prevent="submitEdit"
                    class="grid grid-cols-1 gap-4 rounded-xl border border-slate-300/80 bg-white p-6 shadow-sm sm:grid-cols-2"
                >
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Name</label>
                        <input
                            v-model="editForm.name"
                            type="text"
                            required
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
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Description</label>
                        <textarea
                            v-model="editForm.description"
                            rows="2"
                            class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div class="flex items-center gap-4">
                        <label class="flex items-center gap-2 text-sm text-slate-700">
                            <input
                                v-model="editForm.is_active"
                                type="checkbox"
                                class="rounded border-slate-300 text-indigo-700"
                            />
                            Active
                        </label>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button
                            type="submit"
                            :disabled="editForm.processing"
                            class="rounded-lg bg-indigo-700 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-800"
                        >
                            Save Changes
                        </button>
                    </div>
                </form>

                <!-- Roster Card -->
                <div class="overflow-hidden rounded-xl border border-slate-300/80 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-6">
                        <h3 class="text-base font-semibold text-slate-900">Roster ({{ members.length }})</h3>
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                v-if="emailsList.length"
                                type="button"
                                @click="copyEmails"
                                class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            >
                                {{ copiedEmails ? 'Copied Emails!' : `Copy Emails (${emailsList.length})` }}
                            </button>
                            <a
                                v-if="members.length"
                                :href="route('groups.export', group.id)"
                                class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            >
                                Export Roster CSV
                            </a>
                            <button
                                v-if="userPermissions.canUpdate"
                                type="button"
                                @click="showAddMember = !showAddMember"
                                class="rounded-lg bg-indigo-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-indigo-800"
                            >
                                {{ showAddMember ? 'Cancel' : '+ Add Member' }}
                            </button>
                        </div>
                    </div>

                    <!-- Add Member Form -->
                    <form
                        v-if="showAddMember"
                        @submit.prevent="submitMember"
                        class="grid grid-cols-1 gap-3 border-b border-slate-200 bg-indigo-50/40 p-5 sm:grid-cols-2 lg:grid-cols-4"
                    >
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Member Type</label>
                            <select
                                v-model="memberForm.member_type"
                                @change="memberForm.member_id = ''"
                                class="block w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            >
                                <option value="contact">Contact</option>
                                <option value="organization">Organization</option>
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Member *</label>
                            <AsyncContactPicker
                                v-if="memberForm.member_type === 'contact'"
                                v-model="memberForm.member_id"
                                required
                                placeholder="Search contacts..."
                            />
                            <select
                                v-else
                                v-model="memberForm.member_id"
                                required
                                class="block min-h-[42px] w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            >
                                <option value="">Select organization...</option>
                                <option v-for="opt in organizations" :key="opt.id" :value="opt.id">
                                    {{ opt.label }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase"
                                >Role in Group</label
                            >
                            <input
                                v-model="memberForm.role"
                                type="text"
                                placeholder="e.g., Chair, Secretary, Member"
                                class="block w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">Start</label>
                                <input
                                    v-model="memberForm.start_date"
                                    type="date"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700 uppercase">End</label>
                                <input
                                    v-model="memberForm.end_date"
                                    type="date"
                                    class="block w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                />
                            </div>
                        </div>
                        <div class="flex justify-end sm:col-span-2 lg:col-span-4">
                            <button
                                type="submit"
                                :disabled="memberForm.processing"
                                class="rounded-lg bg-indigo-700 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-800"
                            >
                                Save Member
                            </button>
                        </div>
                    </form>

                    <!-- Roster List -->
                    <template v-if="members.length">
                        <!-- Mobile Card List -->
                        <div class="divide-y divide-slate-200 md:hidden">
                            <div v-for="m in members" :key="`card-${m.id}`" class="space-y-1.5 p-4">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <Link :href="m.url" class="text-sm font-semibold text-indigo-700 hover:underline">
                                        {{ m.name }}
                                    </Link>
                                    <span
                                        :class="[
                                            'shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-semibold',
                                            m.member_type === 'contact'
                                                ? 'bg-blue-100 text-blue-800'
                                                : 'bg-purple-100 text-purple-800',
                                        ]"
                                    >
                                        {{ m.member_type_label }}
                                    </span>
                                </div>
                                <p class="text-xs font-medium text-slate-700">
                                    {{ m.role || 'Member' }}
                                    <span v-if="m.start_date || m.end_date" class="text-slate-500">
                                        · {{ m.start_date ? formatUsDate(m.start_date) : '—' }} →
                                        {{ m.end_date ? formatUsDate(m.end_date) : 'Present' }}
                                    </span>
                                </p>
                                <p v-if="m.email || m.phone" class="truncate text-xs text-slate-500">
                                    {{ [m.email, m.phone].filter(Boolean).join(' · ') }}
                                </p>
                                <div v-if="userPermissions.canUpdate" class="pt-1">
                                    <button
                                        type="button"
                                        @click="removeMember(m)"
                                        class="min-h-[34px] text-xs font-semibold text-red-600 hover:underline"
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
                                        <th
                                            class="px-6 py-3 text-left text-xs font-semibold tracking-wider text-slate-600 uppercase"
                                        >
                                            Member
                                        </th>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-semibold tracking-wider text-slate-600 uppercase"
                                        >
                                            Type
                                        </th>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-semibold tracking-wider text-slate-600 uppercase"
                                        >
                                            Role
                                        </th>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-semibold tracking-wider text-slate-600 uppercase"
                                        >
                                            Term
                                        </th>
                                        <th
                                            class="px-6 py-3 text-right text-xs font-semibold tracking-wider text-slate-600 uppercase"
                                        >
                                            Actions
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200 bg-white">
                                    <tr v-for="m in members" :key="m.id">
                                        <td class="px-6 py-4">
                                            <Link :href="m.url" class="font-semibold text-indigo-700 hover:underline">
                                                {{ m.name }}
                                            </Link>
                                            <div class="text-xs text-slate-500">
                                                {{ [m.email, m.phone].filter(Boolean).join(' · ') || '—' }}
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span
                                                :class="[
                                                    'rounded-full px-2.5 py-0.5 text-xs font-semibold',
                                                    m.member_type === 'contact'
                                                        ? 'bg-blue-100 text-blue-800'
                                                        : 'bg-purple-100 text-purple-800',
                                                ]"
                                            >
                                                {{ m.member_type_label }}
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 text-sm whitespace-nowrap text-slate-800">
                                            {{ m.role || 'Member' }}
                                        </td>
                                        <td class="px-6 py-4 text-xs whitespace-nowrap text-slate-600">
                                            <span v-if="m.start_date || m.end_date">
                                                {{ m.start_date ? formatUsDate(m.start_date) : '—' }} →
                                                {{ m.end_date ? formatUsDate(m.end_date) : 'Present' }}
                                            </span>
                                            <span v-else>—</span>
                                            <span
                                                v-if="m.is_expired"
                                                class="ml-1.5 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800"
                                            >
                                                Term Ended
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 text-right whitespace-nowrap">
                                            <button
                                                v-if="userPermissions.canUpdate"
                                                type="button"
                                                @click="removeMember(m)"
                                                class="text-xs font-medium text-red-600 hover:text-red-800"
                                            >
                                                Remove
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </template>

                    <div v-else class="p-8 text-center text-sm text-slate-600">No members added to this group yet.</div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
