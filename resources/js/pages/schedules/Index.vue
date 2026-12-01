<script setup>
import { focus_first_error } from "@/autofocus";
import ActionButton from "@/components/ActionButton.vue";
import AppPage from "@/components/AppPage.vue";
import Card from "@/components/Card.vue";
import DateInput from "@/components/DateInput.vue";
import Modal from "@/components/Modal.vue";
import SearchSelect from "@/components/SearchSelect.vue";
import FilterField from "@/components/index/FilterField.vue";
import IndexFigures from "@/components/index/IndexFigures.vue";
import IndexFilters from "@/components/index/IndexFilters.vue";
import IndexTable from "@/components/index/IndexTable.vue";
import { useIndexFilters } from "@/composables/useIndexFilters";
import { useForm } from "@inertiajs/vue3";
import { computed, ref } from "vue";

const props = defineProps({
    templates: Object,
    total: Number,
    filters: [Object, Array],
    periods: Array,
    providers: Array,
    locations: Array,
    blockTypes: Array,
    categories: Array,
    figures: Array,
});

const filters = useIndexFilters("/schedules/filter", props.filters, [
    "provider",
    "location",
    "period",
]);
const hasFilters = computed(() => Object.keys(props.filters).length > 0);

/** The week as US calendars show it at work: Monday first. day_of_week is 0 = Sunday … 6 = Saturday. */
const WEEK = [
    { day: 1, short: "Mon", name: "Monday" },
    { day: 2, short: "Tue", name: "Tuesday" },
    { day: 3, short: "Wed", name: "Wednesday" },
    { day: 4, short: "Thu", name: "Thursday" },
    { day: 5, short: "Fri", name: "Friday" },
    { day: 6, short: "Sat", name: "Saturday" },
    { day: 0, short: "Sun", name: "Sunday" },
];
/** The day bar runs from 6 AM to 9 PM. */
const BAR = { from: 6 * 60, to: 21 * 60 };
const PERIOD_TONES = {
    current: "success",
    upcoming: "primary",
    ended: "secondary",
};

const minutes = (time) =>
    Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));
const barStyle = (block) => {
    const start = Math.max(minutes(block.start_time), BAR.from);
    const end = Math.min(minutes(block.end_time), BAR.to);
    return {
        left: `${((start - BAR.from) / (BAR.to - BAR.from)) * 100}%`,
        width: `${(Math.max(end - start, 0) / (BAR.to - BAR.from)) * 100}%`,
    };
};
const clock = (time) => {
    const [h, m] = [Number(time.slice(0, 2)), time.slice(3, 5)];
    return `${h % 12 || 12}${m === "00" ? "" : `:${m}`} ${h < 12 ? "AM" : "PM"}`;
};
const periodLabel = (value) =>
    props.periods.find((p) => p.value === value)?.label;

// ── Add / edit, one modal ────────────────────────────────────────────────
const editing = ref(null); // the template being edited, or {} for a new one
const isOpen = computed({
    get: () => editing.value !== null,
    set: (open) => open || (editing.value = null),
});
const isNew = computed(() => !editing.value?.ulid);

const block = (day, start, end, type = "open", label = "") => ({
    day_of_week: day,
    start_time: start,
    end_time: end,
    block_type: type,
    appointment_categories: [],
    label,
    can_agent_book: type !== "non_bookable",
});
/** A plain copy of a block (Vue's reactive arrays can't go through structuredClone). */
const copyBlock = (b) => ({
    ...b,
    appointment_categories: [...(b.appointment_categories ?? [])],
});

/** A new schedule starts as a common clinic week: Monday to Friday, 8 to 5, lunch at noon. */
const standardWeek = () =>
    [1, 2, 3, 4, 5].flatMap((day) => [
        block(day, "08:00", "12:00"),
        block(day, "12:00", "13:00", "non_bookable", "Lunch"),
        block(day, "13:00", "17:00"),
    ]);

const toForm = (template = {}) => ({
    provider: template.provider?.ulid ?? "",
    location: template.location?.ulid ?? "",
    name: template.name ?? "Regular week",
    starts_on: template.starts_on ?? new Date().toISOString().slice(0, 10),
    ends_on: template.ends_on ?? "",
    repeat_every_weeks: template.repeat_every_weeks ?? 1,
    blocks: template.blocks ? template.blocks.map(copyBlock) : standardWeek(),
});
const form = useForm(toForm());

