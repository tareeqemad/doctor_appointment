<script setup>
import Card from '@/components/Card.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    summaries: Object,
    checklist: Array,
});

const groups = computed(() => usePage().props.settingsNav ?? []);
const done = computed(() => props.checklist.filter((step) => step.done).length);
const nextStep = computed(() => props.checklist.find((step) => !step.done));
</script>

<template>
    <SettingsLayout title="Settings" description="How your clinic works. Each page saves on its own and keeps a history of changes." home>
        <Card v-if="nextStep" title="Getting set up" class="settings-setup">
            <template #actions
                ><span class="settings-setup-count">{{ done }} of {{ checklist.length }} done</span></template
            >
            <div class="settings-setup-bar" role="progressbar" :aria-valuenow="done" aria-valuemin="0" :aria-valuemax="checklist.length">
                <span :style="{ width: `${(done / checklist.length) * 100}%` }"></span>
            </div>
            <ol>
                <li v-for="step in checklist" :key="step.label" :class="{ 'is-done': step.done, 'is-next': step === nextStep }">
                    <i class="ti" :class="step.done ? 'ti-circle-check' : step === nextStep ? 'ti-arrow-right' : 'ti-circle-dashed'" aria-hidden="true"></i>
                    <Link v-if="!step.done" :href="step.route">{{ step.label }}</Link>
                    <span v-else>{{ step.label }}</span>
                </li>
            </ol>
        </Card>

        <div class="settings-groups">
            <Card v-for="group in groups" :key="group.key" :title="group.label" flush class="settings-group">
                <ul>
                    <li v-for="p in group.pages" :key="p.key">
                        <Link v-if="p.url" :href="p.url" class="settings-group-page">
                            <span>
                                <b>{{ p.label }}</b>
                                <small :class="{ 'is-attention': summaries[p.key]?.attention }">
                                    <i v-if="summaries[p.key]?.attention" class="ti ti-alert-triangle" aria-hidden="true"></i>
                                    {{ summaries[p.key]?.text ?? p.description }}
                                </small>
                            </span>
                            <i class="ti ti-chevron-right" aria-hidden="true"></i>
                        </Link>
                        <span v-else class="settings-group-page is-soon">
                            <span
                                ><b>{{ p.label }}</b> <small>{{ p.description }}</small></span
                            >
                            <em>Soon</em>
                        </span>
                    </li>
                </ul>
            </Card>
        </div>
    </SettingsLayout>
</template>
