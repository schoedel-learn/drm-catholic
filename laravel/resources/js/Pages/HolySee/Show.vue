<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatUsDate } from '@/utils/dates';

const props = defineProps({
    holySee: {
        type: Object,
        required: true,
    },
    institution: {
        type: Object,
        required: true,
    },
});

const copied = ref(false);

const formattedAddress = computed(() => {
    const a = props.institution.address;
    if (!a) return null;
    const line1 = a.street || '';
    const line2 = [a.city, a.state, a.zip].filter(Boolean).join(' ');
    return [line1, line2].filter(Boolean).join(', ');
});

const copyAddress = async () => {
    if (!formattedAddress.value) return;
    try {
        await navigator.clipboard.writeText(`${props.institution.name}\n${formattedAddress.value}`);
        copied.value = true;
        setTimeout(() => {
            copied.value = false;
        }, 2000);
    } catch {
        copied.value = false;
    }
};
</script>

<template>
    <AppLayout :title="institution.name">
        <template #header>
            <div class="flex flex-col justify-between gap-4 py-1 sm:flex-row sm:items-start">
                <div class="min-w-0">
                    <Link
                        :href="route('holy-see.index')"
                        class="text-sm font-semibold text-indigo-700 hover:text-indigo-900 hover:underline"
                    >
                        ← Holy See &amp; Curia
                    </Link>
                    <div class="mt-2 flex flex-wrap items-center gap-2.5">
                        <h2 class="text-2xl leading-tight font-bold tracking-tight text-slate-900">
                            {{ institution.name }}
                        </h2>
                        <span
                            class="inline-flex items-center rounded-full border border-amber-300 bg-amber-50 px-2.5 py-0.5 text-[11px] font-semibold text-amber-900 uppercase"
                        >
                            Universal Church · Read-Only Reference
                        </span>
                    </div>
                    <p v-if="institution.latin_name" class="mt-1 text-sm text-slate-600 italic">
                        {{ institution.latin_name }}
                    </p>
                </div>
                <div class="flex shrink-0 items-center sm:ml-auto">
                    <span
                        class="rounded-full border border-slate-300 bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700"
                    >
                        {{ institution.group_label }}
                    </span>
                </div>
            </div>
        </template>

        <div class="py-10 sm:py-12">
            <div class="mx-auto max-w-5xl space-y-6 px-4 sm:px-6 lg:px-8">
                <!-- Official Institution Details Card -->
                <div class="rounded-xl border border-slate-300/80 bg-white p-6 shadow-sm sm:p-7">
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 pb-4">
                        <h3 class="text-base font-bold text-slate-900">Official Details &amp; Competence</h3>
                        <div class="flex flex-wrap items-center gap-3 text-xs">
                            <span v-if="institution.last_verified_at" class="font-medium text-slate-500">
                                Verified {{ formatUsDate(institution.last_verified_at) }}
                            </span>
                            <a
                                v-if="institution.source_url && institution.source_url !== institution.website"
                                :href="institution.source_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="font-semibold text-slate-600 hover:text-indigo-700 hover:underline"
                            >
                                Official Source ↗
                            </a>
                            <a
                                v-if="institution.website"
                                :href="institution.website"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="font-semibold text-indigo-700 hover:underline"
                            >
                                Official Website ↗
                            </a>
                        </div>
                    </div>

                    <div
                        v-if="institution.former_name"
                        class="mt-4 rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs text-slate-700"
                    >
                        <span class="font-bold text-slate-900">Former name (pre-<em>Praedicate Evangelium</em>):</span>
                        {{ institution.former_name }}
                    </div>

                    <p v-if="institution.competence" class="mt-4 text-sm leading-relaxed text-slate-800">
                        {{ institution.competence }}
                    </p>

                    <dl class="mt-6 grid grid-cols-1 gap-5 border-t border-slate-200 pt-5 sm:grid-cols-2">
                        <div v-if="institution.leader_title || institution.leader_name">
                            <dt class="text-xs font-semibold tracking-wider text-slate-600 uppercase">
                                {{ institution.leader_title || 'Leadership' }}
                            </dt>
                            <dd class="mt-1 text-sm font-semibold text-slate-900">
                                {{ institution.leader_name || 'See official Vatican directory' }}
                            </dd>
                        </div>

                        <div v-if="institution.phone">
                            <dt class="text-xs font-semibold tracking-wider text-slate-600 uppercase">Phone</dt>
                            <dd class="mt-1 text-sm font-semibold text-slate-900">
                                <a :href="`tel:${institution.phone}`" class="text-indigo-700 hover:underline">
                                    {{ institution.phone }}
                                </a>
                            </dd>
                        </div>

                        <div v-if="formattedAddress" class="sm:col-span-2">
                            <dt class="text-xs font-semibold tracking-wider text-slate-600 uppercase">
                                Official Mailing Address
                            </dt>
                            <dd class="mt-1 flex flex-wrap items-center gap-3">
                                <span class="text-sm font-medium text-slate-900">{{ formattedAddress }}</span>
                                <button
                                    type="button"
                                    @click="copyAddress"
                                    class="inline-flex min-h-[34px] items-center rounded-lg border border-slate-300 bg-white px-3 py-1 text-xs font-semibold text-slate-800 shadow-sm transition hover:bg-slate-50"
                                >
                                    {{ copied ? 'Copied!' : 'Copy Address' }}
                                </button>
                            </dd>
                        </div>
                    </dl>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
