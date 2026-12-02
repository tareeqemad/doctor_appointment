<script setup>
import { useWords } from '@/composables/useWords';
import { focus_first_error } from '@/autofocus';
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import DateInput from '@/components/DateInput.vue';
import Modal from '@/components/Modal.vue';
import FilterField from '@/components/index/FilterField.vue';
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const { w } = useWords();

const props = defineProps({
    closures: Array,
    absences: Array,
    visits: Array,
    holidays: Object,
    providers: Array,
    locations: Array,
    timezone: String,
    rollover: Object,
});

const toMove = computed(() => props.visits.filter((visit) => !visit.asked).length);
/** The visits by the time off they fall on: one line each, opened to see the visits. */
const groups = computed(() =>
    Object.values(
        props.visits.reduce((byWhy, visit) => {
            (byWhy[visit.why] ??= { why: visit.why, visits: [] }).visits.push(visit);
            return byWhy;
        }, {}),
    ).map((group) => ({ ...group, waiting: group.visits.filter((visit) => !visit.asked).length })),
);
const opened = ref(new Set());
const toggle = (why) => (opened.value.has(why) ? opened.value.delete(why) : opened.value.add(why), (opened.value = new Set(opened.value)));
const moveVisits = () => router.post('/time-off/move-visits', {}, { preserveScroll: true });

// ── A closure: add / edit ────────────────────────────────────────────────
const closure = ref(null); // the closure being edited, or {} for a new one
const closureOpen = computed({ get: () => closure.value !== null, set: (open) => open || (closure.value = null) });
const closureForm = useForm({ name: '', starts_on: '', ends_on: '', location: '' });
function editClosure(row = {}) {
    closureForm.defaults({ name: row.name ?? '', starts_on: row.starts_on ?? '', ends_on: row.ends_on ?? '', location: row.location ?? '' });
    closureForm.reset();
    closureForm.clearErrors();
    closure.value = row;
}
const saveClosure = () => {
    const options = { preserveScroll: true, onSuccess: () => (closure.value = null), onError: () => focus_first_error() };
    closureForm
        .transform((data) => ({ ...data, ends_on: data.ends_on || data.starts_on, location: data.location || null }))
        [closure.value.ulid ? 'put' : 'post'](closure.value.ulid ? `/time-off/closures/${closure.value.ulid}` : '/time-off/closures', options);
};
const removeClosure = () =>
    window.confirm(`Remove ${closure.value.name}? Those days can be booked again.`) &&
    router.delete(`/time-off/closures/${closure.value.ulid}`, { preserveScroll: true, onSuccess: () => (closure.value = null) });

// ── Holidays: pick this year's or next year's ────────────────────────────
const years = computed(() => Object.keys(props.holidays));
const holidaysOpen = ref(false);
const holidayForm = useForm({ year: years.value[0], holidays: [] });
const openHolidays = () => (holidayForm.reset(), holidayForm.clearErrors(), (holidaysOpen.value = true));
/** Next year: the holidays closed this year, picked already. */
const rollOver = () => (openHolidays(), (holidayForm.year = String(props.rollover.year)), (holidayForm.holidays = [...props.rollover.holidays]));
const addHolidays = () => holidayForm.post('/time-off/holidays', { preserveScroll: true, onSuccess: () => (holidaysOpen.value = false) });
const pickYear = (year) => ((holidayForm.year = year), (holidayForm.holidays = []));

// ── A provider's time off: add / edit ────────────────────────────────────
const absence = ref(null);
const absenceOpen = computed({ get: () => absence.value !== null, set: (open) => open || (absence.value = null) });
const absenceForm = useForm({ provider: '', starts_on: '', ends_on: '', all_day: true, from: '09:00', until: '17:00', reason: '' });
function editAbsence(row = {}) {
    absenceForm.defaults({
        provider: row.provider ?? props.providers[0]?.value ?? '',
        starts_on: row.starts_on ?? '',
        ends_on: row.ends_on ?? '',
        all_day: row.all_day ?? true,
        from: row.from ?? '09:00',
        until: row.until ?? '17:00',
        reason: row.reason ?? '',
    });
    absenceForm.reset();
    absenceForm.clearErrors();
    absence.value = row;
}
const saveAbsence = () => {
    const options = { preserveScroll: true, onSuccess: () => (absence.value = null), onError: () => focus_first_error() };
    absenceForm
        .transform((data) => ({ ...data, ends_on: data.ends_on || data.starts_on }))
        [absence.value.ulid ? 'put' : 'post'](absence.value.ulid ? `/time-off/absences/${absence.value.ulid}` : '/time-off/absences', options);
};
const removeAbsence = () =>
    window.confirm('Remove this time off? Those times can be booked again.') &&
    router.delete(`/time-off/absences/${absence.value.ulid}`, { preserveScroll: true, onSuccess: () => (absence.value = null) });
</script>

