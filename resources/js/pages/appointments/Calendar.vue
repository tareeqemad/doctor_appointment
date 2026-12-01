<script setup>
import { focus_first_error } from "@/autofocus";
import ActionButton from "@/components/ActionButton.vue";
import AppPage from "@/components/AppPage.vue";
import Card from "@/components/Card.vue";
import DateInput from "@/components/DateInput.vue";
import Modal from "@/components/Modal.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import FilterField from "@/components/index/FilterField.vue";
import { get_data } from "@/helpers";
import { router, useForm } from "@inertiajs/vue3";
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";

const props = defineProps({
    day: Object,
    location: Object,
    locations: Array,
    providers: Array,
    appointments: Array,
    types: Array,
    cancellationReasons: Array,
    cancelledBy: Array,
    canBook: Boolean,
});

// ── The day grid ─────────────────────────────────────────────────────────
/** Pixels per minute: an hour is 84px, a 15-minute visit still fits its name. */
const PX = 1.4;
const minutes = (time) =>
    Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));
const label = (m) =>
    `${Math.floor(m / 60) % 12 || 12} ${m < 720 ? "AM" : "PM"}`;

/** The hours shown: at least 7 AM to 6 PM, wider when someone works or is booked outside them. */
const range = computed(() => {
    const times = [
        ...props.providers.flatMap((p) =>
            p.blocks.flatMap((b) => [minutes(b.start), minutes(b.end)]),
        ),
        ...props.appointments.flatMap((a) => [
            minutes(a.start),
            minutes(a.end),
        ]),
    ];
    return {
        from: Math.floor(Math.min(7 * 60, ...times) / 60) * 60,
        to: Math.ceil(Math.max(18 * 60, ...times) / 60) * 60,
    };
});
const hours = computed(() =>
    Array.from(
        { length: (range.value.to - range.value.from) / 60 },
        (_, i) => range.value.from + i * 60,
    ),
);
const place = (start, end) => ({
    top: `${(minutes(start) - range.value.from) * PX}px`,
    height: `${Math.max(minutes(end) - minutes(start), 10) * PX}px`,
});

const visitsOf = (provider) =>
    props.appointments.filter(
        (a) => a.provider === provider.ulid && a.is_active,
    );
const cancelledCount = computed(
    () => props.appointments.filter((a) => !a.is_active).length,
);

/** The red "now" line on today's grid (the location's time, wherever the screen is), moved every minute. */
const nowMinute = ref(null);
let clock;
const tick = () => {
    const [h, m] = new Intl.DateTimeFormat("en-US", {
        hour: "2-digit",
        minute: "2-digit",
        hourCycle: "h23",
        timeZone: props.location.timezone,
    })
        .format(new Date())
        .split(":");
    nowMinute.value = props.day.is_today ? Number(h) * 60 + Number(m) : null;
};
onMounted(() => {
    tick();
    clock = setInterval(tick, 60_000);
});
onBeforeUnmount(() => clearInterval(clock));

const go = (params) =>
    router.get("/appointments/calendar", {
        date: props.day.date,
        location: props.location.ulid,
        ...params,
    });
const pickedDate = ref(props.day.date);
watch(pickedDate, (date) => date && date !== props.day.date && go({ date }));

// ── Booking ──────────────────────────────────────────────────────────────
const isBooking = ref(false);
const form = useForm({
    patient: "",
    type: "",
    provider: "",
    location: "",
    starts_at: "",
    visit_mode: "",
    patient_note: "",
});
const bookingDate = ref(props.day.date);
const wantedTime = ref(null); // the time clicked on the grid, picked when it is open
const patientSearch = ref("");
const patientMatches = ref([]);
const pickedPatient = ref(null);
const slots = ref(null); // null = not loaded

const type = computed(() => props.types.find((t) => t.value === form.type));

