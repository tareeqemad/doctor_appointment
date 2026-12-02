<script setup>
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import KpiTile from '@/components/KpiTile.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import BarList from '@/components/charts/BarList.vue';
import ColumnChart from '@/components/charts/ColumnChart.vue';
import { money, num_format } from '@/helpers';
import { router } from '@inertiajs/vue3';

defineProps({
    mrr_cents: Number,
    paying_count: Number,
    revenue_by_plan: Array,
    kpis: Array,
    attention: Array,
    usage: Object,
    revenue_by_month: Object,
    margins: Object,
});

const today = new Date().toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric' });
const wholeDollars = (cents) => money(cents, { whole: true });
const count = (value) => num_format(value, 0);
const open = (row) => router.visit(`/platform/clinics/${row.ulid}`);
</script>

<template>
    <AppPage title="Overview" :subtitle="today" trail>
        <div class="row g-3 mb-3">
            <div class="col-xl-5">
                <Card title="Monthly recurring revenue" class="h-100 mb-0">
                    <div class="hero-figure">{{ wholeDollars(mrr_cents) }}</div>
                    <p class="text-muted mb-3">
                        {{ wholeDollars(mrr_cents * 12) }} a year · from {{ paying_count }} paying {{ paying_count === 1 ? 'clinic' : 'clinics' }}
                    </p>
                    <BarList :items="revenue_by_plan.map((plan) => ({ ...plan, display: wholeDollars(plan.value) }))" />
                </Card>
            </div>
            <div class="col-xl-7">
                <div class="kpi-row kpi-row-2x2 h-100 mb-0">
                    <KpiTile v-for="kpi in kpis" :key="kpi.label" v-bind="kpi" />
                </div>
            </div>
        </div>

        <Card title="Recurring revenue at the end of each month" class="mb-3">
            <ColumnChart :labels="revenue_by_month.months" :series="[{ name: 'Recurring revenue', values: revenue_by_month.values }]" title="Recurring revenue at the end of each month, this month to date" :format="wholeDollars" />
        </Card>

        <Card title="Needs attention: trials ending this week, payments failing, imports stuck" flush>
            <div class="data-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Clinic</th>
                            <th>Status</th>
                            <th>Why</th>
                            <th class="num">Monthly at stake</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in attention" :key="`${row.ulid}:${row.reason}`" class="is-clickable" tabindex="0" @click="open(row)" @keydown.enter="open(row)">
                            <td>
                                <span class="cell-main">{{ row.name }}</span>
                                <span class="cell-sub">{{ row.plan }}</span>
                            </td>
                            <td><StatusBadge :status="row.status" /></td>
                            <td>{{ row.reason }}</td>
                            <td class="num">{{ wholeDollars(row.monthly_cents) }}</td>
                        </tr>
                        <tr v-if="!attention.length" class="index-empty-row">
                            <td colspan="4">
                                <div class="index-empty">
                                    <span class="index-empty-icon"><i class="ti ti-circle-check" aria-hidden="true"></i></span>
                                    <p>Nothing needs attention. No trial ends this week, every payment is up to date and no import is stuck.</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>

        <Card title="This month: what each clinic pays, and what its use costs" class="mb-3" flush>
            <p v-if="!margins.costs_known" class="form-note m-3">
                <i class="ti ti-info-circle" aria-hidden="true"></i> Set what Vistora pays per AI minute and per text (COST_AI_MINUTE_CENTS, COST_SMS_SEGMENT_CENTS) to see the cost and what's left.
            </p>
            <div class="data-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Clinic</th>
                            <th class="num">Pays</th>
                            <template v-if="margins.costs_known">
                                <th class="num">Use costs</th>
                                <th class="num">Left</th>
                            </template>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in margins.clinics" :key="row.ulid" class="is-clickable" tabindex="0" @click="open(row)" @keydown.enter="open(row)">
                            <td>{{ row.name }}</td>
                            <td class="num">{{ wholeDollars(row.revenue_cents) }}</td>
                            <template v-if="margins.costs_known">
                                <td class="num">{{ money(row.cost_cents) }}</td>
                                <td class="num" :class="{ 'text-danger': row.margin_cents < 0 }">{{ money(row.margin_cents) }}</td>
                            </template>
                        </tr>
                        <tr v-if="!margins.clinics.length" class="index-empty-row">
                            <td :colspan="margins.costs_known ? 4 : 2"><div class="index-empty"><p>No clinic pays or uses anything yet this month.</p></div></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>

        <div class="row g-3">
            <div class="col-lg-6">
                <Card title="AI call minutes per month" class="mb-0">
                    <ColumnChart :labels="usage.months" :series="[usage.series.ai_minutes]" title="AI call minutes per month, all clinics" :format="count" />
                </Card>
            </div>
            <div class="col-lg-6">
                <Card title="Text messages per month" class="mb-0">
                    <ColumnChart :labels="usage.months" :series="[usage.series.sms_segments]" title="Text messages per month, all clinics" :format="count" />
                </Card>
            </div>
        </div>
    </AppPage>
</template>
