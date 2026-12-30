<script setup>
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    contact: Object,
    customFields: {
        type: Array,
        default: () => [],
    },
    userPermissions: {
        type: Object,
        default: () => ({ canCreate: false, canUpdate: false, canDelete: false }),
    },
});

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
                        <Link :href="route('contacts.index')" class="text-sm text-indigo-600 hover:text-indigo-800">
                            ← Contacts
                        </Link>
                    </div>
                    <h2 class="mt-1 text-xl leading-tight font-semibold text-gray-800">
                        {{ contact.title ? `${contact.title} ` : '' }}{{ contact.first_name }} {{ contact.last_name }}
                    </h2>
                    <p class="text-sm text-gray-500">{{ contact.role }}</p>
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
                        class="rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold tracking-wider text-white uppercase hover:bg-indigo-700"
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
                    <h3 class="mb-4 text-base font-semibold text-gray-900">Contact Information</h3>
                    <dl class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-gray-500 uppercase">Email</dt>
                            <dd class="mt-1 text-sm text-gray-900">{{ contact.email || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-gray-500 uppercase">Phone</dt>
                            <dd class="mt-1 text-sm text-gray-900">{{ contact.phone || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-gray-500 uppercase">Role</dt>
                            <dd class="mt-1 text-sm text-gray-900">{{ contact.role || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wider text-gray-500 uppercase">Organization</dt>
                            <dd class="mt-1 text-sm text-gray-900">
                                <Link
                                    v-if="contact.organization"
                                    :href="route('organizations.show', contact.organization.id)"
                                    class="font-medium text-indigo-600 hover:text-indigo-800"
                                >
                                    {{ contact.organization.name }}
                                </Link>
                                <span v-else class="text-gray-400">Unassigned</span>
                            </dd>
                        </div>
                    </dl>

                    <div v-if="contact.notes" class="mt-6 border-t border-gray-100 pt-4">
                        <dt class="text-xs font-medium tracking-wider text-gray-500 uppercase">Notes</dt>
                        <dd class="mt-1 text-sm whitespace-pre-line text-gray-700">{{ contact.notes }}</dd>
                    </div>
                </div>

                <!-- Custom Fields -->
                <div v-if="customFields.length > 0" class="overflow-hidden bg-white p-6 shadow-sm sm:rounded-lg">
                    <h3 class="mb-4 text-base font-semibold text-gray-900">Additional Fields</h3>
                    <dl class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div v-for="field in customFields" :key="field.key">
                            <dt class="text-xs font-medium tracking-wider text-gray-500 uppercase">
                                {{ field.label }}
                            </dt>
                            <dd class="mt-1 text-sm text-gray-900">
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
                    <h3 class="mb-4 text-base font-semibold text-gray-900">Clergy Assignments</h3>
                    <ul class="divide-y divide-gray-100">
                        <li
                            v-for="assignment in contact.clergy.assignments"
                            :key="assignment.id"
                            class="flex items-center justify-between py-3 first:pt-0 last:pb-0"
                        >
                            <div>
                                <p class="text-sm font-medium text-gray-900">
                                    {{ assignment.role }}
                                    <span v-if="assignment.organization">
                                        at
                                        <Link
                                            :href="route('organizations.show', assignment.organization.id)"
                                            class="text-indigo-600 hover:underline"
                                        >
                                            {{ assignment.organization.name }}
                                        </Link>
                                    </span>
                                </p>
                                <p class="text-xs text-gray-500">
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
                                        : 'bg-gray-100 text-gray-700'
                                "
                            >
                                {{ assignment.status }}
                            </span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
