<script setup>
import { focus_first_error } from '@/autofocus';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import StatusBadge from '@/components/StatusBadge.vue';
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
    <AppPage :title="clinic.name" subtitle="Business details only: patient data is never shown here." :breadcrumbs="[{ label: 'Clinics', url: '/platform/clinics' }, { label: clinic.name }]">
        <template #actions>
            <button type="button" class="btn" :class="clinic.is_active ? 'btn-danger-light' : 'btn-success'" @click="toggleSuspension">
                <i class="ti me-1" :class="clinic.is_active ? 'ti-player-pause' : 'ti-player-play'"></i>
                {{ clinic.is_active ? 'Suspend clinic' : 'Reactivate clinic' }}
            </button>
        </template>

        <div class="row">
            <div class="col-xl-4">
                <Card title="Clinic" icon="ti ti-building-hospital">
                    <dl class="detail-list">
                        <dt>Status</dt>
                        <dd>
                            <span v-if="!clinic.is_active" class="badge bg-danger-transparent text-danger">Suspended</span>
                            <StatusBadge v-else-if="clinic.status" :status="clinic.status" />
                            <span v-else>No subscription</span>
                        </dd>
                        <dt>Plan</dt>
                        <dd>{{ clinic.plan ?? '—' }}</dd>
                        <dt>Monthly</dt>
                        <dd>{{ money(clinic.monthly_revenue_cents) }}</dd>
                        <dt>Providers</dt>
                        <dd :class="{ 'text-danger': clinic.provider_seats && clinic.active_providers > clinic.provider_seats }">
                            {{ clinic.active_providers }} active of {{ clinic.provider_seats ?? '—' }} seats
                        </dd>
                        <dt>Staff accounts</dt>
                        <dd>{{ clinic.staff_count }}</dd>
                        <dt>Locations</dt>
                        <dd>{{ clinic.locations.join(', ') || '—' }}</dd>
                        <dt>Time zone</dt>
                        <dd>{{ clinic.timezone }}</dd>
                        <dt>Joined</dt>
                        <dd>{{ clinic.joined_on }}</dd>
                    </dl>
                </Card>

                <Card title="Usage" subtitle="Metered each month" icon="ti ti-activity" flush>
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <th>Month</th>
                                <th class="text-end">AI minutes</th>
                                <th class="text-end">SMS</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in usage" :key="row.month">
                                <td>{{ row.month }}</td>
                                <td class="text-end">{{ num_format(row.values.ai_minutes, 0) }}</td>
                                <td class="text-end">{{ num_format(row.values.sms_segments, 0) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </Card>
            </div>

            <div class="col-xl-8">
                <Card title="Subscription" subtitle="Changed by hand until Stripe Billing is connected" icon="ti ti-receipt-2">
                    <form class="form-grid" novalidate @submit.prevent="save">
                        <FilterField label="Plan" for="subPlan" :error="form.errors.plan_id">
                            <select id="subPlan" v-model="form.plan_id" v-autofocus class="form-select" :class="{ 'is-invalid': form.errors.plan_id }">
                                <option v-for="plan in plans" :key="plan.value" :value="plan.value">{{ plan.label }} · {{ money(plan.price_cents) }} per provider</option>
                            </select>
                        </FilterField>
                        <FilterField label="Status" for="subStatus" :error="form.errors.status">
                            <select id="subStatus" v-model="form.status" class="form-select" :class="{ 'is-invalid': form.errors.status }">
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

                        <div class="is-wide d-flex align-items-center gap-3">
                            <span class="text-muted me-auto">Monthly at this plan and seats: <b>{{ money(monthlyPrice) }}</b></span>
                            <button type="submit" class="btn btn-primary" :disabled="form.processing || !form.isDirty">
                                <i class="ti ti-check me-1"></i>Save subscription
                            </button>
                        </div>
                    </form>
                </Card>
            </div>
        </div>
    </AppPage>
</template>
