<script setup>
import { useWords } from '@/composables/useWords';
import { focus_first_error } from '@/autofocus';
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import DateInput from '@/components/DateInput.vue';
import Modal from '@/components/Modal.vue';
import PersonLookup from '@/components/PersonLookup.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import FilterField from '@/components/index/FilterField.vue';
import { danger_msg, get_data } from '@/helpers';
import { Link, router, useForm } from '@inertiajs/vue3';
import { clockLabel, zonedIso } from '@/composables/useZonedTime';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const { w, peoplePath } = useWords();

const props = defineProps({
    view: String,
    day: Object,
    location: Object,
    locations: Array,
    providers: Array,
    provider: String,
    columns: Array,
    appointments: Array,
    types: Array,
    cancellationReasons: Array,
    cancelledBy: Array,
    canBook: Boolean,
    lateCancel: Object,
    bookFor: Object,
    attendanceChoices: Array,
    me: { type: String, default: null }, // the signed-in therapist: their own sessions by default
});

// ── The grid: a column per provider (day) or per day (one provider's week) ──
const minutes = (time) => Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));
const label = (m) => `${Math.floor(m / 60) % 12 || 12} ${m < 720 ? 'AM' : 'PM'}`;

/** The hours shown: from the first working hour (or visit) to the last; 8 to 6 when nothing is on. */
const range = computed(() => {
    const times = [
        ...props.columns.flatMap((c) => c.blocks.flatMap((b) => [minutes(b.start), minutes(b.end)])),
        ...props.appointments.filter((a) => a.is_active).flatMap((a) => [minutes(a.start), minutes(a.end)]),
    ];
    return times.length ? { from: Math.floor(Math.min(...times) / 60) * 60, to: Math.ceil(Math.max(...times) / 60) * 60 } : { from: 8 * 60, to: 18 * 60 };
});
const hours = computed(() => Array.from({ length: (range.value.to - range.value.from) / 60 }, (_, i) => range.value.from + i * 60));

/** Pixels per minute: as much as lets the whole day fit the screen, between 54 and 96 px an hour. */
const px = ref(1.4);
const scroller = ref(null);
function fitDay() {
    if (!scroller.value) return;
    const room = window.innerHeight - scroller.value.getBoundingClientRect().top - 72; // under the column heads, above the page's end
    px.value = Math.min(1.6, Math.max(0.9, room / (range.value.to - range.value.from)));
}
const place = (start, end) => ({
    top: `${(minutes(start) - range.value.from) * px.value}px`,
    height: `${Math.max(minutes(end) - minutes(start), 10) * px.value}px`,
});

const visitsOf = (column) => props.appointments.filter((a) => a.column === column.key && a.is_active);
const cancelledCount = computed(() => props.appointments.filter((a) => !a.is_active).length);
const isWeek = computed(() => props.view === 'week');
const unit = computed(() => (isWeek.value ? 'week' : 'day'));
/** Today's column: today in the day view, today's date in the week. */
const isNowColumn = (column) => (isWeek.value ? column.is_today : props.day.is_today);

/** Privacy mode: initials instead of names on the calendar, for a screen others may see. Remembered on this device. */
const PRIVACY_KEY = 'calendar-privacy';
const privacy = ref(false);
try {
    privacy.value = localStorage.getItem(PRIVACY_KEY) === 'on';
} catch {
    // storage unavailable: privacy mode starts off
}
watch(privacy, (on) => {
    try {
        localStorage.setItem(PRIVACY_KEY, on ? 'on' : 'off');
    } catch {
        // the choice still applies to this page
    }
});
const shownName = (appointment) => (privacy.value ? appointment.initials : appointment.patient);

/** The location's time zone, by name ("Mountain Time"): the times on the grid are its own. */
const zoneName = computed(() => {
    try {
        const part = new Intl.DateTimeFormat('en-US', { timeZone: props.location.timezone, timeZoneName: 'longGeneric' })
            .formatToParts(new Date())
            .find((p) => p.type === 'timeZoneName');
        return part?.value ?? props.location.timezone;
    } catch {
        return props.location.timezone;
    }
});

/** On a phone the grid is a list: each column's visits in time order. */
const PHONE = '(max-width: 767.98px)';
const isPhone = ref(false);
let phoneQuery;
const onPhoneChange = (event) => (isPhone.value = event.matches);
onMounted(() => {
    phoneQuery = window.matchMedia(PHONE);
    isPhone.value = phoneQuery.matches;
    phoneQuery.addEventListener('change', onPhoneChange);
});
onBeforeUnmount(() => phoneQuery?.removeEventListener('change', onPhoneChange));
/** A phone's week list opens at today, not at Sunday. */
let todaySection = null;
// after Inertia has put the page at the top, so the next frame
watch(isPhone, (phone) => phone && nextTick(() => requestAnimationFrame(() => todaySection?.scrollIntoView({ block: 'start' }))));

/** The red "now" line on today's grid (the location's time, wherever the screen is), moved every minute. */
const nowMinute = ref(null);
let clock;
const tick = () => {
    const [h, m] = new Intl.DateTimeFormat('en-US', {
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
        timeZone: props.location.timezone,
    })
        .format(new Date())
        .split(':');
    nowMinute.value = props.day.is_today ? Number(h) * 60 + Number(m) : null; // day.is_today: today is on screen
};
/** The day fits the screen, and opens at the time that matters: now on today, else the first visit. */
function openAtTheDay() {
    fitDay();
    if (!scroller.value) return;
    const first = props.appointments
        .filter((a) => a.is_active)
        .map((a) => minutes(a.start))
        .sort((a, b) => a - b)[0];
    const at = nowMinute.value !== null && nowMinute.value >= range.value.from && nowMinute.value <= range.value.to ? nowMinute.value - 60 : first;
    if (at !== undefined) scroller.value.scrollTop = Math.max(0, (at - range.value.from) * px.value - 16);
}
onMounted(() => {
    window.addEventListener('resize', fitDay);
    nextTick(openAtTheDay);
});
onBeforeUnmount(() => window.removeEventListener('resize', fitDay));

