<script setup>
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import ActivityTimeline from '@/Components/ActivityTimeline.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { confirmAction } from '@/composables/useConfirm';

const props = defineProps({
    organization: Object,
    customFields: {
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
    teamMembers: {
        type: Array,
        default: () => [],
    },
    userPermissions: {
        type: Object,
        default: () => ({ canCreate: false, canUpdate: false, canDelete: false }),
    },
});

const showAddGroup = ref(false);
const selectedGroupId = ref('');
const groupForm = useForm({
    member_type: 'organization',
    member_id: props.organization.id,
    role: '',
});

const submitGroupMembership = () => {
    if (!selectedGroupId.value) return;
    groupForm.member_id = props.organization.id;
    groupForm.post(route('groups.members.store', selectedGroupId.value), {
        preserveScroll: true,
        onSuccess: () => {
            selectedGroupId.value = '';
            groupForm.reset('role');
            showAddGroup.value = false;
        },
    });
};

const deleteOrganization = async () => {
    const ok = await confirmAction({
        title: 'Delete Organization',
        message: 'Are you sure you want to delete this organization?',
        confirmText: 'Delete',
    });
    if (ok) {
        router.delete(route('organizations.destroy', props.organization.id));
    }
};

const formatAddress = (address) => {
    if (!address) return null;
    const parts = [address.street, address.city, address.state, address.zip].filter(Boolean);
    return parts.length ? parts.join(', ') : null;
};

const googleMapsUrl = (org) => {
    if (org.google_maps_url) return org.google_maps_url;
    const query = org.google_formatted_address || formatAddress(org.address);
    if (!query) return null;
    return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(query)}`;
};

const formatCustomValue = (value) => {
    if (value === null || value === undefined || value === '') return '—';
    if (typeof value === 'boolean') return value ? 'Yes' : 'No';
    if (Array.isArray(value)) return value.join(', ');
    return value;
};
</script>

<template>
    <AppLayout :title="organization.name">
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <Link :href="route('organizations.index')" class="text-sm text-indigo-700 hover:text-indigo-800">
                        ← Organizations
                    </Link>
                    <div class="mt-1 flex items-center gap-3">
                        <h2 class="text-xl leading-tight font-semibold text-slate-800">{{ organization.name }}</h2>
                        <span
                            v-if="organization.entity_type"
                            class="rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-medium text-indigo-700"
                        >
                            {{ organization.entity_type.name }}
                        </span>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <Link
                        v-if="userPermissions.canUpdate"
                        :href="route('organizations.edit', organization.id)"
                        class="rounded-md bg-indigo-700 px-4 py-2 text-xs font-semibold tracking-wider text-white uppercase hover:bg-indigo-800"
                    >
                        Edit
                    </Link>
                    <button
                        v-if="userPermissions.canDelete"
                        @click="deleteOrganization"
                        class="rounded-md bg-red-100 px-4 py-2 text-xs font-semibold tracking-wider text-red-700 uppercase hover:bg-red-200"
                    >
                        Delete
                    </button>
                </div>
            </div>
        </template>

        <div class="py-10">
            <div class="mx-auto max-w-5xl space-y-6 sm:px-6 lg:px-8">
                <!-- Core Details -->
                <div class="overflow-hidden bg-white p-6 shadow-sm sm:rounded-lg">
                    <h3 class="mb-4 text-base font-semibold text-slate-900">Organization Details</h3>
                    <dl class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">Primary Email</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ organization.email || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">Secondary Email</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ organization.secondary_email || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">Primary Phone</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ organization.phone || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">Secondary Phone</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ organization.secondary_phone || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">Website</dt>
                            <dd class="mt-1 text-sm text-slate-900">
                                <a
                                    v-if="organization.website"
                                    :href="organization.website"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="text-indigo-700 hover:underline"
                                >
                                    {{ organization.website }}
                                </a>
                                <span v-else>—</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">Address</dt>
                            <dd class="mt-1 text-sm text-slate-900">
                                {{
                                    organization.google_formatted_address || formatAddress(organization.address) || '—'
                                }}
                                <a
                                    v-if="googleMapsUrl(organization)"
                                    :href="googleMapsUrl(organization)"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="ml-2 text-xs text-indigo-700 hover:underline"
                                >
                                    Map ↗
                                </a>
                            </dd>
                        </div>
                    </dl>
                </div>

                <!-- Assigned Clergy -->
                <div class="overflow-hidden bg-white p-6 shadow-sm sm:rounded-lg">
                    <div class="mb-4 flex items-center justify-between">
                        <h3 class="text-base font-semibold text-slate-900">Assigned Clergy</h3>
                        <Link :href="route('clergy.index')" class="text-sm font-medium text-indigo-700 hover:underline">
                            Manage Clergy →
                        </Link>
                    </div>
                    <ul v-if="organization.clergy_assignments?.length" class="divide-y divide-slate-200">
                        <li
                            v-for="assignment in organization.clergy_assignments"
                            :key="assignment.id"
                            class="flex items-center justify-between py-3 first:pt-0 last:pb-0"
                        >
                            <div>
                                <Link
                                    v-if="assignment.clergy"
                                    :href="route('clergy.show', assignment.clergy.id)"
                                    class="text-sm font-medium text-indigo-700 hover:underline"
                                >
                                    {{ assignment.clergy.contact?.title ? `${assignment.clergy.contact.title} ` : '' }}
                                    {{ assignment.clergy.contact?.first_name }}
                                    {{ assignment.clergy.contact?.last_name }}
                                </Link>
                                <p class="text-xs text-slate-600">
                                    {{ assignment.role }}
                                    <span v-if="assignment.is_primary"> · Primary</span>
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
                    <p v-else class="text-sm text-slate-600">No clergy currently assigned to this organization.</p>
                </div>

                <!-- Associated Contacts -->
                <div class="overflow-hidden bg-white p-6 shadow-sm sm:rounded-lg">
                    <div class="mb-4 flex items-center justify-between">
                        <h3 class="text-base font-semibold text-slate-900">
                            Staff &amp; Contacts ({{ organization.contacts?.length || 0 }})
                        </h3>
                        <Link
                            v-if="userPermissions.canCreate"
                            :href="route('contacts.create')"
                            class="text-sm font-medium text-indigo-700 hover:underline"
                        >
                            + Add Contact
                        </Link>
                    </div>
                    <ul v-if="organization.contacts?.length" class="divide-y divide-slate-200">
                        <li
                            v-for="contact in organization.contacts"
                            :key="contact.id"
                            class="flex items-center justify-between py-3 first:pt-0 last:pb-0"
                        >
                            <div>
                                <Link
                                    :href="route('contacts.show', contact.id)"
                                    class="text-sm font-medium text-indigo-700 hover:underline"
                                >
                                    {{ contact.first_name }} {{ contact.last_name }}
                                </Link>
                                <p class="text-xs text-slate-600">{{ contact.role }}</p>
                            </div>
                            <div class="text-right text-xs text-slate-600">
                                <div>{{ contact.email || '—' }}</div>
                                <div>{{ contact.phone || '' }}</div>
                            </div>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-slate-600">No contacts linked to this organization yet.</p>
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
                                {{ formatCustomValue(organization.custom_data?.[field.key]) }}
                            </dd>
                        </div>
                    </dl>
                </div>

                <!-- Groups & Deaneries -->
                <div class="overflow-hidden bg-white p-6 shadow-sm sm:rounded-lg">
                    <div class="mb-4 flex items-center justify-between gap-2">
                        <div>
                            <h3 class="text-base font-semibold text-slate-900">Deaneries &amp; Groups</h3>
                            <p class="text-xs text-slate-600">Deanery groupings, councils, and diocesan lists.</p>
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
                            placeholder="Role (e.g., Deanery Seat)"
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
                    <p v-else class="text-sm text-slate-500">Not assigned to any deaneries or groups yet.</p>
                </div>

                <!-- Constituent Activity Timeline -->
                <ActivityTimeline
                    subject-type="organization"
                    :subject-id="organization.id"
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
