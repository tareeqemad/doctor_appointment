<script setup>
import { focus_first_error } from '@/autofocus';
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import DateInput from '@/components/DateInput.vue';
import KpiTile from '@/components/KpiTile.vue';
import SearchSelect from '@/components/SearchSelect.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import Meter from '@/components/charts/Meter.vue';
import FilterField from '@/components/index/FilterField.vue';
import { money, num_format } from '@/helpers';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    clinic: Object,
    subscription: Object,
    usage: Array,
    plans: Array,
    statuses: Array,
    online_payments: Boolean,
    health: Object,
    setup: Array,
    activity: Object,
    imports: Array,
    staff: Array,
});

/** What this person may change (their platform role); the routes check it too. */
const can = computed(() => usePage().props.platformCan);

/** A password support just issued: on this page once, to read out by phone (never emailed). */
const handedOver = computed(() => usePage().props.flash?.temporary_password);

const staffUrl = (member) => `${url}/staff/${member.id}`;
const resend = (member) => router.post(`${staffUrl(member)}/invitation`, {}, { preserveScroll: true });
const issuePassword = (member) =>
    confirm(`Give ${member.name} a new password for one sign-in? They are signed out everywhere, choose their own at once, and two-step verification stays on.`) &&
    router.post(`${staffUrl(member)}/temporary-password`, {}, { preserveScroll: true });
const setAccess = (member, isActive) =>
    (isActive || confirm(`Turn off ${member.name}'s access to ${props.clinic.name}? Their account and history stay.`)) &&
    router.patch(`${staffUrl(member)}/access`, { is_active: isActive }, { preserveScroll: true });