onMounted(() => {
    // arrived from a chart or the inbox to book this client: the booking opens with them picked
    if (props.bookFor && props.canBook) {
        openBooking(props.bookFor.provider);
        pickPatient(props.bookFor, props.bookFor.group);
    }
    tick();
    clock = setInterval(tick, 60_000);
});
onBeforeUnmount(() => clearInterval(clock));

const go = (params) =>
    router.get('/appointments/calendar', {
        date: props.day.date,
        location: props.location.ulid,
        view: props.view,
        provider: props.view === 'week' ? props.provider : undefined,
        ...params,
    });
const pickedDate = ref(props.day.date);
watch(pickedDate, (date) => date && date !== props.day.date && go({ date }));

// ── Booking ──────────────────────────────────────────────────────────────
const isBooking = ref(false);
const form = useForm({
    patient: '',
    type: '',
    provider: '',
    location: '',
    starts_at: '',
    visit_mode: '',
    patient_note: '',
    group: '', // a couple or family session: the group's ulid
    repeat_every_weeks: '',
    visits: 8,
});
const bookingDate = ref(props.day.date);
const wantedTime = ref(null); // the time clicked on the grid, picked when it is open
const pickedPatient = ref(null);
/** Who the booking is for, in its title: the couple or family when they come together. */
const bookingTitle = computed(() => {
    if (moving.value) return w(`Move ${moving.value.patient}'s :visit`);
    return w(comingGroup.value ? `Book :a_visit for ${comingGroup.value.name}` : 'Book :a_visit');
});
const slots = ref(null); // null = not loaded
const whyNoSlots = ref('');
const nextOpen = ref(null); // {date, label}: the next day with an open time, when this one has none
/** Something of theirs is in the booking (who, a time, a note): Esc or a click outside asks first. */
const bookingTouched = computed(() => Boolean((form.patient && !moving.value) || form.starts_at || form.patient_note));

const type = computed(() => props.types.find((t) => t.value === form.type));
/** Who's coming: the couple or family picked, or the person alone. */
const comingGroup = computed(() => pickedPatient.value?.groups?.find((g) => g.ulid === form.group) ?? null);
/**
 * The types for who's coming (a session alone is of a type for one person, a couple's of a couple's
 * type…) that the chosen provider offers: a therapist never starts on a coach's session.
 */
const typesForPeople = computed(() =>
    moving.value
        ? props.types
        : props.types.filter((t) => t.audience === (comingGroup.value?.audience ?? 'individual') && (!form.provider || t.providers.includes(form.provider))),
);
/** A regular session (follow-up) is what most bookings are; else the first that fits. */
const usualType = (category = 'follow_up') =>
    (typesForPeople.value.find((t) => t.category === category) ?? typesForPeople.value.find((t) => t.category === 'follow_up') ?? typesForPeople.value[0])?.value ?? '';
/** What they usually book, alone or together; a new client's first session; else the type already chosen if it still fits; else a regular session. */
function fitType() {
    const usual = comingGroup.value ? comingGroup.value.type : pickedPatient.value?.type;
    if (typesForPeople.value.some((t) => t.value === usual)) form.type = usual;
    else if (!comingGroup.value && pickedPatient.value?.is_new) form.type = usualType('new_patient');
    else if (!typesForPeople.value.some((t) => t.value === form.type)) form.type = usualType();
}
watch(() => form.group, () => moving.value || fitType());
watch(() => form.provider, () => isBooking.value && !moving.value && fitType());

function openBooking(provider = null, minute = null, date = null) {
    form.reset();
    form.clearErrors();
    Object.assign(form, {
        provider: provider ?? (isWeek.value ? props.provider : (props.me ?? '')),
        location: props.location.ulid,
    });
    form.type = usualType();
    form.visit_mode = type.value?.modes[0].value ?? 'in_person';
    bookingDate.value = date ?? props.day.date;
    wantedTime.value = minute;
    pickedPatient.value = null;
    isBooking.value = true;
    loadSlots();
}

/** The 15-minute mark under the pointer in a column. */
const minuteAt = (event, columnEl) => range.value.from + Math.floor((event.clientY - columnEl.getBoundingClientRect().top) / px.value / 15) * 15;

function clickColumn(event, column) {
    if (!props.canBook || justDragged) return;
    openBooking(column.provider, minuteAt(event, event.currentTarget), column.date);
}

// ── Pointing at an open spot shows the time a click books ──
const hover = ref(null); // { column, minute }
/** Inside the column's working time (open, reserved or same-day hours; not "not bookable"). */
const isWorking = (column, from, to) => column.blocks.some((b) => b.type !== 'non_bookable' && minutes(b.start) <= from && minutes(b.end) >= to);
function hoverColumn(event, column) {
    const minute = minuteAt(event, event.currentTarget);
    if (!props.canBook || drag.value || event.target.closest('.calendar-visit') || !isWorking(column, minute, minute + 15)) return (hover.value = null);
    hover.value = { column: column.key, minute };
}

