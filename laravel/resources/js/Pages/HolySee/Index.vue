<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatUsDate } from '@/utils/dates';

const props = defineProps({
    holySee: {
        type: Object,
        default: null,
    },
    institutions: {
        type: Array,
        default: () => [],
    },
    cardinals: {
        type: Array,
        default: () => [],
    },
    groups: {
        type: Object,
        default: () => ({}),
    },
    catalogMeta: {
        type: Object,
        default: () => ({ last_verified_at: null, source_url: null }),
    },
});

const activeTab = ref('curia'); // 'curia' | 'cardinals'
const curiaSearch = ref('');
const selectedGroup = ref('all');

const cardinalSearch = ref('');
const cardinalFilter = ref('all'); // 'all' | 'us' | 'elector'

const nunciature = computed(() => props.institutions.find((i) => i.slug === 'apostolic_nunciature_usa') || null);
const papalOffice = computed(() => props.institutions.find((i) => i.slug === 'office_of_the_supreme_pontiff') || null);

const filteredInstitutions = computed(() => {
    const q = curiaSearch.value.trim().toLowerCase();
    return props.institutions.filter((item) => {
        if (selectedGroup.value !== 'all' && item.curia_group !== selectedGroup.value) {
            return false;
        }
        if (!q) return true;
        return [item.name, item.latin_name, item.former_name, item.leader_name, item.leader_title, item.competence]
            .filter(Boolean)
            .some((field) => field.toLowerCase().includes(q));
    });
});

const filteredCardinals = computed(() => {
    const q = cardinalSearch.value.trim().toLowerCase();
    return props.cardinals.filter((c) => {
        if (cardinalFilter.value === 'us' && !c.is_us) return false;
        if (cardinalFilter.value === 'elector' && !c.is_elector) return false;
        if (!q) return true;
        return [c.name, c.see_or_office, c.country, c.notes]
            .filter(Boolean)
            .some((field) => field.toLowerCase().includes(q));
    });
});

const groupBadgeClass = (group) => {
    const map = {
        supreme_pontiff: 'border-amber-200 bg-amber-50 text-amber-900',
        secretariat: 'border-purple-200 bg-purple-50 text-purple-900',
        dicastery: 'border-indigo-200 bg-indigo-50 text-indigo-800',
        tribunal: 'border-rose-200 bg-rose-50 text-rose-800',
        economic: 'border-emerald-200 bg-emerald-50 text-emerald-800',
        office: 'border-slate-300 bg-slate-100 text-slate-800',
    };
    return map[group] || 'border-slate-300 bg-slate-100 text-slate-800';
};

const orderLabel = (order) => {
    const map = {
        cardinal_bishop: 'Cardinal-Bishop',
        cardinal_priest: 'Cardinal-Priest',
        cardinal_deacon: 'Cardinal-Deacon',
    };
    return map[order] || 'Cardinal';
};

const orderBadgeClass = (order) => {
    const map = {
        cardinal_bishop: 'border-amber-200 bg-amber-50 text-amber-900',
        cardinal_priest: 'border-red-200 bg-red-50 text-red-800',
        cardinal_deacon: 'border-purple-200 bg-purple-50 text-purple-900',
    };
    return map[order] || 'border-red-200 bg-red-50 text-red-800';
};
</script>

