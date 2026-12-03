<script setup>
import { useWords } from '@/composables/useWords';
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import { router } from '@inertiajs/vue3';

const { w, peoplePath } = useWords();

defineProps({
    pairs: Array,
});

/** Keep one chart: the other merges into it (its visits, tasks, phones... move; its history stays, linked). */
function keep(kept, other) {
    const ok = window.confirm(
        `Merge ${other.name} (${other.mrn}) into ${kept.name} (${kept.mrn})?\n\nTheir visits, tasks, phones and insurance move to ${kept.mrn}. Their messages and history stay on ${other.mrn}, which is hidden from lists. This can't be undone.`,
    );
    if (ok) router.post(peoplePath('/duplicates/merge'), { keep: kept.ulid, duplicate: other.ulid }, { preserveScroll: true });
}
const different = (pair) => router.post(peoplePath('/duplicates/dismiss'), { keep: pair.charts[0].ulid, duplicate: pair.charts[1].ulid }, { preserveScroll: true });
</script>

<template>
    <AppPage title="Possible duplicates" :breadcrumbs="[{ label: w(':People') }, { label: w('All :people'), url: peoplePath() }]">
        <div class="duplicates-page">
            <p class="form-note">
                Charts that may be one person: the same date of birth, and the same last name or a phone in common. Look at each pair: keep the right chart and the other merges into it, or
                set them aside if they're different people. Nothing is merged on its own.
            </p>
            <p v-if="!pairs.length" class="duplicates-empty"><i class="ti ti-circle-check" aria-hidden="true"></i> No possible duplicates.</p>

            <Card v-for="pair in pairs" :key="pair.charts[0].ulid + pair.charts[1].ulid" :title="pair.because">
                <template #actions>
                    <ActionButton action="cancel" size="sm" @click="different(pair)">Different people</ActionButton>
                </template>
                <div class="duplicates-pair">
                    <section v-for="(chart, index) in pair.charts" :key="chart.ulid" class="duplicates-chart">
                        <h3>{{ chart.name }}</h3>
                        <dl class="visit-facts">
                            <dt>MRN</dt>
                            <dd>{{ chart.mrn }}</dd>
                            <dt>Born</dt>
                            <dd>{{ chart.date_of_birth }}</dd>
                            <dt>Phones</dt>
                            <dd>{{ chart.phones.join(', ') || 'None' }}</dd>
                            <dt>{{ w(':Visits') }}</dt>
                            <dd>{{ chart.visits }}</dd>
                            <dt>Chart since</dt>
                            <dd>{{ chart.since }}</dd>
                        </dl>
                        <ActionButton action="confirm" size="sm" @click="keep(chart, pair.charts[1 - index])">Keep this chart</ActionButton>
                    </section>
                </div>
            </Card>
        </div>
    </AppPage>
</template>
