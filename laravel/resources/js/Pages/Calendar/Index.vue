<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';

defineProps({
    todayEvent: {
        type: Object,
        default: null,
    },
    lothRanges: {
        type: Array,
        default: () => [],
    },
    categories: {
        type: Array,
        default: () => ['sacramental', 'formation', 'parish', 'diocesan', 'staff'],
    },
    categoryColors: {
        type: Object,
        default: () => ({}),
    },
    userPermissions: {
        type: Object,
        default: () => ({ canCreate: false, canUpdate: false, canDelete: false }),
    },
});

const today = new Date();
const currentYear = ref(today.getFullYear());
const currentMonth = ref(today.getMonth()); // 0-indexed
const viewMode = ref('month'); // 'month' | 'list'
const showLiturgicalOverlay = ref(true);
const selectedCategory = ref('');

const diocesanEvents = ref([]);
const liturgicalEvents = ref([]);
const loading = ref(false);
const selectedDayDetail = ref(null);

const showEventModal = ref(false);
const editingEventId = ref(null);
const savingEvent = ref(false);
const eventFormError = ref('');
const eventForm = ref({
    title: '',
    start_at: '',
    end_at: '',
    all_day: true,
    category: 'diocesan',
    location: '',
    description: '',
});

const monthLabel = computed(() => {
    return new Date(currentYear.value, currentMonth.value, 1).toLocaleDateString(undefined, {
        month: 'long',
        year: 'numeric',
    });
});

const monthStartIso = computed(() => {
    const y = currentYear.value;
    const m = String(currentMonth.value + 1).padStart(2, '0');
    return `${y}-${m}-01`;
});

const monthEndIso = computed(() => {
    const lastDay = new Date(currentYear.value, currentMonth.value + 1, 0).getDate();
    const y = currentYear.value;
    const m = String(currentMonth.value + 1).padStart(2, '0');
    return `${y}-${m}-${String(lastDay).padStart(2, '0')}`;
});

