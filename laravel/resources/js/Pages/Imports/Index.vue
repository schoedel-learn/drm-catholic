<script setup>
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { confirmAction } from '@/composables/useConfirm';

defineProps({
    batches: {
        type: Array,
        default: () => [],
    },
    aiEnabled: {
        type: Boolean,
        default: false,
    },
    userPermissions: {
        type: Object,
        default: () => ({ canCreate: false, canDelete: false }),
    },
});

const fileInput = ref(null);

const form = useForm({
    entity_type: 'contact',
    source_type: 'csv',
    file: null,
    text: '',
});

const onFileChange = (event) => {
    form.file = event.target.files?.[0] || null;
};

const submitImport = () => {
    form.post(route('imports.store'), {
        forceFormData: true,
        onSuccess: () => {
            form.reset('file', 'text');
            if (fileInput.value) fileInput.value.value = '';
        },
    });
};

const discardBatch = async (batchId) => {
    const ok = await confirmAction({
        title: 'Discard Import Batch',
        message: 'Discard this draft import batch? Staged rows will be permanently removed.',
        confirmText: 'Discard Batch',
    });
    if (ok) {
        router.delete(route('imports.destroy', batchId), { preserveScroll: true });
    }
};

const statusBadge = (status) => {
    if (status === 'committed') return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    if (status === 'failed') return 'bg-red-100 text-red-800 border-red-200';
    return 'bg-amber-100 text-amber-900 border-amber-200';
};
</script>