function openBooking(provider = null, minute = null) {
    form.reset();
    form.clearErrors();
    Object.assign(form, {
        type: props.types[0]?.value ?? "",
        provider: provider?.ulid ?? "",
        location: props.location.ulid,
    });
    form.visit_mode = type.value?.modes[0].value ?? "in_person";
    bookingDate.value = props.day.date;
    wantedTime.value = minute;
    patientSearch.value = "";
    patientMatches.value = [];
    pickedPatient.value = null;
    isBooking.value = true;
    loadSlots();
}

function clickColumn(event, provider) {
    if (!props.canBook) return;
    const y = event.clientY - event.currentTarget.getBoundingClientRect().top;
    openBooking(provider, range.value.from + Math.floor(y / PX / 15) * 15);
}

let searchTimer;
watch(patientSearch, (search) => {
    clearTimeout(searchTimer);
    if (search.trim().length < 2) return (patientMatches.value = []);
    searchTimer = setTimeout(
        async () =>
            (patientMatches.value = await get_data(
                "/patients/lookup",
                { search },
                { loading: false },
            )),
        300,
    );
});
function pickPatient(patient) {
    pickedPatient.value = patient;
    form.patient = patient.ulid;
    patientMatches.value = [];
}

async function loadSlots() {
    form.starts_at = "";
    slots.value = null;
    if (!form.type || !bookingDate.value) return;
    slots.value = await get_data(
        "/appointments/slots",
        {
            type: form.type,
            location: form.location,
            provider: form.provider || null,
            date: bookingDate.value,
        },
        { loading: false },
    );

    if (wantedTime.value !== null) {
        const wanted = slots.value.find(
            (s) =>
                s.provider === form.provider && s.minute === wantedTime.value,
        );
        if (wanted) pickSlot(wanted);
        wantedTime.value = null;
    }
}
watch(
    () => [form.type, form.provider, bookingDate.value],
    () => isBooking.value && loadSlots(),
);
watch(
    type,
    (t) =>
        t &&
        !t.modes.some((m) => m.value === form.visit_mode) &&
        (form.visit_mode = t.modes[0].value),
);

const slotKey = (slot) => `${slot.provider}|${slot.starts_at}`;
const pickedKey = computed(() =>
    form.starts_at ? `${form.provider}|${form.starts_at}` : "",
);
function pickSlot(slot) {
    form.starts_at = slot.starts_at;
    form.provider = slot.provider;
}
/** Slots grouped by provider when any provider may be booked. */
const slotGroups = computed(() => {
    const groups = {};
    (slots.value ?? []).forEach((slot) =>
        (groups[slot.provider_name] ??= []).push(slot),
    );
    return Object.entries(groups);
});

const book = () =>
    form.post("/appointments", {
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
    status: "",
    cancellation_reason: "",
    cancelled_by: "patient",
});
const isCancelling = ref(false);

/** Each next status → the button that sets it. */
const STATUS_ACTIONS = {
    confirmed: "confirm",
    checked_in: "check-in",
    completed: "complete",
    no_show: "no-show",
    cancelled: "cancel-visit",
};

function openVisit(appointment) {
    statusForm.reset();
    statusForm.clearErrors();
    isCancelling.value = false;
    visit.value = appointment;
}
function setStatus(status) {
    if (status === "cancelled" && !isCancelling.value)
        return (isCancelling.value = true);
    statusForm.status = status;
    statusForm.patch(`/appointments/${visit.value.ulid}/status`, {
        preserveScroll: true,
        onSuccess: () => (visit.value = null),
        onError: () => focus_first_error(),
    });
}
</script>

