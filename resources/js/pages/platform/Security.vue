<script setup>
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import IndexFigures from '@/components/index/IndexFigures.vue';
import { Link } from '@inertiajs/vue3';

defineProps({
    days: Number,
    totals: Array,
    events: Array,
});
</script>

<template>
    <AppPage title="Security" :subtitle="`Last ${days} days`">
        <Card title="What deserves a look" flush>
            <p class="card-intro">Sign-ins and two-step verification across every clinic. Who and from where, never what they opened.</p>
            <IndexFigures :items="totals" />
            <div class="data-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>What</th>
                            <th>Who</th>
                            <th>Clinic</th>
                            <th>From</th>
                            <th>When</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="event in events" :key="event.id">
                            <td><StatusBadge :status="event.what" /></td>
                            <td>{{ event.who }}</td>
                            <td>
                                <Link v-if="event.clinic" :href="`/platform/clinics/${event.clinic.ulid}`" class="plain-link">{{ event.clinic.name }}</Link>
                                <span v-else class="text-muted">Before choosing one</span>
                            </td>
                            <td class="text-muted">{{ event.from ?? '—' }}</td>
                            <td class="text-nowrap">{{ event.when }}</td>
                        </tr>
                        <tr v-if="!events.length" class="index-empty-row">
                            <td colspan="5">
                                <div class="index-empty">
                                    <span class="index-empty-icon"><i class="ti ti-shield-check" aria-hidden="true"></i></span>
                                    <p>No wrong passwords, lockouts or two-step changes in the last {{ days }} days.</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>
    </AppPage>
</template>
