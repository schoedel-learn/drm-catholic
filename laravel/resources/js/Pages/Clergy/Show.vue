<script setup>
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import ActivityTimeline from '@/Components/ActivityTimeline.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { formatUsDate, todayIsoLocal } from '@/utils/dates';
import { confirmAction } from '@/composables/useConfirm';

const props = defineProps({
    clergy: Object,
    organizations: Array,
    roleOptions: Array,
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

const showAssignmentForm = ref(false);

const assignmentForm = useForm({
    organization_id: '',
    role: 'Pastor',
    start_date: todayIsoLocal(),
    end_date: '',
    is_primary: true,
    status: 'active',
    decree_number: '',
    notes: '',
});

const submitAssignment = () => {
    assignmentForm.post(route('clergy.assignments.store', props.clergy.id), {
        preserveScroll: true,
        onSuccess: () => {
            assignmentForm.reset();
            assignmentForm.role = 'Pastor';
            assignmentForm.status = 'active';
            assignmentForm.is_primary = true;
            assignmentForm.start_date = todayIsoLocal();
            showAssignmentForm.value = false;
        },
    });
};

const removeAssignment = async (assignmentId) => {
    const ok = await confirmAction({
        title: 'Remove Assignment',
        message: 'Remove this assignment record?',
        confirmText: 'Remove',
    });
    if (ok) {
        router.delete(route('clergy.assignments.destroy', [props.clergy.id, assignmentId]), {
            preserveScroll: true,
        });
    }
};

const deleteClergy = async () => {
    const ok = await confirmAction({
        title: 'Delete Clergy Record',
        message: 'Delete this clergy record?',
        confirmText: 'Delete',
    });
    if (ok) {
        router.delete(route('clergy.destroy', props.clergy.id));
    }
};
</script>

<template>
    <AppLayout :title="`${clergy.contact?.first_name || ''} ${clergy.contact?.last_name || ''}`">
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <Link :href="route('clergy.index')" class="text-sm text-indigo-700 hover:text-indigo-800">
                        ← Clergy Directory
                    </Link>
                    <h2 class="mt-1 text-xl leading-tight font-semibold text-slate-800">
                        {{ clergy.contact?.title ? `${clergy.contact.title} ` : '' }}
                        {{ clergy.contact?.first_name }} {{ clergy.contact?.last_name }}
                    </h2>
                    <p class="text-sm text-slate-600 capitalize">
                        {{ clergy.ordination_type?.replace('_', ' ') }} · {{ clergy.status }}
                    </p>
                </div>
                <div class="flex gap-2">
                    <Link
                        v-if="clergy.contact"
                        :href="route('contacts.show', clergy.contact.id)"
                        class="rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 uppercase hover:bg-slate-100/80"
                    >
                        Contact Record
                    </Link>
                    <Link
                        v-if="userPermissions.canUpdate"
                        :href="route('clergy.edit', clergy.id)"
                        class="rounded-md bg-indigo-700 px-4 py-2 text-xs font-semibold text-white uppercase hover:bg-indigo-800"
                    >
                        Edit
                    </Link>
                    <button
                        v-if="userPermissions.canDelete"
                        @click="deleteClergy"
                        class="rounded-md bg-red-100 px-4 py-2 text-xs font-semibold text-red-700 uppercase hover:bg-red-200"
                    >
                        Delete
                    </button>
                </div>
            </div>
        </template>

        <div class="py-10">
            <div class="mx-auto max-w-5xl space-y-6 sm:px-6 lg:px-8">
                <!-- Profile Card -->
                <div class="rounded-xl bg-white p-6 shadow-sm">
                    <h3 class="mb-4 text-base font-semibold text-slate-900">Canonical &amp; Contact Details</h3>
                    <dl class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">Email</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ clergy.contact?.email || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">Phone</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ clergy.contact?.phone || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">Ordination Date</dt>
                            <dd class="mt-1 text-sm text-slate-900">
                                {{ clergy.ordination_date ? formatUsDate(clergy.ordination_date) : '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">
                                Ordination Diocese
                            </dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ clergy.ordination_diocese || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">Incardination</dt>
                            <dd class="mt-1 text-sm text-slate-900">
                                {{ clergy.incardination_status || '—' }}
                                <span v-if="clergy.incardination_diocese">({{ clergy.incardination_diocese }})</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-slate-600 uppercase">Languages</dt>
                            <dd class="mt-1 text-sm text-slate-900">
                                {{ clergy.languages?.length ? clergy.languages.join(', ') : '—' }}
                            </dd>
                        </div>
                    </dl>

                    <div
                        v-if="clergy.faculties && Object.keys(clergy.faculties).length"
                        class="mt-5 border-t border-slate-200 pt-4"
                    >
                        <div class="text-xs font-medium tracking-wider text-slate-600 uppercase">Faculties</div>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <span
                                v-for="(enabled, name) in clergy.faculties"
                                :key="name"
                                :class="[
                                    'rounded-full px-2.5 py-0.5 text-xs font-medium capitalize',
                                    enabled ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600',
                                ]"
                            >
                                {{ name }}: {{ enabled ? 'Granted' : 'No' }}
                            </span>
                        </div>
                    </div>

                    <div v-if="clergy.bio" class="mt-5 border-t border-slate-200 pt-4">
                        <div class="text-xs font-medium tracking-wider text-slate-600 uppercase">Biography</div>
                        <p class="mt-1 text-sm whitespace-pre-line text-slate-700">{{ clergy.bio }}</p>
                    </div>
                </div>

                <!-- Assignments -->
                <div class="rounded-xl bg-white p-6 shadow-sm">
                    <div class="mb-4 flex items-center justify-between">
                        <h3 class="text-base font-semibold text-slate-900">
                            Assignments ({{ clergy.assignments?.length || 0 }})
                        </h3>
                        <button
                            v-if="userPermissions.canUpdate"
                            type="button"
                            @click="showAssignmentForm = !showAssignmentForm"
                            class="rounded-md bg-indigo-700 px-3 py-1.5 text-xs font-semibold text-white uppercase hover:bg-indigo-800"
                        >
                            {{ showAssignmentForm ? 'Cancel' : '+ Add Assignment' }}
                        </button>
                    </div>

                    <!-- Inline Add Assignment Form -->
                    <form
                        v-if="showAssignmentForm"
                        @submit.prevent="submitAssignment"
                        class="mb-6 space-y-4 rounded-lg border border-indigo-100 bg-indigo-50/40 p-4"
                    >
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <InputLabel for="assign_org" value="Organization *" />
                                <select
                                    id="assign_org"
                                    v-model="assignmentForm.organization_id"
                                    required
                                    class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">Select parish or office...</option>
                                    <option v-for="org in organizations" :key="org.id" :value="org.id">
                                        {{ org.name }}
                                    </option>
                                </select>
                                <InputError :message="assignmentForm.errors.organization_id" class="mt-1" />
                            </div>
                            <div>
                                <InputLabel for="assign_role" value="Role *" />
                                <select
                                    id="assign_role"
                                    v-model="assignmentForm.role"
                                    class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option v-for="r in roleOptions" :key="r" :value="r">{{ r }}</option>
                                </select>
                            </div>
                            <div>
                                <InputLabel for="assign_start" value="Start Date *" />
                                <TextInput
                                    id="assign_start"
                                    v-model="assignmentForm.start_date"
                                    type="date"
                                    class="mt-1 block w-full"
                                    required
                                />
                            </div>
                            <div>
                                <InputLabel for="assign_status" value="Status" />
                                <select
                                    id="assign_status"
                                    v-model="assignmentForm.status"
                                    class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="active">Active</option>
                                    <option value="pending">Pending</option>
                                    <option value="completed">Completed</option>
                                    <option value="revoked">Revoked</option>
                                </select>
                            </div>
                            <div>
                                <InputLabel for="assign_decree" value="Decree Number" />
                                <TextInput
                                    id="assign_decree"
                                    v-model="assignmentForm.decree_number"
                                    type="text"
                                    class="mt-1 block w-full"
                                />
                            </div>
                            <div class="flex items-end pb-2">
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input
                                        v-model="assignmentForm.is_primary"
                                        type="checkbox"
                                        class="rounded border-slate-300 text-indigo-700"
                                    />
                                    Primary assignment
                                </label>
                            </div>
                        </div>
                        <div class="flex justify-end">
                            <PrimaryButton :disabled="assignmentForm.processing">Save Assignment</PrimaryButton>
                        </div>
                    </form>

                    <ul v-if="clergy.assignments?.length" class="divide-y divide-slate-200">
                        <li
                            v-for="assignment in clergy.assignments"
                            :key="assignment.id"
                            class="flex items-center justify-between py-3 first:pt-0 last:pb-0"
                        >
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="text-sm font-semibold text-slate-900">{{ assignment.role }}</span>
                                    <span
                                        v-if="assignment.is_primary"
                                        class="rounded bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700"
                                    >
                                        Primary
                                    </span>
                                    <span
                                        class="rounded-full px-2 py-0.5 text-xs font-medium capitalize"
                                        :class="
                                            assignment.status === 'active'
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : 'bg-slate-100 text-slate-700'
                                        "
                                    >
                                        {{ assignment.status }}
                                    </span>
                                </div>
                                <p class="mt-0.5 text-sm text-slate-700">
                                    <Link
                                        v-if="assignment.organization"
                                        :href="route('organizations.show', assignment.organization.id)"
                                        class="text-indigo-700 hover:underline"
                                    >
                                        {{ assignment.organization.name }}
                                    </Link>
                                    <span class="text-xs text-slate-600">
                                        · Started {{ formatUsDate(assignment.start_date) }}
                                        <span v-if="assignment.decree_number">
                                            · Decree {{ assignment.decree_number }}</span
                                        >
                                    </span>
                                </p>
                            </div>
                            <button
                                v-if="userPermissions.canUpdate"
                                @click="removeAssignment(assignment.id)"
                                class="text-xs font-medium text-red-600 hover:text-red-800"
                            >
                                Remove
                            </button>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-slate-600">No assignments recorded yet.</p>
                </div>

                <!-- Constituent Activity Timeline -->
                <ActivityTimeline
                    subject-type="clergy"
                    :subject-id="clergy.id"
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
