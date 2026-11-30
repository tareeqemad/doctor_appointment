<script setup>
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import PatientCell from '@/components/PatientCell.vue';
import StatCard from '@/components/StatCard.vue';
import StatusBadge from '@/components/StatusBadge.vue';

defineProps({
    today: String,
    stats: Array,
    appointments: Array,
});
</script>

<template>
    <AppPage title="Dashboard" subtitle="Here's what's happening at your clinic today." :breadcrumbs="[{ label: 'Dashboard' }]">
        <template #actions>
            <a href="#" class="btn btn-light"><i class="ti ti-user-plus me-1"></i>New patient</a>
            <a href="#" class="btn btn-primary btn-wave"><i class="ti ti-calendar-plus me-1"></i>New appointment</a>
        </template>

        <div class="row">
            <div v-for="stat in stats" :key="stat.label" class="col-sm-6 col-xl-3">
                <StatCard v-bind="stat" />
            </div>
        </div>

        <div class="row">
            <div class="col-xl-8">
                <Card title="Today's schedule" :subtitle="today" icon="ti ti-calendar-time" flush>
                    <template #actions>
                        <a href="#" class="btn btn-sm btn-light"><i class="ti ti-calendar me-1"></i>View calendar</a>
                    </template>

                    <div class="table-responsive">
                        <table class="table table-hover text-nowrap">
                            <thead>
                                <tr>
                                    <th>Time</th>
                                    <th>Patient</th>
                                    <th>Visit type</th>
                                    <th>Provider</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="appointment in appointments" :key="appointment.mrn">
                                    <td class="fw-semibold">{{ appointment.time }}</td>
                                    <td><PatientCell :name="appointment.patient" :mrn="appointment.mrn" /></td>
                                    <td>{{ appointment.type }}</td>
                                    <td>{{ appointment.provider }}</td>
                                    <td><StatusBadge :status="appointment.status" /></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </Card>
            </div>

            <div class="col-xl-4">
                <Card title="AI agent activity" subtitle="Last 24 hours" icon="ti ti-robot">
                    <ul class="activity-feed">
                        <li>
                            <span class="activity-icon tone-success"><i class="ti ti-circle-check"></i></span>
                            <div>
                                <div>Booked a follow-up for <b>Sample Patient C</b></div>
                                <div class="activity-time">12 minutes ago</div>
                            </div>
                        </li>
                        <li>
                            <span class="activity-icon tone-primary"><i class="ti ti-calendar-plus"></i></span>
                            <div>
                                <div>Rescheduled <b>Sample Patient D</b> to 10:15 AM</div>
                                <div class="activity-time">1 hour ago</div>
                            </div>
                        </li>
                        <li>
                            <span class="activity-icon tone-warning"><i class="ti ti-headset"></i></span>
                            <div>
                                <div>Handed off an insurance question to the front desk</div>
                                <div class="activity-time">3 hours ago</div>
                            </div>
                        </li>
                    </ul>
                    <template #footer>
                        <a href="#" class="d-inline-flex align-items-center gap-1 fs-13">Open conversations <i class="ti ti-arrow-right"></i></a>
                    </template>
                </Card>
            </div>
        </div>
    </AppPage>
</template>
