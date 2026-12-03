<script setup>
import { useWords } from '@/composables/useWords';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import KpiTile from '@/components/KpiTile.vue';
import Mascot from '@/components/Mascot.vue';
import PatientCell from '@/components/PatientCell.vue';
import SearchSelect from '@/components/SearchSelect.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import ColumnChart from '@/components/charts/ColumnChart.vue';
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const { w, oneProvider, peoplePath } = useWords();

const props = defineProps({
    today: String,
    welcome: { type: Object, default: null }, // a new clinic's first steps, for whoever runs it (null once all are done)
    needs: Array,
    canOpenCharts: Boolean,
    kpis: Array,
    visits: Object,
    schedule: Array,
    pulse_bookings: Array,
});

/** Today's schedule can be narrowed to one provider (in the page, no reload). */
const provider = ref('');
const providers = computed(() => [...new Set(props.schedule.map((row) => row.provider))].map((name) => ({ value: name, label: name })));
/** With one provider picked above (or only one in the practice), a provider column would repeat it on every row. */
const showProvider = computed(() => !provider.value && !oneProvider());
const rows = computed(() => (provider.value ? props.schedule.filter((row) => row.provider === provider.value) : props.schedule));

const stepsDone = computed(() => props.welcome?.steps.filter((step) => step.done).length ?? 0);
</script>

<template>
    <AppPage title="Dashboard" :subtitle="today">
        <!-- A new clinic's first steps: each ticks itself off, and the card goes once all are done -->
        <Card v-if="welcome" :title="`Welcome, ${welcome.name}`" class="welcome-card">
            <template #actions>
                <span class="welcome-count">{{ stepsDone }} of {{ welcome.steps.length }} done</span>
            </template>
            <div class="welcome-body">
                <Mascot class="welcome-mascot" mood="happy" />
                <div class="welcome-text">
                    <p class="welcome-lead">Your clinic is ready, and every feature is yours.</p>
                    <p class="welcome-sub">A few quick steps and you're all set. Each one ticks itself off.</p>
                    <div class="welcome-progress" role="progressbar" :aria-valuenow="stepsDone" aria-valuemin="0" :aria-valuemax="welcome.steps.length" aria-label="Steps done">
                        <span :style="{ width: `${(stepsDone / welcome.steps.length) * 100}%` }"></span>
                    </div>
                </div>
            </div>
            <ol class="welcome-steps">
                <li v-for="step in welcome.steps" :key="step.key">
                    <Link :href="step.url" class="welcome-step" :class="{ 'is-done': step.done }">
                        <span class="welcome-check"><i class="ti" :class="step.done ? 'ti-check' : 'ti-arrow-right'" aria-hidden="true"></i></span>
                        <span>
                            <b>{{ step.label }}</b>
                            <small>{{ step.done ? 'Done' : step.detail }}</small>
                        </span>
                    </Link>
                </li>
            </ol>
        </Card>

        <!-- Needs you: what's waiting for this person, each a way straight to it -->
        <section class="needs-you" aria-label="Needs you">
            <Link v-for="item in needs" :key="item.key" :href="item.url" class="needs-item" :class="`tone-${item.tone}`">
                <span class="needs-icon"><i class="ti" :class="item.icon" aria-hidden="true"></i></span>
                <b class="tabular-nums">{{ item.count }}</b>
                <span>{{ item.label }}<small v-if="item.detail" class="needs-detail">{{ item.detail }}</small></span>
                <i class="ti ti-chevron-right needs-go" aria-hidden="true"></i>
            </Link>
            <p v-if="!needs.length" class="needs-clear"><i class="ti ti-circle-check" aria-hidden="true"></i> All caught up: no calls, requests or notes waiting for you.</p>
        </section>

        <div class="kpi-row">
            <KpiTile v-for="kpi in kpis" :key="kpi.label" v-bind="kpi" />
        </div>

        <div class="row g-3 mb-3">
            <div class="col-xl-8">
                <Card :title="w(':Visits per day: two weeks back, one week ahead')" class="mb-0">
                    <ColumnChart :labels="visits.labels" :series="visits.series" :title="w(':Visits per weekday, booked by staff and by Pulse')" :height="280" />
                </Card>
            </div>
            <div class="col-xl-4">
                <Card title="Coming up, booked by Pulse" class="mb-0" flush>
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

        <Card title="Today's schedule" flush>
            <template #actions>
                <label v-if="!oneProvider()" class="visually-hidden-label" for="scheduleProvider">Provider</label>
                <SearchSelect v-if="!oneProvider()" id="scheduleProvider" v-model="provider" :options="providers" empty-label="All providers" class="schedule-provider" />
            </template>

            <div class="data-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>{{ w(':Person') }}</th>
                            <th>{{ w(':Visit') }}</th>
                            <th v-if="showProvider">Provider</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in rows"
                            :key="row.ulid"
                            :class="{ 'is-clickable': canOpenCharts }"
                            @click="canOpenCharts && router.visit(peoplePath(`/${row.patient_ulid}`))"
                        >
                            <td class="cell-main tabular-nums text-nowrap" data-label="Time">{{ row.time }}</td>
                            <td :data-label="w(':Person')">
                                <Link v-if="canOpenCharts" :href="peoplePath(`/${row.patient_ulid}`)" class="row-link" @click.stop
                                    ><PatientCell :name="row.patient" :mrn="row.mrn" :initials="row.initials"
                                /></Link>
                                <PatientCell v-else :name="row.patient" :mrn="row.mrn" :initials="row.initials" />
                            </td>
                            <td data-label="Visit">
                                {{ row.type }}
                                <span class="cell-sub">
                                    {{ row.is_telehealth ? 'Telehealth' : 'In person' }}<template v-if="row.by_pulse"> · booked by Pulse</template>
                                </span>
                            </td>
                            <td v-if="showProvider" class="text-nowrap" data-label="Provider"><span class="provider-dot" :style="{ background: row.provider_color }"></span>{{ row.provider }}</td>
                            <td data-label="Status"><StatusBadge :status="row.status" /></td>
                        </tr>
                        <tr v-if="!rows.length" class="index-empty-row">
                            <td :colspan="showProvider ? 5 : 4">
                                <div class="index-empty">
                                    <span class="index-empty-icon"><i class="ti ti-calendar" aria-hidden="true"></i></span>
                                    <p>{{ w('No :visits today.') }}</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>
    </AppPage>
</template>
