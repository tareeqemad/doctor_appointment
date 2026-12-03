<!--
    On a chart: the couples and families this person is seen with, each a line to its own page (its
    people, sessions together, who came, their notes). Each person keeps their own chart, and their
    individual sessions stay theirs. Starting one is here.
    <SeenTogether :patient="patient" :groups="groups" :kinds="groupKinds" :can-edit="canEdit" />
-->
<script setup>
import ActionButton from '@/components/ActionButton.vue';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import PersonLookup from '@/components/PersonLookup.vue';
import FilterField from '@/components/index/FilterField.vue';
import { useWords } from '@/composables/useWords';
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    patient: Object,
    groups: Array,
    kinds: Array, // PatientGroupKind::options(): value, label, most (others), others (their label)
    canEdit: Boolean,
});
const { w, peoplePath } = useWords();

// ── Seen together from now on: a couple or a family ──
const starting = ref(false);
const picked = ref([]);
const form = useForm({ kind: props.kinds[0].value, people: [] });
function start() {
    form.reset();
    form.clearErrors();
    picked.value = [];
    starting.value = true;
}
const kind = computed(() => props.kinds.find((k) => k.value === form.kind));
const pick = (person) => picked.value.push(person);
const save = () =>
    form
        .transform((data) => ({ ...data, people: picked.value.map((person) => person.ulid) }))
        .post(peoplePath(`/${props.patient.ulid}/groups`), { preserveScroll: true, onSuccess: () => (starting.value = false) });

</script>

<template>
    <Card title="Seen together">
        <template v-if="canEdit" #actions>
            <ActionButton action="add" size="sm" subtle @click="start">Couple or family</ActionButton>
        </template>

        <p v-if="!groups.length" class="chart-empty">{{ w('Only individual :visits. Add a partner or family to book :visits together; each :person keeps their own chart.') }}</p>
        <ul v-else class="together-list">
            <li v-for="group in groups" :key="group.ulid" :class="{ 'is-ended': group.ended }">
                <Link :href="peoplePath(`/together/${group.ulid}`)" class="together-link">
                    <span class="chip">{{ group.kind }}</span>
                    <b>{{ group.name }}</b>
                    <!-- what this line alone tells: when it ended, or the notes of their sessions (the next one is in the lists) -->
                    <small class="together-next">{{ group.ended ? `Ended ${group.ended}` : group.notes ? `${group.notes} ${group.notes === 1 ? 'note' : 'notes'}` : '' }}</small>
                    <i class="ti ti-chevron-right" aria-hidden="true"></i>
                </Link>
            </li>
        </ul>
    </Card>

    <Modal v-model="starting" :title="`Add a couple or family with ${patient.name}`" size="md">
        <form id="togetherForm" class="form-grid" novalidate @submit.prevent="save">
            <FilterField label="Seen as" for="togetherKind" class="is-wide">
                <div id="togetherKind" class="segmented" role="radiogroup" aria-label="Seen as">
                    <button
                        v-for="option in kinds"
                        :key="option.value"
                        type="button"
                        role="radio"
                        :aria-checked="form.kind === option.value"
                        :class="{ 'is-current': form.kind === option.value }"
                        @click="((form.kind = option.value), picked.splice(option.most))"
                    >
                        {{ option.label }}
                    </button>
                </div>
            </FilterField>
            <FilterField :label="kind.others" for="togetherPeople" :error="form.errors.people ?? form.errors['people.0']" class="is-wide">
                <ul v-if="picked.length" class="together-picked">
                    <li v-for="(person, i) in picked" :key="person.ulid">
                        {{ person.name }}
                        <button type="button" class="plain-link" :aria-label="`Remove ${person.name}`" @click="picked.splice(i, 1)"><i class="ti ti-x" aria-hidden="true"></i></button>
                    </li>
                </ul>
                <PersonLookup
                    v-if="picked.length < kind.most"
                    id="togetherPeople"
                    :invalid="Boolean(form.errors.people)"
                    :exclude="[patient.ulid, ...picked.map((p) => p.ulid)]"
                    @pick="pick"
                />
            </FilterField>
            <p class="form-note is-wide">
                <i class="ti ti-lock" aria-hidden="true"></i>
                {{ w('Each :person keeps their own chart, and their individual :visits stay private. The :visits together, and their notes, belong to the couple or family.') }}
                {{ patient.name }} is the main contact: texted and billed for them.
            </p>
            <p class="form-note is-wide">{{ w('Not on file yet? Add the other :person first, then come back.') }}</p>
        </form>
        <template #footer>
            <ActionButton action="cancel" @click="starting = false" />
            <ActionButton action="save" type="submit" form="togetherForm" :disabled="form.processing || !picked.length">See them together</ActionButton>
        </template>
    </Modal>

</template>
