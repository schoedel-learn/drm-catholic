<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';

const props = defineProps({
    flags: Object,
    status: {
        type: String,
        default: 'pending',
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
    counts: {
        type: Object,
        default: () => ({ pending: 0, approved: 0, dismissed: 0 }),
    },
    userPermissions: {
        type: Object,
        default: () => ({ canUpdate: false }),
    },
});

const search = ref(props.filters.search || '');

const switchStatus = (next) => {
    router.get(
        route('verifications.index'),
        { status: next, search: search.value || undefined },
        { preserveState: true, replace: true },
    );
};

const applySearch = () => {
    router.get(
        route('verifications.index'),
        { status: props.status, search: search.value || undefined },
        { preserveState: true, replace: true },
    );
};

const approve = (flag) => {
    router.post(route('verifications.approve', flag.id), {}, { preserveScroll: true });
};

const dismiss = (flag) => {
    router.post(route('verifications.dismiss', flag.id), {}, { preserveScroll: true });
};

const confidenceClass = (score) => {
    if (score >= 85) return 'bg-emerald-100 text-emerald-800';
    if (score >= 60) return 'bg-amber-100 text-amber-800';
    return 'bg-red-100 text-red-800';
};
</script>

<template>
    <AppLayout title="Data Verification Queue">
        <template #header>
            <div class="py-1">
                <h2 class="text-2xl leading-tight font-bold tracking-tight text-slate-900">Data Verification Queue</h2>
                <p class="mt-1 text-sm font-medium text-slate-600">
                    Review AI-detected website changes and public form submissions before updating your directory.
                </p>
            </div>
        </template>

        <div class="py-10 sm:py-12">
            <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
                <!-- Status Tabs & Search -->
                <div
                    class="flex flex-col justify-between gap-4 rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm sm:flex-row sm:items-center"
                >
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="tab in [
                                { key: 'pending', label: 'Pending', count: counts.pending },
                                { key: 'approved', label: 'Approved', count: counts.approved },
                                { key: 'dismissed', label: 'Dismissed', count: counts.dismissed },
                            ]"
                            :key="tab.key"
                            type="button"
                            @click="switchStatus(tab.key)"
                            :class="[
                                'rounded-md px-3 py-1.5 text-xs font-semibold transition',
                                status === tab.key
                                    ? 'bg-indigo-700 text-white'
                                    : 'bg-slate-100 text-slate-700 hover:bg-gray-200',
                            ]"
                        >
                            {{ tab.label }} ({{ tab.count }})
                        </button>
                    </div>

                    <form @submit.prevent="applySearch" class="flex w-full gap-2 sm:w-auto">
                        <TextInput
                            v-model="search"
                            type="text"
                            placeholder="Search record, field, or value..."
                            class="w-full sm:w-64"
                        />
                        <PrimaryButton type="submit">Search</PrimaryButton>
                    </form>
                </div>

                <!-- Flags List -->
                <div class="space-y-4">
                    <div
                        v-for="flag in flags.data"
                        :key="flag.id"
                        class="rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm"
                    >
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-semibold text-slate-900">
                                        {{ flag.subject_label || flag.subject_id }}
                                    </span>
                                    <span
                                        class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700 capitalize"
                                    >
                                        {{ flag.subject_type }}
                                    </span>
                                    <span
                                        class="rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-medium text-indigo-700"
                                    >
                                        {{ flag.display_field_name || flag.field_name }}
                                    </span>
                                    <span
                                        :class="[
                                            'rounded-full px-2 py-0.5 text-[11px] font-semibold',
                                            confidenceClass(flag.confidence),
                                        ]"
                                    >
                                        {{ flag.confidence }}% confidence
                                    </span>
                                </div>
                                <div v-if="flag.source_url" class="mt-1 text-xs">
                                    <a
                                        :href="flag.source_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="text-indigo-700 hover:underline"
                                    >
                                        Source: {{ flag.source_url }} ↗
                                    </a>
                                </div>
                            </div>

                            <div v-if="flag.status === 'pending' && userPermissions.canUpdate" class="flex gap-2">
                                <button
                                    type="button"
                                    @click="approve(flag)"
                                    class="rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700"
                                >
                                    Approve &amp; Update
                                </button>
                                <button
                                    type="button"
                                    @click="dismiss(flag)"
                                    class="rounded-md bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-gray-200"
                                >
                                    Dismiss
                                </button>
                            </div>
                            <div v-else-if="flag.reviewer" class="text-xs text-slate-600">
                                {{ flag.status === 'approved' ? 'Approved' : 'Dismissed' }} by {{ flag.reviewer.name }}
                            </div>
                        </div>

                        <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                                <div class="text-[11px] font-semibold tracking-wider text-slate-600 uppercase">
                                    Current Value
                                </div>
                                <div class="mt-1 text-sm break-words whitespace-pre-line text-slate-800">
                                    {{ flag.display_current_value ?? flag.current_value ?? '—' }}
                                </div>
                            </div>
                            <div class="rounded-lg border border-emerald-100 bg-emerald-50/50 p-3">
                                <div class="text-[11px] font-semibold tracking-wider text-emerald-700 uppercase">
                                    Suggested Value
                                </div>
                                <div class="mt-1 text-sm font-medium break-words whitespace-pre-line text-emerald-950">
                                    {{ flag.display_suggested_value ?? flag.suggested_value ?? '—' }}
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="flag.evidence_snippet"
                            class="mt-3 rounded-md bg-slate-50 px-3 py-2 text-xs text-slate-600 italic"
                        >
                            “{{ flag.evidence_snippet }}”
                        </div>
                    </div>

                    <div
                        v-if="!flags.data.length"
                        class="rounded-xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center"
                    >
                        <p class="text-sm font-medium text-slate-700">No {{ status }} verification flags.</p>
                        <p class="mt-1 text-xs text-slate-600">
                            When the website checker finds differences from your database, they will appear here for
                            review.
                        </p>
                    </div>
                </div>

                <!-- Pagination -->
                <div v-if="flags.links?.length > 3" class="flex flex-wrap justify-end gap-1">
                    <template v-for="(link, idx) in flags.links" :key="idx">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            preserve-state
                            :class="[
                                'rounded px-2.5 py-1 text-xs',
                                link.active
                                    ? 'bg-indigo-700 font-semibold text-white'
                                    : 'border border-slate-300/80 bg-white text-slate-700 hover:bg-slate-100/80',
                            ]"
                        >
                            <span v-html="link.label" />
                        </Link>
                    </template>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
