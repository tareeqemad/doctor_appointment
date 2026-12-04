<script setup>
import { useWords } from '@/composables/useWords';
import { focus_first_error } from '@/autofocus';
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import DateInput from '@/components/DateInput.vue';
import Modal from '@/components/Modal.vue';
import SearchSelect from '@/components/SearchSelect.vue';
import FilterField from '@/components/index/FilterField.vue';
import IndexFigures from '@/components/index/IndexFigures.vue';
import IndexFilters from '@/components/index/IndexFilters.vue';
import IndexTable from '@/components/index/IndexTable.vue';
import { useIndexFilters } from '@/composables/useIndexFilters';
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const { w } = useWords();

const props = defineProps({
    providers: Object,
    total: Number,
    filters: [Object, Array],
    statuses: Array,
    locations: Array,
    credentials: Array,
    disciplines: Array,
    policies: Array,
    colors: Array,
    states: Object,
    figures: Array,
    supervisors: Array,
    superbillShows: Array,
});

/** Anyone active but the provider being edited can supervise them (and the one they have, even if inactive since). */
const supervisorChoices = computed(() => (props.supervisors ?? []).filter((s) => s.value !== editing.value?.ulid && (s.is_active || s.value === form.supervisor)));

const filters = useIndexFilters('/providers/filter', props.filters, ['search', 'location', 'discipline', 'status']);
const hasFilters = computed(() => Object.keys(props.filters).length > 0);

const disciplineName = (code) => props.disciplines.find((s) => s.value === code)?.label ?? code;

// ── Add / edit, one modal ────────────────────────────────────────────────
const editing = ref(null); // the provider being edited, or {} for a new one
const isOpen = computed({
    get: () => editing.value !== null,
    set: (open) => open || (editing.value = null),
});
const isNew = computed(() => !editing.value?.ulid);

/** Locations to choose from: the open ones, plus a closed one the provider is still linked to. */
const locationChoices = computed(() => props.locations.filter((l) => l.is_active || form.locations.includes(l.value)));

const toForm = (provider = {}) => ({
    first_name: provider.first_name ?? '',
    last_name: provider.last_name ?? '',
    credential_suffix: provider.credential_suffix ?? '',
    discipline: provider.discipline ?? '',
    npi: provider.npi ?? '',
    color: provider.color ?? props.colors[props.providers.data.length % props.colors.length],
    new_patient_policy: provider.new_patient_policy ?? props.policies[0].value,
    target_panel_size: provider.target_panel_size ?? '',
    is_bookable: provider.is_bookable ?? true,
    is_active: provider.is_active ?? true,
    telehealth_url: provider.telehealth_url ?? '',
    taxonomy_code: provider.taxonomy_code ?? '',
    supervisor: provider.supervisor ?? '',
    superbill_shows: provider.superbill_shows ?? props.superbillShows[0].value,
    licenses: provider.licenses?.map(({ state, license_number, expires_on }) => ({ state, license_number: license_number ?? '', expires_on: expires_on ?? '' })) ?? [],
    locations: provider.locations?.map((l) => l.ulid) ?? (props.locations.filter((l) => l.is_active).length === 1 ? [props.locations[0].value] : []),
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
        discipline: d.discipline || null,
        target_panel_size: d.target_panel_size || null,
    });
    isNew.value ? form.transform(data).post('/providers', options) : form.transform(data).put(`/providers/${editing.value.ulid}`, options);
};
</script>

