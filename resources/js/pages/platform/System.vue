<script setup>
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Link, router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted } from 'vue';

defineProps({
    state: Object,
    checks: Array,
    failed_jobs: Array,
    failed_texts: Array,
    stuck_imports: Array,
});

const retry = (job) => router.post(`/platform/system/failed-jobs/${job.uuid}/retry`, {}, { preserveScroll: true });
const remove = (job) => confirm(`Remove this failed ${job.job}? It won't run again.`) && router.delete(`/platform/system/failed-jobs/${job.uuid}`, { preserveScroll: true });

// the heartbeats change every minute: the page looks again on its own
let timer = null;
onMounted(() => (timer = setInterval(() => router.reload(), 60000)));
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <AppPage title="System health">
        <Card title="Checks" flush>
            <template #actions><StatusBadge :status="state" /></template>
            <p class="card-intro">The parts that work in the background. Names and counts only: never a patient's details.</p>
            <div class="data-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Part</th>
                            <th>Now</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="check in checks" :key="check.name">
                            <td>
                                <span class="cell-main">{{ check.name }}</span>
                                <span class="cell-sub">{{ check.about }}</span>
                            </td>
                            <td>
                                <span class="cell-main">{{ check.detail }}</span>
                                <span v-if="check.state.value !== 'ok'" class="cell-sub">{{ check.help }}</span>
                            </td>
                            <td><StatusBadge :status="check.state" /></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>

        <Card title="Failed jobs" class="mt-3" flush>
            <div class="data-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Job</th>
                            <th>Error</th>
                            <th>Failed</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="job in failed_jobs" :key="job.uuid">
                            <td>
                                <span class="cell-main">{{ job.job }}</span>
                                <span class="cell-sub">Queue: {{ job.queue }}</span>
                            </td>
                            <td>{{ job.error }}</td>
                            <td class="text-nowrap">{{ job.failed_at }}</td>
                            <td class="text-end text-nowrap">
                                <ActionButton action="retry" size="sm" @click="retry(job)" />
                                <ActionButton action="delete" size="sm" subtle @click="remove(job)">Remove</ActionButton>
                            </td>
                        </tr>
                        <tr v-if="!failed_jobs.length" class="index-empty-row">
                            <td colspan="4">
                                <div class="index-empty"><p>No failed jobs.</p></div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>

        <div class="row g-3 mt-0">
            <div
                v-for="list in [
                    { title: 'Texts that failed, last 24 hours', rows: failed_texts, column: 'Texts' },
                    { title: 'Stuck imports', rows: stuck_imports, column: 'Imports' },
                ]"
                :key="list.title"
                class="col-xl-6"
            >
                <Card :title="list.title" flush>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Clinic</th>
                                <th class="num">{{ list.column }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in list.rows" :key="row.ulid">
                                <td>
                                    <Link :href="`/platform/clinics/${row.ulid}`" class="plain-link">{{ row.clinic }}</Link>
                                </td>
                                <td class="num">{{ row.count }}</td>
                            </tr>
                            <tr v-if="!list.rows.length" class="index-empty-row">
                                <td colspan="2">
                                    <div class="index-empty"><p>None.</p></div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </Card>
            </div>
        </div>
    </AppPage>
</template>
