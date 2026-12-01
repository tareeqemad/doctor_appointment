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
    providers: Object,
    total: Number,
    filters: [Object, Array],
    statuses: Array,
    locations: Array,
    credentials: Array,
    specialties: Array,
    policies: Array,
    colors: Array,
    figures: Array,
});

const filters = useIndexFilters("/providers/filter", props.filters, [
    "search",
    "location",
    "specialty",
    "status",
]);
const hasFilters = computed(() => Object.keys(props.filters).length > 0);

const specialtyName = (code) =>
    props.specialties.find((s) => s.value === code)?.label ?? code;

// ── Add / edit, one modal ────────────────────────────────────────────────
const editing = ref(null); // the provider being edited, or {} for a new one
const isOpen = computed({
    get: () => editing.value !== null,
    set: (open) => open || (editing.value = null),
});
const isNew = computed(() => !editing.value?.ulid);

/** Locations to choose from: the open ones, plus a closed one the provider is still linked to. */
const locationChoices = computed(() =>
    props.locations.filter(
        (l) => l.is_active || form.locations.includes(l.value),
    ),
);

const toForm = (provider = {}) => ({
    first_name: provider.first_name ?? "",
    last_name: provider.last_name ?? "",
    credential_suffix: provider.credential_suffix ?? "",
    specialty: provider.specialty ?? "",
    npi: provider.npi ?? "",
    color:
        provider.color ??
        props.colors[props.providers.data.length % props.colors.length],
    new_patient_policy: provider.new_patient_policy ?? props.policies[0].value,
    target_panel_size: provider.target_panel_size ?? "",
    is_bookable: provider.is_bookable ?? true,
    is_active: provider.is_active ?? true,
    locations:
        provider.locations?.map((l) => l.ulid) ??
        (props.locations.filter((l) => l.is_active).length === 1
            ? [props.locations[0].value]
            : []),
});
const form = useForm(toForm());

function open(provider = {}) {
    form.defaults(toForm(provider));
    form.reset();
    form.clearErrors();
    editing.value = provider;
}

const save = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
        onError: () => focus_first_error(),
    };
    const data = (d) => ({
        ...d,
        credential_suffix: d.credential_suffix || null,
        specialty: d.specialty || null,
        target_panel_size: d.target_panel_size || null,
    });
    isNew.value
        ? form.transform(data).post("/providers", options)
        : form.transform(data).put(`/providers/${editing.value.ulid}`, options);
};
</script>

