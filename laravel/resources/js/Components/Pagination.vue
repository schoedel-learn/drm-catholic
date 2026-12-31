<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    paginator: {
        type: Object,
        required: true,
    },
});

const cleanLabel = (label) => {
    return label.replace(/&laquo;/g, '«').replace(/&raquo;/g, '»').trim();
};
</script>

<template>
    <div
        v-if="paginator && paginator.last_page > 1"
        class="mt-6 flex flex-col items-center justify-between gap-3 border-t border-slate-200 pt-4 sm:flex-row"
    >
        <p class="text-xs font-medium text-slate-600 tabular-nums">
            Showing <span class="font-semibold text-slate-900">{{ paginator.from || 0 }}</span>–<span
                class="font-semibold text-slate-900"
                >{{ paginator.to || 0 }}</span
            >
            of <span class="font-semibold text-slate-900">{{ paginator.total }}</span>
        </p>

        <nav aria-label="Pagination" class="flex flex-wrap items-center gap-1">
            <template v-for="(link, idx) in paginator.links" :key="idx">
                <span
                    v-if="!link.url"
                    class="rounded-md border border-transparent px-3 py-1.5 text-xs font-medium text-slate-400"
                >
                    {{ cleanLabel(link.label) }}
                </span>
                <Link
                    v-else
                    :href="link.url"
                    preserve-state
                    preserve-scroll
                    :class="[
                        'rounded-md border px-3 py-1.5 text-xs font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600',
                        link.active
                            ? 'border-indigo-700 bg-indigo-700 text-white shadow-sm'
                            : 'border-slate-300 bg-white text-slate-700 hover:border-slate-400 hover:bg-slate-50',
                    ]"
                >
                    {{ cleanLabel(link.label) }}
                </Link>
            </template>
        </nav>
    </div>
</template>