<template>
    <AppPage title="Calendar" :breadcrumbs="[{ label: 'Appointments' }]" trail>
        <template #actions>
            <ActionButton v-if="canBook" action="add" @click="openBooking()"
                >Book visit</ActionButton
            >
        </template>

        <Card class="calendar-card" flush>
            <div class="calendar-toolbar">
                <div class="calendar-nav">
                    <ActionButton
                        action="previous"
                        size="sm"
                        icon-only
                        label="Previous day"
                        @click="go({ date: day.previous })"
                    />
                    <ActionButton
                        action="today"
                        size="sm"
                        :disabled="day.is_today"
                        @click="go({ date: day.today })"
                    />
                    <ActionButton
                        action="next"
                        size="sm"
                        icon-only
                        label="Next day"
                        @click="go({ date: day.next })"
                    />
                </div>
                <h2 class="calendar-date">{{ day.label }}</h2>
                <div class="calendar-pickers">
                    <DateInput id="calendarDate" v-model="pickedDate" />
                    <select
                        v-if="locations.length > 1"
                        class="form-select"
                        aria-label="Location"
                        :value="location.ulid"
                        @change="go({ location: $event.target.value })"
                    >
                        <option
                            v-for="l in locations"
                            :key="l.value"
                            :value="l.value"
                        >
                            {{ l.label }}
                        </option>
                    </select>
                </div>
            </div>

            <p v-if="!providers.length" class="calendar-empty">
                No provider works at {{ location.name }} yet. Add one on the
                Providers page.
            </p>

            <div v-else class="calendar-scroll">
                <div
                    class="calendar-grid"
                    :style="{ '--columns': providers.length }"
                >
                    <div class="calendar-corner"></div>
                    <div
                        v-for="provider in providers"
                        :key="provider.ulid"
                        class="calendar-head"
                    >
                        <span
                            class="provider-mark"
                            :style="{ '--provider-color': provider.color }"
                            aria-hidden="true"
                            >{{ provider.initials }}</span
                        >
                        <div>
                            <strong>{{ provider.name }}</strong>
                            <small
                                >{{ visitsOf(provider).length }}
                                {{
                                    visitsOf(provider).length === 1
                                        ? "visit"
                                        : "visits"
                                }}<template v-if="!provider.blocks.length">
                                    · not working</template
                                ></small
                            >
                        </div>
                    </div>

                    <div
                        class="calendar-times"
                        :style="{ height: `${(range.to - range.from) * PX}px` }"
                        aria-hidden="true"
                    >
                        <span
                            v-for="hour in hours"
                            :key="hour"
                            :style="{ top: `${(hour - range.from) * PX}px` }"
                            >{{ label(hour) }}</span
                        >
                    </div>

                    <div
                        v-for="provider in providers"
                        :key="provider.ulid"
                        class="calendar-column"
                        :class="{ 'can-book': canBook }"
                        :style="{
                            height: `${(range.to - range.from) * PX}px`,
                            '--hour': `${60 * PX}px`,
                        }"
                        @click="clickColumn($event, provider)"
                    >
                        <span
                            v-for="block in provider.blocks"
                            :key="block.start"
                            class="calendar-block"
                            :class="`is-${block.type}`"
                            :style="place(block.start, block.end)"
                        >
                            <small v-if="block.label">{{ block.label }}</small>
                        </span>

                        <button
                            v-for="appointment in visitsOf(provider)"
                            :key="appointment.ulid"
                            type="button"
                            class="calendar-visit"
                            :class="`is-${appointment.status.value}`"
                            :style="{
                                ...place(appointment.start, appointment.end),
                                '--type-color': appointment.color,
                            }"
                            @click.stop="openVisit(appointment)"
                        >
                            <strong>{{ appointment.patient }}</strong>
                            <span
                                >{{ appointment.time }} ·
                                {{ appointment.type }}</span
                            >
                        </button>

                        <span
                            v-if="
                                nowMinute !== null &&
                                nowMinute >= range.from &&
                                nowMinute <= range.to
                            "
                            class="calendar-now"
                            :style="{
                                top: `${(nowMinute - range.from) * PX}px`,
                            }"
                        ></span>
                    </div>
                </div>
            </div>

            <p v-if="cancelledCount" class="calendar-foot">
                {{ cancelledCount }} cancelled or missed
                {{ cancelledCount === 1 ? "visit is" : "visits are" }} not
                shown.
            </p>
        </Card>

        <!-- Book a visit -->
        <Modal v-model="isBooking" title="Book a visit" size="lg">
            <form
                id="bookingForm"
                class="form-grid"
                novalidate
                @submit.prevent="book"
            >
                <FilterField
                    label="Patient"
                    for="bookingPatient"
                    :error="form.errors.patient"
                    class="is-wide"
                >
                    <div v-if="pickedPatient" class="picked-patient">
                        <div>
                            <strong>{{ pickedPatient.name }}</strong>
                            <small>{{ pickedPatient.detail }}</small>
                        </div>
                        <ActionButton
                            action="edit"
                            size="sm"
                            @click="
                                ((pickedPatient = null), (form.patient = ''))
                            "
                            >Change</ActionButton
                        >
                    </div>
                    <div v-else class="patient-lookup">
                        <input
                            id="bookingPatient"
                            v-model="patientSearch"
                            v-autofocus
                            type="search"
                            class="form-control"
                            :class="{ 'is-invalid': form.errors.patient }"
                            placeholder="Name, MRN or phone"
                            autocomplete="off"
                        />
                        <ul
                            v-if="patientMatches.length"
                            class="patient-matches"
                        >
                            <li
                                v-for="patient in patientMatches"
                                :key="patient.ulid"
                            >
                                <button
                                    type="button"
                                    @click="pickPatient(patient)"
                                >
                                    <strong>{{ patient.name }}</strong>
                                    <small>{{ patient.detail }}</small>
                                </button>
                            </li>
                        </ul>
                        <small
                            v-else-if="patientSearch.trim().length >= 2"
                            class="text-muted"
                            >No patient matches yet.</small
                        >
                    </div>
                </FilterField>

                <FilterField
                    label="Visit type"
                    for="bookingType"
                    :error="form.errors.type"
                >
                    <select
                        id="bookingType"
                        v-model="form.type"
                        class="form-select"
                        :class="{ 'is-invalid': form.errors.type }"
                    >
                        <option
                            v-for="t in types"
                            :key="t.value"
                            :value="t.value"
                        >
                            {{ t.label }}
                        </option>
                    </select>
                </FilterField>
                <FilterField
                    label="How"
                    for="bookingMode"
                    :error="form.errors.visit_mode"
                >
                    <select
                        id="bookingMode"
                        v-model="form.visit_mode"
                        class="form-select"
                        :disabled="(type?.modes.length ?? 0) < 2"
                    >
                        <option
                            v-for="mode in type?.modes ?? []"
                            :key="mode.value"
                            :value="mode.value"
                        >
                            {{ mode.label }}
                        </option>
                    </select>
                </FilterField>
                <FilterField
                    label="Provider"
                    for="bookingProvider"
                    :error="form.errors.provider"
                >
                    <select
                        id="bookingProvider"
                        v-model="form.provider"
                        class="form-select"
                    >
                        <option value="">Any provider</option>
                        <option
                            v-for="provider in providers"
                            :key="provider.ulid"
                            :value="provider.ulid"
                        >
                            {{ provider.name }}
                        </option>
                    </select>
                </FilterField>
                <FilterField label="Date" for="bookingDate">
                    <DateInput
                        id="bookingDate"
                        v-model="bookingDate"
                        min-date="today"
                    />
                </FilterField>

                <FilterField
                    label="Open times"
                    for="bookingSlots"
                    :error="form.errors.starts_at"
                    class="is-wide"
                >
                    <div id="bookingSlots" class="slot-picker">
                        <p v-if="slots === null" class="text-muted mb-0">
                            Looking for open times…
                        </p>
                        <p v-else-if="!slots.length" class="text-muted mb-0">
                            No open time this day. Try another date or provider.
                        </p>
                        <div
                            v-for="[name, group] in slotGroups"
                            v-else
                            :key="name"
                            class="slot-group"
                        >
                            <small
                                v-if="!form.provider || slotGroups.length > 1"
                                >{{ name }}</small
                            >
                            <div
                                class="slot-chips"
                                role="radiogroup"
                                :aria-label="`Times with ${name}`"
                            >
                                <label
                                    v-for="slot in group"
                                    :key="slotKey(slot)"
                                    class="slot-chip"
                                    :class="{
                                        'is-picked':
                                            pickedKey === slotKey(slot),
                                    }"
                                >
                                    <input
                                        type="radio"
                                        name="slot"
                                        :checked="pickedKey === slotKey(slot)"
                                        @change="pickSlot(slot)"
                                    />
                                    {{ slot.time }}
                                </label>
                            </div>
                        </div>
                    </div>
                </FilterField>

                <FilterField
                    label="Note from the patient (optional)"
                    for="bookingNote"
                    :error="form.errors.patient_note"
                    class="is-wide"
                >
                    <textarea
                        id="bookingNote"
                        v-model="form.patient_note"
                        class="form-control"
                        rows="2"
                        maxlength="500"
                        placeholder="What the visit is about, in their words"
                    ></textarea>
                </FilterField>
            </form>

            <template #footer>
                <ActionButton action="cancel" @click="isBooking = false" />
                <ActionButton
                    action="add"
                    type="submit"
                    form="bookingForm"
                    :disabled="
                        form.processing || !form.starts_at || !form.patient
                    "
                    >Book visit</ActionButton
                >
            </template>
        </Modal>

        <!-- One visit -->
        <Modal v-model="isVisitOpen" :title="visit?.patient ?? ''" size="md">
            <template v-if="visit">
                <dl class="visit-facts">
                    <dt>Status</dt>
                    <dd><StatusBadge :status="visit.status" /></dd>
                    <dt>When</dt>
                    <dd>{{ day.label }}, {{ visit.time }}</dd>
                    <dt>Visit</dt>
                    <dd>
                        {{ visit.type }} · {{ visit.visit_mode }}
                        <span v-if="visit.is_new_patient" class="chip ms-1"
                            >New patient</span
                        >
                    </dd>
                    <dt>With</dt>
                    <dd>
                        {{
                            providers.find((p) => p.ulid === visit.provider)
                                ?.name
                        }}
                    </dd>
                    <dt>Patient</dt>
                    <dd>{{ visit.patient_detail }}</dd>
                    <dt>Booked by</dt>
                    <dd>{{ visit.booked_by }}</dd>
                </dl>

                <form
                    v-if="isCancelling"
                    id="cancelForm"
                    class="form-grid mt-3"
                    novalidate
                    @submit.prevent="setStatus('cancelled')"
                >
                    <FilterField
                        label="Reason"
                        for="cancelReason"
                        :error="statusForm.errors.cancellation_reason"
                    >
                        <select
                            id="cancelReason"
                            v-model="statusForm.cancellation_reason"
                            v-autofocus
                            class="form-select"
                            :class="{
                                'is-invalid':
                                    statusForm.errors.cancellation_reason,
                            }"
                        >
                            <option value="" disabled>Choose a reason</option>
                            <option
                                v-for="reason in cancellationReasons"
                                :key="reason.value"
                                :value="reason.value"
                            >
                                {{ reason.label }}
                            </option>
                        </select>
                    </FilterField>
                    <FilterField
                        label="Cancelled by"
                        for="cancelBy"
                        :error="statusForm.errors.cancelled_by"
                    >
                        <select
                            id="cancelBy"
                            v-model="statusForm.cancelled_by"
                            class="form-select"
                        >
                            <option
                                v-for="party in cancelledBy"
                                :key="party.value"
                                :value="party.value"
                            >
                                {{ party.label }}
                            </option>
                        </select>
                    </FilterField>
                </form>
                <p
                    v-if="statusForm.errors.status"
                    class="invalid-feedback d-block"
                >
                    {{ statusForm.errors.status }}
                </p>
            </template>

            <template #footer>
                <ActionButton action="close" @click="isVisitOpen = false" />
                <template v-if="canBook && visit">
                    <ActionButton
                        v-for="next in visit.next"
                        :key="next.value"
                        :action="STATUS_ACTIONS[next.value]"
                        :disabled="statusForm.processing"
                        @click="setStatus(next.value)"
                    />
                </template>
            </template>
        </Modal>
    </AppPage>
</template>
