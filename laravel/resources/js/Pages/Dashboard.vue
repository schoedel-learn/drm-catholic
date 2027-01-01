<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatUsDate, formatUsEventDate, formatUsLongDate } from '@/utils/dates';

defineProps({
    diocese: {
        type: Object,
        default: null,
    },
    metrics: {
        type: Object,
        default: () => ({
            contacts: 0,
            organizations: 0,
            parishes: 0,
            clergy: 0,
            forms: 0,
            submissions: 0,
        }),
    },
    formationStats: {
        type: Object,
        default: () => ({ programs: 0, active_certifications: 0, expiring_soon: 0 }),
    },
    todayLiturgy: {
        type: Object,
        default: null,
    },
    upcomingLiturgy: {
        type: Array,
        default: () => [],
    },
    upcomingEvents: {
        type: Array,
        default: () => [],
    },
    openTasks: {
        type: Array,
        default: () => [],
    },
});

const formatEventDate = (isoString, allDay) => formatUsEventDate(isoString, allDay);

const liturgicalAccentClass = (color, rank) => {
    if (color === 'white' && rank === 'solemnity') {
        return 'border-t-[#d4af37]';
    }
    const map = {
        violet: 'border-t-purple-400',
        red: 'border-t-red-400',
        green: 'border-t-emerald-400',
        rose: 'border-t-pink-400',
        white: 'border-t-amber-300',
    };
    return map[color] || 'border-t-indigo-400';
};

const liturgicalBadgeClass = (color, rank) => {
    if (color === 'white' && rank === 'solemnity') {
        return 'bg-[#d4af37]/20 text-[#f3e5ab] border-[#d4af37]/50';
    }
    const map = {
        violet: 'bg-purple-500/25 text-purple-100 border-purple-300/40',
        red: 'bg-red-500/25 text-red-100 border-red-300/40',
        green: 'bg-emerald-500/25 text-emerald-100 border-emerald-300/40',
        rose: 'bg-pink-500/25 text-pink-100 border-pink-300/40',
        white: 'bg-amber-400/20 text-amber-100 border-amber-300/40',
    };
    return map[color] || 'bg-slate-700 text-slate-100 border-slate-500';
};

const liturgicalDotClass = (color) => {
    const map = {
        violet: 'bg-purple-300',
        red: 'bg-red-300',
        green: 'bg-emerald-300',
        rose: 'bg-pink-300',
        white: 'bg-white',
    };
    return map[color] || 'bg-slate-300';
};

const formatLiturgyDate = (isoDate) => formatUsLongDate(isoDate, { weekday: 'short', year: undefined });
</script>

