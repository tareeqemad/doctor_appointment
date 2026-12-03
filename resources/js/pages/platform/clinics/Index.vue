<script setup>
import { focus_first_error } from '@/autofocus';
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import SearchSelect from '@/components/SearchSelect.vue';
import Meter from '@/components/charts/Meter.vue';
import FilterField from '@/components/index/FilterField.vue';
import IndexFigures from '@/components/index/IndexFigures.vue';
import IndexFilters from '@/components/index/IndexFilters.vue';
import IndexTable from '@/components/index/IndexTable.vue';
import { useIndexFilters } from '@/composables/useIndexFilters';
import { money } from '@/helpers';
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    clinics: Object,
    total: Number,
    filters: [Object, Array],
    statuses: Array,
    plans: Array,
    timezones: Object,
    specialties: Array,
    figures: Array,
});

/** The filter lists plans by name only; the sign-up form also shows each price. */
const planNames = computed(() => props.plans.map(({ value, label }) => ({ value, label })));

const filters = useIndexFilters('/platform/clinics/filter', props.filters, ['search', 'status', 'plan']);
const hasFilters = computed(() => Object.keys(props.filters).length > 0);

const isCreating = ref(false);
const blankClinic = () => ({
    name: '',
    timezone: 'America/New_York',
    location_name: 'Main office',
    admin_name: '',
    admin_email: '',
    plan_id: props.plans[0]?.value ?? '',
    provider_seats: 1,
    specialties: ['behavioral_health'],
});
const form = useForm(blankClinic());

const monthlyPrice = computed(() => {
    const plan = props.plans.find((p) => p.value === form.plan_id);
    return plan ? plan.price_cents * (Number(form.provider_seats) || 0) : 0;
});

const create = () => form.post('/platform/clinics', { onError: () => focus_first_error() });
const forgetDraft = () => {
    form.defaults(blankClinic());
    form.reset();
    form.clearErrors();
};
const open = (clinic) => router.visit(`/platform/clinics/${clinic.ulid}`);
</script>