<template>
    <AppPage title="Time off" :breadcrumbs="[{ label: 'Administration' }]" trail>
        <div class="timeoff-page">
            <Card v-if="visits.length" :title="w('Booked :visits on time off')" class="timeoff-visits">
                <template #actions>
                    <ActionButton action="confirm" size="sm" :disabled="!toMove" @click="moveVisits">
                        {{ toMove ? `Ask the front desk to move ${toMove === 1 ? 'it' : `these ${toMove}`}` : 'All in the inbox' }}
                    </ActionButton>
                </template>
                <p class="form-note">{{ w('Time off never cancels :a_visit. These were booked before it was added (or on a day the clinic since closed): each goes to the inbox as a call-back to move it.') }}</p>
                <ul class="timeoff-list is-clickable">
                    <li v-for="group in groups" :key="group.why" class="timeoff-group" :class="{ 'is-open': opened.has(group.why) }">
                        <button type="button" :aria-expanded="opened.has(group.why)" @click="toggle(group.why)">
                            <i class="ti ti-chevron-right" aria-hidden="true"></i>
                            <span class="timeoff-main"
                                ><b>{{ group.why }}</b> {{ group.visits.length }} {{ group.visits.length === 1 ? 'visit' : 'visits' }}</span
                            >
                            <span class="status" :class="group.waiting ? 'tone-warning' : 'tone-success'">{{ group.waiting ? `${group.waiting} not moved yet` : 'All in the inbox' }}</span>
                        </button>
                        <ul v-if="opened.has(group.why)" class="timeoff-visits-of">
                            <li v-for="visit in group.visits" :key="visit.ulid">
                                <span class="timeoff-main"
                                    ><b>{{ visit.who }}</b> {{ visit.when }} with {{ visit.with }} <span v-if="visit.is_request" class="chip">Request</span></span
                                >
                                <span class="timeoff-sub">{{ visit.asked ? 'In the inbox' : 'Not moved yet' }}</span>
                            </li>
                        </ul>
                    </li>
                </ul>
            </Card>

            <p v-if="rollover" class="timeoff-rollover">
                <i class="ti ti-calendar-plus" aria-hidden="true"></i> {{ rollover.year }} has no closures yet. Close the same holidays as this year?
                <button type="button" class="plain-link" @click="rollOver">Pick {{ rollover.year }}'s holidays</button>
            </p>

            <div class="timeoff-grid">
                <Card title="Clinic closed">
                    <template #actions>
                        <ActionButton action="add" size="sm" @click="openHolidays">Holidays</ActionButton>
                        <ActionButton action="add" size="sm" @click="editClosure()">Add days</ActionButton>
                    </template>
                    <p class="form-note">Nobody can book then, at that location or all of them. Each clinic keeps its own: pick the holidays you close, add anything else.</p>
                    <ul v-if="closures.length" class="timeoff-list is-clickable">
                        <li v-for="row in closures" :key="row.ulid">
                            <button type="button" @click="editClosure(row)">
                                <span class="timeoff-main"
                                    ><b>{{ row.name }}</b> {{ row.when }}</span
                                >
                                <span class="timeoff-sub">{{ row.where }}</span>
                                <i class="ti ti-chevron-right" aria-hidden="true"></i>
                            </button>
                        </li>
                    </ul>
                    <p v-else class="timeoff-empty"><i class="ti ti-calendar-off" aria-hidden="true"></i> No closures ahead. Add the holidays you close.</p>
                </Card>

                <Card title="Provider time off">
                    <template #actions>
                        <ActionButton action="add" size="sm" :disabled="!providers.length" @click="editAbsence()">Add time off</ActionButton>
                    </template>
                    <p class="form-note">Vacation, a conference, a morning out: no bookings with them then. Other providers are booked as usual.</p>
                    <ul v-if="absences.length" class="timeoff-list is-clickable">
                        <li v-for="row in absences" :key="row.ulid">
                            <button type="button" @click="editAbsence(row)">
                                <span class="timeoff-main"
                                    ><b>{{ row.who }}</b> {{ row.when }}</span
                                >
                                <span class="timeoff-sub">{{ row.reason || 'Time off' }}</span>
                                <i class="ti ti-chevron-right" aria-hidden="true"></i>
                            </button>
                        </li>
                    </ul>
                    <p v-else class="timeoff-empty"><i class="ti ti-beach" aria-hidden="true"></i> Nobody is off ahead.</p>
                </Card>
            </div>
        </div>

        <Modal v-model="closureOpen" :title="closure?.ulid ? closure.name : 'Clinic closed'">
            <form id="closureForm" class="form-grid" novalidate @submit.prevent="saveClosure">
                <FilterField label="What it is" for="closureName" :error="closureForm.errors.name" class="is-wide">
                    <input id="closureName" v-model="closureForm.name" v-autofocus class="form-control" maxlength="100" placeholder="Staff training, Thanksgiving" />
                </FilterField>
                <FilterField label="First day" for="closureStarts" :error="closureForm.errors.starts_on">
                    <DateInput id="closureStarts" v-model="closureForm.starts_on" />
                </FilterField>
                <FilterField label="Last day" for="closureEnds" :error="closureForm.errors.ends_on">
                    <DateInput id="closureEnds" v-model="closureForm.ends_on" :min-date="closureForm.starts_on" placeholder="Same day" />
                </FilterField>
                <FilterField label="Where" for="closureLocation" :error="closureForm.errors.location" class="is-wide">
                    <select id="closureLocation" v-model="closureForm.location" class="form-select">
                        <option value="">Every location</option>
                        <option v-for="location in locations" :key="location.value" :value="location.value">{{ location.label }}</option>
                    </select>
                </FilterField>
            </form>
            <template #footer>
                <ActionButton v-if="closure?.ulid" action="delete" class="me-auto" @click="removeClosure">Remove</ActionButton>
                <ActionButton action="cancel" @click="closureOpen = false" />
                <ActionButton action="save" type="submit" form="closureForm" :disabled="closureForm.processing" />
            </template>
        </Modal>

        <Modal v-model="holidaysOpen" title="Holidays you close">
            <div class="segmented timeoff-years" role="group" aria-label="Year">
                <button v-for="year in years" :key="year" type="button" :class="{ 'is-current': holidayForm.year == year }" :aria-pressed="holidayForm.year == year" @click="pickYear(year)">
                    {{ year }}
                </button>
            </div>
            <p class="form-note">The days most US clinics close; a federal holiday on a weekend shows the weekday it's observed. Pick yours: they close every location.</p>
            <div class="timeoff-holidays">
                <label v-for="day in holidays[holidayForm.year]" :key="day.key" class="form-check" :class="{ 'is-added': day.added }">
                    <input v-model="holidayForm.holidays" class="form-check-input" type="checkbox" :value="day.key" :disabled="day.added" />
                    <span class="form-check-label"
                        ><b>{{ day.name }}</b> {{ day.when }}<span v-if="day.added" class="text-muted"> · added</span></span
                    >
                </label>
            </div>
            <p v-if="holidayForm.errors.holidays" class="invalid-feedback d-block">{{ holidayForm.errors.holidays }}</p>
            <template #footer>
                <ActionButton action="cancel" @click="holidaysOpen = false" />
                <ActionButton action="add" :disabled="!holidayForm.holidays.length || holidayForm.processing" @click="addHolidays">
                    Add {{ holidayForm.holidays.length || '' }}
                </ActionButton>
            </template>
        </Modal>

        <Modal v-model="absenceOpen" :title="absence?.ulid ? `${absence.who}: time off` : 'Provider time off'">
            <form id="absenceForm" class="form-grid" novalidate @submit.prevent="saveAbsence">
                <FilterField label="Provider" for="absenceProvider" :error="absenceForm.errors.provider" class="is-wide">
                    <select id="absenceProvider" v-model="absenceForm.provider" v-autofocus class="form-select">
                        <option v-for="provider in providers" :key="provider.value" :value="provider.value">{{ provider.label }}</option>
                    </select>
                </FilterField>
                <FilterField label="First day" for="absenceStarts" :error="absenceForm.errors.starts_on">
                    <DateInput id="absenceStarts" v-model="absenceForm.starts_on" />
                </FilterField>
                <FilterField label="Last day" for="absenceEnds" :error="absenceForm.errors.ends_on">
                    <DateInput id="absenceEnds" v-model="absenceForm.ends_on" :min-date="absenceForm.starts_on" placeholder="Same day" />
                </FilterField>
                <label class="form-check form-switch is-wide">
                    <input v-model="absenceForm.all_day" class="form-check-input" type="checkbox" role="switch" />
                    <span class="form-check-label">Whole days</span>
                </label>
                <template v-if="!absenceForm.all_day">
                    <FilterField label="Off from (first day)" for="absenceFrom" :error="absenceForm.errors.from">
                        <input id="absenceFrom" v-model="absenceForm.from" type="time" step="900" class="form-control" />
                    </FilterField>
                    <FilterField label="Back at (last day)" for="absenceUntil" :error="absenceForm.errors.until">
                        <input id="absenceUntil" v-model="absenceForm.until" type="time" step="900" class="form-control" />
                    </FilterField>
                </template>
                <FilterField label="Reason (optional, staff only)" for="absenceReason" :error="absenceForm.errors.reason" class="is-wide">
                    <input id="absenceReason" v-model="absenceForm.reason" class="form-control" maxlength="150" placeholder="Vacation, conference" />
                </FilterField>
                <p class="form-note is-wide">Times are where they work ({{ providers.find((p) => p.value === absenceForm.provider)?.timezone ?? timezone }}).</p>
            </form>
            <template #footer>
                <ActionButton v-if="absence?.ulid" action="delete" class="me-auto" @click="removeAbsence">Remove</ActionButton>
                <ActionButton action="cancel" @click="absenceOpen = false" />
                <ActionButton action="save" type="submit" form="absenceForm" :disabled="absenceForm.processing" />
            </template>
        </Modal>
    </AppPage>
</template>