<template>
    <AppLayout title="Import Data">
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-4 py-1">
                <div>
                    <h2 class="text-2xl leading-tight font-bold tracking-tight text-slate-900">Import Data</h2>
                    <p class="mt-1 text-sm font-medium text-slate-600">
                        Upload spreadsheets or paste directory text into a safe staging queue before anything goes live.
                    </p>
                </div>
                <span
                    :class="[
                        'inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold',
                        aiEnabled
                            ? 'border-indigo-200 bg-indigo-50 text-indigo-800'
                            : 'border-slate-300 bg-slate-100 text-slate-700',
                    ]"
                >
                    <span
                        :class="['h-2 w-2 rounded-full', aiEnabled ? 'bg-indigo-600' : 'bg-slate-500']"
                        aria-hidden="true"
                    />
                    {{ aiEnabled ? 'Gemini AI Mapping Active' : 'Smart Header Matching Active' }}
                </span>
            </div>
        </template>

        <div class="py-10 sm:py-12">
            <div class="mx-auto max-w-5xl space-y-8 px-4 sm:px-6 lg:px-8">
                <!-- Upload / Stage Form -->
                <div
                    v-if="userPermissions.canCreate"
                    class="overflow-hidden rounded-xl border border-slate-300/80 bg-white p-6 shadow-sm sm:p-8"
                >
                    <h3 class="text-base font-bold text-slate-900">Start New Import Batch</h3>
                    <p class="mt-1 text-xs font-medium text-slate-600">
                        Rows are parsed, mapped, and checked for duplicates inside your diocese before you approve them.
                    </p>

                    <form @submit.prevent="submitImport" class="mt-6 space-y-6">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700 uppercase">
                                    Target Data Type
                                </label>
                                <select
                                    v-model="form.entity_type"
                                    class="block min-h-[44px] w-full rounded-lg border-slate-300 bg-white text-sm font-medium text-slate-900 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="contact">Contacts (Laity, Staff, Leaders)</option>
                                    <option value="organization">Organizations (Parishes, Schools, Offices)</option>
                                    <option value="clergy">Clergy (Priests, Deacons, Bishops)</option>
                                </select>
                            </div>

                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700 uppercase">
                                    Source Format
                                </label>
                                <div class="grid grid-cols-2 gap-2">
                                    <button
                                        type="button"
                                        @click="form.source_type = 'csv'"
                                        :class="[
                                            'min-h-[44px] rounded-lg border px-3 text-sm font-semibold transition',
                                            form.source_type === 'csv'
                                                ? 'border-indigo-700 bg-indigo-700 text-white shadow-sm'
                                                : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50',
                                        ]"
                                    >
                                        Excel / CSV Upload
                                    </button>
                                    <button
                                        type="button"
                                        @click="form.source_type = 'paste'"
                                        :class="[
                                            'min-h-[44px] rounded-lg border px-3 text-sm font-semibold transition',
                                            form.source_type === 'paste'
                                                ? 'border-indigo-700 bg-indigo-700 text-white shadow-sm'
                                                : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50',
                                        ]"
                                    >
                                        AI Text / PDF
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div v-if="form.source_type === 'csv'">
                            <label class="mb-1.5 block text-xs font-semibold text-slate-700 uppercase">
                                Spreadsheet File (.xlsx or .csv)
                            </label>
                            <input
                                ref="fileInput"
                                type="file"
                                accept=".xlsx,.csv,.txt,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"
                                @change="onFileChange"
                                class="block w-full rounded-lg border border-dashed border-slate-400 bg-slate-50 p-4 text-sm text-slate-800 file:mr-4 file:rounded-lg file:border-0 file:bg-indigo-700 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-white hover:file:bg-indigo-800"
                            />
                            <p class="mt-2 text-xs text-slate-600">
                                Upload an Excel workbook (<code>.xlsx</code>) or CSV directly — up to 500 rows per
                                batch. Messy headers like "Priest Name", "Parish", "Cell", or "Office Email" are mapped
                                automatically.
                            </p>
                            <InputError :message="form.errors.file" class="mt-2" />
                        </div>

                        <div v-else>
                            <label class="mb-1.5 block text-xs font-semibold text-slate-700 uppercase">
                                Paste Directory Text (from PDF, Word, or Email)
                            </label>
                            <textarea
                                v-model="form.text"
                                rows="6"
                                placeholder="Paste clergy or parish listings here — Gemini AI will extract structured records for review..."
                                class="block w-full rounded-lg border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            />
                            <p v-if="!aiEnabled" class="mt-2 text-xs font-medium text-amber-800">
                                Note: Set <code>GEMINI_API_KEY</code> in <code>.env</code> to enable AI extraction from
                                unstructured text or PDF directories.
                            </p>
                            <InputError :message="form.errors.text || form.errors.file" class="mt-2" />
                        </div>

                        <div class="flex justify-end">
                            <PrimaryButton :disabled="form.processing" class="min-h-[44px]">
                                {{ form.processing ? 'Analyzing & Staging...' : 'Stage for Review →' }}
                            </PrimaryButton>
                        </div>
                    </form>
                </div>

                <!-- Recent Import Batches -->
                <div class="overflow-hidden rounded-xl border border-slate-300/80 bg-white p-6 shadow-sm sm:p-8">
                    <h3 class="mb-4 text-base font-bold text-slate-900">Import Batches</h3>

                    <ul v-if="batches.length" class="divide-y divide-slate-200">
                        <li
                            v-for="batch in batches"
                            :key="batch.id"
                            class="flex flex-wrap items-center justify-between gap-4 py-4 first:pt-1 last:pb-1"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <Link
                                        :href="route('imports.show', batch.id)"
                                        class="text-sm font-bold text-indigo-700 hover:underline"
                                    >
                                        {{ batch.filename || `${batch.entity_type} paste batch #${batch.id}` }}
                                    </Link>
                                    <span
                                        :class="[
                                            'rounded-full border px-2.5 py-0.5 text-[11px] font-semibold uppercase',
                                            statusBadge(batch.status),
                                        ]"
                                    >
                                        {{ batch.status }}
                                    </span>
                                    <span
                                        v-if="batch.ai_used"
                                        class="rounded-full border border-indigo-200 bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-800"
                                    >
                                        AI Mapped
                                    </span>
                                </div>
                                <p class="mt-1 text-xs font-medium text-slate-600 capitalize">
                                    {{ batch.entity_type }} · {{ batch.total_rows }} rows · {{ batch.ready_rows }} ready
                                    · {{ batch.duplicate_rows }} duplicates · {{ batch.imported_rows }} imported
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                <Link
                                    :href="route('imports.show', batch.id)"
                                    class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50"
                                >
                                    {{ batch.status === 'committed' ? 'View' : 'Review →' }}
                                </Link>
                                <button
                                    v-if="batch.status !== 'committed' && userPermissions.canDelete"
                                    type="button"
                                    @click="discardBatch(batch.id)"
                                    class="rounded-lg px-2.5 py-2 text-xs font-semibold text-red-700 hover:bg-red-50"
                                >
                                    Discard
                                </button>
                            </div>
                        </li>
                    </ul>

                    <p v-else class="text-sm text-slate-600">
                        No import batches yet. Upload a CSV above to get started.
                    </p>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
