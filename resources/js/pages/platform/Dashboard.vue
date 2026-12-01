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
});

const today = new Date().toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric' });
const wholeDollars = (cents) => money(cents, { whole: true });
const count = (value) => num_format(value, 0);
const open = (row) => router.visit(`/platform/clinics/${row.ulid}`);
</script>

<template>
    <AppPage title="Overview" :subtitle="today">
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

        <Card title="Needs attention" subtitle="Trials ending this week and payments failing" flush>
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
                        <tr v-for="row in attention" :key="row.ulid" class="is-clickable" tabindex="0" @click="open(row)" @keydown.enter="open(row)">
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
                                    <p>Nothing needs attention. No trial ends this week and every payment is up to date.</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>

        <div class="row g-3">
            <div class="col-lg-6">
                <Card title="AI call minutes" subtitle="All clinics, per month" class="mb-0">
                    <ColumnChart :labels="usage.months" :series="[usage.series.ai_minutes]" title="AI call minutes per month, all clinics" :format="count" />
                </Card>
            </div>
            <div class="col-lg-6">
                <Card title="Text messages" subtitle="All clinics, per month" class="mb-0">
                    <ColumnChart :labels="usage.months" :series="[usage.series.sms_segments]" title="Text messages per month, all clinics" :format="count" />
                </Card>
            </div>
        </div>
    </AppPage>
</template>
