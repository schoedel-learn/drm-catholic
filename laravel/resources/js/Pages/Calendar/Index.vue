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

watch([currentYear, currentMonth, showLiturgicalOverlay, selectedCategory], fetchCalendarData);
onMounted(fetchCalendarData);
</script>

<template>
    <AppLayout title="Calendar">
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="text-xl leading-tight font-semibold text-gray-800">
                        Diocesan &amp; Liturgical Calendar
                    </h2>
                    <p class="text-sm text-gray-500">USCCB liturgical overlay alongside diocesan and parish events.</p>
                </div>
                <PrimaryButton v-if="userPermissions.canCreate" type="button" @click="openCreateModal()">
                    + Add Event
                </PrimaryButton>
            </div>
        </template>

        <div class="py-8">
            <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-4">
                    <!-- Sidebar: Today's Liturgy + LOTH Guide -->
                    <div class="space-y-6 lg:col-span-1">
                        <!-- Today's Liturgy -->
                        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                            <h3 class="text-xs font-semibold tracking-wider text-gray-500 uppercase">
                                Today's Liturgy
                            </h3>
                            <div v-if="todayEvent" class="mt-3 space-y-2">
                                <div class="flex items-center gap-2">
                                    <span
                                        class="h-3 w-3 rounded-full"
                                        :style="liturgicalDotStyle(todayEvent.color_hex)"
                                    />
                                    <span class="text-xs font-medium text-gray-600 capitalize">
                                        {{ todayEvent.color }} · {{ todayEvent.rank?.replace('_', ' ') }}
                                    </span>
                                </div>
                                <p class="text-base font-semibold text-gray-900">{{ todayEvent.title }}</p>
                                <p class="text-xs text-gray-500 capitalize">
                                    {{ todayEvent.season?.replace('_', ' ') }}
                                    <span v-if="todayEvent.loth_volume"> · LOTH Vol. {{ todayEvent.loth_volume }}</span>
                                </p>
                                <p v-if="todayEvent.readings?.citations?.length" class="pt-1 text-xs text-gray-600">
                                    {{ todayEvent.readings.citations.join(' · ') }}
                                </p>
                            </div>
                            <p v-else class="mt-2 text-sm text-gray-500">No entry for today's date.</p>
                        </div>

                        <!-- Overlay & Category Filters -->
                        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                            <h3 class="text-xs font-semibold tracking-wider text-gray-500 uppercase">
                                Display Options
                            </h3>
                            <label class="mt-3 flex cursor-pointer items-center justify-between text-sm text-gray-700">
                                <span>Liturgical Overlay</span>
                                <input
                                    v-model="showLiturgicalOverlay"
                                    type="checkbox"
                                    class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                                />
                            </label>
                            <div class="mt-4">
                                <InputLabel for="cal_cat_filter" value="Event Category" />
                                <select
                                    id="cal_cat_filter"
                                    v-model="selectedCategory"
                                    class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                >
                                    <option value="">All Categories</option>
                                    <option v-for="cat in categories" :key="cat" :value="cat" class="capitalize">
                                        {{ cat }}
                                    </option>
                                </select>
                            </div>
                        </div>

                        <!-- Liturgy of the Hours Volume Guide -->
                        <div v-if="lothRanges.length" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                            <h3 class="text-xs font-semibold tracking-wider text-gray-500 uppercase">
                                Liturgy of the Hours
                            </h3>
                            <ul class="mt-3 space-y-2 text-xs text-gray-600">
                                <li
                                    v-for="(range, idx) in lothRanges"
                                    :key="idx"
                                    class="flex items-center justify-between gap-2"
                                >
                                    <span>{{ range.start }} – {{ range.end }}</span>
                                    <span class="rounded bg-indigo-50 px-2 py-0.5 font-semibold text-indigo-700">
                                        Vol. {{ range.loth_volume }}
                                    </span>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- Main Calendar Panel -->
                    <div class="space-y-4 lg:col-span-3">
                        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                            <!-- Toolbar -->
                            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        @click="prevMonth"
                                        class="rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"
                                    >
                                        ←
                                    </button>
                                    <button
                                        type="button"
                                        @click="goToday"
                                        class="rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"
                                    >
                                        Today
                                    </button>
                                    <button
                                        type="button"
                                        @click="nextMonth"
                                        class="rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"
                                    >
                                        →
                                    </button>
                                    <h3 class="ml-2 text-lg font-semibold text-gray-900">{{ monthLabel }}</h3>
                                </div>

                                <div class="flex rounded-md border border-gray-300 p-0.5">
                                    <button
                                        type="button"
                                        @click="viewMode = 'month'"
                                        :class="[
                                            'rounded px-3 py-1 text-xs font-medium',
                                            viewMode === 'month' ? 'bg-indigo-600 text-white' : 'text-gray-600',
                                        ]"
                                    >
                                        Month
                                    </button>
                                    <button
                                        type="button"
                                        @click="viewMode = 'list'"
                                        :class="[
                                            'rounded px-3 py-1 text-xs font-medium',
                                            viewMode === 'list' ? 'bg-indigo-600 text-white' : 'text-gray-600',
                                        ]"
                                    >
                                        List
                                    </button>
                                </div>
                            </div>

                            <!-- Month Grid View -->
                            <div v-if="viewMode === 'month'">
                                <div
                                    class="grid grid-cols-7 border-b border-gray-200 pb-2 text-center text-xs font-semibold text-gray-500"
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
                                                ? 'border-gray-100 bg-white hover:border-indigo-200'
                                                : 'border-transparent bg-gray-50/40',
                                            cell.isToday ? 'ring-2 ring-indigo-500' : '',
                                        ]"
                                    >
                                        <template v-if="cell.iso">
                                            <div class="flex items-center justify-between">
                                                <button
                                                    type="button"
                                                    @click="selectedDayDetail = cell"
                                                    :class="[
                                                        'text-xs font-semibold',
                                                        cell.isToday ? 'text-indigo-700' : 'text-gray-700',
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
                                                class="mt-1 block w-full truncate rounded bg-gray-50 px-1 py-0.5 text-left text-[10px] font-medium text-gray-700 hover:bg-gray-100"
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
                                    <h4 class="mb-2 text-xs font-semibold tracking-wider text-gray-500 uppercase">
                                        Diocesan Events ({{ diocesanEvents.length }})
                                    </h4>
                                    <ul v-if="diocesanEvents.length" class="divide-y divide-gray-100">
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
                                                    <div class="text-sm font-medium text-gray-900">{{ ev.title }}</div>
                                                    <div class="text-xs text-gray-500">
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
                                                class="text-xs font-medium text-indigo-600 hover:underline"
                                            >
                                                Edit
                                            </button>
                                        </li>
                                    </ul>
                                    <p v-else class="text-sm text-gray-500">No diocesan events in {{ monthLabel }}.</p>
                                </div>

                                <div v-if="showLiturgicalOverlay" class="border-t border-gray-100 pt-4">
                                    <h4 class="mb-2 text-xs font-semibold tracking-wider text-gray-500 uppercase">
                                        Liturgical Celebrations ({{ liturgicalEvents.length }})
                                    </h4>
                                    <ul class="max-h-80 divide-y divide-gray-100 overflow-y-auto">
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
                                                <span class="font-mono text-xs text-gray-500">{{ lit.start }}</span>
                                                <span class="font-medium text-gray-800">{{ lit.title }}</span>
                                            </div>
                                            <span class="text-xs text-gray-500 capitalize">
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
                                <h4 class="text-base font-semibold text-gray-900">{{ selectedDayDetail.iso }}</h4>
                                <div class="flex items-center gap-3">
                                    <button
                                        v-if="userPermissions.canCreate"
                                        type="button"
                                        @click="openCreateModal(selectedDayDetail.iso)"
                                        class="text-xs font-semibold text-indigo-600 hover:underline"
                                    >
                                        + Add Event on Day
                                    </button>
                                    <button
                                        type="button"
                                        @click="selectedDayDetail = null"
                                        class="text-xs text-gray-400 hover:text-gray-600"
                                    >
                                        Close
                                    </button>
                                </div>
                            </div>

                            <div v-if="selectedDayDetail.liturgical" class="mt-3 rounded-lg bg-gray-50 p-3 text-sm">
                                <div class="font-semibold text-gray-900">{{ selectedDayDetail.liturgical.title }}</div>
                                <div class="mt-1 text-xs text-gray-600 capitalize">
                                    {{ selectedDayDetail.liturgical.extendedProps?.color_name }} ·
                                    {{ selectedDayDetail.liturgical.extendedProps?.rank?.replace('_', ' ') }} ·
                                    {{ selectedDayDetail.liturgical.extendedProps?.season?.replace('_', ' ') }}
                                </div>
                                <div
                                    v-if="selectedDayDetail.liturgical.extendedProps?.readings?.citations?.length"
                                    class="mt-1.5 text-xs text-gray-700"
                                >
                                    <strong>Readings:</strong>
                                    {{ selectedDayDetail.liturgical.extendedProps.readings.citations.join(' · ') }}
                                </div>
                            </div>

                            <div v-if="selectedDayDetail.events?.length" class="mt-3 space-y-2">
                                <div
                                    v-for="ev in selectedDayDetail.events"
                                    :key="ev.id"
                                    class="flex items-center justify-between rounded-lg border border-gray-100 p-3"
                                >
                                    <div>
                                        <div class="text-sm font-semibold text-gray-900">{{ ev.title }}</div>
                                        <div class="text-xs text-gray-500">
                                            {{ ev.extendedProps?.category }}
                                            <span v-if="ev.extendedProps?.location">
                                                · {{ ev.extendedProps.location }}</span
                                            >
                                        </div>
                                        <p v-if="ev.extendedProps?.description" class="mt-1 text-xs text-gray-600">
                                            {{ ev.extendedProps.description }}
                                        </p>
                                    </div>
                                    <button
                                        v-if="userPermissions.canUpdate"
                                        type="button"
                                        @click="openEditModal(ev)"
                                        class="text-xs font-medium text-indigo-600 hover:underline"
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
                <h3 class="mb-4 text-lg font-semibold text-gray-900">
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
                                class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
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
                            class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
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
                                class="rounded-md border border-gray-300 px-4 py-2 text-xs font-semibold text-gray-700 uppercase hover:bg-gray-50"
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