// ── Dragging a visit to another time (or, in the day view, another provider) moves it ──
const DRAG_THRESHOLD = 6; // px before a press becomes a drag, so a click still opens the visit
const drag = ref(null); // { visit, from: {column, minute}, column, minute, grab, x, y, moved }
const pendingMove = ref(null); // the drop to confirm
let justDragged = false;
function startDrag(event, visit, column) {
    if (!props.canBook || !visit.can_move || event.button !== 0) return;
    const card = event.currentTarget.getBoundingClientRect();
    drag.value = {
        visit,
        from: { column: column.key, minute: minutes(visit.start) },
        column: column.key,
        minute: minutes(visit.start),
        grab: (event.clientY - card.top) / px.value,
        x: event.clientX,
        y: event.clientY,
        moved: false,
    };
    window.addEventListener('pointermove', moveDrag);
    window.addEventListener('pointerup', endDrag, { once: true });
}
function moveDrag(event) {
    const d = drag.value;
    if (!d || (!d.moved && Math.hypot(event.clientX - d.x, event.clientY - d.y) < DRAG_THRESHOLD)) return;
    d.moved = true;
    hover.value = null;
    const columnEl = document.elementsFromPoint(event.clientX, event.clientY).find((el) => el.classList?.contains('calendar-column'));
    if (!columnEl) return;
    const length = minutes(d.visit.end) - minutes(d.visit.start);
    const top = (event.clientY - columnEl.getBoundingClientRect().top) / px.value - d.grab;
    d.column = columnEl.dataset.column;
    d.minute = Math.min(Math.max(range.value.from + Math.round(top / 15) * 15, range.value.from), range.value.to - length);
}
function endDrag() {
    window.removeEventListener('pointermove', moveDrag);
    const d = drag.value;
    drag.value = null;
    if (!d?.moved) return;
    justDragged = true; // the click that follows a drop isn't a click
    setTimeout(() => (justDragged = false));
    if (d.column === d.from.column && d.minute === d.from.minute) return;
    const column = props.columns.find((c) => c.key === d.column);
    pendingMove.value = {
        visit: d.visit,
        column,
        minute: d.minute,
        when: `${new Date(`${column.date}T12:00`).toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric' })} at ${clockLabel(d.minute)}`,
        with: props.providers.find((p) => p.ulid === column.provider)?.name,
    };
}
onBeforeUnmount(() => window.removeEventListener('pointermove', moveDrag));
const isMoving = computed({ get: () => pendingMove.value !== null, set: (open) => open || (pendingMove.value = null) });
const moveForm = useForm({});
const confirmMove = () =>
    moveForm
        .transform(() => ({ starts_at: zonedIso(pendingMove.value.column.date, pendingMove.value.minute, props.location.timezone), provider: pendingMove.value.column.provider }))
        .patch(`/appointments/${pendingMove.value.visit.ulid}/move`, {
            preserveScroll: true,
            // refused (taken meanwhile, not bookable then): say why; the visit stays where it was
            onError: (errors) => danger_msg(Object.values(errors)[0] ?? "That visit couldn't be moved there."),
            onFinish: () => (pendingMove.value = null),
        });

/** Is the dragged visit's new time inside the column's open working time? (The server has the last word.) */
const dropFits = computed(() => {
    const d = drag.value;
    if (!d?.moved) return true;
    const column = props.columns.find((c) => c.key === d.column);
    return Boolean(column && isWorking(column, d.minute, d.minute + minutes(d.visit.end) - minutes(d.visit.start)));
});

/**
 * Picking someone sets what they usually book (their last visit's type) and, if none chosen yet, their
 * provider; a couple or family they're seen with can be picked as who's coming (from a chart: given).
 */
function pickPatient(patient, group = '') {
    pickedPatient.value = patient;
    form.patient = patient.ulid;
    form.group = patient.groups?.some((g) => g.ulid === group) ? group : '';
    if (moving.value) return;
    fitType();
    if (patient.provider && !form.provider && !form.starts_at) form.provider = patient.provider;
}

async function loadSlots() {
    form.starts_at = '';
    slots.value = null;
    nextOpen.value = null;
    if (!form.type || !bookingDate.value) return;
    ({ slots: slots.value, why_none: whyNoSlots.value, next_open: nextOpen.value } = await get_data(
        '/appointments/slots',
        {
            type: form.type,
            location: form.location,
            provider: form.provider || null,
            date: bookingDate.value,
        },
        { loading: false },
    ));

    if (wantedTime.value !== null) {
        const wanted = slots.value.find((s) => s.provider === form.provider && s.minute === wantedTime.value);
        if (wanted) pickSlot(wanted);
        wantedTime.value = null;
    }
}
watch(
    () => [form.type, form.provider, bookingDate.value],
    () => isBooking.value && loadSlots(),
);
watch(type, (t) => t && !t.modes.some((m) => m.value === form.visit_mode) && (form.visit_mode = t.modes[0].value));

const slotKey = (slot) => `${slot.provider}|${slot.starts_at}`;
const pickedKey = computed(() => (form.starts_at ? `${form.provider}|${form.starts_at}` : ''));
function pickSlot(slot) {
    form.starts_at = slot.starts_at;
    form.provider = slot.provider;
}
/** Slots grouped by provider when any provider may be booked. */
const slotGroups = computed(() => {
    const groups = {};
    (slots.value ?? []).forEach((slot) => (groups[slot.provider_name] ??= []).push(slot));
    return Object.entries(groups);
});

// ── Moving a visit: the booking picker with its patient and type fixed ──
const moving = ref(null); // the visit being moved
function openMove(visitToMove) {
    form.reset();
    form.clearErrors();
    Object.assign(form, {
        type: visitToMove.type_code,
        provider: visitToMove.provider,
        location: props.location.ulid,
        visit_mode: visitToMove.visit_mode_value,
        patient: 'moving',
    });
    pickedPatient.value = { name: visitToMove.patient, detail: visitToMove.patient_detail };
    bookingDate.value = visitToMove.date;
    wantedTime.value = null;
    moving.value = visitToMove;
    visit.value = null;
    isBooking.value = true;
    loadSlots();
}
watch(isBooking, (open) => open || (moving.value = null));
const move = () =>
    form
        .transform((data) => ({ starts_at: data.starts_at, provider: data.provider }))
        .patch(`/appointments/${moving.value.ulid}/move`, {
            preserveScroll: true,
            onSuccess: () => (isBooking.value = false),
            onError: (errors) => (errors.starts_at ? loadSlots() : focus_first_error()),
        });

