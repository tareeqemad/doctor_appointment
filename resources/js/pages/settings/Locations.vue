<script setup>
import { focus_first_error } from "@/autofocus";
import ActionButton from "@/components/ActionButton.vue";
import AppPage from "@/components/AppPage.vue";
import Card from "@/components/Card.vue";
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
    locations: Object,
    total: Number,
    filters: [Object, Array],
    statuses: Array,
    timezones: Object,
    states: Object,
    figures: Array,
});

const filters = useIndexFilters("/settings/locations/filter", props.filters, [
    "search",
    "status",
]);
const hasFilters = computed(() => Object.keys(props.filters).length > 0);

const stateOptions = computed(() =>
    Object.entries(props.states).map(([value, label]) => ({
        value,
        label: `${label} (${value})`,
    })),
);

// ── Add / edit, one modal ────────────────────────────────────────────────
const editing = ref(null); // the location being edited, or {} for a new one
const isOpen = computed({
    get: () => editing.value !== null,
    set: (open) => open || (editing.value = null),
});
const isNew = computed(() => !editing.value?.ulid);

const toForm = (location = {}) => ({
    name: location.name ?? "",
    phone: location.phone_display ?? "",
    address_line1: location.address_line1 ?? "",
    address_line2: location.address_line2 ?? "",
    city: location.city ?? "",
    state: location.state ?? "",
    postal_code: location.postal_code ?? "",
    timezone: location.timezone ?? Object.keys(props.timezones)[0],
    is_active: location.is_active ?? true,
});
const form = useForm(toForm());

function open(location = {}) {
    form.defaults(toForm(location));
    form.reset();
    form.clearErrors();
    editing.value = location;
}

const save = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
        onError: () => focus_first_error(),
    };
    isNew.value
        ? form.post("/settings/locations", options)
        : form.put(`/settings/locations/${editing.value.ulid}`, options);
};
</script>

<template>
    <AppPage title="Locations" :breadcrumbs="[{ label: 'Settings' }]" trail>
        <Card class="index-card" title="Locations" flush>
            <template #actions>
                <ActionButton action="add" @click="open()"
                    >New location</ActionButton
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
                        placeholder="Name, city or ZIP"
                        autocomplete="off"
                    />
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
                        <option value="">Open and closed</option>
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
                data="locations"
                :rows="locations.data"
                :total="total"
                noun="location"
                :columns="[
                    'Location',
                    'Phone',
                    'Time zone',
                    { label: 'Providers', numeric: true },
                    'Status',
                ]"
                :filtered="hasFilters"
                empty-icon="ti ti-map-pin"
                empty-message="No locations yet. Add the first one with New location."
                clickable
                @clear="filters.clear"
                @row-click="open"
            >
                <template #row="{ row }">
                    <td>
                        <span class="cell-main">{{ row.name }}</span>
                        <span class="cell-sub">{{
                            row.address || "No address yet"
                        }}</span>
                    </td>
                    <td class="text-nowrap">{{ row.phone_display ?? "—" }}</td>
                    <td>{{ row.timezone_label }}</td>
                    <td class="num">{{ row.providers_count }}</td>
                    <td>
                        <span
                            class="status"
                            :class="
                                row.is_active
                                    ? 'tone-success'
                                    : 'tone-secondary'
                            "
                            >{{ row.is_active ? "Open" : "Closed" }}</span
                        >
                    </td>
                </template>
            </IndexTable>
        </Card>

        <Modal
            v-model="isOpen"
            :title="isNew ? 'New location' : (editing?.name ?? '')"
            size="lg"
        >
            <form
                id="locationForm"
                class="form-grid"
                novalidate
                @submit.prevent="save"
            >
                <FilterField
                    label="Name"
                    for="locationName"
                    :error="form.errors.name"
                >
                    <input
                        id="locationName"
                        v-model="form.name"
                        v-autofocus
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.name }"
                        maxlength="150"
                        placeholder="Main office"
                    />
                </FilterField>
                <FilterField
                    label="Phone"
                    for="locationPhone"
                    :error="form.errors.phone"
                >
                    <input
                        id="locationPhone"
                        v-model="form.phone"
                        type="tel"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.phone }"
                        placeholder="(555) 010-1234"
                        autocomplete="off"
                    />
                </FilterField>

                <h3 class="form-section-title">Address</h3>
                <FilterField
                    label="Street"
                    for="locationLine1"
                    :error="form.errors.address_line1"
                    class="is-wide"
                >
                    <input
                        id="locationLine1"
                        v-model="form.address_line1"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.address_line1 }"
                        maxlength="200"
                    />
                </FilterField>
                <FilterField
                    label="Suite, floor (optional)"
                    for="locationLine2"
                    :error="form.errors.address_line2"
                    class="is-wide"
                >
                    <input
                        id="locationLine2"
                        v-model="form.address_line2"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.address_line2 }"
                        maxlength="200"
                    />
                </FilterField>
                <FilterField
                    label="City"
                    for="locationCity"
                    :error="form.errors.city"
                >
                    <input
                        id="locationCity"
                        v-model="form.city"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.city }"
                        maxlength="100"
                    />
                </FilterField>
                <FilterField
                    label="State"
                    for="locationState"
                    :error="form.errors.state"
                >
                    <SearchSelect
                        id="locationState"
                        v-model="form.state"
                        :options="stateOptions"
                        empty-label="Choose a state"
                        :invalid="Boolean(form.errors.state)"
                    />
                </FilterField>
                <FilterField
                    label="ZIP code"
                    for="locationZip"
                    :error="form.errors.postal_code"
                >
                    <input
                        id="locationZip"
                        v-model="form.postal_code"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.postal_code }"
                        inputmode="numeric"
                        maxlength="10"
                    />
                </FilterField>
                <FilterField
                    label="Time zone"
                    for="locationTimezone"
                    :error="form.errors.timezone"
                >
                    <select
                        id="locationTimezone"
                        v-model="form.timezone"
                        class="form-select"
                        :class="{ 'is-invalid': form.errors.timezone }"
                    >
                        <option
                            v-for="(label, zone) in timezones"
                            :key="zone"
                            :value="zone"
                        >
                            {{ label }}
                        </option>
                    </select>
                </FilterField>

                <template v-if="!isNew">
                    <label class="form-check form-switch is-wide">
                        <input
                            v-model="form.is_active"
                            class="form-check-input"
                            type="checkbox"
                            role="switch"
                            :class="{ 'is-invalid': form.errors.is_active }"
                        />
                        <span class="form-check-label"
                            >Open: patients can be booked here</span
                        >
                    </label>
                    <p
                        v-if="form.errors.is_active"
                        class="invalid-feedback d-block is-wide mt-0"
                    >
                        {{ form.errors.is_active }}
                    </p>
                </template>
            </form>

            <template #footer>
                <ActionButton action="cancel" @click="isOpen = false" />
                <ActionButton
                    :action="isNew ? 'add' : 'save'"
                    type="submit"
                    form="locationForm"
                    :disabled="form.processing"
                    >{{
                        isNew ? "Add location" : "Save location"
                    }}</ActionButton
                >
            </template>
        </Modal>
    </AppPage>
</template>
