<script setup>
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import StatCard from '@/components/StatCard.vue';
import { money, num_format } from '@/helpers';
import { Link } from '@inertiajs/vue3';

defineProps({
    mrr_cents: Number,
    stats: Array,
    trials_ending: Array,
    past_due: Array,
    usage: Array,
});
</script>

<template>
    <AppPage title="Platform overview" subtitle="How the business is doing across every clinic." :breadcrumbs="[{ label: 'Overview' }]">
        <template #actions>
            <Link href="/platform/clinics" class="btn btn-primary btn-wave"><i class="ti ti-building-hospital me-1"></i>Clinics</Link>
        </template>

        <div class="row">
            <div class="col-xl-4">
                <Card title="Monthly recurring revenue" subtitle="Paying clinics × seats × plan price" icon="ti ti-currency-dollar" class="mrr-card">
                    <div class="mrr-value">{{ money(mrr_cents) }}</div>
                    <ul class="platform-list mt-2">
                        <li v-for="item in usage" :key="item.label">
                            <span class="platform-list-main text-muted">{{ item.label }} this month</span>
                            <b>{{ num_format(item.value, 0) }}</b>
                        </li>
                    </ul>
                </Card>
            </div>
            <div class="col-xl-8">
                <div class="row">
                    <div v-for="stat in stats" :key="stat.label" class="col-sm-6">
                        <StatCard v-bind="stat" />
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-lg-6">
                <Card title="Trials ending this week" subtitle="Talk to them before the trial ends" icon="ti ti-hourglass">
                    <ul v-if="trials_ending.length" class="platform-list">
                        <li v-for="clinic in trials_ending" :key="clinic.ulid">
                            <div class="platform-list-main">
                                <Link :href="`/platform/clinics/${clinic.ulid}`" class="fw-semibold">{{ clinic.name }}</Link>
                                <div class="text-muted fs-12">{{ clinic.plan }}</div>
                            </div>
                            <span class="badge bg-info-transparent text-info">Ends {{ clinic.date }}</span>
                        </li>
                    </ul>
                    <p v-else class="text-muted mb-0">No trial ends in the next 7 days.</p>
                </Card>
            </div>
            <div class="col-lg-6">
                <Card title="Payments failing" subtitle="Past due: still working while the payment is retried" icon="ti ti-alert-triangle">
                    <ul v-if="past_due.length" class="platform-list">
                        <li v-for="clinic in past_due" :key="clinic.ulid">
                            <div class="platform-list-main">
                                <Link :href="`/platform/clinics/${clinic.ulid}`" class="fw-semibold">{{ clinic.name }}</Link>
                                <div class="text-muted fs-12">{{ clinic.plan }}</div>
                            </div>
                            <span class="badge bg-danger-transparent text-danger">Due since {{ clinic.date }}</span>
                        </li>
                    </ul>
                    <p v-else class="text-muted mb-0">Every paying clinic is up to date.</p>
                </Card>
            </div>
        </div>
    </AppPage>
</template>
