<script setup>
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import ActivityTimeline from '@/Components/ActivityTimeline.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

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
    activities: {
        type: Array,
        default: () => [],
    },
    userPermissions: {
        type: Object,
        default: () => ({ canCreate: false, canUpdate: false, canDelete: false }),
    },
});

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

const removePosition = (positionId) => {
    if (confirm('Remove this position?')) {
        router.delete(route('contacts.positions.destroy', [props.contact.id, positionId]), {
            preserveScroll: true,
        });
    }
};

const deleteContact = () => {
    if (confirm('Are you sure you want to delete this contact?')) {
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
                                Supports stacked curia roles and cross-entity roles (e.g., Diocese + Catholic Charities).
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
                            <label class="block text-xs font-medium text-slate-700">Organization</label>
                            <select
                                v-model="positionForm.organization_id"
                                required
                                class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            >
                                <option value="">Select organization...</option>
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
                                <input v-model="positionForm.is_primary" type="checkbox" class="rounded border-slate-300 text-indigo-700" />
                                Primary position
                            </label>
                            <label class="flex items-center gap-2 text-xs text-slate-700">
                                <input v-model="positionForm.is_liaison" type="checkbox" class="rounded border-slate-300 text-indigo-700" />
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
                                    <span v-if="pos.role_definition && pos.local_title" class="text-slate-500">
                                        · Standard: {{ pos.role_definition.common_name }}
                                    </span>
                                    <span v-if="pos.start_date" class="text-slate-500">
                                        · Since {{ pos.start_date }}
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
                                    Started {{ assignment.start_date?.substring(0, 10) }}
                                    <span v-if="assignment.end_date">
                                        · Ended {{ assignment.end_date.substring(0, 10) }}</span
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
                            <p class="text-xs text-slate-600">Councils, committees, boards, ministry lists, and formation cohorts.</p>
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
                        <select v-model="selectedGroupId" required class="rounded-md border-slate-300 text-sm focus:border-indigo-600 focus:ring-indigo-600">
                            <option value="">Select group...</option>
                            <option v-for="g in availableGroups" :key="g.id" :value="g.id">{{ g.name }}</option>
                        </select>
                        <input v-model="groupForm.role" type="text" placeholder="Role (e.g., Chair, Member)" class="rounded-md border-slate-300 text-sm focus:border-indigo-600 focus:ring-indigo-600" />
                        <button type="submit" :disabled="groupForm.processing" class="rounded-md bg-indigo-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-800">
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

                <!-- Constituent Activity Timeline -->
                <ActivityTimeline
                    subject-type="contact"
                    :subject-id="contact.id"
                    :activities="activities"
                    :can-create="userPermissions.canCreate"
                    :can-update="userPermissions.canUpdate"
                    :can-delete="userPermissions.canDelete"
                />
            </div>
        </div>
    </AppLayout>
</template>
