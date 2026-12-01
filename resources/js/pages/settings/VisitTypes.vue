<script setup>
import { focus_first_error } from "@/autofocus";
import ActionButton from "@/components/ActionButton.vue";
import AppPage from "@/components/AppPage.vue";
import Card from "@/components/Card.vue";
import Modal from "@/components/Modal.vue";
import FilterField from "@/components/index/FilterField.vue";
import IndexFigures from "@/components/index/IndexFigures.vue";
import IndexFilters from "@/components/index/IndexFilters.vue";
import IndexTable from "@/components/index/IndexTable.vue";
import { useIndexFilters } from "@/composables/useIndexFilters";
import { useForm } from "@inertiajs/vue3";
import { computed, ref } from "vue";

const props = defineProps({
    types: Object,
    total: Number,
    filters: [Object, Array],
    statuses: Array,
    categories: Array,
    modes: Array,
    colors: Array,
    providers: Array,
    figures: Array,
});

const filters = useIndexFilters("/settings/visit-types/filter", props.filters, [
    "search",
    "category",
    "status",
]);
const hasFilters = computed(() => Object.keys(props.filters).length > 0);

/** What a booking needs before or after it, as short tags on the row. */
const RULES = {
    is_referral_required: "Referral",
    is_prior_auth_required: "Prior auth",
    is_staff_approval_required: "Staff approval",
};

// ── Add / edit, one modal ────────────────────────────────────────────────
const editing = ref(null); // the type being edited, or {} for a new one
const isOpen = computed({
    get: () => editing.value !== null,
    set: (open) => open || (editing.value = null),
});
const isNew = computed(() => !editing.value?.code);

const toForm = (type = {}) => ({
    name: type.name ?? "",
    code: type.code ?? "",
    category: type.category ?? props.categories[0].value,
    allowed_visit_mode: type.allowed_visit_mode ?? props.modes[0].value,
    default_duration_minutes: type.default_duration_minutes ?? 30,
    buffer_before_minutes: type.buffer_before_minutes ?? 0,
    buffer_after_minutes: type.buffer_after_minutes ?? 0,
    color:
        type.color ??
        props.colors[props.types.data.length % props.colors.length],
    min_notice_hours: type.min_notice_hours ?? 0,
    max_days_ahead: type.max_days_ahead ?? 180,
    recall_interval_days: type.recall_interval_days ?? "",
    is_referral_required: type.is_referral_required ?? false,
    is_prior_auth_required: type.is_prior_auth_required ?? false,
    is_staff_approval_required: type.is_staff_approval_required ?? false,
    can_agent_book: type.can_agent_book ?? true,
    is_active: type.is_active ?? true,
    providers:
        type.providers?.map((p) => p.ulid) ??
        props.providers.map((p) => p.value),
});
const form = useForm(toForm());

function open(type = {}) {
    form.defaults(toForm(type));
    form.reset();
    form.clearErrors();
    editing.value = type;
}

const save = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
        onError: () => focus_first_error(),
    };
    const data = (d) => ({
        ...d,
        recall_interval_days: d.recall_interval_days || null,
    });
    isNew.value
        ? form.transform(data).post("/settings/visit-types", options)
        : form
              .transform(data)
              .put(`/settings/visit-types/${editing.value.code}`, options);
};
</script>

