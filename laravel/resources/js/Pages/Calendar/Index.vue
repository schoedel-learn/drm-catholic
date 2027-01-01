<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import AsyncContactPicker from '@/Components/AsyncContactPicker.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { formatUsDate, formatUsLongDate } from '@/utils/dates';
import { confirmAction } from '@/composables/useConfirm';

const props = defineProps({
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
    groups: {
        type: Array,
        default: () => [],
    },
    organizations: {
        type: Array,
        default: () => [],
    },
    userPermissions: {
        type: Object,
        default: () => ({ canCreate: false, canUpdate: false, canDelete: false }),
    },
});

const today = new Date();
const currentYear = ref(today.getFullYear());
const currentMonth = ref(today.getMonth()); // 0-indexed
const viewMode = ref(typeof window !== 'undefined' && window.innerWidth < 640 ? 'list' : 'month'); // 'month' | 'list'
const showLiturgicalOverlay = ref(true);
const selectedCategory = ref('');

const diocesanEvents = ref([]);
const liturgicalEvents = ref([]);
const loading = ref(false);
const selectedDayDetail = ref(null);

const showEventModal = ref(false);
const editingEventId = ref(null);
const modalTab = ref('details'); // 'details' | 'attendance'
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

const attendees = ref([]);
const attendeeCounts = ref({ total: 0, attended: 0, rsvp_yes: 0, invited: 0, absent: 0 });
const loadingAttendees = ref(false);
const attendanceError = ref('');
const savingAttendance = ref(false);
const addAttendeeMode = ref('person'); // 'person' | 'group' | 'organization'
const addAttendeeContactId = ref('');
const addAttendeeGroupId = ref('');
const addAttendeeOrgId = ref('');
const addAttendeeStatus = ref('invited');

