<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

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
    todayLiturgy: {
        type: Object,
        default: null,
    },
    upcomingEvents: {
        type: Array,
        default: () => [],
    },
});

const formatEventDate = (isoString, allDay) => {
    const date = new Date(isoString);
    if (allDay) {
        return date.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
    }
    return date.toLocaleString(undefined, {
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
};

const liturgicalBadgeClass = (color) => {
    const map = {
        violet: 'bg-purple-100 text-purple-800 border-purple-200',
        red: 'bg-red-100 text-red-800 border-red-200',
        green: 'bg-emerald-100 text-emerald-800 border-emerald-200',
        rose: 'bg-pink-100 text-pink-800 border-pink-200',
        white: 'bg-amber-50 text-amber-900 border-amber-200',
    };
    return map[color] || 'bg-gray-100 text-gray-800 border-gray-200';
};
</script>

<template>
    <AppLayout title="Dashboard">
        <template #header>
            <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
                <div>
                    <h2 class="text-xl leading-tight font-semibold text-gray-800">
                        {{ diocese?.name || 'Diocesan Dashboard' }}
                    </h2>
                    <p v-if="diocese" class="mt-0.5 text-sm text-gray-500">
                        <span v-if="diocese.bishop">{{ diocese.bishop }} · </span>
                        {{ diocese.city }}, {{ diocese.state }}
                    </p>
                </div>
                <div class="flex gap-2">
                    <Link
                        :href="route('contacts.create')"
                        class="inline-flex items-center rounded-md bg-indigo-600 px-3 py-2 text-xs font-semibold tracking-wider text-white uppercase transition hover:bg-indigo-700"
                    >
                        + Contact
                    </Link>
                    <Link
                        :href="route('organizations.create')"
                        class="inline-flex items-center rounded-md border border-gray-300 bg-white px-3 py-2 text-xs font-semibold tracking-wider text-gray-700 uppercase transition hover:bg-gray-50"
                    >
                        + Organization
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-10">
            <div class="mx-auto max-w-7xl space-y-8 sm:px-6 lg:px-8">
                <!-- Live KPI Metrics Grid -->
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    <Link
                        :href="route('contacts.index')"
                        class="group rounded-xl border border-gray-200 bg-white p-6 shadow-sm transition hover:border-indigo-300 hover:shadow-md"
                    >
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-medium text-gray-500">Contacts</span>
                            <span class="rounded-lg bg-blue-50 p-2 text-blue-600">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"
                                    />
                                </svg>
                            </span>
                        </div>
                        <p class="mt-3 text-3xl font-bold text-gray-900">{{ metrics.contacts }}</p>
                        <p class="mt-1 text-xs text-gray-500 group-hover:text-indigo-600">View directory →</p>
                    </Link>

                    <Link
                        :href="route('organizations.index')"
                        class="group rounded-xl border border-gray-200 bg-white p-6 shadow-sm transition hover:border-purple-300 hover:shadow-md"
                    >
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-medium text-gray-500">Organizations</span>
                            <span class="rounded-lg bg-purple-50 p-2 text-purple-600">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"
                                    />
                                </svg>
                            </span>
                        </div>
                        <p class="mt-3 text-3xl font-bold text-gray-900">{{ metrics.organizations }}</p>
                        <p class="mt-1 text-xs text-gray-500 group-hover:text-purple-600">
                            {{ metrics.parishes }} parishes · View all →
                        </p>
                    </Link>

                    <Link
                        :href="route('clergy.index')"
                        class="group rounded-xl border border-gray-200 bg-white p-6 shadow-sm transition hover:border-amber-300 hover:shadow-md"
                    >
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-medium text-gray-500">Active Clergy</span>
                            <span class="rounded-lg bg-amber-50 p-2 text-amber-700">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M12 3v18m-6-12h12"
                                    />
                                </svg>
                            </span>
                        </div>
                        <p class="mt-3 text-3xl font-bold text-gray-900">{{ metrics.clergy }}</p>
                        <p class="mt-1 text-xs text-gray-500 group-hover:text-amber-700">Manage assignments →</p>
                    </Link>

                    <Link
                        :href="route('form-builder.index')"
                        class="group rounded-xl border border-gray-200 bg-white p-6 shadow-sm transition hover:border-emerald-300 hover:shadow-md"
                    >
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-medium text-gray-500">Active Forms</span>
                            <span class="rounded-lg bg-emerald-50 p-2 text-emerald-600">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                                    />
                                </svg>
                            </span>
                        </div>
                        <p class="mt-3 text-3xl font-bold text-gray-900">{{ metrics.forms }}</p>
                        <p class="mt-1 text-xs text-gray-500 group-hover:text-emerald-600">
                            {{ metrics.submissions }} total submissions →
                        </p>
                    </Link>
                </div>

                <!-- Today's Liturgy & Upcoming Events -->
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <!-- Today's Liturgy -->
                    <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                        <div class="mb-4 flex items-center justify-between">
                            <h3 class="text-base font-semibold text-gray-900">Today's Liturgy</h3>
                            <Link
                                :href="route('calendar')"
                                class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                            >
                                Open Calendar →
                            </Link>
                        </div>

                        <div v-if="todayLiturgy" class="space-y-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    :class="[
                                        'inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold capitalize',
                                        liturgicalBadgeClass(todayLiturgy.color),
                                    ]"
                                >
                                    {{ todayLiturgy.color }} · {{ todayLiturgy.rank.replace('_', ' ') }}
                                </span>
                                <span class="text-xs text-gray-500 capitalize">
                                    {{ todayLiturgy.season?.replace('_', ' ') }}
                                </span>
                                <span v-if="todayLiturgy.loth_volume" class="text-xs font-medium text-gray-600">
                                    · LOTH Vol. {{ todayLiturgy.loth_volume }}
                                </span>
                            </div>

                            <p class="text-lg font-semibold text-gray-900">{{ todayLiturgy.title }}</p>

                            <div v-if="todayLiturgy.readings?.citations?.length" class="text-sm text-gray-600">
                                <span class="font-medium text-gray-700">Readings:</span>
                                {{ todayLiturgy.readings.citations.join(' · ') }}
                            </div>
                        </div>

                        <p v-else class="text-sm text-gray-500">
                            No liturgical calendar entry is seeded for today's date. Open the Calendar to browse the
                            2026–2027 USCCB liturgical calendar.
                        </p>
                    </div>

                    <!-- Upcoming Diocesan Events -->
                    <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                        <div class="mb-4 flex items-center justify-between">
                            <h3 class="text-base font-semibold text-gray-900">Upcoming Diocesan Events</h3>
                            <Link
                                :href="route('calendar')"
                                class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                            >
                                Manage Events →
                            </Link>
                        </div>

                        <ul v-if="upcomingEvents.length" class="divide-y divide-gray-100">
                            <li
                                v-for="event in upcomingEvents"
                                :key="event.id"
                                class="flex items-start gap-3 py-3 first:pt-0 last:pb-0"
                            >
                                <span
                                    class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full"
                                    :style="{ backgroundColor: event.color }"
                                />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium text-gray-900">{{ event.title }}</p>
                                    <p class="text-xs text-gray-500">
                                        {{ formatEventDate(event.start_at, event.all_day) }}
                                        <span v-if="event.location"> · {{ event.location }}</span>
                                    </p>
                                </div>
                                <span
                                    class="rounded bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 capitalize"
                                >
                                    {{ event.category }}
                                </span>
                            </li>
                        </ul>

                        <p v-else class="text-sm text-gray-500">
                            No upcoming events scheduled yet. Add diocesan or parish events on the Calendar page.
                        </p>
                    </div>
                </div>

                <!-- Configuration Shortcuts -->
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <Link
                        :href="route('entity-types.index')"
                        class="flex items-center justify-between rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition hover:border-indigo-300"
                    >
                        <div>
                            <h4 class="font-semibold text-gray-900">Entity Types</h4>
                            <p class="text-sm text-gray-500">
                                Configure parish, school, office, and custom classifications.
                            </p>
                        </div>
                        <span class="text-sm font-medium text-indigo-600">Configure →</span>
                    </Link>
                    <Link
                        :href="route('custom-fields.index')"
                        class="flex items-center justify-between rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition hover:border-indigo-300"
                    >
                        <div>
                            <h4 class="font-semibold text-gray-900">Custom Fields</h4>
                            <p class="text-sm text-gray-500">
                                Extend contact and organization schemas for your chancery.
                            </p>
                        </div>
                        <span class="text-sm font-medium text-indigo-600">Configure →</span>
                    </Link>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
