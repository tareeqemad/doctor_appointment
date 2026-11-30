<script setup>
import { focus_first_error } from '@/autofocus';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import StatusBadge from '@/components/StatusBadge.vue';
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
    figures: Array,
});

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
    <AppPage title="Clinics" subtitle="Every clinic on the platform, its plan and its subscription." :breadcrumbs="[{ label: 'Clinics' }]">
        <template #actions>
            <button type="button" class="btn btn-primary btn-wave" @click="isCreating = true"><i class="ti ti-plus me-1"></i>New clinic</button>
        </template>

        <Card title="All clinics" icon="ti ti-building-hospital">
            <IndexFilters :filters="filters">
                <FilterField label="Search" for="filterSearch" :error="filters.form.errors.search">
                    <input
                        id="filterSearch"
                        v-model="filters.form.search"
                        v-autofocus
                        type="search"
                        class="form-control"
                        :class="{ 'is-invalid': filters.form.errors.search }"
                        placeholder="Clinic name"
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
                    <select id="filterPlan" v-model="filters.form.plan" class="form-select">
                        <option value="">Any plan</option>
                        <option v-for="plan in plans" :key="plan.value" :value="plan.value">{{ plan.label }}</option>
                    </select>
                </FilterField>
            </IndexFilters>

            <hr class="index-rule" />

            <IndexFigures :items="figures" />

            <IndexTable
                :key="JSON.stringify($props.filters)"
                data="clinics"
                :rows="clinics.data"
                :total="total"
                noun="clinic"
                :columns="['Clinic', 'Plan', 'Status', 'Providers / seats', 'Monthly', 'Joined']"
                :filtered="hasFilters"
                empty-icon="ti ti-building-hospital"
                empty-message="No clinics yet. Sign the first one up with New clinic."
                clickable
                @clear="filters.clear"
                @row-click="open"
            >
                <template #row="{ row }">
                    <td>
                        <div class="fw-semibold">{{ row.name }}</div>
                        <span v-if="!row.is_active" class="badge bg-danger-transparent text-danger">Suspended</span>
                    </td>
                    <td>{{ row.plan ?? '—' }}</td>
                    <td>
                        <StatusBadge v-if="row.status" :status="row.status" />
                        <div v-if="row.trial_ends_on" class="text-muted fs-12">until {{ row.trial_ends_on }}</div>
                    </td>
                    <td :class="{ 'text-danger fw-semibold': row.provider_seats && row.active_providers > row.provider_seats }">
                        {{ row.active_providers }} / {{ row.provider_seats ?? '—' }}
                    </td>
                    <td>{{ money(row.monthly_revenue_cents) }}</td>
                    <td class="text-muted">{{ row.joined_on }}</td>
                </template>
            </IndexTable>
        </Card>

        <Modal v-model="isCreating" title="New clinic" subtitle="Starts on a free trial; the admin gets an email to set a password." icon="ti ti-building-hospital" size="lg" @closed="forgetDraft">
            <form id="newClinicForm" class="form-grid" novalidate @submit.prevent="create">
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

                <h3 class="form-section-title">Clinic admin</h3>
                <FilterField label="Full name" for="adminName" :error="form.errors.admin_name">
                    <input id="adminName" v-model="form.admin_name" class="form-control" :class="{ 'is-invalid': form.errors.admin_name }" autocomplete="off" />
                </FilterField>
                <FilterField label="Work email" for="adminEmail" :error="form.errors.admin_email">
                    <input id="adminEmail" v-model="form.admin_email" type="email" class="form-control" :class="{ 'is-invalid': form.errors.admin_email }" autocomplete="off" />
                </FilterField>

                <h3 class="form-section-title">Subscription</h3>
                <FilterField label="Plan" for="clinicPlan" :error="form.errors.plan_id">
                    <select id="clinicPlan" v-model="form.plan_id" class="form-select" :class="{ 'is-invalid': form.errors.plan_id }">
                        <option v-for="plan in plans" :key="plan.value" :value="plan.value">{{ plan.label }} · {{ money(plan.price_cents) }} per provider</option>
                    </select>
                </FilterField>
                <FilterField label="Provider seats" for="clinicSeats" :error="form.errors.provider_seats">
                    <input id="clinicSeats" v-model.number="form.provider_seats" type="number" min="1" max="500" class="form-control" :class="{ 'is-invalid': form.errors.provider_seats }" />
                </FilterField>
                <p class="is-wide text-muted mb-0">After the trial: <b>{{ money(monthlyPrice) }}</b> per month.</p>
            </form>

            <template #footer>
                <button type="button" class="btn btn-light" @click="isCreating = false">Cancel</button>
                <button type="submit" form="newClinicForm" class="btn btn-primary" :disabled="form.processing">
                    <i class="ti ti-check me-1"></i>Create clinic
                </button>
            </template>
        </Modal>
    </AppPage>
</template>