const monthLabel = computed(() => {
    return new Date(currentYear.value, currentMonth.value, 1).toLocaleDateString('en-US', {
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
        const events = diocesanEvents.value.filter((e) => {
            const startIso = e.start?.slice(0, 10);
            if (!startIso) return false;
            const endIso = e.extendedProps?.end_date_inclusive || startIso;
            return iso >= startIso && iso <= endIso;
        });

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
    modalTab.value = 'details';
    eventFormError.value = '';
    attendees.value = [];
    attendeeCounts.value = { total: 0, attended: 0, rsvp_yes: 0, invited: 0, absent: 0 };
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

const fetchAttendees = async (eventId) => {
    loadingAttendees.value = true;
    attendanceError.value = '';
    try {
        const res = await axios.get(`/api/calendar/events/${eventId}/attendees`);
        attendees.value = res.data?.attendees || [];
        attendeeCounts.value = res.data?.counts || { total: 0, attended: 0, rsvp_yes: 0, invited: 0, absent: 0 };
    } catch (error) {
        attendanceError.value = error.response?.data?.message || 'Unable to load attendance roster.';
    } finally {
        loadingAttendees.value = false;
    }
};

const syncEventCountLocally = (eventId, counts) => {
    diocesanEvents.value = diocesanEvents.value.map((ev) =>
        ev.id === eventId
            ? {
                  ...ev,
                  extendedProps: {
                      ...ev.extendedProps,
                      attendees_count: counts.total,
                      attended_count: counts.attended,
                  },
              }
            : ev,
    );
};

const openEditModal = (event, initialTab = null) => {
    editingEventId.value = event.id;
    modalTab.value = initialTab || (props.userPermissions.canUpdate ? 'details' : 'attendance');
    eventFormError.value = '';
    attendanceError.value = '';
    addAttendeeContactId.value = '';
    addAttendeeGroupId.value = '';
    addAttendeeOrgId.value = '';
    eventForm.value = {
        title: event.title,
        start_at: event.start?.slice(0, 10) || monthStartIso.value,
        end_at: event.extendedProps?.end_date_inclusive || (event.end ? event.end.slice(0, 10) : ''),
        all_day: Boolean(event.allDay),
        category: event.extendedProps?.category || 'diocesan',
        location: event.extendedProps?.location || '',
        description: event.extendedProps?.description || '',
    };
    showEventModal.value = true;
    fetchAttendees(event.id);
};

const addAttendees = async () => {
    if (!editingEventId.value) return;
    const payload = { status: addAttendeeStatus.value };
    if (addAttendeeMode.value === 'person') {
        if (!addAttendeeContactId.value) return;
        payload.contact_ids = [addAttendeeContactId.value];
    } else if (addAttendeeMode.value === 'group') {
        if (!addAttendeeGroupId.value) return;
        payload.group_id = addAttendeeGroupId.value;
    } else {
        if (!addAttendeeOrgId.value) return;
        payload.organization_id = addAttendeeOrgId.value;
    }

    savingAttendance.value = true;
    attendanceError.value = '';
    try {
        const res = await axios.post(`/api/calendar/events/${editingEventId.value}/attendees`, payload);
        attendees.value = res.data?.attendees || [];
        attendeeCounts.value = res.data?.counts || attendeeCounts.value;
        syncEventCountLocally(editingEventId.value, attendeeCounts.value);
        addAttendeeContactId.value = '';
        addAttendeeGroupId.value = '';
        addAttendeeOrgId.value = '';
    } catch (error) {
        attendanceError.value = error.response?.data?.message || 'Unable to add attendees.';
    } finally {
        savingAttendance.value = false;
    }
};

const updateAttendeeStatus = async (attendee, status) => {
    if (!editingEventId.value) return;
    attendanceError.value = '';
    try {
        const res = await axios.patch(`/api/calendar/events/${editingEventId.value}/attendees/${attendee.id}`, {
            status,
        });
        attendees.value = res.data?.attendees || [];
        attendeeCounts.value = res.data?.counts || attendeeCounts.value;
        syncEventCountLocally(editingEventId.value, attendeeCounts.value);
    } catch (error) {
        attendanceError.value = error.response?.data?.message || 'Unable to update attendance status.';
    }
};

const toggleCheckIn = (attendee) => {
    const nextStatus = attendee.status === 'attended' ? 'invited' : 'attended';
    updateAttendeeStatus(attendee, nextStatus);
};

const markAllAttended = async () => {
    if (!editingEventId.value || !attendees.value.length) return;
    savingAttendance.value = true;
    attendanceError.value = '';
    try {
        const res = await axios.post(`/api/calendar/events/${editingEventId.value}/attendees/bulk-checkin`, {
            status: 'attended',
        });
        attendees.value = res.data?.attendees || [];
        attendeeCounts.value = res.data?.counts || attendeeCounts.value;
        syncEventCountLocally(editingEventId.value, attendeeCounts.value);
    } catch (error) {
        attendanceError.value = error.response?.data?.message || 'Unable to mark all attended.';
    } finally {
        savingAttendance.value = false;
    }
};

const removeAttendee = async (attendee) => {
    if (!editingEventId.value) return;
    try {
        const res = await axios.delete(`/api/calendar/events/${editingEventId.value}/attendees/${attendee.id}`);
        attendees.value = res.data?.attendees || [];
        attendeeCounts.value = res.data?.counts || attendeeCounts.value;
        syncEventCountLocally(editingEventId.value, attendeeCounts.value);
    } catch (error) {
        attendanceError.value = error.response?.data?.message || 'Unable to remove attendee.';
    }
};

const attendeeBadgeClass = (status) => {
    const map = {
        attended: 'bg-emerald-100 text-emerald-800',
        rsvp_yes: 'bg-indigo-100 text-indigo-800',
        invited: 'bg-slate-100 text-slate-700',
        absent: 'bg-rose-100 text-rose-800',
    };
    return map[status] || 'bg-slate-100 text-slate-700';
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
    const ok = await confirmAction({
        title: 'Delete Calendar Event',
        message: 'Delete this calendar event and its attendance roster?',
        confirmText: 'Delete',
    });
    if (!ok) return;
    await axios.delete(`/api/calendar/events/${eventId}`);
    showEventModal.value = false;
    selectedDayDetail.value = null;
    await fetchCalendarData();
};

const liturgicalDotStyle = (colorHex) =>
    colorHex === '#f8f9fa'
        ? { backgroundColor: '#ffffff', boxShadow: 'inset 0 0 0 1px #94a3b8' }
        : { backgroundColor: colorHex || '#198754' };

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
                                'rounded-xl border border-t-4 border-slate-700 bg-slate-900 p-6 text-white shadow-md',
                                liturgicalAccentClass(todayEvent?.color, todayEvent?.rank),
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
                                            liturgicalBadgeClass(todayEvent.color, todayEvent.rank),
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
                            <h3 class="text-xs font-bold tracking-wider text-slate-700 uppercase">Display Options</h3>
                            <label
                                class="mt-4 flex cursor-pointer items-center justify-between text-sm font-medium text-slate-800"
                            >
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
                        <div
                            v-if="lothRanges.length"
                            class="rounded-xl border border-slate-300/80 bg-white p-5 shadow-sm"
                        >
                            <h3 class="text-xs font-bold tracking-wider text-slate-700 uppercase">
                                Liturgy of the Hours
                            </h3>
                            <ul class="mt-3 divide-y divide-slate-200 text-xs text-slate-700">
                                <li
                                    v-for="(range, idx) in lothRanges"
                                    :key="idx"
                                    class="flex items-center justify-between gap-2 py-2 first:pt-0 last:pb-0"
                                >
                                    <span class="font-medium tabular-nums">
                                        {{ formatUsDate(range.start) }} – {{ formatUsDate(range.end) }}
                                    </span>
                                    <span
                                        class="rounded-md border border-indigo-200 bg-indigo-50 px-2 py-0.5 font-semibold text-indigo-800"
                                    >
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
                                        @click="cell.iso && (selectedDayDetail = cell)"
                                        :class="[
                                            'min-h-[56px] rounded-lg border p-1 text-left transition sm:min-h-[96px] sm:p-1.5',
                                            cell.iso
                                                ? 'cursor-pointer border-slate-200 bg-white hover:border-indigo-200'
                                                : 'border-transparent bg-gray-50/40',
                                            cell.isToday ? 'ring-2 ring-indigo-600' : '',
                                        ]"
                                    >
                                        <template v-if="cell.iso">
                                            <div class="flex items-center justify-between">
                                                <button
                                                    type="button"
                                                    @click.stop="selectedDayDetail = cell"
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

                                            <!-- Mobile compact event dots -->
                                            <div
                                                v-if="cell.events.length"
                                                class="mt-1.5 flex flex-wrap gap-1 sm:hidden"
                                            >
                                                <span
                                                    v-for="ev in cell.events"
                                                    :key="ev.id"
                                                    class="h-2 w-2 rounded-full"
                                                    :style="{ backgroundColor: ev.backgroundColor || '#4F46E5' }"
                                                    :title="ev.title"
                                                />
                                            </div>

                                            <!-- Tablet/Desktop full liturgical & event pills -->
                                            <button
                                                v-if="cell.liturgical"
                                                type="button"
                                                @click.stop="selectedDayDetail = cell"
                                                class="mt-1 hidden w-full truncate rounded bg-slate-50 px-1 py-0.5 text-left text-[10px] font-medium text-slate-700 hover:bg-gray-100 sm:block"
                                            >
                                                {{ cell.liturgical.title }}
                                            </button>

                                            <div class="mt-1 hidden space-y-1 sm:block">
                                                <button
                                                    v-for="ev in cell.events"
                                                    :key="ev.id"
                                                    type="button"
                                                    @click.stop="openEditModal(ev)"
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
                                                        {{ formatUsDate(ev.start) }}
                                                        <span
                                                            v-if="
                                                                ev.extendedProps?.end_date_inclusive &&
                                                                ev.extendedProps.end_date_inclusive !==
                                                                    ev.start?.slice(0, 10)
                                                            "
                                                        >
                                                            – {{ formatUsDate(ev.extendedProps.end_date_inclusive) }}
                                                        </span>
                                                        <span v-if="ev.extendedProps?.location">
                                                            · {{ ev.extendedProps.location }}
                                                        </span>
                                                        <span
                                                            v-if="ev.extendedProps?.attendees_count > 0"
                                                            class="ml-1.5 inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-800"
                                                        >
                                                            {{ ev.extendedProps.attended_count || 0 }}/{{
                                                                ev.extendedProps.attendees_count
                                                            }}
                                                            attended
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="flex shrink-0 items-center gap-3">
                                                <button
                                                    type="button"
                                                    @click="openEditModal(ev, 'attendance')"
                                                    class="text-xs font-medium text-emerald-700 hover:underline"
                                                >
                                                    Roster
                                                </button>
                                                <button
                                                    v-if="userPermissions.canUpdate"
                                                    type="button"
                                                    @click="openEditModal(ev, 'details')"
                                                    class="text-xs font-medium text-indigo-700 hover:underline"
                                                >
                                                    Edit
                                                </button>
                                            </div>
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
                                                <span class="font-mono text-xs text-slate-600">{{
                                                    formatUsDate(lit.start)
                                                }}</span>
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
                                <h4 class="text-base font-semibold text-slate-900">
                                    {{ formatUsLongDate(selectedDayDetail.iso, { weekday: 'long' }) }}
                                </h4>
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
                                            <span
                                                v-if="ev.extendedProps?.attendees_count > 0"
                                                class="ml-1.5 inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-800"
                                            >
                                                {{ ev.extendedProps.attended_count || 0 }}/{{
                                                    ev.extendedProps.attendees_count
                                                }}
                                                attended
                                            </span>
                                        </div>
                                        <p v-if="ev.extendedProps?.description" class="mt-1 text-xs text-slate-700">
                                            {{ ev.extendedProps.description }}
                                        </p>
                                    </div>
                                    <div class="flex shrink-0 items-center gap-3">
                                        <button
                                            type="button"
                                            @click="openEditModal(ev, 'attendance')"
                                            class="text-xs font-medium text-emerald-700 hover:underline"
                                        >
                                            Attendance
                                        </button>
                                        <button
                                            v-if="userPermissions.canUpdate"
                                            type="button"
                                            @click="openEditModal(ev, 'details')"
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
        </div>

        <!-- Event Create / Edit & Attendance Modal -->
        <div v-if="showEventModal" class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4">
            <div
                :class="[
                    'max-h-[90vh] w-full overflow-y-auto rounded-xl bg-white p-6 shadow-xl',
                    editingEventId ? 'max-w-2xl' : 'max-w-md',
                ]"
            >
                <div class="mb-4 flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-900">
                            {{ editingEventId ? eventForm.title : 'Add Calendar Event' }}
                        </h3>
                        <p v-if="editingEventId" class="mt-0.5 text-xs text-slate-500">
                            {{ formatUsDate(eventForm.start_at) }}
                            <span v-if="eventForm.end_at && eventForm.end_at !== eventForm.start_at">
                                – {{ formatUsDate(eventForm.end_at) }}
                            </span>
                            <span v-if="eventForm.location"> · {{ eventForm.location }}</span>
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="showEventModal = false"
                        aria-label="Close modal"
                        class="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M6 18L18 6M6 6l12 12"
                            />
                        </svg>
                    </button>
                </div>

                <!-- Tab Switcher when editing an existing event -->
                <div v-if="editingEventId" class="mb-5 flex gap-2 border-b border-slate-200 pb-3">
                    <button
                        type="button"
                        @click="modalTab = 'details'"
                        :class="[
                            'rounded-lg px-3.5 py-2 text-xs font-semibold transition',
                            modalTab === 'details'
                                ? 'bg-indigo-700 text-white'
                                : 'bg-slate-100 text-slate-700 hover:bg-slate-200',
                        ]"
                    >
                        Event Details
                    </button>
                    <button
                        type="button"
                        @click="modalTab = 'attendance'"
                        :class="[
                            'rounded-lg px-3.5 py-2 text-xs font-semibold transition',
                            modalTab === 'attendance'
                                ? 'bg-indigo-700 text-white'
                                : 'bg-slate-100 text-slate-700 hover:bg-slate-200',
                        ]"
                    >
                        Attendance Roster ({{ attendeeCounts.attended }}/{{ attendeeCounts.total }})
                    </button>
                </div>

                <!-- Details Tab -->
                <div v-show="!editingEventId || modalTab === 'details'">
                    <div v-if="eventFormError" class="mb-3 rounded bg-red-50 p-2 text-xs text-red-700">
                        {{ eventFormError }}
                    </div>
                    <form
                        v-if="!editingEventId || userPermissions.canUpdate"
                        @submit.prevent="saveEvent"
                        class="space-y-4"
                    >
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
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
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
                                <TextInput
                                    id="ev_end"
                                    v-model="eventForm.end_at"
                                    type="date"
                                    class="mt-1 block w-full"
                                />
                            </div>
                        </div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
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
                    <div v-else class="space-y-3 text-sm text-slate-700">
                        <p>
                            <strong class="text-slate-900">Category:</strong>
                            <span class="capitalize">{{ eventForm.category }}</span>
                        </p>
                        <p v-if="eventForm.location">
                            <strong class="text-slate-900">Location:</strong> {{ eventForm.location }}
                        </p>
                        <p v-if="eventForm.description">{{ eventForm.description }}</p>
                    </div>
                </div>

                <!-- Attendance Roster Tab -->
                <div v-if="editingEventId && modalTab === 'attendance'" class="space-y-4">
                    <div v-if="attendanceError" class="rounded-lg bg-red-50 p-2.5 text-xs text-red-700">
                        {{ attendanceError }}
                    </div>

                    <!-- Summary Bar -->
                    <div
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2.5"
                    >
                        <div class="flex flex-wrap items-center gap-3 text-xs font-semibold">
                            <span class="text-emerald-800">Attended: {{ attendeeCounts.attended }}</span>
                            <span class="text-indigo-800">RSVP Yes: {{ attendeeCounts.rsvp_yes }}</span>
                            <span class="text-slate-700">Invited: {{ attendeeCounts.invited }}</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                v-if="userPermissions.canUpdate && attendees.length"
                                type="button"
                                :disabled="savingAttendance"
                                @click="markAllAttended"
                                class="rounded-md bg-emerald-700 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-800 disabled:opacity-50"
                            >
                                Mark All Attended
                            </button>
                            <a
                                :href="`/api/calendar/events/${editingEventId}/attendees/export`"
                                class="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            >
                                Export Roster CSV
                            </a>
                        </div>
                    </div>

                    <!-- Quick Add Bar -->
                    <div
                        v-if="userPermissions.canUpdate"
                        class="space-y-3 rounded-lg border border-indigo-200 bg-indigo-50/40 p-3.5"
                    >
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="m in [
                                    { key: 'person', label: '+ Person' },
                                    { key: 'group', label: '+ Group / Council' },
                                    { key: 'organization', label: '+ Parish / Org' },
                                ]"
                                :key="m.key"
                                type="button"
                                @click="addAttendeeMode = m.key"
                                :class="[
                                    'rounded-full px-2.5 py-1 text-[11px] font-semibold transition',
                                    addAttendeeMode === m.key
                                        ? 'bg-indigo-700 text-white'
                                        : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50',
                                ]"
                            >
                                {{ m.label }}
                            </button>
                        </div>

                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                            <div class="min-w-0 flex-1">
                                <AsyncContactPicker
                                    v-if="addAttendeeMode === 'person'"
                                    v-model="addAttendeeContactId"
                                    placeholder="Search contact to add..."
                                />
                                <select
                                    v-else-if="addAttendeeMode === 'group'"
                                    v-model="addAttendeeGroupId"
                                    class="block min-h-[42px] w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">Select group or council...</option>
                                    <option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option>
                                </select>
                                <select
                                    v-else
                                    v-model="addAttendeeOrgId"
                                    class="block min-h-[42px] w-full rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                                >
                                    <option value="">Select parish or organization...</option>
                                    <option v-for="o in organizations" :key="o.id" :value="o.id">{{ o.name }}</option>
                                </select>
                            </div>
                            <select
                                v-model="addAttendeeStatus"
                                class="min-h-[42px] rounded-lg border-slate-300 bg-white text-sm shadow-sm focus:border-indigo-600 focus:ring-indigo-600"
                            >
                                <option value="invited">Invited</option>
                                <option value="rsvp_yes">RSVP Yes</option>
                                <option value="attended">Attended</option>
                            </select>
                            <button
                                type="button"
                                :disabled="savingAttendance"
                                @click="addAttendees"
                                class="min-h-[42px] shrink-0 rounded-lg bg-indigo-700 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-800 disabled:opacity-50"
                            >
                                Add
                            </button>
                        </div>
                    </div>

                    <!-- Roster Rows -->
                    <div v-if="loadingAttendees" class="py-6 text-center text-xs text-slate-500">
                        Loading attendance roster...
                    </div>
                    <ul
                        v-else-if="attendees.length"
                        class="max-h-72 divide-y divide-slate-200 overflow-y-auto rounded-lg border border-slate-200"
                    >
                        <li
                            v-for="a in attendees"
                            :key="a.id"
                            class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-semibold text-slate-900">{{ a.contact_name }}</div>
                                <div class="truncate text-xs text-slate-500">
                                    {{
                                        [a.contact_role, a.organization_name].filter(Boolean).join(' · ') ||
                                        a.contact_email ||
                                        'Contact'
                                    }}
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                <template v-if="userPermissions.canUpdate">
                                    <button
                                        type="button"
                                        @click="toggleCheckIn(a)"
                                        :class="[
                                            'min-h-[34px] rounded-md px-2.5 py-1 text-xs font-semibold transition',
                                            a.status === 'attended'
                                                ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200'
                                                : 'border border-emerald-600 bg-white text-emerald-700 hover:bg-emerald-50',
                                        ]"
                                    >
                                        {{ a.status === 'attended' ? '✓ Attended' : 'Check In' }}
                                    </button>
                                    <select
                                        :value="a.status"
                                        @change="updateAttendeeStatus(a, $event.target.value)"
                                        class="rounded-md border-slate-300 py-1 pr-6 pl-2 text-xs font-medium focus:border-indigo-600 focus:ring-indigo-600"
                                    >
                                        <option value="invited">Invited</option>
                                        <option value="rsvp_yes">RSVP Yes</option>
                                        <option value="attended">Attended</option>
                                        <option value="absent">Absent</option>
                                    </select>
                                    <button
                                        type="button"
                                        @click="removeAttendee(a)"
                                        aria-label="Remove attendee"
                                        class="rounded p-1 text-slate-400 hover:bg-red-50 hover:text-red-600"
                                    >
                                        <svg
                                            class="h-4 w-4"
                                            fill="none"
                                            stroke="currentColor"
                                            viewBox="0 0 24 24"
                                            aria-hidden="true"
                                        >
                                            <path
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                stroke-width="2"
                                                d="M6 18L18 6M6 6l12 12"
                                            />
                                        </svg>
                                    </button>
                                </template>
                                <span
                                    v-else
                                    :class="[
                                        'rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize',
                                        attendeeBadgeClass(a.status),
                                    ]"
                                >
                                    {{ a.status.replace('_', ' ') }}
                                </span>
                            </div>
                        </li>
                    </ul>
                    <p
                        v-else
                        class="rounded-lg border border-dashed border-slate-300 py-6 text-center text-sm text-slate-500"
                    >
                        No attendees on this roster yet. Add a person, group, or parish above.
                    </p>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