<template>
    <AppPage title="Visit types" :breadcrumbs="[{ label: 'Settings' }]" trail>
        <Card class="index-card" title="Visit types" flush>
            <template #actions>
                <ActionButton action="add" @click="open()"
                    >New visit type</ActionButton
                >
            </template>

            <IndexFilters :filters="filters">
                <FilterField
                    label="Search"
                    for="filterSearch"
                    :error="filters.form.errors.search"
                >
                    <input
                        id="filterSearch"
                        v-model="filters.form.search"
                        v-autofocus
                        type="search"
                        class="form-control"
                        :class="{ 'is-invalid': filters.form.errors.search }"
                        placeholder="Name or code"
                        autocomplete="off"
                    />
                </FilterField>
                <FilterField
                    label="Category"
                    for="filterCategory"
                    :error="filters.form.errors.category"
                >
                    <select
                        id="filterCategory"
                        v-model="filters.form.category"
                        class="form-select"
                    >
                        <option value="">Any category</option>
                        <option
                            v-for="category in categories"
                            :key="category.value"
                            :value="category.value"
                        >
                            {{ category.label }}
                        </option>
                    </select>
                </FilterField>
                <FilterField
                    label="Status"
                    for="filterStatus"
                    :error="filters.form.errors.status"
                >
                    <select
                        id="filterStatus"
                        v-model="filters.form.status"
                        class="form-select"
                    >
                        <option value="">Offered and retired</option>
                        <option
                            v-for="status in statuses"
                            :key="status.value"
                            :value="status.value"
                        >
                            {{ status.label }}
                        </option>
                    </select>
                </FilterField>
            </IndexFilters>

            <IndexFigures :items="figures" />

            <IndexTable
                :key="JSON.stringify($props.filters)"
                data="types"
                :rows="types.data"
                row-key="code"
                :total="total"
                noun="visit type"
                :columns="[
                    'Visit type',
                    { label: 'Length', numeric: true },
                    'How',
                    'Providers',
                    'Booking',
                    'Status',
                ]"
                :filtered="hasFilters"
                empty-icon="ti ti-calendar-plus"
                empty-message="No visit types yet. Add the first one with New visit type."
                clickable
                @clear="filters.clear"
                @row-click="open"
            >
                <template #row="{ row }">
                    <td>
                        <div class="provider-cell">
                            <span
                                class="type-swatch"
                                :style="{ '--provider-color': row.color }"
                                aria-hidden="true"
                            ></span>
                            <div>
                                <span class="cell-main"
                                    >{{ row.name }}
                                    <code class="constant-code">{{
                                        row.code
                                    }}</code></span
                                >
                                <span class="cell-sub">{{
                                    row.category_label
                                }}</span>
                            </div>
                        </div>
                    </td>
                    <td class="num text-nowrap">
                        {{ row.default_duration_minutes }} min
                        <span
                            v-if="
                                row.buffer_before_minutes ||
                                row.buffer_after_minutes
                            "
                            class="cell-sub"
                            >+{{
                                row.buffer_before_minutes +
                                row.buffer_after_minutes
                            }}
                            buffer</span
                        >
                    </td>
                    <td>{{ row.allowed_visit_mode_label }}</td>
                    <td>
                        <span class="provider-stack">
                            <span
                                v-for="provider in row.providers.slice(0, 5)"
                                :key="provider.ulid"
                                class="provider-dot"
                                :style="{ '--provider-color': provider.color }"
                                :title="provider.name"
                            ></span>
                        </span>
                        <span class="text-muted fs-12 ms-1">{{
                            row.providers.length || "None"
                        }}</span>
                    </td>
                    <td>
                        <span v-if="row.can_agent_book" class="chip"
                            ><i class="ti ti-robot" aria-hidden="true"></i>
                            Pulse</span
                        >
                        <span
                            v-for="(label, flag) in RULES"
                            v-show="row[flag]"
                            :key="flag"
                            class="chip"
                            >{{ label }}</span
                        >
                    </td>
                    <td>
                        <span
                            class="status"
                            :class="
                                row.is_active
                                    ? 'tone-success'
                                    : 'tone-secondary'
                            "
                            >{{ row.is_active ? "Offered" : "Retired" }}</span
                        >
                    </td>
                </template>
            </IndexTable>
        </Card>

        <Modal
            v-model="isOpen"
            :title="isNew ? 'New visit type' : (editing?.name ?? '')"
            size="lg"
        >
            <form
                id="typeForm"
                class="form-grid"
                novalidate
                @submit.prevent="save"
            >
                <FilterField
                    label="Name"
                    for="typeName"
                    :error="form.errors.name"
                >
                    <input
                        id="typeName"
                        v-model="form.name"
                        v-autofocus
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.name }"
                        maxlength="100"
                        placeholder="New patient visit"
                    />
                </FilterField>
                <FilterField
                    label="Short code"
                    for="typeCode"
                    :error="form.errors.code"
                >
                    <input
                        id="typeCode"
                        v-model="form.code"
                        class="form-control text-uppercase"
                        :class="{ 'is-invalid': form.errors.code }"
                        maxlength="20"
                        placeholder="NP-60"
                        autocomplete="off"
                    />
                </FilterField>
                <FilterField
                    label="Category"
                    for="typeCategory"
                    :error="form.errors.category"
                >
                    <select
                        id="typeCategory"
                        v-model="form.category"
                        class="form-select"
                        :class="{ 'is-invalid': form.errors.category }"
                    >
                        <option
                            v-for="category in categories"
                            :key="category.value"
                            :value="category.value"
                        >
                            {{ category.label }}
                        </option>
                    </select>
                </FilterField>
                <FilterField
                    label="How it happens"
                    for="typeMode"
                    :error="form.errors.allowed_visit_mode"
                >
                    <select
                        id="typeMode"
                        v-model="form.allowed_visit_mode"
                        class="form-select"
                        :class="{
                            'is-invalid': form.errors.allowed_visit_mode,
                        }"
                    >
                        <option
                            v-for="mode in modes"
                            :key="mode.value"
                            :value="mode.value"
                        >
                            {{ mode.label }}
                        </option>
                    </select>
                </FilterField>
                <FilterField
                    label="Calendar colour"
                    for="typeColor"
                    :error="form.errors.color"
                    class="is-wide"
                >
                    <div
                        id="typeColor"
                        class="color-swatches"
                        role="radiogroup"
                        aria-label="Calendar colour"
                    >
                        <label
                            v-for="color in colors"
                            :key="color"
                            class="color-swatch"
                            :style="{ '--swatch': color }"
                            :title="color"
                        >
                            <input
                                v-model="form.color"
                                type="radio"
                                name="color"
                                :value="color"
                                :aria-label="color"
                            />
                        </label>
                    </div>
                </FilterField>

                <h3 class="form-section-title">Time</h3>
                <FilterField
                    label="Length (minutes)"
                    for="typeDuration"
                    :error="form.errors.default_duration_minutes"
                >
                    <input
                        id="typeDuration"
                        v-model.number="form.default_duration_minutes"
                        type="number"
                        min="5"
                        max="480"
                        step="5"
                        class="form-control"
                        :class="{
                            'is-invalid': form.errors.default_duration_minutes,
                        }"
                    />
                </FilterField>
                <div class="form-grid-pair">
                    <FilterField
                        label="Buffer before"
                        for="typeBufferBefore"
                        :error="form.errors.buffer_before_minutes"
                    >
                        <input
                            id="typeBufferBefore"
                            v-model.number="form.buffer_before_minutes"
                            type="number"
                            min="0"
                            max="120"
                            step="5"
                            class="form-control"
                            :class="{
                                'is-invalid': form.errors.buffer_before_minutes,
                            }"
                        />
                    </FilterField>
                    <FilterField
                        label="Buffer after"
                        for="typeBufferAfter"
                        :error="form.errors.buffer_after_minutes"
                    >
                        <input
                            id="typeBufferAfter"
                            v-model.number="form.buffer_after_minutes"
                            type="number"
                            min="0"
                            max="120"
                            step="5"
                            class="form-control"
                            :class="{
                                'is-invalid': form.errors.buffer_after_minutes,
                            }"
                        />
                    </FilterField>
                </div>
                <FilterField
                    label="Book at least (hours ahead)"
                    for="typeNotice"
                    :error="form.errors.min_notice_hours"
                >
                    <input
                        id="typeNotice"
                        v-model.number="form.min_notice_hours"
                        type="number"
                        min="0"
                        max="720"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.min_notice_hours }"
                    />
                </FilterField>
                <FilterField
                    label="Book at most (days ahead)"
                    for="typeMaxDays"
                    :error="form.errors.max_days_ahead"
                >
                    <input
                        id="typeMaxDays"
                        v-model.number="form.max_days_ahead"
                        type="number"
                        min="1"
                        max="730"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.max_days_ahead }"
                    />
                </FilterField>
                <FilterField
                    label="Recall after (days, optional)"
                    for="typeRecall"
                    :error="form.errors.recall_interval_days"
                >
                    <input
                        id="typeRecall"
                        v-model.number="form.recall_interval_days"
                        type="number"
                        min="1"
                        max="1825"
                        class="form-control"
                        :class="{
                            'is-invalid': form.errors.recall_interval_days,
                        }"
                        placeholder="e.g. 365 for a yearly physical"
                    />
                </FilterField>

                <h3 class="form-section-title">Who offers it</h3>
                <FilterField
                    label="Providers"
                    for="typeProviders"
                    :error="form.errors.providers"
                    class="is-wide"
                >
                    <div id="typeProviders" class="form-checks">
                        <label
                            v-for="provider in providers"
                            :key="provider.value"
                            class="form-check"
                        >
                            <input
                                v-model="form.providers"
                                class="form-check-input"
                                type="checkbox"
                                :value="provider.value"
                            />
                            <span class="form-check-label">{{
                                provider.label
                            }}</span>
                        </label>
                        <span v-if="!providers.length" class="text-muted"
                            >Add providers first (Administration →
                            Providers).</span
                        >
                    </div>
                </FilterField>

                <h3 class="form-section-title">Booking rules</h3>
                <div class="is-wide form-checks">
                    <label class="form-check form-switch">
                        <input
                            v-model="form.can_agent_book"
                            class="form-check-input"
                            type="checkbox"
                            role="switch"
                        />
                        <span class="form-check-label">Pulse can book it</span>
                    </label>
                    <label class="form-check form-switch">
                        <input
                            v-model="form.is_staff_approval_required"
                            class="form-check-input"
                            type="checkbox"
                            role="switch"
                        />
                        <span class="form-check-label"
                            >Staff approve each booking</span
                        >
                    </label>
                    <label class="form-check form-switch">
                        <input
                            v-model="form.is_referral_required"
                            class="form-check-input"
                            type="checkbox"
                            role="switch"
                        />
                        <span class="form-check-label">Needs a referral</span>
                    </label>
                    <label class="form-check form-switch">
                        <input
                            v-model="form.is_prior_auth_required"
                            class="form-check-input"
                            type="checkbox"
                            role="switch"
                        />
                        <span class="form-check-label"
                            >Needs prior authorization</span
                        >
                    </label>
                    <label v-if="!isNew" class="form-check form-switch">
                        <input
                            v-model="form.is_active"
                            class="form-check-input"
                            type="checkbox"
                            role="switch"
                        />
                        <span class="form-check-label">Offered</span>
                    </label>
                </div>
            </form>

            <template #footer>
                <ActionButton action="cancel" @click="isOpen = false" />
                <ActionButton
                    :action="isNew ? 'add' : 'save'"
                    type="submit"
                    form="typeForm"
                    :disabled="form.processing"
                    >{{
                        isNew ? "Add visit type" : "Save visit type"
                    }}</ActionButton
                >
            </template>
        </Modal>
    </AppPage>
</template>