const book = () =>
    form
        .transform((data) => (data.repeat_every_weeks ? data : { ...data, repeat_every_weeks: null, visits: null }))
        .post('/appointments', {
            preserveScroll: true,
            onSuccess: () => (isBooking.value = false),
            onError: (errors) => {
                if (errors.starts_at) loadSlots();
                focus_first_error();
            },
        });

// ── One visit ────────────────────────────────────────────────────────────
const visit = ref(null);
const isVisitOpen = computed({
    get: () => visit.value !== null,
    set: (open) => open || (visit.value = null),
});
const statusForm = useForm({
    status: '',
    cancellation_reason: '',
    cancelled_by: 'patient',
    whole_series: false,
});
const isCancelling = ref(false);

/** A patient cancelling inside the clinic's late-cancellation window (Settings → Clinic). */
const isLateCancel = computed(
    () => visit.value && statusForm.cancelled_by === 'patient' && props.lateCancel.hours > 0 && new Date(visit.value.starts_at) - Date.now() < props.lateCancel.hours * 3_600_000,
);

/** A held visit's note on the calendar: written and signed, a draft, or still to write. */
const NOTE_MARKS = {
    signed: { icon: 'ti-file-check', label: 'Note signed' },
    draft: { icon: 'ti-file-pencil', label: 'Note started, not signed' },
    due: { icon: 'ti-file-alert', label: 'Note to write' },
};

/** Each next status → the button that sets it. */
/** The video room opens in its own tab (the provider's room or the session's own meeting, outside Vistora). */
const openVideo = (url) => window.open(url, '_blank', 'noopener');

// ── A video session's own link (a meeting made for it); empty: the provider's room ──
const videoForm = useForm({ video_url: '' });
watch(
    () => visit.value?.ulid,
    () => videoForm.defaults({ video_url: visit.value?.video_url ?? '' }).reset(),
);
const saveVideoLink = () =>
    videoForm
        .transform((data) => ({ video_url: data.video_url.trim() || null }))
        .patch(`/appointments/${visit.value.ulid}/video`, { preserveScroll: true, onSuccess: () => (visit.value = null) });

// ── A session held with others: who came ──
const markAttendance = (person, attendance) =>
    person.attendance !== attendance &&
    router.patch(`/appointments/${visit.value.ulid}/attendance`, { person: person.ulid, attendance }, { preserveScroll: true, onSuccess: () => (person.attendance = attendance) });

const STATUS_ACTIONS = {
    confirmed: 'confirm',
    checked_in: 'check-in',
    completed: 'complete',
    no_show: 'no-show',
    cancelled: 'cancel-visit',
};

function openVisit(appointment) {
    statusForm.reset();
    statusForm.clearErrors();
    isCancelling.value = false;
    visit.value = appointment;
}
function setStatus(status) {
    if (status === 'cancelled' && !isCancelling.value) return (isCancelling.value = true);
    statusForm.status = status;
    statusForm.patch(`/appointments/${visit.value.ulid}/status`, {
        preserveScroll: true,
        onSuccess: () => (visit.value = null),
        onError: () => focus_first_error(),
    });
}
</script>

