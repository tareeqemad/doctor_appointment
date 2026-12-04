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

const openPages = (group) => group.pages.filter((p) => p.url);

/** The five places: what each answers, how it is set today, and how many of its pages need the clinic. */
const places = computed(() =>
    groups.value
        .filter((group) => !group.tools && openPages(group).length)
        .map((group) => {
            const pages = openPages(group);
            return {
                ...group,
                url: pages[0].url,
                lines: pages.filter((p) => props.summaries[p.key]).map((p) => ({ key: p.key, ...props.summaries[p.key] })),
                toDo: pages.filter((p) => props.summaries[p.key]?.attention).length,
            };
        }),
);

/** What needs the clinic now, wherever it lives. */
const attention = computed(() =>
    groups.value.flatMap((group) => openPages(group).filter((p) => props.summaries[p.key]?.attention).map((p) => ({ ...p, place: group.label, text: props.summaries[p.key].text }))),
);

const tools = computed(() => groups.value.find((group) => group.tools));
</script>

<template>
    <SettingsLayout title="Settings" home>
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

        <section v-if="attention.length" class="settings-attention" aria-labelledby="settings-attention-title">
            <h2 id="settings-attention-title">
                <i class="ti ti-alert-triangle" aria-hidden="true"></i>
                {{ attention.length === 1 ? '1 thing needs you' : `${attention.length} things need you` }}
            </h2>
            <ul>
                <li v-for="item in attention" :key="item.key">
                    <span
                        ><b>{{ item.place }} › {{ item.label }}</b> {{ item.text }}</span
                    >
                    <Link :href="item.url" class="settings-attention-link">Open <i class="ti ti-chevron-right" aria-hidden="true"></i></Link>
                </li>
            </ul>
        </section>

        <div class="settings-places">
            <Link v-for="place in places" :key="place.key" :href="place.url" class="settings-place">
                <span class="settings-place-head">
                    <span class="settings-place-icon"><i class="ti" :class="place.icon" aria-hidden="true"></i></span>
                    <b>{{ place.label }}</b>
                    <span v-if="place.toDo" class="settings-place-status is-attention">{{ place.toDo }} to do</span>
                    <span v-else class="settings-place-status">All set</span>
                </span>
                <span class="settings-place-question">{{ place.question }}</span>
                <ul v-if="place.lines.length">
                    <li v-for="line in place.lines" :key="line.key" :class="{ 'is-attention': line.attention }">{{ line.text }}</li>
                </ul>
                <span class="settings-place-open">Open <i class="ti ti-chevron-right" aria-hidden="true"></i></span>
            </Link>
        </div>

        <p v-if="tools && openPages(tools).length" class="settings-tools">
            <b>{{ tools.label }}:</b>
            <template v-for="(p, index) in openPages(tools)" :key="p.key">
                <span v-if="index" aria-hidden="true"> · </span>
                <Link :href="p.url">{{ p.label }}</Link>
            </template>
        </p>
    </SettingsLayout>
</template>
