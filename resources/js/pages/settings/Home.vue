<script setup>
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
        <section v-if="nextStep" class="settings-setup" aria-label="Getting set up">
            <header>
                <h2>Getting set up</h2>
                <span>{{ done }} of {{ checklist.length }} done</span>
            </header>
            <div class="settings-setup-bar" role="progressbar" :aria-valuenow="done" aria-valuemin="0" :aria-valuemax="checklist.length">
                <span :style="{ width: `${(done / checklist.length) * 100}%` }"></span>
            </div>
            <ol>
                <li v-for="step in checklist" :key="step.label" :class="{ 'is-done': step.done, 'is-next': step === nextStep }">
                    <i class="ti" :class="step.done ? 'ti-circle-check' : 'ti-circle-dashed'" aria-hidden="true"></i>
                    <Link v-if="!step.done" :href="step.route">{{ step.label }}</Link>
                    <span v-else>{{ step.label }}</span>
                </li>
            </ol>
        </section>

        <div class="settings-groups">
            <section v-for="group in groups" :key="group.key" class="settings-group">
                <h2><i class="ti" :class="group.icon" aria-hidden="true"></i> {{ group.label }}</h2>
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
            </section>
        </div>
    </SettingsLayout>
</template>
