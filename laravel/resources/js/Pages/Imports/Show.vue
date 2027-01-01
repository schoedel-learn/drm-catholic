<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { confirmAction } from '@/composables/useConfirm';

const props = defineProps({
    batch: Object,
    userPermissions: {
        type: Object,
        default: () => ({ canUpdate: false, canDelete: false }),
    },
});

const statusFilter = ref('all');
const committing = ref(false);

const filteredRows = computed(() => {
    const rows = props.batch.rows || [];
    if (statusFilter.value === 'all') return rows;
    return rows.filter((r) => r.status === statusFilter.value);
});

const readyCount = computed(() => (props.batch.rows || []).filter((r) => r.status === 'ready').length);

const rowSummary = (row) => {
    const d = row.mapped_data || {};
    if (props.batch.entity_type === 'organization') {
        return {
            primary: d.name || '(Missing name)',
            secondary: [d.entity_type_name, d.city, d.state, d.email].filter(Boolean).join(' · '),
        };
    }
    return {
        primary: [d.title, d.first_name, d.last_name].filter(Boolean).join(' ') || '(Missing name)',
        secondary: [d.role || d.ordination_type, d.organization_name, d.email, d.phone].filter(Boolean).join(' · '),
    };
};

const toggleSkip = (row) => {
    const nextStatus = row.status === 'skipped' ? 'ready' : 'skipped';
    router.patch(
        route('imports.rows.update', [props.batch.id, row.id]),
        { status: nextStatus },
        { preserveScroll: true },
    );
};

const approveDuplicate = (row) => {
    router.patch(route('imports.rows.update', [props.batch.id, row.id]), { status: 'ready' }, { preserveScroll: true });
};

const commitBatch = async () => {
    const ok = await confirmAction({
        title: 'Commit Import Batch',
        message: `Import ${readyCount.value} ready records into your live diocese directory?`,
        confirmText: 'Import Records',
        destructive: false,
    });
    if (!ok) return;
    committing.value = true;
    router.post(
        route('imports.commit', props.batch.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                committing.value = false;
            },
        },
    );
};

const discardBatch = async () => {
    const ok = await confirmAction({
        title: 'Discard Draft Import',
        message: 'Discard this entire draft import batch?',
        confirmText: 'Discard',
    });
    if (ok) {
        router.delete(route('imports.destroy', props.batch.id));
    }
};

const badgeClass = (status) => {
    const map = {
        ready: 'bg-emerald-100 text-emerald-800 border-emerald-200',
        imported: 'bg-blue-100 text-blue-800 border-blue-200',
        duplicate: 'bg-amber-100 text-amber-900 border-amber-200',
        needs_review: 'bg-red-100 text-red-800 border-red-200',
        skipped: 'bg-slate-200 text-slate-700 border-slate-300',
    };
    return map[status] || 'bg-slate-100 text-slate-700 border-slate-200';
};
</script>

<template>
    <AppLayout :title="`Import Review #${batch.id}`">
        <template #header>
            <div class="flex flex-col justify-between gap-4 py-1 sm:flex-row sm:items-center">
                <div class="min-w-0">
                    <Link :href="route('imports.index')" class="text-sm font-semibold text-indigo-700 hover:underline">
                        ← Import Data
                    </Link>
                    <h2 class="mt-1 text-2xl leading-tight font-bold tracking-tight text-slate-900">
                        {{ batch.filename || `Import Batch #${batch.id}` }}
                    </h2>
                    <p class="mt-1 text-sm font-medium text-slate-600 capitalize">
                        {{ batch.entity_type }} · {{ batch.total_rows }} rows · {{ batch.ready_rows }} ready ·
                        {{ batch.duplicate_rows }} duplicates · {{ batch.imported_rows }} imported
                    </p>
                </div>

                <div
                    v-if="batch.status !== 'committed'"
                    class="flex shrink-0 flex-wrap items-center gap-3 sm:ml-auto sm:justify-end"
                >
                    <button
                        v-if="userPermissions.canDelete"
                        type="button"
                        @click="discardBatch"
                        class="min-h-[42px] rounded-lg border border-red-200 bg-red-50 px-4 py-2 text-xs font-semibold text-red-700 uppercase hover:bg-red-100"
                    >
                        Discard
                    </button>
                    <PrimaryButton
                        v-if="readyCount > 0"
                        :disabled="committing"
                        @click="commitBatch"
                        class="min-h-[42px] whitespace-nowrap"
                    >
                        {{ committing ? 'Importing...' : `Commit ${readyCount} Ready Rows` }}
                    </PrimaryButton>
                </div>
            </div>
        </template>

        <div class="py-10 sm:py-12">
            <div class="mx-auto max-w-6xl space-y-6 px-4 sm:px-6 lg:px-8">
                <!-- Filter Pills -->
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-for="tab in [
                            { key: 'all', label: `All (${batch.total_rows})` },
                            { key: 'ready', label: `Ready (${batch.ready_rows})` },
                            { key: 'duplicate', label: `Duplicates (${batch.duplicate_rows})` },
                            { key: 'needs_review', label: 'Needs Review' },
                            { key: 'skipped', label: 'Skipped' },
                            { key: 'imported', label: `Imported (${batch.imported_rows})` },
                        ]"
                        :key="tab.key"
                        type="button"
                        @click="statusFilter = tab.key"
                        :class="[
                            'rounded-full border px-3.5 py-1.5 text-xs font-semibold transition',
                            statusFilter === tab.key
                                ? 'border-slate-900 bg-slate-900 text-white'
                                : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50',
                        ]"
                    >
                        {{ tab.label }}
                    </button>
                </div>

                <!-- Staged Rows List (Mobile-First Cards) -->
                <div class="space-y-3">
                    <div
                        v-for="row in filteredRows"
                        :key="row.id"
                        class="flex flex-col justify-between gap-4 rounded-xl border border-slate-300/80 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:p-5"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-semibold text-slate-500"
                                    >#{{ row.row_number }}</span
                                >
                                <span
                                    :class="[
                                        'rounded-full border px-2.5 py-0.5 text-[11px] font-semibold uppercase',
                                        badgeClass(row.status),
                                    ]"
                                >
                                    {{ row.status.replace('_', ' ') }}
                                </span>
                                <span class="text-sm font-bold text-slate-900">
                                    {{ rowSummary(row).primary }}
                                </span>
                            </div>
                            <p v-if="rowSummary(row).secondary" class="mt-1 text-xs font-medium text-slate-600">
                                {{ rowSummary(row).secondary }}
                            </p>
                            <p
                                v-for="(issue, i) in row.issues || []"
                                :key="i"
                                class="mt-1 text-xs font-semibold text-amber-800"
                            >
                                ⚠ {{ issue }}
                            </p>
                        </div>

                        <div
                            v-if="batch.status !== 'committed' && userPermissions.canUpdate"
                            class="flex shrink-0 flex-wrap items-center gap-2"
                        >
                            <button
                                v-if="row.status === 'duplicate'"
                                type="button"
                                @click="approveDuplicate(row)"
                                class="min-h-[38px] rounded-lg border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-900 hover:bg-amber-100"
                            >
                                Import Anyway
                            </button>
                            <button
                                v-if="row.status !== 'imported'"
                                type="button"
                                @click="toggleSkip(row)"
                                class="min-h-[38px] rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            >
                                {{ row.status === 'skipped' ? 'Restore' : 'Skip' }}
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="filteredRows.length === 0"
                        class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-8 text-center text-sm text-slate-600"
                    >
                        No rows match this filter.
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