<template>
    <AppPage title="Clinics">
        <Card class="index-card" title="Clinics" flush>
            <template #actions>
                <ActionButton v-if="$page.props.platformCan.support" action="add" @click="isCreating = true">New clinic</ActionButton>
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
                        placeholder="Search clinics"
                        autocomplete="off"
                    />
                </FilterField>
                <FilterField label="Status" for="filterStatus" :error="filters.form.errors.status">
                    <select id="filterStatus" v-model="filters.form.status" class="form-select">
                        <option value="">Any status</option>
                        <option v-for="status in statuses" :key="status.value" :value="status.value">{{ status.label }}</option>
                    </select>
                </FilterField>
                <FilterField label="Plan" for="filterPlan" :error="filters.form.errors.plan">
                    <SearchSelect id="filterPlan" v-model="filters.form.plan" :options="planNames" empty-label="Any plan" />
                </FilterField>
            </IndexFilters>

            <IndexFigures :items="figures" />

            <IndexTable
                :key="JSON.stringify($props.filters)"
                data="clinics"
                :rows="clinics.data"
                :total="total"
                noun="clinic"
                :columns="['Clinic', 'Health', 'Texting', 'Plan', 'Status', 'Providers', { label: 'Monthly', numeric: true }, 'Last active']"
                :filtered="hasFilters"
                empty-icon="ti ti-building-hospital"
                empty-message="No clinics yet. Sign the first one up with New clinic."
                clickable
                @clear="filters.clear"
                @row-click="open"
            >
                <template #row="{ row }">
                    <td>
                        <span class="cell-main">{{ row.name }}</span>
                        <span v-if="!row.is_active" class="cell-sub text-danger">Suspended: staff can't sign in</span>
                        <span v-else-if="row.trial_ends_on" class="cell-sub">Trial until {{ row.trial_ends_on }}</span>
                    </td>
                    <td>
                        <StatusBadge :status="row.health" />
                        <span v-if="row.setup.done < row.setup.of" class="cell-sub">Setup {{ row.setup.done }} of {{ row.setup.of }}</span>
                    </td>
                    <td>
                        <StatusBadge v-if="row.texting" :status="row.texting" />
                        <span v-else class="text-muted">Not connected</span>
                    </td>
                    <td>{{ row.plan ?? '—' }}</td>
                    <td><StatusBadge v-if="row.status" :status="row.status" /></td>
                    <td><Meter :used="row.active_providers" :limit="row.provider_seats" label="seats" /></td>
                    <td class="num">{{ money(row.monthly_revenue_cents, { whole: true }) }}</td>
                    <td>
                        <span class="cell-main">{{ row.last_sign_in ?? 'Never signed in' }}</span>
                        <span class="cell-sub">Joined {{ row.joined_on }}</span>
                    </td>
                </template>
            </IndexTable>
        </Card>

        <Modal v-model="isCreating" title="New clinic" size="lg" @closed="forgetDraft">
            <form id="newClinicForm" class="form-grid" novalidate @submit.prevent="create">
                <p class="form-note is-wide">The clinic starts on a free trial. The admin gets an email to set a password.</p>
                <h3 class="form-section-title">Clinic</h3>
                <FilterField label="Clinic name" for="clinicName" :error="form.errors.name" class="is-wide">
                    <input id="clinicName" v-model="form.name" v-autofocus class="form-control" :class="{ 'is-invalid': form.errors.name }" maxlength="150" />
                </FilterField>
                <FilterField label="First location" for="clinicLocation" :error="form.errors.location_name">
                    <input id="clinicLocation" v-model="form.location_name" class="form-control" :class="{ 'is-invalid': form.errors.location_name }" maxlength="150" />
                </FilterField>
                <FilterField label="Time zone" for="clinicTimezone" :error="form.errors.timezone">
                    <select id="clinicTimezone" v-model="form.timezone" class="form-select" :class="{ 'is-invalid': form.errors.timezone }">
                        <option v-for="(label, zone) in timezones" :key="zone" :value="zone">{{ label }}</option>
                    </select>
                </FilterField>

                <FilterField label="Specialties" for="clinicSpecialties" :error="form.errors.specialties" class="is-wide">
                    <div id="clinicSpecialties" class="d-flex flex-wrap gap-3">
                        <label v-for="specialty in specialties" :key="specialty.value" class="form-check mb-0">
                            <input v-model="form.specialties" type="checkbox" class="form-check-input" :value="specialty.value" />
                            <span class="form-check-label">{{ specialty.label }}</span>
                        </label>
                    </div>
                </FilterField>

                <h3 class="form-section-title">Clinic admin</h3>
                <FilterField label="Full name" for="adminName" :error="form.errors.admin_name">
                    <input id="adminName" v-model="form.admin_name" class="form-control" :class="{ 'is-invalid': form.errors.admin_name }" autocomplete="off" />
                </FilterField>
                <FilterField label="Work email" for="adminEmail" :error="form.errors.admin_email">
                    <input id="adminEmail" v-model="form.admin_email" type="email" class="form-control" :class="{ 'is-invalid': form.errors.admin_email }" autocomplete="off" />
                </FilterField>

                <h3 class="form-section-title">Subscription</h3>
                <FilterField label="Plan" for="clinicPlan" :error="form.errors.plan_id">
                    <SearchSelect id="clinicPlan" v-model="form.plan_id" :options="plans" :invalid="Boolean(form.errors.plan_id)" />
                </FilterField>
                <FilterField label="Provider seats" for="clinicSeats" :error="form.errors.provider_seats">
                    <input id="clinicSeats" v-model.number="form.provider_seats" type="number" min="1" max="500" class="form-control" :class="{ 'is-invalid': form.errors.provider_seats }" />
                </FilterField>
                <p class="is-wide text-muted mb-0">After the trial: <b>{{ money(monthlyPrice) }}</b> per month.</p>
            </form>

            <template #footer>
                <ActionButton action="cancel" @click="isCreating = false" />
                <ActionButton action="add" type="submit" form="newClinicForm" :disabled="form.processing">Create clinic</ActionButton>
            </template>
        </Modal>
    </AppPage>
</template>