<template>
    <AppPage title="Providers" trail>
        <Card class="index-card" title="Providers" flush>
            <template #actions>
                <ActionButton action="add" @click="open()"
                    >New provider</ActionButton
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
                        placeholder="Name or NPI"
                        autocomplete="off"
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
                    label="Specialty"
                    for="filterSpecialty"
                    :error="filters.form.errors.specialty"
                >
                    <SearchSelect
                        id="filterSpecialty"
                        v-model="filters.form.specialty"
                        :options="specialties"
                        empty-label="Any specialty"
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
                        <option value="">Active and inactive</option>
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
                data="providers"
                :rows="providers.data"
                :total="total"
                noun="provider"
                :columns="[
                    'Provider',
                    'Locations',
                    'NPI',
                    'New patients',
                    'Status',
                ]"
                :filtered="hasFilters"
                empty-icon="ti ti-nurse"
                empty-message="No providers yet. Add the first one with New provider."
                clickable
                @clear="filters.clear"
                @row-click="open"
            >
                <template #row="{ row }">
                    <td>
                        <div class="provider-cell">
                            <span
                                class="provider-mark"
                                :style="{ '--provider-color': row.color }"
                                aria-hidden="true"
                                >{{ row.initials }}</span
                            >
                            <div>
                                <span class="cell-main">{{ row.name }}</span>
                                <span class="cell-sub">{{
                                    row.specialty
                                        ? specialtyName(row.specialty)
                                        : "No specialty set"
                                }}</span>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span
                            v-for="location in row.locations"
                            :key="location.ulid"
                            class="chip"
                            >{{ location.name }}</span
                        >
                    </td>
                    <td class="text-nowrap">{{ row.npi ?? "—" }}</td>
                    <td>{{ row.new_patient_policy_label }}</td>
                    <td class="text-nowrap">
                        <span
                            class="status"
                            :class="
                                row.is_active
                                    ? 'tone-success'
                                    : 'tone-secondary'
                            "
                            >{{ row.is_active ? "Active" : "Inactive" }}</span
                        >
                        <span
                            v-if="row.is_active && !row.is_bookable"
                            class="status tone-warning ms-1"
                            >Not bookable</span
                        >
                    </td>
                </template>
            </IndexTable>
        </Card>

        <Modal
            v-model="isOpen"
            :title="isNew ? 'New provider' : (editing?.name ?? '')"
            size="lg"
        >
            <form
                id="providerForm"
                class="form-grid"
                novalidate
                @submit.prevent="save"
            >
                <FilterField
                    label="First name"
                    for="providerFirst"
                    :error="form.errors.first_name"
                >
                    <input
                        id="providerFirst"
                        v-model="form.first_name"
                        v-autofocus
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.first_name }"
                        maxlength="100"
                    />
                </FilterField>
                <FilterField
                    label="Last name"
                    for="providerLast"
                    :error="form.errors.last_name"
                >
                    <input
                        id="providerLast"
                        v-model="form.last_name"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.last_name }"
                        maxlength="100"
                    />
                </FilterField>
                <FilterField
                    label="Credential"
                    for="providerCredential"
                    :error="form.errors.credential_suffix"
                >
                    <select
                        id="providerCredential"
                        v-model="form.credential_suffix"
                        class="form-select"
                        :class="{ 'is-invalid': form.errors.credential_suffix }"
                    >
                        <option value="">None</option>
                        <option
                            v-for="credential in credentials"
                            :key="credential.value"
                            :value="credential.value"
                        >
                            {{ credential.label }}
                        </option>
                    </select>
                </FilterField>
                <FilterField
                    label="Specialty"
                    for="providerSpecialty"
                    :error="form.errors.specialty"
                >
                    <SearchSelect
                        id="providerSpecialty"
                        v-model="form.specialty"
                        :options="specialties"
                        empty-label="None"
                        :invalid="Boolean(form.errors.specialty)"
                    />
                </FilterField>
                <FilterField
                    label="NPI"
                    for="providerNpi"
                    :error="form.errors.npi"
                >
                    <input
                        id="providerNpi"
                        v-model="form.npi"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.npi }"
                        inputmode="numeric"
                        maxlength="10"
                        placeholder="10 digits"
                        autocomplete="off"
                    />
                </FilterField>
                <FilterField
                    label="Calendar colour"
                    for="providerColor"
                    :error="form.errors.color"
                >
                    <div
                        id="providerColor"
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

                <h3 class="form-section-title">Where and whom they see</h3>
                <FilterField
                    label="Locations"
                    for="providerLocations"
                    :error="form.errors.locations"
                    class="is-wide"
                >
                    <div id="providerLocations" class="form-checks">
                        <label
                            v-for="location in locationChoices"
                            :key="location.value"
                            class="form-check"
                        >
                            <input
                                v-model="form.locations"
                                class="form-check-input"
                                type="checkbox"
                                :value="location.value"
                                :class="{ 'is-invalid': form.errors.locations }"
                            />
                            <span class="form-check-label"
                                >{{ location.label
                                }}<small
                                    v-if="!location.is_active"
                                    class="text-muted"
                                >
                                    (closed)</small
                                ></span
                            >
                        </label>
                    </div>
                </FilterField>
                <FilterField
                    label="New patients"
                    for="providerPolicy"
                    :error="form.errors.new_patient_policy"
                >
                    <select
                        id="providerPolicy"
                        v-model="form.new_patient_policy"
                        class="form-select"
                        :class="{
                            'is-invalid': form.errors.new_patient_policy,
                        }"
                    >
                        <option
                            v-for="policy in policies"
                            :key="policy.value"
                            :value="policy.value"
                        >
                            {{ policy.label }}
                        </option>
                    </select>
                </FilterField>
                <FilterField
                    label="Panel size goal (optional)"
                    for="providerPanel"
                    :error="form.errors.target_panel_size"
                >
                    <input
                        id="providerPanel"
                        v-model.number="form.target_panel_size"
                        type="number"
                        min="1"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.target_panel_size }"
                    />
                </FilterField>

                <label class="form-check form-switch">
                    <input
                        v-model="form.is_bookable"
                        class="form-check-input"
                        type="checkbox"
                        role="switch"
                    />
                    <span class="form-check-label"
                        >Bookable by staff and Pulse</span
                    >
                </label>
                <template v-if="!isNew">
                    <label class="form-check form-switch">
                        <input
                            v-model="form.is_active"
                            class="form-check-input"
                            type="checkbox"
                            role="switch"
                            :class="{ 'is-invalid': form.errors.is_active }"
                        />
                        <span class="form-check-label">Active</span>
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
                    form="providerForm"
                    :disabled="form.processing"
                    >{{
                        isNew ? "Add provider" : "Save provider"
                    }}</ActionButton
                >
            </template>
        </Modal>
    </AppPage>
</template>