const calendarCells = computed(() => {
    const firstOfMonth = new Date(currentYear.value, currentMonth.value, 1);
    const startOffset = firstOfMonth.getDay(); // Sunday = 0
    const daysInMonth = new Date(currentYear.value, currentMonth.value + 1, 0).getDate();
    const todayIso = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;

    const cells = [];
    for (let i = 0; i < startOffset; i++) {
        cells.push({ iso: null, day: null });
    }

    for (let day = 1; day <= daysInMonth; day++) {
        const iso = `${currentYear.value}-${String(currentMonth.value + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
        const liturgical = liturgicalEvents.value.find((e) => e.start === iso) || null;
        const events = diocesanEvents.value.filter((e) => e.start?.slice(0, 10) === iso);

        cells.push({
            iso,
            day,
            isToday: iso === todayIso,
            liturgical,
            events,
        });
    }

    return cells;
});

const fetchCalendarData = async () => {
    loading.value = true;
    try {
        const eventParams = {
            start: monthStartIso.value,
            end: `${monthEndIso.value}T23:59:59`,
        };
        if (selectedCategory.value) {
            eventParams.category = selectedCategory.value;
        }

        const [diocesanRes, liturgicalRes] = await Promise.all([
            axios.get('/api/calendar/events', { params: eventParams }),
            axios.get('/api/liturgical-calendar/events', {
                params: {
                    start: monthStartIso.value,
                    end: monthEndIso.value,
                    overlay: showLiturgicalOverlay.value ? 'true' : 'false',
                },
            }),
        ]);

        diocesanEvents.value = diocesanRes.data || [];
        liturgicalEvents.value = liturgicalRes.data || [];
    } finally {
        loading.value = false;
    }
};

const prevMonth = () => {
    if (currentMonth.value === 0) {
        currentMonth.value = 11;
        currentYear.value -= 1;
    } else {
        currentMonth.value -= 1;
    }
};

const nextMonth = () => {
    if (currentMonth.value === 11) {
        currentMonth.value = 0;
        currentYear.value += 1;
    } else {
        currentMonth.value += 1;
    }
};

const goToday = () => {
    currentYear.value = today.getFullYear();
    currentMonth.value = today.getMonth();
};

const openCreateModal = (dateIso = null) => {
    editingEventId.value = null;
    eventFormError.value = '';
    eventForm.value = {
        title: '',
        start_at: dateIso || monthStartIso.value,
        end_at: '',
        all_day: true,
        category: 'diocesan',
        location: '',
        description: '',
    };
    showEventModal.value = true;
};

const openEditModal = (event) => {
    editingEventId.value = event.id;
    eventFormError.value = '';
    eventForm.value = {
        title: event.title,
        start_at: event.start?.slice(0, 10) || monthStartIso.value,
        end_at: event.end ? event.end.slice(0, 10) : '',
        all_day: Boolean(event.allDay),
        category: event.extendedProps?.category || 'diocesan',
        location: event.extendedProps?.location || '',
        description: event.extendedProps?.description || '',
    };
    showEventModal.value = true;
};

const saveEvent = async () => {
    savingEvent.value = true;
    eventFormError.value = '';

    const payload = {
        title: eventForm.value.title,
        start_at: eventForm.value.start_at,
        end_at: eventForm.value.end_at || null,
        all_day: eventForm.value.all_day,
        category: eventForm.value.category,
        location: eventForm.value.location || null,
        description: eventForm.value.description || null,
    };

    try {
        if (editingEventId.value) {
            await axios.put(`/api/calendar/events/${editingEventId.value}`, payload);
        } else {
            await axios.post('/api/calendar/events', payload);
        }
        showEventModal.value = false;
        await fetchCalendarData();
    } catch (error) {
        eventFormError.value = error.response?.data?.message || 'Unable to save event.';
    } finally {
        savingEvent.value = false;
    }
};

const deleteEvent = async (eventId) => {
    if (!confirm('Delete this calendar event?')) return;
    await axios.delete(`/api/calendar/events/${eventId}`);
    showEventModal.value = false;
    selectedDayDetail.value = null;
    await fetchCalendarData();
};

const liturgicalDotStyle = (colorHex) => ({
    backgroundColor: colorHex === '#f8f9fa' ? '#d97706' : colorHex || '#198754',
});

const liturgicalAccentClass = (color) => {
    const map = {
        violet: 'border-t-purple-400',
        red: 'border-t-red-400',
        green: 'border-t-emerald-400',
        rose: 'border-t-pink-400',
        white: 'border-t-amber-300',
    };
    return map[color] || 'border-t-indigo-400';
};

const liturgicalBadgeClass = (color) => {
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
        white: 'bg-amber-200',
    };
    return map[color] || 'bg-slate-300';
};

watch([currentYear, currentMonth, showLiturgicalOverlay, selectedCategory], fetchCalendarData);
onMounted(fetchCalendarData);
</script>

<template>
    <AppLayout title="Calendar">
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-4 py-1">
                <div>
                    <h2 class="text-2xl leading-tight font-bold tracking-tight text-slate-900">
                        Diocesan &amp; Liturgical Calendar
                    </h2>
                    <p class="mt-1 text-sm font-medium text-slate-600">
                        USCCB 2026–2028 liturgical overlay alongside diocesan and parish events.
                    </p>
                </div>
                <PrimaryButton v-if="userPermissions.canCreate" type="button" @click="openCreateModal()">
                    + Add Event
                </PrimaryButton>
            </div>
        </template>

        <div class="py-10 sm:py-12">
            <div class="mx-auto max-w-7xl space-y-8 px-4 sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-4 lg:gap-8">
                    <!-- Sidebar: Today's Liturgy + LOTH Guide -->
                    <div class="space-y-6 lg:col-span-1">
                        <!-- Today's Liturgy (High-Contrast Feature Card) -->
                        <div
                            :class="[
                                'rounded-xl border border-slate-700 border-t-4 bg-slate-900 p-6 text-white shadow-md',
                                liturgicalAccentClass(todayEvent?.color),
                            ]"
                        >
                            <h3 class="text-xs font-semibold tracking-wider text-slate-200 uppercase">
                                Today's Liturgy
                            </h3>
                            <div v-if="todayEvent" class="mt-4 space-y-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span
                                        :class="[
                                            'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-semibold capitalize',
                                            liturgicalBadgeClass(todayEvent.color),
                                        ]"
                                    >
                                        <span
                                            :class="['h-2 w-2 rounded-full', liturgicalDotClass(todayEvent.color)]"
                                            aria-hidden="true"
                                        />
                                        {{ todayEvent.color }} · {{ todayEvent.rank?.replace('_', ' ') }}
                                    </span>
                                </div>
                                <p class="text-lg leading-snug font-bold text-white">{{ todayEvent.title }}</p>
                                <p class="text-xs font-medium text-slate-300 capitalize">
                                    {{ todayEvent.season?.replace('_', ' ') }}
                                    <span v-if="todayEvent.loth_volume"> · LOTH Vol. {{ todayEvent.loth_volume }}</span>
                                </p>
                                <p
                                    v-if="todayEvent.readings?.citations?.length"
                                    class="rounded-lg border border-slate-700 bg-slate-800/80 px-3 py-2 text-xs text-slate-100"
                                >
                                    {{ todayEvent.readings.citations.join(' · ') }}
                                </p>
                            </div>
                            <p v-else class="mt-3 text-sm text-slate-300">No entry for today's date.</p>
                        </div>

                        <!-- Overlay & Category Filters -->
                        <div class="rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm">
                            <h3 class="text-xs font-bold tracking-wider text-slate-700 uppercase">
                                Display Options
                            </h3>
                            <label class="mt-4 flex cursor-pointer items-center justify-between text-sm font-medium text-slate-800">
                                <span>Liturgical Overlay</span>
                                <input
                                    v-model="showLiturgicalOverlay"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-slate-400 text-indigo-700 focus:ring-indigo-600"
                                />
                            </label>
                            <div class="mt-4">
                                <InputLabel for="cal_cat_filter" value="Event Category" />
                                <select
                                    id="cal_cat_filter"
                                    v-model="selectedCategory"
                                    class="mt-1.5 block w-full rounded-lg border-slate-300 text-sm text-slate-800 shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">All Categories</option>
                                    <option v-for="cat in categories" :key="cat" :value="cat" class="capitalize">
                                        {{ cat }}
                                    </option>
                                </select>
                            </div>
                        </div>

                        <!-- Liturgy of the Hours Volume Guide -->
                        <div v-if="lothRanges.length" class="rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm">
                            <h3 class="text-xs font-bold tracking-wider text-slate-700 uppercase">
                                Liturgy of the Hours
                            </h3>
                            <ul class="mt-3 divide-y divide-slate-200 text-xs text-slate-700">
                                <li
                                    v-for="(range, idx) in lothRanges"
                                    :key="idx"
                                    class="flex items-center justify-between gap-2 py-2 first:pt-0 last:pb-0"
                                >
                                    <span class="font-medium tabular-nums">{{ range.start }} – {{ range.end }}</span>
                                    <span class="rounded-md border border-indigo-200 bg-indigo-50 px-2 py-0.5 font-semibold text-indigo-800">
                                        Vol. {{ range.loth_volume }}
                                    </span>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- Main Calendar Panel -->
                    <div class="space-y-4 lg:col-span-3">
                        <div class="rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm">
                            <!-- Toolbar -->
                            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        @click="prevMonth"
                                        class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-100/80"
                                    >
                                        ←
                                    </button>
                                    <button
                                        type="button"
                                        @click="goToday"
                                        class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-100/80"
                                    >
                                        Today
                                    </button>
                                    <button
                                        type="button"
                                        @click="nextMonth"
                                        class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-100/80"
                                    >
                                        →
                                    </button>
                                    <h3 class="ml-2 text-lg font-semibold text-slate-900">{{ monthLabel }}</h3>
                                </div>

                                <div class="flex rounded-md border border-slate-300 p-0.5">
                                    <button
                                        type="button"
                                        @click="viewMode = 'month'"
                                        :class="[
                                            'rounded px-3 py-1 text-xs font-medium',
                                            viewMode === 'month' ? 'bg-indigo-700 text-white' : 'text-slate-700',
                                        ]"
                                    >
                                        Month
                                    </button>
                                    <button
                                        type="button"
                                        @click="viewMode = 'list'"
                                        :class="[
                                            'rounded px-3 py-1 text-xs font-medium',
                                            viewMode === 'list' ? 'bg-indigo-700 text-white' : 'text-slate-700',
                                        ]"
                                    >
                                        List
                                    </button>
                                </div>
                            </div>

                            <!-- Month Grid View -->
                            <div v-if="viewMode === 'month'">
                                <div
                                    class="grid grid-cols-7 border-b border-slate-300/80 pb-2 text-center text-xs font-semibold text-slate-600"
                                >
                                    <div>Sun</div>
                                    <div>Mon</div>
                                    <div>Tue</div>
                                    <div>Wed</div>
                                    <div>Thu</div>
                                    <div>Fri</div>
                                    <div>Sat</div>
                                </div>

                                <div class="mt-1 grid grid-cols-7 gap-1">
                                    <div
                                        v-for="(cell, index) in calendarCells"
                                        :key="index"
                                        :class="[
                                            'min-h-[96px] rounded-lg border p-1.5 text-left transition',
                                            cell.iso
                                                ? 'border-slate-200 bg-white hover:border-indigo-200'
                                                : 'border-transparent bg-gray-50/40',
                                            cell.isToday ? 'ring-2 ring-indigo-600' : '',
                                        ]"
                                    >
                                        <template v-if="cell.iso">
                                            <div class="flex items-center justify-between">
                                                <button
                                                    type="button"
                                                    @click="selectedDayDetail = cell"
                                                    :class="[
                                                        'text-xs font-semibold',
                                                        cell.isToday ? 'text-indigo-700' : 'text-slate-700',
                                                    ]"
                                                >
                                                    {{ cell.day }}
                                                </button>
                                                <span
                                                    v-if="cell.liturgical"
                                                    class="h-2 w-2 rounded-full"
                                                    :style="liturgicalDotStyle(cell.liturgical.color)"
                                                    :title="cell.liturgical.title"
                                                />
                                            </div>

                                            <button
                                                v-if="cell.liturgical"
                                                type="button"
                                                @click="selectedDayDetail = cell"
                                                class="mt-1 block w-full truncate rounded bg-slate-50 px-1 py-0.5 text-left text-[10px] font-medium text-slate-700 hover:bg-gray-100"
                                            >
                                                {{ cell.liturgical.title }}
                                            </button>

                                            <div class="mt-1 space-y-1">
                                                <button
                                                    v-for="ev in cell.events"
                                                    :key="ev.id"
                                                    type="button"
                                                    @click="
                                                        userPermissions.canUpdate
                                                            ? openEditModal(ev)
                                                            : (selectedDayDetail = cell)
                                                    "
                                                    class="block w-full truncate rounded px-1.5 py-0.5 text-left text-[11px] font-medium text-white"
                                                    :style="{ backgroundColor: ev.backgroundColor || '#4F46E5' }"
                                                >
                                                    {{ ev.title }}
                                                </button>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </div>

                            <!-- List View -->
                            <div v-else class="space-y-4">
                                <div>
                                    <h4 class="mb-2 text-xs font-semibold tracking-wider text-slate-600 uppercase">
                                        Diocesan Events ({{ diocesanEvents.length }})
                                    </h4>
                                    <ul v-if="diocesanEvents.length" class="divide-y divide-slate-200">
                                        <li
                                            v-for="ev in diocesanEvents"
                                            :key="ev.id"
                                            class="flex items-center justify-between py-2.5"
                                        >
                                            <div class="flex items-center gap-3">
                                                <span
                                                    class="h-2.5 w-2.5 rounded-full"
                                                    :style="{ backgroundColor: ev.backgroundColor }"
                                                />
                                                <div>
                                                    <div class="text-sm font-medium text-slate-900">{{ ev.title }}</div>
                                                    <div class="text-xs text-slate-600">
                                                        {{ ev.start?.slice(0, 10) }}
                                                        <span v-if="ev.extendedProps?.location">
                                                            · {{ ev.extendedProps.location }}
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>
                                            <button
                                                v-if="userPermissions.canUpdate"
                                                type="button"
                                                @click="openEditModal(ev)"
                                                class="text-xs font-medium text-indigo-700 hover:underline"
                                            >
                                                Edit
                                            </button>
                                        </li>
                                    </ul>
                                    <p v-else class="text-sm text-slate-600">No diocesan events in {{ monthLabel }}.</p>
                                </div>

                                <div v-if="showLiturgicalOverlay" class="border-t border-slate-200 pt-4">
                                    <h4 class="mb-2 text-xs font-semibold tracking-wider text-slate-600 uppercase">
                                        Liturgical Celebrations ({{ liturgicalEvents.length }})
                                    </h4>
                                    <ul class="max-h-80 divide-y divide-slate-200 overflow-y-auto">
                                        <li
                                            v-for="lit in liturgicalEvents"
                                            :key="lit.start"
                                            class="flex items-center justify-between py-2 text-sm"
                                        >
                                            <div class="flex items-center gap-2.5">
                                                <span
                                                    class="h-2.5 w-2.5 rounded-full"
                                                    :style="liturgicalDotStyle(lit.color)"
                                                />
                                                <span class="font-mono text-xs text-slate-600">{{ lit.start }}</span>
                                                <span class="font-medium text-slate-800">{{ lit.title }}</span>
                                            </div>
                                            <span class="text-xs text-slate-600 capitalize">
                                                {{ lit.extendedProps?.rank?.replace('_', ' ') }}
                                            </span>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <!-- Selected Day Detail Drawer/Card -->
                        <div
                            v-if="selectedDayDetail"
                            class="rounded-xl border border-indigo-200 bg-white p-5 shadow-sm"
                        >
                            <div class="flex items-center justify-between">
                                <h4 class="text-base font-semibold text-slate-900">{{ selectedDayDetail.iso }}</h4>
                                <div class="flex items-center gap-3">
                                    <button
                                        v-if="userPermissions.canCreate"
                                        type="button"
                                        @click="openCreateModal(selectedDayDetail.iso)"
                                        class="text-xs font-semibold text-indigo-700 hover:underline"
                                    >
                                        + Add Event on Day
                                    </button>
                                    <button
                                        type="button"
                                        @click="selectedDayDetail = null"
                                        class="text-xs text-slate-500 hover:text-gray-600"
                                    >
                                        Close
                                    </button>
                                </div>
                            </div>

                            <div v-if="selectedDayDetail.liturgical" class="mt-3 rounded-lg bg-slate-50 p-3 text-sm">
                                <div class="font-semibold text-slate-900">{{ selectedDayDetail.liturgical.title }}</div>
                                <div class="mt-1 text-xs text-slate-700 capitalize">
                                    {{ selectedDayDetail.liturgical.extendedProps?.color_name }} ·
                                    {{ selectedDayDetail.liturgical.extendedProps?.rank?.replace('_', ' ') }} ·
                                    {{ selectedDayDetail.liturgical.extendedProps?.season?.replace('_', ' ') }}
                                </div>
                                <div
                                    v-if="selectedDayDetail.liturgical.extendedProps?.readings?.citations?.length"
                                    class="mt-1.5 text-xs text-slate-700"
                                >
                                    <strong>Readings:</strong>
                                    {{ selectedDayDetail.liturgical.extendedProps.readings.citations.join(' · ') }}
                                </div>
                            </div>

                            <div v-if="selectedDayDetail.events?.length" class="mt-3 space-y-2">
                                <div
                                    v-for="ev in selectedDayDetail.events"
                                    :key="ev.id"
                                    class="flex items-center justify-between rounded-lg border border-slate-200 p-3"
                                >
                                    <div>
                                        <div class="text-sm font-semibold text-slate-900">{{ ev.title }}</div>
                                        <div class="text-xs text-slate-600">
                                            {{ ev.extendedProps?.category }}
                                            <span v-if="ev.extendedProps?.location">
                                                · {{ ev.extendedProps.location }}</span
                                            >
                                        </div>
                                        <p v-if="ev.extendedProps?.description" class="mt-1 text-xs text-slate-700">
                                            {{ ev.extendedProps.description }}
                                        </p>
                                    </div>
                                    <button
                                        v-if="userPermissions.canUpdate"
                                        type="button"
                                        @click="openEditModal(ev)"
                                        class="text-xs font-medium text-indigo-700 hover:underline"
                                    >
                                        Edit
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Event Create / Edit Modal -->
        <div v-if="showEventModal" class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4">
            <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
                <h3 class="mb-4 text-lg font-semibold text-slate-900">
                    {{ editingEventId ? 'Edit Event' : 'Add Calendar Event' }}
                </h3>
                <div v-if="eventFormError" class="mb-3 rounded bg-red-50 p-2 text-xs text-red-700">
                    {{ eventFormError }}
                </div>
                <form @submit.prevent="saveEvent" class="space-y-4">
                    <div>
                        <InputLabel for="ev_title" value="Title *" />
                        <TextInput
                            id="ev_title"
                            v-model="eventForm.title"
                            type="text"
                            class="mt-1 block w-full"
                            required
                        />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <InputLabel for="ev_start" value="Start Date *" />
                            <TextInput
                                id="ev_start"
                                v-model="eventForm.start_at"
                                type="date"
                                class="mt-1 block w-full"
                                required
                            />
                        </div>
                        <div>
                            <InputLabel for="ev_end" value="End Date" />
                            <TextInput id="ev_end" v-model="eventForm.end_at" type="date" class="mt-1 block w-full" />
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <InputLabel for="ev_category" value="Category" />
                            <select
                                id="ev_category"
                                v-model="eventForm.category"
                                class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            >
                                <option v-for="cat in categories" :key="cat" :value="cat" class="capitalize">
                                    {{ cat }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <InputLabel for="ev_location" value="Location" />
                            <TextInput
                                id="ev_location"
                                v-model="eventForm.location"
                                type="text"
                                class="mt-1 block w-full"
                            />
                        </div>
                    </div>
                    <div>
                        <InputLabel for="ev_desc" value="Description" />
                        <textarea
                            id="ev_desc"
                            v-model="eventForm.description"
                            rows="2"
                            class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                        />
                    </div>
                    <div class="flex items-center justify-between pt-2">
                        <button
                            v-if="editingEventId && userPermissions.canDelete"
                            type="button"
                            @click="deleteEvent(editingEventId)"
                            class="text-xs font-semibold text-red-600 uppercase hover:text-red-800"
                        >
                            Delete
                        </button>
                        <div class="ml-auto flex gap-2">
                            <button
                                type="button"
                                @click="showEventModal = false"
                                class="rounded-md border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 uppercase hover:bg-slate-100/80"
                            >
                                Cancel
                            </button>
                            <PrimaryButton :disabled="savingEvent">
                                {{ savingEvent ? 'Saving...' : 'Save Event' }}
                            </PrimaryButton>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