<template>
    <AppPage title="Providers">
        <Card class="index-card" title="Providers" flush>
            <template #actions>
                <ActionButton action="add" @click="open()">New provider</ActionButton>
            </template>

            <IndexFilters :filters="filters">
                <FilterField label="Search" for="filterSearch" :error="filters.form.errors.search">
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
                <FilterField label="Location" for="filterLocation" :error="filters.form.errors.location">
                    <SearchSelect id="filterLocation" v-model="filters.form.location" :options="locations" empty-label="Any location" />
                </FilterField>
                <FilterField label="Discipline" for="filterDiscipline" :error="filters.form.errors.discipline">
                    <SearchSelect id="filterDiscipline" v-model="filters.form.discipline" :options="disciplines" empty-label="Any discipline" />
                </FilterField>
                <FilterField label="Status" for="filterStatus" :error="filters.form.errors.status">
                    <select id="filterStatus" v-model="filters.form.status" class="form-select">
                        <option value="">Active and inactive</option>
                        <option v-for="status in statuses" :key="status.value" :value="status.value">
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
                :columns="['Provider', 'Locations', 'NPI', w('New :people'), 'Status']"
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
                            <span class="provider-mark" :style="{ '--provider-color': row.color }" aria-hidden="true">{{ row.initials }}</span>
                            <div>
                                <span class="cell-main">{{ row.name }}</span>
                                <span class="cell-sub"
                                    >{{ row.discipline ? disciplineName(row.discipline) : 'No discipline set'
                                    }}<template v-if="row.licenses.length"> · Licensed in {{ row.licenses.map((l) => l.state).join(', ') }}</template></span
                                >
                            </div>
                        </div>
                    </td>
                    <td>
                        <span v-for="location in row.locations" :key="location.ulid" class="chip">{{ location.name }}</span>
                    </td>
                    <td class="text-nowrap">{{ row.npi ?? '—' }}</td>
                    <td>{{ row.new_patient_policy_label }}</td>
                    <td class="text-nowrap">
                        <span class="status" :class="row.is_active ? 'tone-success' : 'tone-secondary'">{{ row.is_active ? 'Active' : 'Inactive' }}</span>
                        <span v-if="row.is_active && !row.is_bookable" class="status tone-warning ms-1">Not bookable</span>
                    </td>
                </template>
            </IndexTable>
        </Card>

        <Modal v-model="isOpen" :title="isNew ? 'New provider' : (editing?.name ?? '')" size="lg">
            <form id="providerForm" class="form-grid" novalidate @submit.prevent="save">
                <FilterField label="First name" for="providerFirst" :error="form.errors.first_name">
                    <input id="providerFirst" v-model="form.first_name" v-autofocus class="form-control" :class="{ 'is-invalid': form.errors.first_name }" maxlength="100" />
                </FilterField>
                <FilterField label="Last name" for="providerLast" :error="form.errors.last_name">
                    <input id="providerLast" v-model="form.last_name" class="form-control" :class="{ 'is-invalid': form.errors.last_name }" maxlength="100" />
                </FilterField>
                <FilterField label="Credential" for="providerCredential" :error="form.errors.credential_suffix">
                    <select id="providerCredential" v-model="form.credential_suffix" class="form-select" :class="{ 'is-invalid': form.errors.credential_suffix }">
                        <option value="">None</option>
                        <option v-for="credential in credentials" :key="credential.value" :value="credential.value">
                            {{ credential.label }}
                        </option>
                    </select>
                </FilterField>
                <FilterField label="Discipline" for="providerDiscipline" :error="form.errors.discipline">
                    <SearchSelect id="providerDiscipline" v-model="form.discipline" :options="disciplines" empty-label="None" :invalid="Boolean(form.errors.discipline)" />
                </FilterField>
                <FilterField label="NPI" for="providerNpi" :error="form.errors.npi">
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
                <FilterField label="Calendar colour" for="providerColor" :error="form.errors.color">
                    <div id="providerColor" class="color-swatches" role="radiogroup" aria-label="Calendar colour">
                        <label v-for="color in colors" :key="color" class="color-swatch" :style="{ '--swatch': color }" :title="color">
                            <input v-model="form.color" type="radio" name="color" :value="color" :aria-label="color" />
                        </label>
                    </div>
                </FilterField>

                <h3 class="form-section-title">Where and whom they see</h3>
                <FilterField label="Locations" for="providerLocations" :error="form.errors.locations" class="is-wide">
                    <div id="providerLocations" class="form-checks">
                        <label v-for="location in locationChoices" :key="location.value" class="form-check">
                            <input v-model="form.locations" class="form-check-input" type="checkbox" :value="location.value" :class="{ 'is-invalid': form.errors.locations }" />
                            <span class="form-check-label">{{ location.label }}<small v-if="!location.is_active" class="text-muted"> (closed)</small></span>
                        </label>
                    </div>
                </FilterField>
                <FilterField :label="w('New :people')" for="providerPolicy" :error="form.errors.new_patient_policy">
                    <select
                        id="providerPolicy"
                        v-model="form.new_patient_policy"
                        class="form-select"
                        :class="{
                            'is-invalid': form.errors.new_patient_policy,
                        }"
                    >
                        <option v-for="policy in policies" :key="policy.value" :value="policy.value">
                            {{ policy.label }}
                        </option>
                    </select>
                </FilterField>
                <FilterField label="Panel size goal (optional)" for="providerPanel" :error="form.errors.target_panel_size">
                    <input
                        id="providerPanel"
                        v-model.number="form.target_panel_size"
                        type="number"
                        min="1"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.target_panel_size }"
                    />
                </FilterField>

                <h3 class="form-section-title">Telehealth and licenses</h3>
                <FilterField label="Video room link (optional)" for="providerVideo" :error="form.errors.telehealth_url" class="is-wide">
                    <input
                        id="providerVideo"
                        v-model="form.telehealth_url"
                        type="url"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.telehealth_url }"
                        placeholder="https://doxy.me/dr-rivera"
                    />
                </FilterField>
                <FilterField label="Licensed in" for="providerLicenses" class="is-wide">
                    <div id="providerLicenses" class="license-list">
                        <div v-for="(license, index) in form.licenses" :key="index" class="license-row" :class="{ 'has-error': form.errors[`licenses.${index}.state`] }">
                            <select v-model="license.state" class="form-select" :aria-label="`License ${index + 1} state`">
                                <option value="" disabled>State</option>
                                <option v-for="(name, code) in states" :key="code" :value="code">{{ name }} ({{ code }})</option>
                            </select>
                            <input v-model="license.license_number" class="form-control" maxlength="50" placeholder="License number" :aria-label="`License ${index + 1} number`" />
                            <DateInput v-model="license.expires_on" placeholder="Expires (MM/DD/YYYY)" />
                            <ActionButton action="delete" size="sm" icon-only subtle :label="`Remove license ${index + 1}`" @click="form.licenses.splice(index, 1)" />
                            <small v-if="form.errors[`licenses.${index}.state`]" class="invalid-feedback d-block">{{ form.errors[`licenses.${index}.state`] }}</small>
                        </div>
                        <ActionButton action="add" size="sm" @click="form.licenses.push({ state: '', license_number: '', expires_on: '' })">Add a state</ActionButton>
                        <small class="text-muted">{{ w('Telehealth :visits are only booked for :people living in these states. Leave empty to skip the check.') }}</small>
                    </div>
                </FilterField>

                <h3 class="form-section-title">On superbills</h3>
                <FilterField label="Taxonomy code (optional)" for="providerTaxonomy" :error="form.errors.taxonomy_code">
                    <input
                        id="providerTaxonomy"
                        v-model="form.taxonomy_code"
                        class="form-control text-uppercase"
                        :class="{ 'is-invalid': form.errors.taxonomy_code }"
                        maxlength="10"
                        placeholder="101YM0800X"
                        autocomplete="off"
                    />
                </FilterField>
                <FilterField label="Supervisor (pre-licensed)" for="providerSupervisor" :error="form.errors.supervisor">
                    <SearchSelect id="providerSupervisor" v-model="form.supervisor" :options="supervisorChoices" empty-label="None" :invalid="Boolean(form.errors.supervisor)" />
                </FilterField>
                <FilterField v-if="form.supervisor" label="Superbills show" for="providerShows" :error="form.errors.superbill_shows">
                    <select id="providerShows" v-model="form.superbill_shows" class="form-select">
                        <option v-for="option in superbillShows" :key="option.value" :value="option.value">{{ option.label }}</option>
                    </select>
                </FilterField>
                <small v-if="form.supervisor" class="text-muted is-wide">Many insurers only pay for a pre-licensed clinician's sessions under their supervisor's NPI and license.</small>

                <label class="form-check form-switch">
                    <input v-model="form.is_bookable" class="form-check-input" type="checkbox" role="switch" />
                    <span class="form-check-label">Bookable by staff and Pulse</span>
                </label>
                <template v-if="!isNew">
                    <label class="form-check form-switch">
                        <input v-model="form.is_active" class="form-check-input" type="checkbox" role="switch" :class="{ 'is-invalid': form.errors.is_active }" />
                        <span class="form-check-label">Active</span>
                    </label>
                    <p v-if="form.errors.is_active" class="invalid-feedback d-block is-wide mt-0">
                        {{ form.errors.is_active }}
                    </p>
                </template>
            </form>

            <template #footer>
                <ActionButton action="cancel" @click="isOpen = false" />
                <ActionButton :action="isNew ? 'add' : 'save'" type="submit" form="providerForm" :disabled="form.processing">{{
                    isNew ? 'Add provider' : 'Save provider'
                }}</ActionButton>
            </template>
        </Modal>
    </AppPage>
</template>