function open(template = {}) {
    form.defaults(toForm(template));
    form.reset();
    form.clearErrors();
    editing.value = template;
}

/** Only the locations the chosen provider works at. */
const locationChoices = computed(() => {
    const provider = props.providers.find((p) => p.value === form.provider);
    return provider
        ? props.locations.filter((l) => provider.locations.includes(l.value))
        : props.locations;
});
function pickProvider() {
    if (locationChoices.value.length === 1)
        form.location = locationChoices.value[0].value;
    else if (!locationChoices.value.some((l) => l.value === form.location))
        form.location = "";
}

/** Blocks of a day, with their index in form.blocks (errors are keyed by it). */
const blocksOf = (day) =>
    form.blocks
        .map((b, index) => ({ ...b, index }))
        .filter((b) => b.day_of_week === day)
        .sort((a, b) => a.start_time.localeCompare(b.start_time));

function addBlock(day) {
    const last = blocksOf(day).at(-1);
    const start = last?.end_time ?? "09:00";
    const end = `${String(Math.min(Number(start.slice(0, 2)) + 1, 23)).padStart(2, "0")}:${start.slice(3, 5)}`;
    form.blocks.push(block(day, start, end));
}
const removeBlock = (index) => form.blocks.splice(index, 1);

/** Monday's hours on every other weekday. */
function copyMonday() {
    const monday = form.blocks.filter((b) => b.day_of_week === 1);
    form.blocks = [
        ...form.blocks.filter((b) => ![2, 3, 4, 5].includes(b.day_of_week)),
        ...[2, 3, 4, 5].flatMap((day) =>
            monday.map((b) => ({ ...copyBlock(b), day_of_week: day })),
        ),
    ];
}

const blockError = (index) =>
    ["start_time", "end_time", "block_type", "appointment_categories", "label"]
        .map((field) => form.errors[`blocks.${index}.${field}`])
        .find(Boolean);

const save = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
        onError: () => focus_first_error(),
    };
    const data = (d) => ({ ...d, ends_on: d.ends_on || null });
    isNew.value
        ? form.transform(data).post("/schedules", options)
        : form.transform(data).put(`/schedules/${editing.value.ulid}`, options);
};
</script>