const setupDone = computed(() => props.setup.filter((step) => step.done).length);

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
    <AppPage :title="clinic.name" :breadcrumbs="[{ label: 'Clinics', url: '/platform/clinics' }]">
        <Card :title="clinic.name" flush>
            <template v-if="can.support" #actions>
                <ActionButton :action="clinic.is_active ? 'suspend' : 'restore'" size="sm" @click="toggleSuspension">{{ clinic.is_active ? 'Suspend clinic' : 'Reactivate clinic' }}</ActionButton>
            </template>
            <p class="card-intro">{{ clinic.locations.join(' · ') || 'No location yet' }} · {{ clinic.timezone }} time · joined {{ clinic.joined_on }}</p>
            <div class="kpi-row is-flat kpi-row-3x2">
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
                <div class="kpi">
                    <div class="kpi-label">Health</div>
                    <div class="kpi-value fs-13 pt-1"><StatusBadge :status="health.health" /></div>
                    <div class="kpi-foot">{{ health.last_sign_in ? `Last sign-in ${health.last_sign_in}` : 'Nobody has signed in yet' }}</div>
                </div>
                <div class="kpi">
                    <div class="kpi-label">Texting</div>
                    <div class="kpi-value fs-13 pt-1">
                        <StatusBadge v-if="health.texting" :status="health.texting" />
                        <span v-else class="text-muted">Not connected</span>
                    </div>
                    <div class="kpi-foot">{{ health.texting_paused_reason ?? (health.texting ? 'Their own Twilio account' : 'Clients get email or a call') }}</div>
                </div>
                <KpiTile label="Staff accounts" :value="clinic.staff_count" hint="Active sign-ins" />
            </div>
        </Card>

        <div class="row g-3 mb-3">
            <div class="col-xl-5">
                <Card title="Setup" class="settings-setup">
                    <template #actions
                        ><span class="settings-setup-count">{{ setupDone }} of {{ setup.length }} done</span></template
                    >
                    <div class="settings-setup-bar" role="progressbar" :aria-valuenow="setupDone" aria-valuemin="0" :aria-valuemax="setup.length">
                        <span :style="{ width: `${(setupDone / setup.length) * 100}%` }"></span>
                    </div>
                    <ol>
                        <li v-for="step in setup" :key="step.label" :class="{ 'is-done': step.done }">
                            <i class="ti" :class="step.done ? 'ti-circle-check' : 'ti-circle-dashed'" aria-hidden="true"></i>
                            <span>{{ step.label }}</span>
                        </li>
                    </ol>
                </Card>
            </div>
            <div class="col-xl-7">
                <Card title="Use of Vistora" flush>
                    <div class="kpi-row is-flat">
                        <KpiTile label="Clients on file" :value="num_format(activity.clients, 0)" />
                        <KpiTile label="Sessions booked" :value="num_format(activity.booked_last_30_days, 0)" hint="Last 30 days" />
                        <KpiTile label="Sessions ahead" :value="num_format(activity.ahead, 0)" />
                    </div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Import from an old system</th>
                                <th>When</th>
                                <th class="num">Brought over</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in imports" :key="item.id">
                                <td>
                                    <span class="cell-main">{{ item.what }}</span>
                                    <span class="cell-sub">From {{ item.from }}</span>
                                </td>
                                <td class="text-nowrap">{{ item.when }}</td>
                                <td class="num">
                                    {{ num_format(item.counts.imported ?? 0, 0) }}
                                    <span v-if="item.counts.failed" class="cell-sub">{{ num_format(item.counts.failed, 0) }} not</span>
                                </td>
                                <td>
                                    <StatusBadge :status="item.status" />
                                    <span v-if="item.is_stuck" class="cell-sub is-warning">Stuck: check the queue worker</span>
                                </td>
                            </tr>
                            <tr v-if="!imports.length" class="index-empty-row">
                                <td colspan="4"><div class="index-empty"><p>Nothing imported yet.</p></div></td>
                            </tr>
                        </tbody>
                    </table>
                </Card>
            </div>
        </div>

        <Card title="Staff" class="mb-3" flush>
            <p v-if="handedOver" class="form-note is-warning m-3" role="alert">
                <i class="ti ti-key" aria-hidden="true"></i>
                {{ handedOver.name }}'s password for one sign-in: <code class="fs-14 user-select-all">{{ handedOver.password }}</code>. Read it to them by phone; it isn't shown again.
            </p>
            <div class="data-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Person</th>
                            <th>Role</th>
                            <th>Last sign-in</th>
                            <th v-if="can.support"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="member in staff" :key="member.id" :class="{ 'text-muted': !member.is_active }">
                            <td>
                                <span class="cell-main">{{ member.name }}</span>
                                <span class="cell-sub">{{ member.email }}</span>
                            </td>
                            <td>
                                <span class="cell-main">{{ member.roles }}</span>
                                <span v-if="!member.is_active" class="cell-sub">Access off</span>
                                <span v-else-if="!member.has_two_factor" class="cell-sub">No two-step verification</span>
                            </td>
                            <td>{{ member.last_sign_in ?? 'Never' }}</td>
                            <td v-if="can.support" class="text-end text-nowrap">
                                <template v-if="member.is_active">
                                    <ActionButton v-if="!member.last_sign_in" action="send" size="sm" subtle @click="resend(member)">Send invitation again</ActionButton>
                                    <ActionButton v-if="!member.is_platform_staff" action="renew" size="sm" subtle @click="issuePassword(member)">Password for one sign-in</ActionButton>
                                    <ActionButton action="disable" size="sm" subtle @click="setAccess(member, false)">Turn off</ActionButton>
                                </template>
                                <ActionButton v-else action="restore" size="sm" subtle @click="setAccess(member, true)">Turn back on</ActionButton>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>

        <div class="row g-3">
            <div class="col-xl-7">
                <Card title="Subscription">
                    <!-- billing changes it; everyone else reads it -->
                    <form class="form-grid" novalidate :inert="!can.billing" @submit.prevent="save">
                        <p v-if="!can.billing" class="form-note is-wide"><i class="ti ti-lock" aria-hidden="true"></i> Only billing staff change a subscription.</p>
                        <p class="form-note is-wide">
                            <i class="ti ti-info-circle" aria-hidden="true"></i>
                            {{ online_payments ? 'Paid by card through Stripe; changes here apply from the next renewal.' : 'Online payments are off: the clinic stays on its trial until you change it here.' }}
                        </p>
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
                            <DateInput id="subRenews" v-model="form.current_period_ends_on" min-date="today" />
                        </FilterField>
                        <FilterField v-if="form.status === 'trialing'" label="Trial ends on" for="subTrial" :error="form.errors.trial_ends_on">
                            <DateInput id="subTrial" v-model="form.trial_ends_on" min-date="today" />
                        </FilterField>
                        <FilterField v-if="form.status === 'cancelled'" label="Why did they cancel?" for="subReason" :error="form.errors.cancellation_reason" class="is-wide">
                            <input id="subReason" v-model="form.cancellation_reason" class="form-control" :class="{ 'is-invalid': form.errors.cancellation_reason }" maxlength="300" />
                        </FilterField>
                    </form>

                    <template #footer>
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <span class="text-muted me-auto">At this plan and seats: <b>{{ money(monthlyPrice) }}</b> a month</span>
                            <ActionButton v-if="can.billing" action="save" :disabled="form.processing || !form.isDirty" @click="save">Save changes</ActionButton>
                        </div>
                    </template>
                </Card>
            </div>

            <div class="col-xl-5">
                <Card title="Usage per month" flush>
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
