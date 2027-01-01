<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import { copyToClipboard } from '@/utils/clipboard';
import { formatUsDateTime } from '@/utils/dates';
import { confirmAction } from '@/composables/useConfirm';

const props = defineProps({
    form: Object,
    submissions: {
        type: Object,
        default: () => ({ data: [], total: 0, links: [] }),
    },
    customFields: Object,
    organizationNames: {
        type: Object,
        default: () => ({}),
    },
    roleNames: {
        type: Object,
        default: () => ({}),
    },
    pendingReviewCount: {
        type: Number,
        default: 0,
    },
    userPermissions: {
        type: Object,
        default: () => ({ canCreate: false, canUpdate: false, canDelete: false }),
    },
});

const standardFieldLabels = {
    first_name: 'First Name',
    last_name: 'Last Name',
    name: 'Organization Name',
    phone: 'Phone Number',
    website: 'Website URL',
    organization_id: 'Parish / Organization',
    role_definition_id: 'Canonical Roles / Ministries',
};

const reviewStatusLabel = (status) => {
    switch (status) {
        case 'pending_review':
            return 'Pending Review';
        case 'approved':
            return 'Approved';
        case 'dismissed':
            return 'Dismissed';
        default:
            return 'Applied';
    }
};

const reviewStatusClasses = (status) => {
    switch (status) {
        case 'pending_review':
            return 'bg-amber-100 text-amber-800';
        case 'approved':
            return 'bg-emerald-100 text-emerald-800';
        case 'dismissed':
            return 'bg-slate-200 text-slate-700';
        default:
            return 'bg-blue-100 text-blue-800';
    }
};

const formatFieldValue = (key, value) => {
    if (key === 'organization_id' && typeof value === 'string') {
        return props.organizationNames?.[value] || value;
    }
    if (key === 'role_definition_id') {
        if (Array.isArray(value)) {
            return [...new Set(value.map((id) => props.roleNames?.[id] || id))].join(', ');
        }
        if (typeof value === 'string') {
            return props.roleNames?.[value] || value;
        }
    }
    if (Array.isArray(value)) return value.join(', ');
    if (typeof value === 'boolean') return value ? 'Yes' : 'No';
    return value;
};

const isExpired = computed(() => Boolean(props.form.expires_at && new Date(props.form.expires_at) < new Date()));

const statusLabel = computed(() => {
    if (!props.form.is_active) return 'Inactive';
    if (isExpired.value) return 'Expired';
    return 'Active';
});

const statusClasses = computed(() => {
    if (!props.form.is_active) return 'bg-slate-100 text-slate-800';
    if (isExpired.value) return 'bg-amber-100 text-amber-800';
    return 'bg-green-100 text-green-800';
});

const fieldLabel = (key) => props.customFields?.[key]?.label || standardFieldLabels[key] || key;

const copied = ref(false);

const publicUrl = computed(() => {
    const origin = typeof window !== 'undefined' ? window.location.origin : '';
    return `${origin}/forms/${props.form.token}`;
});

const copyLink = async () => {
    try {
        await copyToClipboard(publicUrl.value);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    } catch (error) {
        console.error('Failed to copy form link:', error);
    }
};

const toggleActive = () => {
    router.post(route('form-builder.toggle', props.form.id));
};

const toggleReview = () => {
    router.post(route('form-builder.toggle-review', props.form.id));
};

const deleteForm = async () => {
    const ok = await confirmAction({
        title: 'Delete Form',
        message: 'Are you sure you want to delete this form? All submissions will be permanently deleted.',
        confirmText: 'Delete Form',
    });
    if (ok) {
        router.delete(route('form-builder.destroy', props.form.id));
    }
};
</script>

