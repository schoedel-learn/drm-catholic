<script setup>
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { copyToClipboard } from '@/utils/clipboard';

defineProps({
    forms: Array,
    userPermissions: {
        type: Object,
        default: () => ({ canCreate: false, canUpdate: false, canDelete: false }),
    },
});

const copiedId = ref(null);

const isExpired = (form) => Boolean(form.expires_at && new Date(form.expires_at) < new Date());

const copyLink = async (form) => {
    if (typeof window === 'undefined') return;
    const url = `${window.location.origin}/forms/${form.token}`;
    try {
        await copyToClipboard(url);
        copiedId.value = form.id;
        setTimeout(() => {
            if (copiedId.value === form.id) {
                copiedId.value = null;
            }
        }, 2000);
    } catch (error) {
        console.error('Failed to copy form link:', error);
    }
};
</script>

<template>
    <AppLayout title="Form Builder">
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl leading-tight font-semibold text-slate-800">Form Builder</h2>
                <Link
                    v-if="userPermissions.canCreate"
                    :href="route('form-builder.create')"
                    class="inline-flex items-center rounded-md border border-transparent bg-indigo-700 px-4 py-2 text-xs font-semibold tracking-widest text-white uppercase transition hover:bg-indigo-800"
                >
                    Create Form
                </Link>
            </div>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div
                    v-if="forms.length === 0"
                    class="overflow-hidden bg-white p-12 text-center shadow-sm sm:rounded-lg"
                >
                    <div class="mb-4 text-slate-500">
                        <svg class="mx-auto h-16 w-16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.5"
                                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                            />
                        </svg>
                    </div>
                    <h3 class="mb-2 text-lg font-medium text-slate-900">No forms yet</h3>
                    <p class="mb-6 text-slate-600">
                        Create your first public form to collect data from contacts or parishes.
                    </p>
                    <Link
                        v-if="userPermissions.canCreate"
                        :href="route('form-builder.create')"
                        class="inline-flex items-center rounded-md border border-transparent bg-indigo-700 px-4 py-2 text-xs font-semibold tracking-widest text-white uppercase hover:bg-indigo-800"
                    >
                        Create Your First Form
                    </Link>
                </div>

                <div v-else class="overflow-hidden rounded-xl border border-slate-300/80 bg-white shadow-sm">
                    <div class="divide-y divide-slate-200 md:hidden">
                        <div v-for="form in forms" :key="`mobile-${form.id}`" class="space-y-3 p-4">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <Link
                                            :href="route('form-builder.show', form.id)"
                                            class="font-semibold text-slate-900 hover:text-indigo-700"
                                        >
                                            {{ form.name }}
                                        </Link>
                                        <span
                                            v-if="form.requires_review"
                                            class="inline-flex rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-700"
                                        >
                                            Review Queue
                                        </span>
                                    </div>
                                    <p v-if="form.description" class="mt-1 text-sm break-words text-slate-600">
                                        {{ form.description.substring(0, 80)
                                        }}{{ form.description.length > 80 ? '...' : '' }}
                                    </p>
                                </div>
                                <span
                                    v-if="form.is_active && !isExpired(form)"
                                    class="inline-flex shrink-0 rounded-full bg-green-100 px-2 py-0.5 text-xs leading-5 font-semibold text-green-800"
                                >
                                    Active
                                </span>
                                <span
                                    v-else-if="form.is_active && isExpired(form)"
                                    class="inline-flex shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-xs leading-5 font-semibold text-amber-800"
                                >
                                    Expired
                                </span>
                                <span
                                    v-else
                                    class="inline-flex shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-xs leading-5 font-semibold text-slate-800"
                                >
                                    Inactive
                                </span>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-xs text-slate-600">
                                <span
                                    class="inline-flex rounded-full px-2 py-0.5 font-semibold capitalize"
                                    :class="
                                        form.entity_type === 'contact'
                                            ? 'bg-blue-100 text-blue-800'
                                            : 'bg-purple-100 text-purple-800'
                                    "
                                >
                                    {{ form.entity_type }}
                                </span>
                                <span>{{ form.submissions_count }} responses</span>
                            </div>
                            <div class="flex items-center gap-2 pt-1">
                                <Link
                                    :href="route('form-builder.show', form.id)"
                                    class="inline-flex min-h-[36px] flex-1 items-center justify-center rounded-lg bg-indigo-700 px-3 text-xs font-semibold text-white hover:bg-indigo-800"
                                >
                                    View
                                </Link>
                                <button
                                    type="button"
                                    @click="copyLink(form)"
                                    class="inline-flex min-h-[36px] flex-1 items-center justify-center rounded-lg border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                >
                                    {{ copiedId === form.id ? 'Copied!' : 'Copy Link' }}
                                </button>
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
                                        Form
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium tracking-wider text-slate-600 uppercase"
                                    >
                                        Type
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium tracking-wider text-slate-600 uppercase"
                                    >
                                        Responses
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium tracking-wider text-slate-600 uppercase"
                                    >
                                        Status
                                    </th>
                                    <th
                                        class="px-6 py-3 text-right text-xs font-medium tracking-wider text-slate-600 uppercase"
                                    >
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 bg-white">
                                <tr v-for="form in forms" :key="form.id">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-medium text-slate-900">{{ form.name }}</span>
                                            <span
                                                v-if="form.requires_review"
                                                class="inline-flex rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-700"
                                            >
                                                Review Queue
                                            </span>
                                        </div>
                                        <div class="text-sm text-slate-600">
                                            {{ form.description?.substring(0, 50)
                                            }}{{ form.description?.length > 50 ? '...' : '' }}
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span
                                            class="inline-flex rounded-full px-2 text-xs leading-5 font-semibold"
                                            :class="
                                                form.entity_type === 'contact'
                                                    ? 'bg-blue-100 text-blue-800'
                                                    : 'bg-purple-100 text-purple-800'
                                            "
                                        >
                                            {{ form.entity_type }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-sm whitespace-nowrap text-slate-600">
                                        {{ form.submissions_count }} responses
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span
                                            v-if="form.is_active && !isExpired(form)"
                                            class="inline-flex rounded-full bg-green-100 px-2 text-xs leading-5 font-semibold text-green-800"
                                        >
                                            Active
                                        </span>
                                        <span
                                            v-else-if="form.is_active && isExpired(form)"
                                            class="inline-flex rounded-full bg-amber-100 px-2 text-xs leading-5 font-semibold text-amber-800"
                                        >
                                            Expired
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex rounded-full bg-slate-100 px-2 text-xs leading-5 font-semibold text-slate-800"
                                        >
                                            Inactive
                                        </span>
                                    </td>
                                    <td class="space-x-3 px-6 py-4 text-right text-sm font-medium whitespace-nowrap">
                                        <Link
                                            :href="route('form-builder.show', form.id)"
                                            class="text-indigo-700 hover:text-indigo-900"
                                            >View</Link
                                        >
                                        <button
                                            type="button"
                                            @click="copyLink(form)"
                                            class="text-slate-700 hover:text-gray-900"
                                        >
                                            {{ copiedId === form.id ? 'Copied!' : 'Copy Link' }}
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