<template>
    <AppPage title="Schedules" trail>
        <Card class="index-card" title="Schedules" flush>
            <template #actions>
                <ActionButton action="add" @click="open()"
                    >New schedule</ActionButton
                >
            </template>

            <IndexFilters :filters="filters">
                <FilterField
                    label="Provider"
                    for="filterProvider"
                    :error="filters.form.errors.provider"
                >
                    <SearchSelect
                        id="filterProvider"
                        v-model="filters.form.provider"
                        :options="providers"
                        empty-label="Any provider"
                    />
                </FilterField>
                <FilterField
                    label="Location"
                    for="filterLocation"
                    :error="filters.form.errors.location"
                >
                    <SearchSelect
                        id="filterLocation"
                        v-model="filters.form.location"
                        :options="locations"
                        empty-label="Any location"
                    />
                </FilterField>
                <FilterField
                    label="When"
                    for="filterPeriod"
                    :error="filters.form.errors.period"
                >
                    <select
                        id="filterPeriod"
                        v-model="filters.form.period"
                        class="form-select"
                    >
                        <option value="">Any time</option>
                        <option
                            v-for="period in periods"
                            :key="period.value"
                            :value="period.value"
                        >
                            {{ period.label }}
                        </option>
                    </select>
                </FilterField>
            </IndexFilters>

            <IndexFigures :items="figures" />

            <IndexTable
                :key="JSON.stringify($props.filters)"
                data="templates"
                :rows="templates.data"
                :total="total"
                noun="schedule"
                :columns="[
                    'Provider',
                    'Location',
                    'Week',
                    { label: 'Hours', numeric: true },
                    'Dates',
                    'Status',
                ]"
                :filtered="hasFilters"
                empty-icon="ti ti-clock"
                empty-message="No schedules yet. Add each provider's working week with New schedule."
                clickable
                @clear="filters.clear"
                @row-click="open"
            >
                <template #row="{ row }">
                    <td>
                        <div class="provider-cell">
                            <span
                                class="provider-mark"
                                :style="{
                                    '--provider-color': row.provider.color,
                                }"
                                aria-hidden="true"
                                >{{ row.provider.initials }}</span
                            >
                            <div>
                                <span class="cell-main">{{
                                    row.provider.name
                                }}</span>
                                <span class="cell-sub"
                                    >{{ row.name
                                    }}<template
                                        v-if="row.repeat_every_weeks > 1"
                                    >
                                        · every
                                        {{ row.repeat_every_weeks }}
                                        weeks</template
                                    ></span
                                >
                            </div>
                        </div>
                    </td>
                    <td>{{ row.location.name }}</td>
                    <td>
                        <span
                            class="week-strip"
                            :aria-label="`Works ${row.working_days.length} days a week`"
                        >
                            <span
                                v-for="day in WEEK"
                                :key="day.day"
                                :class="{
                                    'is-on': row.working_days.includes(day.day),
                                }"
                                >{{ day.short[0] }}</span
                            >
                        </span>
                    </td>
                    <td class="num">{{ row.bookable_hours }} h</td>
                    <td class="text-nowrap text-muted">{{ row.dates }}</td>
                    <td>
                        <span
                            class="status"
                            :class="`tone-${PERIOD_TONES[row.period]}`"
                            >{{ periodLabel(row.period) }}</span
                        >
                    </td>
                </template>
            </IndexTable>
        </Card>

        <Modal
            v-model="isOpen"
            :title="
                isNew
                    ? 'New schedule'
                    : `${editing?.provider?.name ?? ''} · ${editing?.location?.name ?? ''}`
            "
            size="xl"
        >
            <form id="scheduleForm" novalidate @submit.prevent="save">
                <div class="form-grid schedule-head">
                    <FilterField
                        label="Provider"
                        for="scheduleProvider"
                        :error="form.errors.provider"
                    >
                        <SearchSelect
                            id="scheduleProvider"
                            v-model="form.provider"
                            :options="providers"
                            empty-label="Choose a provider"
                            :invalid="Boolean(form.errors.provider)"
                            @update:model-value="pickProvider"
                        />
                    </FilterField>
                    <FilterField
                        label="Location"
                        for="scheduleLocation"
                        :error="form.errors.location"
                    >
                        <select
                            id="scheduleLocation"
                            v-model="form.location"
                            class="form-select"
                            :class="{ 'is-invalid': form.errors.location }"
                        >
                            <option value="" disabled>Choose a location</option>
                            <option
                                v-for="location in locationChoices"
                                :key="location.value"
                                :value="location.value"
                            >
                                {{ location.label }}
                            </option>
                        </select>
                    </FilterField>
                    <FilterField
                        label="Name"
                        for="scheduleName"
                        :error="form.errors.name"
                    >
                        <input
                            id="scheduleName"
                            v-model="form.name"
                            class="form-control"
                            :class="{ 'is-invalid': form.errors.name }"
                            maxlength="100"
                        />
                    </FilterField>
                    <FilterField
                        label="Repeats"
                        for="scheduleRepeat"
                        :error="form.errors.repeat_every_weeks"
                    >
                        <select
                            id="scheduleRepeat"
                            v-model.number="form.repeat_every_weeks"
                            class="form-select"
                        >
                            <option :value="1">Every week</option>
                            <option :value="2">Every 2 weeks</option>
                            <option :value="3">Every 3 weeks</option>
                            <option :value="4">Every 4 weeks</option>
                        </select>
                    </FilterField>
                    <FilterField
                        label="Starts"
                        for="scheduleStarts"
                        :error="form.errors.starts_on"
                    >
                        <DateInput
                            id="scheduleStarts"
                            v-model="form.starts_on"
                        />
                    </FilterField>
                    <FilterField
                        label="Ends (optional)"
                        for="scheduleEnds"
                        :error="form.errors.ends_on"
                    >
                        <DateInput
                            id="scheduleEnds"
                            v-model="form.ends_on"
                            :min-date="form.starts_on"
                            placeholder="Ongoing"
                        />
                    </FilterField>
                </div>

                <div class="week-editor-head">
                    <h3 class="form-section-title">Hours</h3>
                    <span class="week-legend">
                        <span
                            v-for="type in blockTypes"
                            :key="type.value"
                            :class="`is-${type.value}`"
                            >{{ type.label }}</span
                        >
                    </span>
                    <ActionButton action="copy" size="sm" @click="copyMonday"
                        >Copy Monday to Tue–Fri</ActionButton
                    >
                </div>
                <p v-if="form.errors.blocks" class="invalid-feedback d-block">
                    {{ form.errors.blocks }}
                </p>

                <div class="week-editor">
                    <section
                        v-for="day in WEEK"
                        :key="day.day"
                        class="week-day"
                        :aria-label="day.name"
                    >
                        <div class="week-day-name">{{ day.short }}</div>
                        <div class="week-day-main">
                            <div class="week-day-bar" aria-hidden="true">
                                <span
                                    v-for="b in blocksOf(day.day)"
                                    :key="b.index"
                                    :class="`is-${b.block_type}`"
                                    :style="barStyle(b)"
                                    :title="`${clock(b.start_time)} – ${clock(b.end_time)}`"
                                ></span>
                            </div>
                            <p
                                v-if="!blocksOf(day.day).length"
                                class="week-day-off"
                            >
                                Day off
                            </p>
                            <div
                                v-for="b in blocksOf(day.day)"
                                :key="b.index"
                                class="week-block"
                                :class="[
                                    `is-${b.block_type}`,
                                    { 'has-error': blockError(b.index) },
                                ]"
                            >
                                <input
                                    v-model="form.blocks[b.index].start_time"
                                    type="time"
                                    step="300"
                                    class="form-control"
                                    :aria-label="`${day.name} start`"
                                />
                                <span class="week-block-to">to</span>
                                <input
                                    v-model="form.blocks[b.index].end_time"
                                    type="time"
                                    step="300"
                                    class="form-control"
                                    :aria-label="`${day.name} end`"
                                />
                                <select
                                    v-model="form.blocks[b.index].block_type"
                                    class="form-select"
                                    :aria-label="`${day.name} type`"
                                >
                                    <option
                                        v-for="type in blockTypes"
                                        :key="type.value"
                                        :value="type.value"
                                    >
                                        {{ type.label }}
                                    </option>
                                </select>
                                <input
                                    v-model="form.blocks[b.index].label"
                                    class="form-control"
                                    maxlength="50"
                                    placeholder="Label (optional)"
                                    :aria-label="`${day.name} label`"
                                />
                                <label
                                    class="form-check week-block-pulse"
                                    :title="'Pulse can book this time'"
                                >
                                    <input
                                        v-model="
                                            form.blocks[b.index].can_agent_book
                                        "
                                        class="form-check-input"
                                        type="checkbox"
                                        :disabled="
                                            b.block_type === 'non_bookable'
                                        "
                                    />
                                    <span class="form-check-label"
                                        ><i
                                            class="ti ti-robot"
                                            aria-hidden="true"
                                        ></i>
                                        Pulse</span
                                    >
                                </label>
                                <ActionButton
                                    action="delete"
                                    size="sm"
                                    icon-only
                                    :label="`Remove ${clock(b.start_time)} on ${day.name}`"
                                    @click="removeBlock(b.index)"
                                />
                                <div
                                    v-if="b.block_type === 'reserved'"
                                    class="week-block-categories"
                                >
                                    <span class="text-muted">Only for</span>
                                    <label
                                        v-for="category in categories"
                                        :key="category.value"
                                        class="form-check"
                                    >
                                        <input
                                            v-model="
                                                form.blocks[b.index]
                                                    .appointment_categories
                                            "
                                            class="form-check-input"
                                            type="checkbox"
                                            :value="category.value"
                                        />
                                        <span class="form-check-label">{{
                                            category.label
                                        }}</span>
                                    </label>
                                </div>
                                <small
                                    v-if="blockError(b.index)"
                                    class="invalid-feedback d-block week-block-error"
                                    >{{ blockError(b.index) }}</small
                                >
                            </div>
                        </div>
                        <ActionButton
                            action="add"
                            size="sm"
                            icon-only
                            :label="`Add hours on ${day.name}`"
                            @click="addBlock(day.day)"
                        />
                    </section>
                </div>
            </form>

            <template #footer>
                <ActionButton action="cancel" @click="isOpen = false" />
                <ActionButton
                    :action="isNew ? 'add' : 'save'"
                    type="submit"
                    form="scheduleForm"
                    :disabled="form.processing"
                    >{{
                        isNew ? "Add schedule" : "Save schedule"
                    }}</ActionButton
                >
            </template>
        </Modal>
    </AppPage>
</template>
