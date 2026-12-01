<script setup>
import { focus_first_error } from '@/autofocus';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import KpiTile from '@/components/KpiTile.vue';
import SearchSelect from '@/components/SearchSelect.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import Meter from '@/components/charts/Meter.vue';
import FilterField from '@/components/index/FilterField.vue';
import { money, num_format } from '@/helpers';
import { router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    clinic: Object,
    subscription: Object,
    usage: Array,
    plans: Array,
    statuses: Array,
    online_payments: Boolean,
});

const url = `/platform/clinics/${props.clinic.ulid}`;

const form = useForm({
    plan_id: props.subscription?.plan_id ?? props.plans[0]?.value ?? '',
    status: props.subscription?.status ?? 'active',
    provider_seats: props.subscription?.provider_seats ?? 1,
    trial_ends_on: props.subscription?.trial_ends_on ?? '',
    current_period_ends_on: props.subscription?.current_period_ends_on ?? '',
    cancellation_reason: props.subscription?.cancellation_reason ?? '',
});

const monthlyPrice = computed(() => {
    const plan = props.plans.find((p) => p.value === form.plan_id);
    return plan ? plan.price_cents * (Number(form.provider_seats) || 0) : 0;
});

const save = () => form.put(`${url}/subscription`, { preserveScroll: true, onError: () => focus_first_error() });

function toggleSuspension() {
    const suspend = props.clinic.is_active;
    const question = suspend
        ? `Suspend ${props.clinic.name}? Its staff can no longer sign in until you reactivate it. No data is deleted.`
        : `Reactivate ${props.clinic.name}?`;

    if (confirm(question)) {
        router.patch(`${url}/status`, { is_active: !suspend }, { preserveScroll: true });
    }
}
</script>

<template>
    <AppPage
        :title="clinic.name"
        :subtitle="`${clinic.locations.join(' · ') || 'No location yet'} · ${clinic.timezone} time · joined ${clinic.joined_on}`"
        :breadcrumbs="[{ label: 'Clinics', url: '/platform/clinics' }, { label: clinic.name }]"
    >
        <template #actions>
            <button type="button" class="btn" :class="clinic.is_active ? 'btn-danger-light' : 'btn-primary'" @click="toggleSuspension">
                <i class="ti" :class="clinic.is_active ? 'ti-player-pause' : 'ti-player-play'" aria-hidden="true"></i>
                {{ clinic.is_active ? 'Suspend clinic' : 'Reactivate clinic' }}
            </button>
        </template>

        <div class="kpi-row">
            <div class="kpi">
                <div class="kpi-label">Status</div>
                <div class="kpi-value fs-13 pt-1">
                    <span v-if="!clinic.is_active" class="status tone-danger">Suspended</span>
                    <StatusBadge v-else-if="clinic.status" :status="clinic.status" />
                    <span v-else class="text-muted">No subscription</span>
                </div>
                <div class="kpi-foot">{{ clinic.trial_ends_on ? `Trial until ${clinic.trial_ends_on}` : clinic.plan ? `${clinic.plan} plan` : '' }}</div>
            </div>
            <KpiTile label="Monthly revenue" :value="money(clinic.monthly_revenue_cents, { whole: true })" :hint="clinic.status?.value === 'trialing' ? 'Free during the trial' : 'At current seats'" />
            <div class="kpi">
                <div class="kpi-label">Providers</div>
                <div class="kpi-value">{{ clinic.active_providers }}</div>
                <div class="kpi-foot"><Meter :used="clinic.active_providers" :limit="clinic.provider_seats" label="seats used" /></div>
            </div>
            <KpiTile label="Staff accounts" :value="clinic.staff_count" hint="Active sign-ins" />
        </div>

        <div class="row g-3">
            <div class="col-xl-7">
                <Card
                    title="Subscription"
                    :subtitle="online_payments ? 'Paid by card through Stripe; changes here apply from the next renewal' : 'Online payments are off: the clinic stays on its trial until you change it here'"
                >
                    <form class="form-grid" novalidate @submit.prevent="save">
                        <FilterField label="Plan" for="subPlan" :error="form.errors.plan_id">
                            <SearchSelect id="subPlan" v-model="form.plan_id" :options="plans" :invalid="Boolean(form.errors.plan_id)" />
                        </FilterField>
                        <FilterField label="Status" for="subStatus" :error="form.errors.status">
                            <select id="subStatus" v-model="form.status" v-autofocus class="form-select" :class="{ 'is-invalid': form.errors.status }">
                                <option v-for="status in statuses" :key="status.value" :value="status.value">{{ status.label }}</option>
                            </select>
                        </FilterField>
                        <FilterField label="Provider seats" for="subSeats" :error="form.errors.provider_seats">
                            <input id="subSeats" v-model.number="form.provider_seats" type="number" min="1" max="500" class="form-control" :class="{ 'is-invalid': form.errors.provider_seats }" />
                        </FilterField>
                        <FilterField label="Renews on" for="subRenews" :error="form.errors.current_period_ends_on">
                            <input id="subRenews" v-model="form.current_period_ends_on" type="date" class="form-control" :class="{ 'is-invalid': form.errors.current_period_ends_on }" />
                        </FilterField>
                        <FilterField v-if="form.status === 'trialing'" label="Trial ends on" for="subTrial" :error="form.errors.trial_ends_on">
                            <input id="subTrial" v-model="form.trial_ends_on" type="date" class="form-control" :class="{ 'is-invalid': form.errors.trial_ends_on }" />
                        </FilterField>
                        <FilterField v-if="form.status === 'canceled'" label="Why did they cancel?" for="subReason" :error="form.errors.cancellation_reason" class="is-wide">
                            <input id="subReason" v-model="form.cancellation_reason" class="form-control" :class="{ 'is-invalid': form.errors.cancellation_reason }" maxlength="300" />
                        </FilterField>
                    </form>

                    <template #footer>
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <span class="text-muted me-auto">At this plan and seats: <b>{{ money(monthlyPrice) }}</b> a month</span>
                            <button type="button" class="btn btn-primary" :disabled="form.processing || !form.isDirty" @click="save">Save changes</button>
                        </div>
                    </template>
                </Card>
            </div>

            <div class="col-xl-5">
                <Card title="Usage" subtitle="Metered per month" flush>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Month</th>
                                <th class="num">AI call minutes</th>
                                <th class="num">Text messages</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in usage" :key="row.month">
                                <td>{{ row.month }}</td>
                                <td class="num">{{ num_format(row.values.ai_minutes, 0) }}</td>
                                <td class="num">{{ num_format(row.values.sms_segments, 0) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </Card>
            </div>
        </div>
    </AppPage>
</template>