<template>
    <AppPage title="Calendar" :breadcrumbs="[{ label: w(':Visits') }]">
        <Card class="calendar-card" title="Calendar" flush>
            <template v-if="canBook" #actions>
                <ActionButton action="add" size="sm" @click="openBooking()">{{ w('Book :visit') }}</ActionButton>
            </template>
            <div class="calendar-toolbar">
                <div class="calendar-nav">
                    <ActionButton action="previous" size="sm" icon-only :label="`Previous ${unit}`" @click="go({ date: day.previous })" />
                    <ActionButton action="today" size="sm" :disabled="day.is_today" @click="go({ date: day.today })" />
                    <ActionButton action="next" size="sm" icon-only :label="`Next ${unit}`" @click="go({ date: day.next })" />
                </div>
                <h2 class="calendar-date">{{ day.label }}</h2>
                <div class="segmented" role="group" aria-label="Calendar view">
                    <button type="button" :class="{ 'is-current': !isWeek }" :aria-pressed="!isWeek" @click="go({ view: 'day', provider: undefined })">Day</button>
                    <button type="button" :class="{ 'is-current': isWeek }" :aria-pressed="isWeek" @click="go({ view: 'week' })">Week</button>
                </div>
                <div class="calendar-pickers">
                    <select v-if="isWeek && providers.length > 1" class="form-select" aria-label="Whose week" :value="provider" @change="go({ provider: $event.target.value })">
                        <option v-for="p in providers" :key="p.ulid" :value="p.ulid">{{ p.name }}</option>
                    </select>
                    <DateInput id="calendarDate" v-model="pickedDate" />
                    <select v-if="locations.length > 1" class="form-select" aria-label="Location" :value="location.ulid" @change="go({ location: $event.target.value })">
                        <option v-for="l in locations" :key="l.value" :value="l.value">
                            {{ l.label }}
                        </option>
                    </select>
                </div>
            </div>
            <div class="calendar-subbar">
                <small><i class="ti ti-world" aria-hidden="true"></i> Times are {{ zoneName }}</small>
                <label class="form-check form-switch calendar-privacy">
                    <input v-model="privacy" class="form-check-input" type="checkbox" role="switch" />
                    <span class="form-check-label">Privacy mode <small>(initials only)</small></span>
                </label>
            </div>

            <p v-if="!columns.length" class="calendar-empty">No provider works at {{ location.name }} yet. Add one on the Providers page.</p>

            <!-- Phone: the same visits as a list -->
            <div v-else-if="isPhone" class="calendar-agenda">
                <section
                    v-for="column in columns"
                    :key="column.key"
                    :ref="(el) => isWeek && column.is_today && (todaySection = el)"
                    class="agenda-day"
                    :class="{ 'is-today': isWeek && column.is_today }"
                >
                    <h3>
                        {{ column.title }}
                        <small
                            >{{ visitsOf(column).length }} {{ visitsOf(column).length === 1 ? w(':visit') : w(':visits')
                            }}<template v-if="!column.blocks.length"> · not working</template></small
                        >
                    </h3>
                    <button
                        v-for="appointment in visitsOf(column)"
                        :key="appointment.ulid"
                        type="button"
                        class="agenda-visit"
                        :class="`is-${appointment.status.value}`"
                        :style="{ '--type-color': appointment.color }"
                        @click="openVisit(appointment)"
                    >
                        <span class="agenda-time">{{ appointment.time.split('–')[0] }}</span>
                        <span class="agenda-what">
                            <strong><i v-if="appointment.series" class="ti ti-repeat" aria-label="Repeats"></i> {{ shownName(appointment) }}</strong>
                            <small>{{ appointment.time }} · {{ appointment.type }}</small>
                        </span>
                        <StatusBadge v-if="!['confirmed', 'completed'].includes(appointment.status.value)" :status="appointment.status" />
                    </button>
                    <p v-if="!visitsOf(column).length" class="agenda-free">Nothing booked.</p>
                </section>
            </div>

            <div v-else ref="scroller" class="calendar-scroll" :class="{ 'is-dragging': drag?.moved }">
                <div class="calendar-grid" :class="{ 'is-week': isWeek }" :style="{ '--columns': columns.length }">
                    <div class="calendar-corner"></div>
                    <div v-for="column in columns" :key="column.key" class="calendar-head" :class="{ 'is-today': isWeek && column.is_today }">
                        <span v-if="column.mark" class="provider-mark" :style="{ '--provider-color': column.color }" aria-hidden="true">{{ column.mark }}</span>
                        <div>
                            <strong>{{ column.title }}</strong>
                            <small
                                >{{ visitsOf(column).length }} {{ visitsOf(column).length === 1 ? w(':visit') : w(':visits')
                                }}<template v-if="!column.blocks.length"> · not working</template></small
                            >
                        </div>
                    </div>

                    <div class="calendar-times" :style="{ height: `${(range.to - range.from) * px}px` }" aria-hidden="true">
                        <span v-for="hour in hours" :key="hour" :style="{ top: `${(hour - range.from) * px}px` }">{{ label(hour) }}</span>
                    </div>

                    <div
                        v-for="column in columns"
                        :key="column.key"
                        class="calendar-column"
                        :data-column="column.key"
                        :class="{ 'can-book': canBook, 'is-today': isWeek && column.is_today }"
                        :style="{
                            height: `${(range.to - range.from) * px}px`,
                            '--hour': `${60 * px}px`,
                        }"
                        @click="clickColumn($event, column)"
                        @mousemove="hoverColumn($event, column)"
                        @mouseleave="hover = null"
                    >
                        <span v-for="block in column.blocks" :key="block.start" class="calendar-block" :class="`is-${block.type}`" :style="place(block.start, block.end)">
                            <small v-if="block.label">{{ block.label }}</small>
                        </span>

                        <button
                            v-for="appointment in visitsOf(column)"
                            :key="appointment.ulid"
                            type="button"
                            class="calendar-visit"
                            :class="[
                                `is-${appointment.status.value}`,
                                { 'can-move': canBook && appointment.can_move, 'is-lifted': drag?.moved && drag.visit.ulid === appointment.ulid },
                            ]"
                            :style="{
                                ...place(appointment.start, appointment.end),
                                '--type-color': appointment.color,
                            }"
                            :title="privacy ? appointment.initials : `${appointment.patient} · ${appointment.time}`"
                            @pointerdown="startDrag($event, appointment, column)"
                            @click.stop="!justDragged && openVisit(appointment)"
                        >
                            <strong><i v-if="appointment.series" class="ti ti-repeat" aria-label="Repeats"></i> {{ shownName(appointment) }}</strong>
                            <span>
                                <i v-if="appointment.is_telehealth" class="ti ti-video" aria-label="Telehealth" title="Telehealth"></i>
                                <i v-if="appointment.together" class="ti ti-users" :aria-label="`${appointment.together} ${w(':visit')}`" :title="`${appointment.together} ${w(':visit')}`"></i>
                                {{ appointment.time }} · {{ appointment.type }}
                            </span>
                            <em v-if="['requested', 'pending'].includes(appointment.status.value)" class="calendar-tag">{{ appointment.status.label }}</em>
                            <i
                                v-if="appointment.note"
                                class="ti calendar-note"
                                :class="[NOTE_MARKS[appointment.note].icon, `is-${appointment.note}`]"
                                :title="NOTE_MARKS[appointment.note].label"
                            ></i>
                        </button>

                        <!-- where a click books -->
                        <span
                            v-if="hover?.column === column.key"
                            class="calendar-hover"
                            :style="{ top: `${(hover.minute - range.from) * px}px`, height: `${30 * px}px` }"
                            aria-hidden="true"
                            >+ {{ clockLabel(hover.minute) }}</span
                        >
                        <!-- where a dragged visit lands -->
                        <span
                            v-if="drag?.moved && drag.column === column.key"
                            class="calendar-drop"
                            :class="{ 'is-off': !dropFits }"
                            :style="{ top: `${(drag.minute - range.from) * px}px`, height: `${(minutes(drag.visit.end) - minutes(drag.visit.start)) * px}px` }"
                            aria-hidden="true"
                        >
                            <b>{{ clockLabel(drag.minute) }}</b> {{ dropFits ? shownName(drag.visit) : 'Not working then' }}
                        </span>

                        <span
                            v-if="nowMinute !== null && isNowColumn(column) && nowMinute >= range.from && nowMinute <= range.to"
                            class="calendar-now"
                            :style="{
                                top: `${(nowMinute - range.from) * px}px`,
                            }"
                        ></span>
                    </div>
                </div>
            </div>

            <p v-if="cancelledCount" class="calendar-foot">{{ cancelledCount }} cancelled or missed {{ cancelledCount === 1 ? w(':visit is') : w(':visits are') }} not shown.</p>
        </Card>

        <!-- Book a visit -->
        <Modal v-model="isBooking" :title="bookingTitle" size="lg" :unsaved="bookingTouched">
            <form id="bookingForm" class="form-grid" novalidate @submit.prevent="moving ? move() : book()">
                <p v-if="moving" class="form-note is-wide">
                    Now {{ moving.date_label }}, {{ moving.time }}. Pick the new time; the old time frees up.
                </p>
                <FilterField :label="w(':Person')" for="bookingPatient" :error="form.errors.patient" class="is-wide">
                    <div v-if="pickedPatient" class="picked-patient">
                        <div>
                            <strong>{{ pickedPatient.name }}</strong>
                            <small>{{ pickedPatient.detail }}</small>
                        </div>
                        <ActionButton v-if="!moving" action="edit" size="sm" @click="((pickedPatient = null), (form.patient = ''), (form.group = ''))">Change</ActionButton>
                    </div>
                    <PersonLookup v-else id="bookingPatient" :invalid="Boolean(form.errors.patient)" @pick="pickPatient" />
                </FilterField>

                <FilterField v-if="!moving && pickedPatient?.groups?.length" label="Who's coming" for="bookingGroup" :error="form.errors.group" class="is-wide">
                    <div id="bookingGroup" class="segmented who-coming" role="radiogroup" aria-label="Who's coming">
                        <button type="button" role="radio" :aria-checked="!form.group" :class="{ 'is-current': !form.group }" @click="form.group = ''">
                            {{ pickedPatient.name }} alone
                        </button>
                        <button
                            v-for="g in pickedPatient.groups"
                            :key="g.ulid"
                            type="button"
                            role="radio"
                            :aria-checked="form.group === g.ulid"
                            :class="{ 'is-current': form.group === g.ulid }"
                            @click="form.group = g.ulid"
                        >
                            {{ g.name }} <small>· {{ g.kind.toLowerCase() }}</small>
                        </button>
                    </div>
                </FilterField>

                <FilterField :label="w(':Visit type')" for="bookingType" :error="form.errors.type">
                    <select id="bookingType" v-model="form.type" class="form-select" :class="{ 'is-invalid': form.errors.type }" :disabled="Boolean(moving)">
                        <option v-for="t in typesForPeople" :key="t.value" :value="t.value">
                            {{ t.label }}
                        </option>
                    </select>
                    <small v-if="!typesForPeople.length" class="form-note">{{ w(`No :visit type is for ${comingGroup?.kind.toLowerCase() ?? 'one person'} yet: add one in Settings.`) }}</small>
                </FilterField>
                <FilterField label="How" for="bookingMode" :error="form.errors.visit_mode">
                    <select id="bookingMode" v-model="form.visit_mode" class="form-select" :disabled="moving || (type?.modes.length ?? 0) < 2">
                        <option v-for="mode in type?.modes ?? []" :key="mode.value" :value="mode.value">
                            {{ mode.label }}
                        </option>
                    </select>
                </FilterField>
                <FilterField label="Provider" for="bookingProvider" :error="form.errors.provider">
                    <select id="bookingProvider" v-model="form.provider" class="form-select">
                        <option value="">Any provider</option>
                        <option v-for="provider in providers" :key="provider.ulid" :value="provider.ulid">
                            {{ provider.name }}
                        </option>
                    </select>
                </FilterField>
                <FilterField label="Date" for="bookingDate">
                    <!-- the clinic's today, not this screen's: late evening in Denver is already tomorrow in UTC -->
                    <DateInput id="bookingDate" v-model="bookingDate" :min-date="day.today" />
                </FilterField>

                <FilterField label="Open times" for="bookingSlots" :error="form.errors.starts_at" class="is-wide">
                    <div id="bookingSlots" class="slot-picker">
                        <p v-if="slots === null" class="text-muted mb-0">Looking for open times…</p>
                        <template v-else-if="!slots.length">
                            <p class="text-muted mb-0"><i class="ti ti-info-circle" aria-hidden="true"></i> {{ whyNoSlots }}</p>
                            <button v-if="nextOpen" type="button" class="plain-link" @click="bookingDate = nextOpen.date">
                                <i class="ti ti-calendar-event" aria-hidden="true"></i> Next open day: {{ nextOpen.label }}
                            </button>
                        </template>
                        <div v-for="[name, group] in slotGroups" v-else :key="name" class="slot-group">
                            <small v-if="!form.provider || slotGroups.length > 1">{{ name }}</small>
                            <div class="slot-chips" role="radiogroup" :aria-label="`Times with ${name}`">
                                <label
                                    v-for="slot in group"
                                    :key="slotKey(slot)"
                                    class="slot-chip"
                                    :class="{
                                        'is-picked': pickedKey === slotKey(slot),
                                    }"
                                >
                                    <input type="radio" name="slot" :checked="pickedKey === slotKey(slot)" @change="pickSlot(slot)" />
                                    {{ slot.time }}
                                </label>
                            </div>
                        </div>
                    </div>
                </FilterField>

                <FilterField v-if="!moving" label="Repeat" for="bookingRepeat" :error="form.errors.repeat_every_weeks">
                    <select id="bookingRepeat" v-model="form.repeat_every_weeks" class="form-select">
                        <option value="">Doesn't repeat</option>
                        <option :value="1">Every week</option>
                        <option :value="2">Every 2 weeks</option>
                        <option :value="3">Every 3 weeks</option>
                        <option :value="4">Every 4 weeks</option>
                    </select>
                </FilterField>
                <FilterField v-if="form.repeat_every_weeks" :label="w('Number of :visits')" for="bookingVisits" :error="form.errors.visits">
                    <input id="bookingVisits" v-model.number="form.visits" type="number" min="2" max="52" class="form-control" :class="{ 'is-invalid': form.errors.visits }" />
                </FilterField>
                <p v-if="form.repeat_every_weeks" class="form-note is-wide">
                    Same time and provider each time. A date that isn't free is skipped and listed, so you can place it by hand.
                </p>

                <FilterField v-if="!moving" :label="w('Note from the :person (optional)')" for="bookingNote" :error="form.errors.patient_note" class="is-wide">
                    <textarea
                        id="bookingNote"
                        v-model="form.patient_note"
                        class="form-control"
                        rows="2"
                        maxlength="500"
                        :placeholder="w('What the :visit is about, in their words')"
                    ></textarea>
                </FilterField>
            </form>

            <template #footer>
                <ActionButton action="cancel" @click="isBooking = false" />
                <small v-if="!form.starts_at" class="text-muted booking-hint">{{ form.patient || moving ? 'Pick a time to book' : `Pick the ${w(':person')} and a time` }}</small>
                <ActionButton v-if="moving" action="save" type="submit" form="bookingForm" :disabled="form.processing || !form.starts_at">{{ w('Move :visit') }}</ActionButton>
                <ActionButton v-else action="add" type="submit" form="bookingForm" :disabled="form.processing || !form.starts_at || !form.patient">{{ form.group ? w('Book :visit together') : w('Book :visit') }}</ActionButton>
            </template>
        </Modal>

        <!-- One visit -->
        <Modal v-model="isVisitOpen" :title="visit?.patient ?? ''" size="md">
            <template v-if="visit">
                <dl class="visit-facts">
                    <dt>Status</dt>
                    <dd><StatusBadge :status="visit.status" /></dd>
                    <dt>When</dt>
                    <dd>{{ visit.date_label }}, {{ visit.time }}</dd>
                    <dt>{{ w(':Visit') }}</dt>
                    <dd>
                        {{ visit.type }} · {{ visit.visit_mode }}
                        <span v-if="visit.is_new_patient" class="chip ms-1">{{ w('New :person') }}</span>
                        <a v-if="visit.telehealth_url" :href="visit.telehealth_url" target="_blank" rel="noopener" class="visit-link"
                            ><i class="ti ti-video" aria-hidden="true"></i> {{ visit.video_url ? 'Video meeting' : 'Video room' }}</a
                        >
                    </dd>
                    <template v-if="canBook && visit.can_change_video_link">
                        <dt><label for="visitVideoLink">Video link</label></dt>
                        <dd>
                            <form class="visit-video-link" novalidate @submit.prevent="saveVideoLink">
                                <input id="visitVideoLink" v-model="videoForm.video_url" type="url" maxlength="255" class="form-control form-control-sm" :class="{ 'is-invalid': videoForm.errors.video_url }" placeholder="The provider's room" />
                                <ActionButton v-if="videoForm.isDirty" action="save" size="sm" type="submit" :disabled="videoForm.processing" />
                            </form>
                            <div v-if="videoForm.errors.video_url" class="invalid-feedback d-block">{{ videoForm.errors.video_url }}</div>
                        </dd>
                    </template>
                    <dt>With</dt>
                    <dd>
                        {{ providers.find((p) => p.ulid === visit.provider)?.name }}
                    </dd>
                    <!-- who it's with, each named once: the title names them; here how to reach them and their charts -->
                    <template v-if="visit.together">
                        <dt>People</dt>
                        <dd>
                            <ul class="visit-people">
                                <li v-for="person in visit.people" :key="person.ulid">
                                    <span>
                                        <Link :href="peoplePath(`/${person.ulid}`)" class="plain-link">{{ person.name }}</Link>
                                        <small v-if="person.ulid === visit.patient_ulid" class="text-muted">
                                            · main contact<template v-if="visit.phone"> · <a :href="`tel:${visit.phone}`" class="plain-link">{{ visit.phone }}</a></template>
                                        </small>
                                    </span>
                                    <!-- held: mark who came (the session counts for each person by this) -->
                                    <span v-if="visit.status.value === 'completed'" class="segmented is-small" role="radiogroup" :aria-label="`Did ${person.name} come?`">
                                        <button
                                            v-for="choice in attendanceChoices"
                                            :key="choice.value"
                                            type="button"
                                            role="radio"
                                            :aria-checked="person.attendance === choice.value"
                                            :class="{ 'is-current': person.attendance === choice.value }"
                                            @click="markAttendance(person, choice.value)"
                                        >
                                            {{ choice.label }}
                                        </button>
                                    </span>
                                    <small v-else-if="person.attendance === 'absent'" class="text-muted">didn't come</small>
                                </li>
                            </ul>
                            <small v-if="visit.status.value !== 'completed' && visit.is_active" class="text-muted">Once it's held, mark anyone who didn't come.</small>
                            <Link :href="peoplePath(`/together/${visit.group_ulid}`)" class="visit-link"><i class="ti ti-users" aria-hidden="true"></i> {{ visit.together }}'s page</Link>
                        </dd>
                    </template>
                    <template v-else>
                        <dt>{{ w(':Person') }}</dt>
                        <dd>
                            {{ visit.patient_detail }}<template v-if="visit.phone"> · <a :href="`tel:${visit.phone}`" class="plain-link">{{ visit.phone }}</a></template>
                            <Link :href="peoplePath(`/${visit.patient_ulid}`)" class="visit-link"><i class="ti ti-id" aria-hidden="true"></i> Chart</Link>
                        </dd>
                    </template>
                    <template v-if="visit.forms_waiting.length">
                        <dt>Forms</dt>
                        <dd class="visit-forms">
                            <i class="ti ti-forms" aria-hidden="true"></i>
                            <template v-if="visit.together">{{ visit.forms_waiting.map((p) => `${p.name}: ${p.count}`).join(' · ') }} not filled in yet</template>
                            <template v-else>{{ visit.forms_waiting[0].count }} not filled in yet</template>
                        </dd>
                    </template>
                    <dt>Booked by</dt>
                    <dd>{{ visit.booked_by }}</dd>
                    <template v-if="visit.series">
                        <dt>Repeats</dt>
                        <dd>
                            <i class="ti ti-repeat" aria-hidden="true"></i> {{ visit.series.label }}
                            <span v-if="visit.series.is_stopped" class="chip ms-1">Stopped</span>
                        </dd>
                    </template>
                </dl>

                <form v-if="isCancelling" id="cancelForm" class="form-grid mt-3" novalidate @submit.prevent="setStatus('cancelled')">
                    <p v-if="isLateCancel" class="form-note is-wide is-warning">
                        <i class="ti ti-alert-triangle" aria-hidden="true"></i> Late cancellation (within {{ lateCancel.hours }} hours): {{ lateCancel.policy }}
                    </p>
                    <FilterField label="Reason" for="cancelReason" :error="statusForm.errors.cancellation_reason">
                        <select
                            id="cancelReason"
                            v-model="statusForm.cancellation_reason"
                            v-autofocus
                            class="form-select"
                            :class="{
                                'is-invalid': statusForm.errors.cancellation_reason,
                            }"
                        >
                            <option value="" disabled>Choose a reason</option>
                            <option v-for="reason in cancellationReasons" :key="reason.value" :value="reason.value">
                                {{ reason.label }}
                            </option>
                        </select>
                    </FilterField>
                    <FilterField label="Cancelled by" for="cancelBy" :error="statusForm.errors.cancelled_by">
                        <select id="cancelBy" v-model="statusForm.cancelled_by" class="form-select">
                            <option v-for="party in cancelledBy" :key="party.value" :value="party.value">
                                {{ party.label }}
                            </option>
                        </select>
                    </FilterField>
                    <label v-if="visit.series && !visit.series.is_stopped" class="form-check form-switch is-wide">
                        <input v-model="statusForm.whole_series" class="form-check-input" type="checkbox" role="switch" />
                        <span class="form-check-label">{{ w('Also cancel the later :visits in this series') }}</span>
                    </label>
                </form>
                <p v-if="statusForm.errors.status" class="invalid-feedback d-block">
                    {{ statusForm.errors.status }}
                </p>
            </template>

            <template #footer>
                <div class="visit-footer">
                    <div class="visit-actions">
                        <!-- the session itself: join it, write its note -->
                        <ActionButton v-if="visit?.telehealth_url && visit.is_active" action="video" @click="openVideo(visit.telehealth_url)" />
                        <ActionButton v-if="visit?.note" :action="visit.note === 'signed' ? 'open' : 'write'" @click="router.get(`/visits/${visit.ulid}/note`)">
                            {{ { signed: 'Open note', draft: 'Finish note', due: 'Write note' }[visit.note] }}
                        </ActionButton>
                        <template v-if="canBook && visit">
                            <ActionButton
                                v-for="next in visit.next.filter((n) => ['confirmed', 'completed'].includes(n.value) || (n.value === 'checked_in' && !visit.is_telehealth))"
                                :key="next.value"
                                :action="STATUS_ACTIONS[next.value]"
                                :disabled="statusForm.processing"
                                @click="setStatus(next.value)"
                            />
                        </template>
                        <ActionButton v-if="canBook && visit?.can_move" action="edit" @click="openMove(visit)">Move</ActionButton>
                    </div>
                    <div v-if="canBook && visit" class="visit-actions is-quiet">
                        <!-- less common, and harder to undo: quieter, apart -->
                        <ActionButton
                            v-for="next in visit.next.filter((n) => ['no_show', 'cancelled'].includes(n.value) || (n.value === 'checked_in' && visit.is_telehealth))"
                            :key="next.value"
                            :action="STATUS_ACTIONS[next.value]"
                            size="sm"
                            :subtle="!(next.value === 'cancelled' && isCancelling)"
                            :disabled="statusForm.processing"
                            @click="setStatus(next.value)"
                        />
                        <ActionButton action="close" size="sm" @click="isVisitOpen = false" />
                    </div>
                </div>
            </template>
        </Modal>

        <!-- A visit dropped on another time -->
        <Modal v-model="isMoving" :title="w('Move this :visit?')" size="sm">
            <p v-if="pendingMove" class="mb-2">
                <b>{{ shownName(pendingMove.visit) }}</b
                >: from {{ pendingMove.visit.date_label }}, {{ pendingMove.visit.time }}<br />
                to <b>{{ pendingMove.when }}</b
                ><template v-if="!isWeek && pendingMove.with"> with {{ pendingMove.with }}</template
                >.
            </p>
            <p class="form-note mb-0"><i class="ti ti-message" aria-hidden="true"></i> The old time frees up. Once moved, you'll see whether a text or email tells them.</p>
            <template #footer>
                <ActionButton action="cancel" @click="pendingMove = null" />
                <ActionButton action="save" :disabled="moveForm.processing" @click="confirmMove">Move</ActionButton>
            </template>
        </Modal>
    </AppPage>
</template>
