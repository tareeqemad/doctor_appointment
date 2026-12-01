<script setup>
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import KpiTile from '@/components/KpiTile.vue';
import PatientCell from '@/components/PatientCell.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import ColumnChart from '@/components/charts/ColumnChart.vue';
import { computed, ref } from 'vue';

const props = defineProps({
    today: String,
    kpis: Array,
    visits: Object,
    schedule: Array,
    pulse_bookings: Array,
});

/** Today's schedule can be narrowed to one provider (in the page, no reload). */
const provider = ref('');
const providers = computed(() => [...new Set(props.schedule.map((row) => row.provider))]);
const rows = computed(() => (provider.value ? props.schedule.filter((row) => row.provider === provider.value) : props.schedule));
</script>

<template>
    <AppPage title="Dashboard" :subtitle="today">
        <div class="kpi-row">
            <KpiTile v-for="kpi in kpis" :key="kpi.label" v-bind="kpi" />
        </div>

        <div class="row g-3 mb-3">
            <div class="col-xl-8">
                <Card title="Visits per day" subtitle="Two weeks back, one week ahead" class="mb-0">
                    <ColumnChart :labels="visits.labels" :series="visits.series" title="Visits per weekday, booked by staff and by Pulse" :height="280" />
                </Card>
            </div>
            <div class="col-xl-4">
                <Card title="Coming up, booked by Pulse" subtitle="The AI agent's next visits" class="mb-0" flush>
                    <ul class="activity-feed">
                        <li v-for="booking in pulse_bookings" :key="`${booking.when}${booking.patient}`">
                            <span class="activity-icon" :class="booking.needs_approval ? 'tone-warning' : 'tone-primary'">
                                <i class="ti" :class="booking.needs_approval ? 'ti-hourglass' : 'ti-calendar-event'" aria-hidden="true"></i>
                            </span>
                            <div class="min-w-0">
                                <div class="cell-main">{{ booking.patient }}</div>
                                <div>{{ booking.what }}</div>
                                <div class="activity-time">
                                    {{ booking.when }}<template v-if="booking.needs_approval"> · waiting for staff approval</template>
                                </div>
                            </div>
                        </li>
                        <li v-if="!pulse_bookings.length" class="text-muted">Nothing booked by Pulse yet.</li>
                    </ul>
                </Card>
            </div>
        </div>

        <Card title="Today's schedule" :subtitle="`${rows.length} ${rows.length === 1 ? 'appointment' : 'appointments'}`" flush>
            <template #actions>
                <label class="visually-hidden-label" for="scheduleProvider">Provider</label>
                <select id="scheduleProvider" v-model="provider" class="form-select form-select-sm">
                    <option value="">All providers</option>
                    <option v-for="name in providers" :key="name" :value="name">{{ name }}</option>
                </select>
            </template>

            <div class="data-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Patient</th>
                            <th>Visit</th>
                            <th>Provider</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.id">
                            <td class="cell-main tabular-nums text-nowrap">{{ row.time }}</td>
                            <td><PatientCell :name="row.patient" :mrn="row.mrn" :initials="row.initials" /></td>
                            <td>
                                {{ row.type }}
                                <span class="cell-sub">
                                    {{ row.is_telehealth ? 'Telehealth' : 'In person' }}<template v-if="row.by_pulse"> · booked by Pulse</template>
                                </span>
                            </td>
                            <td class="text-nowrap"><span class="provider-dot" :style="{ background: row.provider_color }"></span>{{ row.provider }}</td>
                            <td><StatusBadge :status="row.status" /></td>
                        </tr>
                        <tr v-if="!rows.length" class="index-empty-row">
                            <td colspan="5">
                                <div class="index-empty">
                                    <span class="index-empty-icon"><i class="ti ti-calendar" aria-hidden="true"></i></span>
                                    <p>No appointments today.</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>
    </AppPage>
</template>