<template>
    <AppLayout :title="form.name">
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <Link :href="route('form-builder.index')" class="text-sm text-indigo-700 hover:text-indigo-800">
                        ← Form Builder
                    </Link>
                    <div class="mt-1 flex flex-wrap items-center gap-2.5">
                        <h2 class="text-xl leading-tight font-semibold text-slate-800">
                            {{ form.name }}
                        </h2>
                        <span
                            class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold"
                            :class="statusClasses"
                        >
                            {{ statusLabel }}
                        </span>
                        <span
                            class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold"
                            :class="
                                form.requires_review ? 'bg-indigo-100 text-indigo-800' : 'bg-slate-100 text-slate-700'
                            "
                        >
                            {{ form.requires_review ? 'Review Required' : 'Auto-Apply' }}
                        </span>
                    </div>
                    <p v-if="form.expires_at" class="mt-1 text-xs text-slate-600">
                        Expires {{ formatUsDateTime(form.expires_at) }}
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-if="userPermissions.canUpdate"
                        @click="toggleReview"
                        class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
                    >
                        {{ form.requires_review ? 'Switch to Auto-Apply' : 'Require Review' }}
                    </button>
                    <button
                        v-if="userPermissions.canUpdate"
                        @click="toggleActive"
                        class="rounded-md px-4 py-2 text-sm font-medium"
                        :class="
                            form.is_active
                                ? 'bg-yellow-100 text-yellow-700 hover:bg-yellow-200'
                                : 'bg-green-100 text-green-700 hover:bg-green-200'
                        "
                    >
                        {{ form.is_active ? 'Deactivate' : 'Activate' }}
                    </button>
                    <button
                        v-if="userPermissions.canDelete"
                        @click="deleteForm"
                        class="rounded-md bg-red-100 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-200"
                    >
                        Delete
                    </button>
                </div>
            </div>
        </template>

        <div class="py-10">
            <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
                <!-- Form Link Card -->
                <div class="overflow-hidden bg-white p-6 shadow-sm sm:rounded-lg">
                    <h3 class="mb-4 text-lg font-medium text-slate-900">Public Form Link</h3>
                    <div class="flex flex-wrap items-center gap-3">
                        <code class="flex-1 rounded-lg bg-slate-100 px-4 py-3 text-sm break-all text-slate-800">
                            {{ publicUrl }}
                        </code>
                        <button
                            @click="copyLink"
                            class="rounded-md bg-indigo-700 px-4 py-2.5 text-sm font-medium whitespace-nowrap text-white transition hover:bg-indigo-800"
                        >
                            {{ copied ? 'Copied!' : 'Copy Link' }}
                        </button>
                        <a
                            :href="publicUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="rounded-md border border-slate-300 px-4 py-2.5 text-sm font-medium whitespace-nowrap text-slate-700 hover:bg-slate-100/80"
                        >
                            Open Form ↗
                        </a>
                    </div>
                    <p class="mt-3 text-sm text-slate-600">
                        Share this link with people who need to fill out the form. No login required.
                    </p>
                </div>

                <!-- Submissions -->
                <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-300/80 p-6">
                        <div class="flex flex-wrap items-center gap-3">
                            <h3 class="text-lg font-medium text-slate-900">
                                Submissions ({{ submissions.total ?? submissions.data?.length ?? 0 }})
                            </h3>
                            <Link
                                v-if="pendingReviewCount > 0"
                                :href="route('verifications.index')"
                                class="inline-flex items-center rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800 hover:bg-amber-200"
                            >
                                Review Pending ({{ pendingReviewCount }}) →
                            </Link>
                        </div>
                        <a
                            v-if="(submissions.total ?? submissions.data?.length ?? 0) > 0"
                            :href="route('form-builder.export', form.id)"
                            class="inline-flex items-center rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-semibold tracking-wider text-slate-700 uppercase shadow-sm hover:bg-slate-100"
                        >
                            Export CSV
                        </a>
                    </div>

                    <div
                        v-if="!submissions.data || submissions.data.length === 0"
                        class="p-6 text-center text-slate-600"
                    >
                        No submissions yet. Share the link above to start collecting responses.
                    </div>

                    <div v-else>
                        <div class="divide-y divide-slate-200 md:hidden">
                            <div
                                v-for="submission in submissions.data"
                                :key="`mobile-${submission.id}`"
                                class="space-y-3 p-4"
                            >
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0 flex-1">
                                        <div class="font-semibold text-slate-900">
                                            {{ submission.submitter_name }}
                                        </div>
                                        <div class="text-sm break-all text-slate-600">
                                            {{ submission.submitter_email }}
                                        </div>
                                        <div class="mt-0.5 text-xs text-slate-500">
                                            {{ formatUsDateTime(submission.submitted_at) }}
                                        </div>
                                    </div>
                                    <span
                                        class="inline-flex shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                        :class="reviewStatusClasses(submission.review_status)"
                                    >
                                        {{ reviewStatusLabel(submission.review_status) }}
                                    </span>
                                </div>
                                <div class="space-y-1.5 rounded-lg bg-slate-50 p-3 text-sm text-slate-900">
                                    <div v-for="(value, key) in submission.data" :key="key" class="break-words">
                                        <span class="font-medium text-slate-700">{{ fieldLabel(key) }}:</span>
                                        {{ formatFieldValue(key, value) }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="hidden overflow-x-auto md:block">
                            <table class="min-w-full divide-y divide-slate-200">
                                <thead class="bg-slate-50">
                                    <tr>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-medium tracking-wider text-slate-600 uppercase"
                                        >
                                            Submitted By
                                        </th>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-medium tracking-wider text-slate-600 uppercase"
                                        >
                                            Date
                                        </th>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-medium tracking-wider text-slate-600 uppercase"
                                        >
                                            Status
                                        </th>
                                        <th
                                            class="px-6 py-3 text-left text-xs font-medium tracking-wider text-slate-600 uppercase"
                                        >
                                            Data
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200 bg-white">
                                    <tr v-for="submission in submissions.data" :key="submission.id">
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="font-medium text-slate-900">
                                                {{ submission.submitter_name }}
                                            </div>
                                            <div class="text-sm text-slate-600">{{ submission.submitter_email }}</div>
                                        </td>
                                        <td class="px-6 py-4 text-sm whitespace-nowrap text-slate-600">
                                            {{ formatUsDateTime(submission.submitted_at) }}
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span
                                                class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                                :class="reviewStatusClasses(submission.review_status)"
                                            >
                                                {{ reviewStatusLabel(submission.review_status) }}
                                            </span>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="space-y-1 text-sm text-slate-900">
                                                <div v-for="(value, key) in submission.data" :key="key">
                                                    <span class="font-medium">{{ fieldLabel(key) }}:</span>
                                                    {{ formatFieldValue(key, value) }}
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="border-t border-slate-200 px-4 py-4 sm:px-6">
                            <Pagination :paginator="submissions" />
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