<template>
    <AppLayout title="Holy See & Roman Curia">
        <template #header>
            <div class="flex flex-col justify-between gap-4 py-1 sm:flex-row sm:items-center">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h2 class="text-2xl leading-tight font-bold tracking-tight text-slate-900">
                            The Holy See &amp; Roman Curia
                        </h2>
                        <span
                            class="inline-flex items-center rounded-full border border-amber-300 bg-amber-50 px-2.5 py-0.5 text-[11px] font-semibold text-amber-900 uppercase"
                        >
                            Universal Church · Read-Only
                        </span>
                    </div>
                    <p class="mt-1 text-sm font-medium text-slate-600">
                        Read-only reference directory per <em>Praedicate Evangelium</em>.
                    </p>
                </div>
                <div
                    v-if="catalogMeta?.last_verified_at || catalogMeta?.source_url"
                    class="flex shrink-0 flex-wrap items-center gap-3 text-xs font-medium text-slate-600 sm:ml-auto sm:justify-end"
                >
                    <span v-if="catalogMeta.last_verified_at">
                        Last verified {{ formatUsDate(catalogMeta.last_verified_at) }}
                    </span>
                    <a
                        v-if="catalogMeta.source_url"
                        :href="catalogMeta.source_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="font-semibold text-indigo-700 hover:text-indigo-900 hover:underline"
                    >
                        Official Source ↗
                    </a>
                </div>
            </div>
        </template>

        <div class="py-10 sm:py-12">
            <div class="mx-auto max-w-7xl space-y-8 px-4 sm:px-6 lg:px-8">
                <!-- Dark-Slate Hero Banner: Holy Father & Apostolic Nunciature -->
                <div
                    class="rounded-xl border border-slate-700 border-t-4 border-t-amber-400 bg-slate-900 p-6 text-white shadow-md sm:p-8"
                >
                    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2 lg:gap-8">
                        <div class="space-y-3">
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full border border-amber-300/40 bg-amber-400/20 px-3 py-1 text-xs font-semibold text-amber-100 uppercase"
                            >
                                <span class="h-2 w-2 rounded-full bg-amber-300" aria-hidden="true" />
                                Supreme Pontiff
                            </span>
                            <h3 class="text-2xl font-bold text-white">
                                {{ holySee?.bishop || papalOffice?.leader_name || 'Office of the Supreme Pontiff' }}
                            </h3>
                            <p class="text-sm leading-relaxed text-slate-300">
                                {{ holySee?.name || 'The Holy See (Apostolic See)' }} · Vatican City. Routine diocesan
                                matters are routed through the Apostolic Nunciature or the competent Roman Dicastery.
                            </p>
                            <div class="flex flex-wrap items-center gap-3 pt-1">
                                <Link
                                    v-if="papalOffice"
                                    :href="route('holy-see.show', papalOffice.id)"
                                    class="inline-flex min-h-[40px] items-center rounded-lg border border-slate-600 bg-slate-800 px-3.5 py-2 text-xs font-semibold text-white transition hover:border-amber-300/60 hover:bg-slate-700"
                                >
                                    View Details →
                                </Link>
                                <a
                                    v-if="holySee?.website"
                                    :href="holySee.website"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="text-xs font-semibold text-amber-200 hover:text-white hover:underline"
                                >
                                    vatican.va ↗
                                </a>
                            </div>
                        </div>

                        <div
                            v-if="nunciature"
                            class="flex flex-col justify-between rounded-xl border border-slate-700 bg-slate-800/80 p-5"
                        >
                            <div>
                                <p class="text-xs font-semibold tracking-wider text-indigo-200 uppercase">
                                    Primary U.S. Diocesan Channel
                                </p>
                                <h4 class="mt-1.5 text-lg font-bold text-white">{{ nunciature.name }}</h4>
                                <p v-if="nunciature.leader_name" class="mt-1 text-sm font-medium text-slate-200">
                                    {{ nunciature.leader_name }}
                                    <span v-if="nunciature.leader_title" class="text-slate-400">
                                        · {{ nunciature.leader_title }}
                                    </span>
                                </p>
                                <p v-if="nunciature.address" class="mt-2 text-xs text-slate-300">
                                    {{ nunciature.address.street }}, {{ nunciature.address.city }},
                                    {{ nunciature.address.state }} {{ nunciature.address.zip }}
                                    <span v-if="nunciature.phone"> · {{ nunciature.phone }}</span>
                                </p>
                            </div>
                            <div class="mt-4 flex flex-wrap items-center gap-3">
                                <Link
                                    :href="route('holy-see.show', nunciature.id)"
                                    class="inline-flex min-h-[40px] items-center rounded-lg bg-amber-400 px-4 py-2 text-xs font-bold tracking-wider text-slate-950 uppercase shadow-sm transition hover:bg-amber-300"
                                >
                                    View Nunciature Details →
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Navigation Tabs -->
                <div class="flex items-center gap-2 border-b border-slate-300" role="tablist">
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === 'curia'"
                        @click="activeTab = 'curia'"
                        :class="[
                            'border-b-2 px-4 py-3 text-sm font-semibold transition',
                            activeTab === 'curia'
                                ? 'border-indigo-700 text-indigo-800'
                                : 'border-transparent text-slate-600 hover:border-slate-300 hover:text-slate-900',
                        ]"
                    >
                        Roman Curia
                        <span class="ms-1.5 rounded-full bg-slate-200 px-2 py-0.5 text-xs font-bold text-slate-800 tabular-nums">
                            {{ institutions.length }}
                        </span>
                    </button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === 'cardinals'"
                        @click="activeTab = 'cardinals'"
                        :class="[
                            'border-b-2 px-4 py-3 text-sm font-semibold transition',
                            activeTab === 'cardinals'
                                ? 'border-indigo-700 text-indigo-800'
                                : 'border-transparent text-slate-600 hover:border-slate-300 hover:text-slate-900',
                        ]"
                    >
                        Cardinals
                        <span class="ms-1.5 rounded-full bg-slate-200 px-2 py-0.5 text-xs font-bold text-slate-800 tabular-nums">
                            {{ cardinals.length }}
                        </span>
                    </button>
                </div>

                <!-- Roman Curia Tab -->
                <section v-if="activeTab === 'curia'" aria-label="Roman Curia institutions" class="space-y-6">
                    <div class="rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm">
                        <div class="flex flex-col gap-4">
                            <div class="relative max-w-xl">
                                <svg
                                    class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-slate-500"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24"
                                    aria-hidden="true"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"
                                    />
                                </svg>
                                <input
                                    v-model="curiaSearch"
                                    type="search"
                                    placeholder="Search Dicastery, Tribunal, or former Congregation name (e.g., CDF, Bishops)..."
                                    class="block min-h-[42px] w-full rounded-lg border border-slate-300 bg-white py-2 pr-4 pl-10 text-sm text-slate-900 placeholder-slate-500 shadow-sm focus:border-indigo-600 focus:ring-2 focus:ring-indigo-600/20 focus:outline-none"
                                />
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    @click="selectedGroup = 'all'"
                                    :class="[
                                        'rounded-full border px-3.5 py-1.5 text-xs font-semibold transition',
                                        selectedGroup === 'all'
                                            ? 'border-slate-900 bg-slate-900 text-white'
                                            : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-100',
                                    ]"
                                >
                                    All ({{ institutions.length }})
                                </button>
                                <button
                                    v-for="(label, key) in groups"
                                    :key="key"
                                    type="button"
                                    @click="selectedGroup = key"
                                    :class="[
                                        'rounded-full border px-3.5 py-1.5 text-xs font-semibold transition',
                                        selectedGroup === key
                                            ? 'border-slate-900 bg-slate-900 text-white'
                                            : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-100',
                                    ]"
                                >
                                    {{ label }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="filteredInstitutions.length"
                        class="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3"
                    >
                        <div
                            v-for="item in filteredInstitutions"
                            :key="item.id"
                            class="flex flex-col justify-between rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm transition hover:border-indigo-300 hover:shadow-md"
                        >
                            <div>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span
                                        :class="[
                                            'inline-flex rounded-full border px-2.5 py-0.5 text-[11px] font-semibold',
                                            groupBadgeClass(item.curia_group),
                                        ]"
                                    >
                                        {{ groups[item.curia_group] || item.curia_group }}
                                    </span>
                                </div>

                                <h3 class="mt-3 text-base leading-snug font-bold text-slate-900">
                                    {{ item.name }}
                                </h3>
                                <p v-if="item.latin_name" class="mt-0.5 text-xs text-slate-500 italic">
                                    {{ item.latin_name }}
                                </p>
                                <p
                                    v-if="item.former_name"
                                    class="mt-2 rounded-md border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-medium text-slate-600"
                                >
                                    <span class="font-semibold text-slate-700">Formerly:</span> {{ item.former_name }}
                                </p>
                                <p v-if="item.leader_name" class="mt-2 text-xs font-semibold text-slate-800">
                                    {{ item.leader_name }}
                                    <span v-if="item.leader_title" class="font-normal text-slate-600">
                                        ({{ item.leader_title }})
                                    </span>
                                </p>
                                <p v-if="item.competence" class="mt-2.5 text-xs leading-relaxed text-slate-600">
                                    {{ item.competence }}
                                </p>
                            </div>

                            <div class="mt-4 flex items-center justify-between border-t border-slate-200 pt-3">
                                <Link
                                    :href="route('holy-see.show', item.id)"
                                    class="text-xs font-semibold text-indigo-700 hover:text-indigo-900 hover:underline"
                                >
                                    View Details →
                                </Link>
                            </div>
                        </div>
                    </div>

                    <div
                        v-else
                        class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-10 text-center text-sm text-slate-600"
                    >
                        No Curial institutions match your search. Try searching a former Congregation name like
                        "Congregation for Bishops" or "CDF".
                    </div>
                </section>

                <!-- Cardinals Tab -->
                <section v-if="activeTab === 'cardinals'" aria-label="College of Cardinals reference" class="space-y-6">
                    <div class="rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm">
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="relative flex-1 sm:max-w-md">
                                <svg
                                    class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-slate-500"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24"
                                    aria-hidden="true"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"
                                    />
                                </svg>
                                <input
                                    v-model="cardinalSearch"
                                    type="search"
                                    placeholder="Search cardinal, archdiocese, or office..."
                                    class="block min-h-[42px] w-full rounded-lg border border-slate-300 bg-white py-2 pr-4 pl-10 text-sm text-slate-900 placeholder-slate-500 shadow-sm focus:border-indigo-600 focus:ring-2 focus:ring-indigo-600/20 focus:outline-none"
                                />
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="pill in [
                                        { key: 'all', label: `All (${cardinals.length})` },
                                        { key: 'us', label: 'United States' },
                                        { key: 'elector', label: 'Conclave Electors' },
                                    ]"
                                    :key="pill.key"
                                    type="button"
                                    @click="cardinalFilter = pill.key"
                                    :class="[
                                        'rounded-full border px-3.5 py-1.5 text-xs font-semibold transition',
                                        cardinalFilter === pill.key
                                            ? 'border-slate-900 bg-slate-900 text-white'
                                            : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-100',
                                    ]"
                                >
                                    {{ pill.label }}
                                </button>
                            </div>
                        </div>
                        <p class="mt-3 text-xs text-slate-600">
                            All cardinals listed are ordained bishops; badges indicate their canonical order within the
                            College of Cardinals (Cardinal-Bishop, Cardinal-Priest, or Cardinal-Deacon, CIC c. 350 §1).
                        </p>
                    </div>

                    <div
                        v-if="filteredCardinals.length"
                        class="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3"
                    >
                        <div
                            v-for="cardinal in filteredCardinals"
                            :key="cardinal.name"
                            class="flex flex-col justify-between rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm"
                        >
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span
                                        :class="[
                                            'inline-flex rounded-full border px-2.5 py-0.5 text-[11px] font-semibold',
                                            orderBadgeClass(cardinal.order),
                                        ]"
                                    >
                                        {{ orderLabel(cardinal.order) }}
                                    </span>
                                    <span
                                        v-if="cardinal.is_elector"
                                        class="inline-flex rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-800"
                                    >
                                        Elector
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex rounded-full border border-slate-300 bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600"
                                    >
                                        Non-Elector
                                    </span>
                                </div>
                                <h3 class="mt-3 text-base font-bold text-slate-900">{{ cardinal.name }}</h3>
                                <p class="mt-1 text-sm font-medium text-slate-700">{{ cardinal.see_or_office }}</p>
                                <p class="mt-0.5 text-xs font-medium text-slate-500">{{ cardinal.country }}</p>
                                <p v-if="cardinal.notes" class="mt-2.5 text-xs leading-relaxed text-slate-600">
                                    {{ cardinal.notes }}
                                </p>
                            </div>
                            <div
                                v-if="cardinal.vatican_url"
                                class="mt-4 border-t border-slate-200 pt-3"
                            >
                                <a
                                    :href="cardinal.vatican_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="text-xs font-semibold text-indigo-700 hover:underline"
                                >
                                    Vatican Biography ↗
                                </a>
                            </div>
                        </div>
                    </div>

                    <div
                        v-else
                        class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-10 text-center text-sm text-slate-600"
                    >
                        No Cardinals match your current filter.
                    </div>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
