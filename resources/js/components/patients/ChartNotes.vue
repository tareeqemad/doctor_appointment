<!--
    Where a client's care stands, on their chart, for whoever reads notes: the last signed note in full
    (where the session ahead picks up) and, when notes are owed, one button to the next to write. The
    history is the sessions list (each past session with its note), so this card repeats none of it.
    Their sessions alone; a couple's notes are on the couple's page.
-->
<script setup>
import ActionButton from '@/components/ActionButton.vue';
import Card from '@/components/Card.vue';
import { useWords } from '@/composables/useWords';
import { Link, router } from '@inertiajs/vue3';

const { w } = useWords();

defineProps({
    /** { latest, due: { count, next } } (PatientChart::notes) */
    notes: { type: Object, required: true },
});
</script>

<template>
    <Card :title="w('Last :visit\'s note')">
        <template v-if="notes.due.next" #actions>
            <ActionButton action="write" size="sm" @click="router.visit(`/visits/${notes.due.next.ulid}/note`)">
                Write the note for {{ notes.due.next.when }}<template v-if="notes.due.count > 1"> · {{ notes.due.count }} due</template>
            </ActionButton>
        </template>

        <template v-if="notes.latest">
            <p class="chart-note-head">
                <Link :href="`/visits/${notes.latest.visit}/note`" class="chart-session-when">{{ notes.latest.when }}</Link>
                <small>{{ notes.latest.format }}<template v-if="notes.latest.by"> · {{ notes.latest.by }}</template></small>
            </p>
            <dl class="note-read">
                <template v-for="section in notes.latest.sections" :key="section.label">
                    <dt>{{ section.label }}</dt>
                    <dd>{{ section.text || '—' }}</dd>
                </template>
                <template v-for="(addendum, index) in notes.latest.addenda" :key="index">
                    <dt>Added {{ addendum.at }}</dt>
                    <dd>{{ addendum.body }}</dd>
                </template>
            </dl>
        </template>
        <p v-else class="chart-empty">No signed notes yet.</p>
    </Card>
</template>