<template>
    <AppLayout title="Dashboard">
        <template #header>
            <div class="flex flex-col justify-between gap-4 py-1 sm:flex-row sm:items-center">
                <div class="min-w-0">
                    <h2 class="text-2xl leading-tight font-bold tracking-tight text-slate-900">
                        {{ diocese?.name || 'Diocesan Dashboard' }}
                    </h2>
                    <p v-if="diocese" class="mt-1 text-sm font-medium text-slate-600">
                        <span v-if="diocese.bishop">{{ diocese.bishop }} · </span>
                        {{ diocese.city }}, {{ diocese.state }}
                    </p>
                </div>
                <div class="flex shrink-0 flex-wrap items-center gap-3 sm:ml-auto sm:justify-end">
                    <Link
                        :href="route('contacts.create')"
                        class="inline-flex items-center rounded-lg bg-indigo-700 px-4 py-2.5 text-xs font-semibold tracking-wider whitespace-nowrap text-white uppercase shadow-sm transition hover:bg-indigo-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-700"
                    >
                        + Add Contact
                    </Link>
                    <Link
                        :href="route('organizations.create')"
                        class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-xs font-semibold tracking-wider whitespace-nowrap text-slate-800 uppercase shadow-sm transition hover:border-slate-400 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-700"
                    >
                        + Add Organization
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-10 sm:py-12">
            <div class="mx-auto max-w-7xl space-y-10 px-4 sm:px-6 lg:px-8">
                <!-- Live KPI Metrics Grid -->
                <section aria-label="Key metrics">
                    <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
                        <Link
                            :href="route('contacts.index')"
                            class="group rounded-xl border border-t-4 border-slate-300/80 border-t-blue-600 bg-white p-6 shadow-sm transition hover:-translate-y-0.5 hover:border-blue-400 hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                        >
                            <div class="flex items-center justify-between">
                                <span class="text-sm font-semibold text-slate-700">Contacts</span>
                                <span class="rounded-lg bg-blue-100 p-2.5 text-blue-700">
                                    <svg
                                        class="h-5 w-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                        aria-hidden="true"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"
                                        />
                                    </svg>
                                </span>
                            </div>
                            <p class="mt-4 text-4xl font-bold tracking-tight text-slate-900 tabular-nums">
                                {{ metrics.contacts }}
                            </p>
                            <p class="mt-2 text-xs font-semibold text-blue-700 group-hover:underline">
                                View directory →
                            </p>
                        </Link>

                        <Link
                            :href="route('organizations.index')"
                            class="group rounded-xl border border-t-4 border-slate-300/80 border-t-purple-600 bg-white p-6 shadow-sm transition hover:-translate-y-0.5 hover:border-purple-400 hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-purple-600"
                        >
                            <div class="flex items-center justify-between">
                                <span class="text-sm font-semibold text-slate-700">Organizations</span>
                                <span class="rounded-lg bg-purple-100 p-2.5 text-purple-700">
                                    <svg
                                        class="h-5 w-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                        aria-hidden="true"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"
                                        />
                                    </svg>
                                </span>
                            </div>
                            <p class="mt-4 text-4xl font-bold tracking-tight text-slate-900 tabular-nums">
                                {{ metrics.organizations }}
                            </p>
                            <p class="mt-2 text-xs font-medium text-slate-600">
                                {{ metrics.parishes }} parishes ·
                                <span class="font-semibold text-purple-700 group-hover:underline">View all →</span>
                            </p>
                        </Link>

                        <Link
                            :href="route('clergy.index')"
                            class="group rounded-xl border border-t-4 border-slate-300/80 border-t-amber-600 bg-white p-6 shadow-sm transition hover:-translate-y-0.5 hover:border-amber-400 hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600"
                        >
                            <div class="flex items-center justify-between">
                                <span class="text-sm font-semibold text-slate-700">Active Clergy</span>
                                <span class="rounded-lg bg-amber-100 p-2.5 text-amber-800">
                                    <svg
                                        class="h-5 w-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                        aria-hidden="true"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M12 3v18m-6-12h12"
                                        />
                                    </svg>
                                </span>
                            </div>
                            <p class="mt-4 text-4xl font-bold tracking-tight text-slate-900 tabular-nums">
                                {{ metrics.clergy }}
                            </p>
                            <p class="mt-2 text-xs font-semibold text-amber-800 group-hover:underline">
                                Manage assignments →
                            </p>
                        </Link>

                        <Link
                            :href="route('form-builder.index')"
                            class="group rounded-xl border border-t-4 border-slate-300/80 border-t-emerald-600 bg-white p-6 shadow-sm transition hover:-translate-y-0.5 hover:border-emerald-400 hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600"
                        >
                            <div class="flex items-center justify-between">
                                <span class="text-sm font-semibold text-slate-700">Active Forms</span>
                                <span class="rounded-lg bg-emerald-100 p-2.5 text-emerald-700">
                                    <svg
                                        class="h-5 w-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                        aria-hidden="true"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                                        />
                                    </svg>
                                </span>
                            </div>
                            <p class="mt-4 text-4xl font-bold tracking-tight text-slate-900 tabular-nums">
                                {{ metrics.forms }}
                            </p>
                            <p class="mt-2 text-xs font-medium text-slate-600">
                                {{ metrics.submissions }} submissions ·
                                <span class="font-semibold text-emerald-700 group-hover:underline">Open →</span>
                            </p>
                        </Link>
                    </div>
                </section>

                <!-- Today's Liturgy & Upcoming Events -->
                <section aria-label="Liturgical and diocesan schedule">
                    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2 lg:gap-8">
                        <!-- Today's Liturgy (High-Contrast Feature Card) -->
                        <div
                            :class="[
                                'flex flex-col justify-between rounded-xl border border-t-4 border-slate-700 bg-slate-900 p-6 text-white shadow-md sm:p-8',
                                liturgicalAccentClass(todayLiturgy?.color, todayLiturgy?.rank),
                            ]"
                        >
                            <div>
                                <div
                                    class="mb-5 flex items-center justify-between gap-4 border-b border-slate-700/80 pb-4"
                                >
                                    <h3 class="text-sm font-semibold tracking-wider text-slate-200 uppercase">
                                        Today's Liturgy
                                    </h3>
                                    <Link
                                        :href="route('calendar')"
                                        class="text-sm font-semibold text-indigo-300 transition hover:text-white hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-300"
                                    >
                                        Open Calendar →
                                    </Link>
                                </div>

                                <div v-if="todayLiturgy" class="space-y-4">
                                    <div class="flex flex-wrap items-center gap-2.5">
                                        <span
                                            :class="[
                                                'inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold capitalize',
                                                liturgicalBadgeClass(todayLiturgy.color, todayLiturgy.rank),
                                            ]"
                                        >
                                            <span
                                                :class="[
                                                    'h-2 w-2 rounded-full',
                                                    liturgicalDotClass(todayLiturgy.color),
                                                ]"
                                                aria-hidden="true"
                                            />
                                            {{ todayLiturgy.color }} · {{ todayLiturgy.rank.replace('_', ' ') }}
                                        </span>
                                        <span
                                            class="rounded-full bg-slate-800 px-3 py-1 text-xs font-medium text-slate-200 capitalize"
                                        >
                                            {{ todayLiturgy.season?.replace('_', ' ') }}
                                        </span>
                                        <span
                                            v-if="todayLiturgy.loth_volume"
                                            class="rounded-full bg-slate-800 px-3 py-1 text-xs font-semibold text-slate-100"
                                        >
                                            LOTH Vol. {{ todayLiturgy.loth_volume }}
                                        </span>
                                    </div>

                                    <p class="text-2xl leading-snug font-bold text-white">
                                        {{ todayLiturgy.title }}
                                    </p>

                                    <div
                                        v-if="todayLiturgy.readings?.citations?.length"
                                        class="rounded-lg border border-slate-700/80 bg-slate-800/80 px-4 py-3 text-sm text-slate-100"
                                    >
                                        <span class="font-semibold text-indigo-200">Readings:</span>
                                        {{ todayLiturgy.readings.citations.join(' · ') }}
                                    </div>
                                </div>

                                <p v-else class="text-sm leading-relaxed text-slate-300">
                                    No liturgical calendar entry is seeded for today's date. Open the Calendar to browse
                                    the 2026–2028 USCCB liturgical calendar.
                                </p>
                            </div>

                            <!-- Next 3 Days Preview -->
                            <div v-if="upcomingLiturgy.length" class="mt-6 border-t border-slate-700/80 pt-5">
                                <h4 class="mb-3 text-xs font-semibold tracking-wider text-slate-300 uppercase">
                                    Next 3 Days
                                </h4>
                                <ul class="space-y-2.5">
                                    <li
                                        v-for="item in upcomingLiturgy"
                                        :key="item.date"
                                        class="flex items-start justify-between gap-3 rounded-lg border border-slate-700/70 bg-slate-800/70 px-3.5 py-2.5"
                                    >
                                        <div class="flex min-w-0 items-start gap-2.5">
                                            <span
                                                :class="[
                                                    'mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full',
                                                    liturgicalDotClass(item.color),
                                                ]"
                                                aria-hidden="true"
                                            />
                                            <div class="min-w-0">
                                                <p class="truncate text-sm font-semibold text-white">
                                                    {{ item.title }}
                                                </p>
                                                <p class="mt-0.5 text-xs font-medium text-slate-300 capitalize">
                                                    {{ formatLiturgyDate(item.date) }} · {{ item.color }} ·
                                                    {{ item.rank.replace('_', ' ') }}
                                                </p>
                                            </div>
                                        </div>
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <!-- Upcoming Diocesan Events -->
                        <div class="flex flex-col rounded-xl border border-slate-300/80 bg-white p-6 shadow-sm sm:p-8">
                            <div class="mb-5 flex items-center justify-between gap-4 border-b border-slate-200 pb-4">
                                <h3 class="text-sm font-semibold tracking-wider text-slate-800 uppercase">
                                    Upcoming Diocesan Events
                                </h3>
                                <Link
                                    :href="route('calendar')"
                                    class="text-sm font-semibold text-indigo-700 transition hover:text-indigo-900 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-700"
                                >
                                    Manage Events →
                                </Link>
                            </div>

                            <ul v-if="upcomingEvents.length" class="divide-y divide-slate-200">
                                <li
                                    v-for="event in upcomingEvents"
                                    :key="event.id"
                                    class="flex items-start gap-3.5 py-4 first:pt-1 last:pb-1"
                                >
                                    <span
                                        class="mt-1.5 h-3 w-3 shrink-0 rounded-full ring-2 ring-white"
                                        :style="{ backgroundColor: event.color }"
                                        aria-hidden="true"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-semibold text-slate-900">{{ event.title }}</p>
                                        <p class="mt-0.5 text-xs font-medium text-slate-600">
                                            {{ formatEventDate(event.start_at, event.all_day) }}
                                            <span v-if="event.location"> · {{ event.location }}</span>
                                        </p>
                                    </div>
                                    <span
                                        class="shrink-0 rounded-md border border-slate-300 bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-800 capitalize"
                                    >
                                        {{ event.category }}
                                    </span>
                                </li>
                            </ul>

                            <div
                                v-else
                                class="flex flex-1 flex-col items-start justify-center rounded-lg border border-dashed border-slate-300 bg-slate-50 p-6"
                            >
                                <p class="text-sm font-medium text-slate-700">No upcoming events scheduled yet.</p>
                                <p class="mt-1 text-xs text-slate-600">
                                    Add diocesan, parish, or formation events on the Calendar page.
                                </p>
                                <Link
                                    :href="route('calendar')"
                                    class="mt-4 inline-flex items-center rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-800 shadow-sm transition hover:border-slate-400 hover:bg-slate-50"
                                >
                                    Open Calendar →
                                </Link>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Open Follow-Up Tasks -->
                <section aria-label="Open follow-up tasks">
                    <div class="rounded-xl border border-slate-300/80 bg-white p-6 shadow-sm sm:p-8">
                        <div class="mb-4 flex items-center justify-between gap-4 border-b border-slate-200 pb-4">
                            <div>
                                <h3 class="text-sm font-semibold tracking-wider text-slate-800 uppercase">
                                    Open Follow-Up Tasks
                                </h3>
                                <p class="mt-0.5 text-xs font-medium text-slate-600">
                                    Action items logged on contacts, organizations, and clergy.
                                </p>
                            </div>
                            <div class="flex items-center gap-3">
                                <span
                                    class="rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-xs font-bold text-amber-900 tabular-nums"
                                >
                                    {{ openTasks.length }} open
                                </span>
                                <Link
                                    :href="route('tasks.index')"
                                    class="text-xs font-semibold text-indigo-700 hover:underline"
                                >
                                    View All →
                                </Link>
                            </div>
                        </div>

                        <ul v-if="openTasks.length" class="divide-y divide-slate-200">
                            <li
                                v-for="task in openTasks"
                                :key="task.id"
                                class="flex flex-wrap items-center justify-between gap-3 py-3.5 first:pt-1 last:pb-1"
                            >
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="truncate text-sm font-semibold text-slate-900">
                                            {{ task.title }}
                                        </span>
                                        <span
                                            v-if="task.is_overdue"
                                            class="rounded-full border border-red-200 bg-red-100 px-2 py-0.5 text-[10px] font-bold text-red-800 uppercase"
                                        >
                                            Overdue
                                        </span>
                                    </div>
                                    <p class="mt-0.5 text-xs font-medium text-slate-600">
                                        {{ task.subject_label }}
                                        <span v-if="task.due_at"> · Due {{ formatUsDate(task.due_at) }} </span>
                                    </p>
                                </div>
                                <Link
                                    v-if="task.subject_url"
                                    :href="task.subject_url"
                                    class="shrink-0 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:border-indigo-300 hover:bg-indigo-50"
                                >
                                    Open Timeline →
                                </Link>
                            </li>
                        </ul>

                        <p v-else class="text-sm text-slate-600">
                            All caught up — log follow-up tasks from any Contact, Organization, or Clergy profile.
                        </p>
                    </div>
                </section>

                <!-- Configuration Shortcuts -->
                <section aria-label="Diocesan configuration">
                    <h3 class="mb-4 text-xs font-bold tracking-wider text-slate-600 uppercase">
                        Diocesan Configuration
                    </h3>
                    <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
                        <Link
                            :href="route('formation.index')"
                            class="group flex items-center justify-between gap-4 rounded-xl border border-slate-300/80 bg-white p-6 shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-400 hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-700"
                        >
                            <div class="flex items-start gap-4">
                                <span class="rounded-lg bg-emerald-100 p-2.5 text-emerald-700">
                                    <svg
                                        class="h-5 w-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                        aria-hidden="true"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"
                                        />
                                    </svg>
                                </span>
                                <div>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <h4 class="font-semibold text-slate-900">Formation &amp; Certs</h4>
                                        <span
                                            v-if="formationStats.expiring_soon > 0"
                                            class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-900"
                                        >
                                            {{ formationStats.expiring_soon }} soon
                                        </span>
                                    </div>
                                    <p class="mt-1 text-sm text-slate-600">
                                        {{ formationStats.programs }} programs ·
                                        {{ formationStats.active_certifications }} active certs
                                    </p>
                                </div>
                            </div>
                            <span class="shrink-0 text-sm font-semibold text-indigo-700 group-hover:underline">
                                Open →
                            </span>
                        </Link>

                        <Link
                            :href="route('groups.index')"
                            class="group flex items-center justify-between gap-4 rounded-xl border border-slate-300/80 bg-white p-6 shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-400 hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-700"
                        >
                            <div class="flex items-start gap-4">
                                <span class="rounded-lg bg-indigo-100 p-2.5 text-indigo-700">
                                    <svg
                                        class="h-5 w-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                        aria-hidden="true"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"
                                        />
                                    </svg>
                                </span>
                                <div>
                                    <h4 class="font-semibold text-slate-900">Groups &amp; Councils</h4>
                                    <p class="mt-1 text-sm text-slate-600">
                                        Deaneries, councils, committees, and cohorts.
                                    </p>
                                </div>
                            </div>
                            <span class="shrink-0 text-sm font-semibold text-indigo-700 group-hover:underline">
                                Open →
                            </span>
                        </Link>

                        <Link
                            :href="route('entity-types.index')"
                            class="group flex items-center justify-between gap-4 rounded-xl border border-slate-300/80 bg-white p-6 shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-400 hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-700"
                        >
                            <div class="flex items-start gap-4">
                                <span class="rounded-lg bg-indigo-100 p-2.5 text-indigo-700">
                                    <svg
                                        class="h-5 w-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                        aria-hidden="true"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"
                                        />
                                    </svg>
                                </span>
                                <div>
                                    <h4 class="font-semibold text-slate-900">Entity Types</h4>
                                    <p class="mt-1 text-sm text-slate-600">
                                        Configure parish, school, office, and custom classifications.
                                    </p>
                                </div>
                            </div>
                            <span class="shrink-0 text-sm font-semibold text-indigo-700 group-hover:underline">
                                Configure →
                            </span>
                        </Link>

                        <Link
                            :href="route('custom-fields.index')"
                            class="group flex items-center justify-between gap-4 rounded-xl border border-slate-300/80 bg-white p-6 shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-400 hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-700"
                        >
                            <div class="flex items-start gap-4">
                                <span class="rounded-lg bg-indigo-100 p-2.5 text-indigo-700">
                                    <svg
                                        class="h-5 w-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                        aria-hidden="true"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"
                                        />
                                    </svg>
                                </span>
                                <div>
                                    <h4 class="font-semibold text-slate-900">Custom Fields</h4>
                                    <p class="mt-1 text-sm text-slate-600">
                                        Extend contact and organization schemas for your diocese.
                                    </p>
                                </div>
                            </div>
                            <span class="shrink-0 text-sm font-semibold text-indigo-700 group-hover:underline">
                                Configure →
                            </span>
                        </Link>
                    </div>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
