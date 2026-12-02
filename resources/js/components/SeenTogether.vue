<!--
    On a chart: the couples and families this person is seen with. Each person keeps their own chart;
    the sessions together, and their notes, are the group's (a partner never reads the other's
    individual notes). Start one, add a person, book a session together, or stop seeing them together.
    <SeenTogether :patient="patient" :groups="groups" :can-edit="canEdit" :can-book="canBook" />
-->
<script setup>
import ActionButton from '@/components/ActionButton.vue';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import PersonLookup from '@/components/PersonLookup.vue';
import FilterField from '@/components/index/FilterField.vue';
import { useWords } from '@/composables/useWords';
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    patient: Object,
    groups: Array,
    canEdit: Boolean,
    canBook: Boolean,
});
const { w } = useWords();

// ── Seen together from now on: a couple or a family ──
const starting = ref(false);
const picked = ref([]);
const form = useForm({ kind: 'couple', people: [] });
function start() {
    form.reset();
    form.clearErrors();
    picked.value = [];
    starting.value = true;
}
const pick = (person) => picked.value.push(person);
const save = () =>
    form
        .transform((data) => ({ ...data, people: picked.value.map((person) => person.ulid) }))
        .post(`/patients/${props.patient.ulid}/groups`, { preserveScroll: true, onSuccess: () => (starting.value = false) });

// ── One more person in a group ──
const addingTo = ref(null);
const adding = useForm({ person: '' });
const add = (person) => adding.transform(() => ({ person: person.ulid })).post(`/client-groups/${addingTo.value.ulid}/members`, { preserveScroll: true, onSuccess: () => (addingTo.value = null) });

const stop = (group) =>
    confirm(`Stop seeing ${group.name} together? Their charts and the notes of their sessions stay.`) &&
    router.delete(`/client-groups/${group.ulid}`, { preserveScroll: true });
const bookTogether = (group) => `/appointments/calendar?view=week&book=${group.members.find((m) => m.is_main).ulid}&together=${group.ulid}`;
</script>

<template>
    <Card title="Seen together" class="mt-3">
        <template v-if="canEdit" #actions>
            <ActionButton action="add" size="sm" @click="start">Couple or family</ActionButton>
        </template>

        <p v-if="!groups.length" class="chart-empty">{{ w('Only individual sessions. Add a partner or family to book sessions together; each :person keeps their own chart.') }}</p>

        <article v-for="group in groups" :key="group.ulid" class="together" :class="{ 'is-ended': group.ended }">
            <header>
                <span class="chip">{{ group.kind }}</span>
                <b>{{ group.name }}</b>
                <small v-if="group.ended" class="text-muted">· not seen together since {{ group.ended }}</small>
            </header>
            <ul class="together-people">
                <li v-for="person in group.members" :key="person.ulid">
                    <span v-if="person.is_this">{{ person.name }} <small>(this chart)</small></span>
                    <Link v-else :href="`/patients/${person.ulid}`" class="plain-link">{{ person.name }}</Link>
                    <small v-if="person.is_main" class="text-muted"> · main contact</small>
                </li>
            </ul>
            <p class="together-when">
                <span>Last together: <b>{{ group.last ?? 'not yet' }}</b></span>
                <span>Next: <b>{{ group.next ?? 'none booked' }}</b></span>
            </p>
            <ul v-if="group.notes?.length" class="chart-list">
                <li v-for="n in group.notes" :key="n.visit">
                    <Link :href="`/visits/${n.visit}/note`" class="plain-link">{{ n.when }}</Link>
                    <small>{{ n.format }} · {{ n.signed ? 'signed' : 'draft' }}</small>
                </li>
            </ul>
            <div v-if="!group.ended" class="together-actions">
                <Link v-if="canBook" :href="bookTogether(group)" class="plain-link"><i class="ti ti-calendar-plus" aria-hidden="true"></i> Book a session together</Link>
                <button v-if="canEdit" type="button" class="plain-link" @click="addingTo = group"><i class="ti ti-user-plus" aria-hidden="true"></i> Add someone</button>
                <button v-if="canEdit" type="button" class="plain-link is-quiet" @click="stop(group)">No longer seen together</button>
            </div>
        </article>
    </Card>

    <Modal v-model="starting" :title="`Seen with ${patient.name}`" size="md">
        <form id="togetherForm" class="form-grid" novalidate @submit.prevent="save">
            <FilterField label="Seen as" for="togetherKind" class="is-wide">
                <div id="togetherKind" class="segmented" role="radiogroup" aria-label="Seen as">
                    <button type="button" role="radio" :aria-checked="form.kind === 'couple'" :class="{ 'is-current': form.kind === 'couple' }" @click="form.kind = 'couple'">Couple</button>
                    <button type="button" role="radio" :aria-checked="form.kind === 'family'" :class="{ 'is-current': form.kind === 'family' }" @click="form.kind = 'family'">Family</button>
                </div>
            </FilterField>
            <FilterField :label="form.kind === 'couple' ? 'Partner' : 'Family members'" for="togetherPeople" :error="form.errors.people ?? form.errors['people.0']" class="is-wide">
                <ul v-if="picked.length" class="together-picked">
                    <li v-for="(person, i) in picked" :key="person.ulid">
                        {{ person.name }}
                        <button type="button" class="plain-link" :aria-label="`Remove ${person.name}`" @click="picked.splice(i, 1)"><i class="ti ti-x" aria-hidden="true"></i></button>
                    </li>
                </ul>
                <PersonLookup
                    v-if="form.kind === 'family' || !picked.length"
                    id="togetherPeople"
                    :invalid="Boolean(form.errors.people)"
                    :exclude="[patient.ulid, ...picked.map((p) => p.ulid)]"
                    @pick="pick"
                />
            </FilterField>
            <p class="form-note is-wide">
                <i class="ti ti-lock" aria-hidden="true"></i>
                {{ w('Each :person keeps their own chart, and their individual sessions stay private. The sessions together, and their notes, belong to the couple or family.') }}
                {{ patient.name }} is the main contact: texted and billed for them.
            </p>
            <p class="form-note is-wide">{{ w('Not on file yet? Add the other :person first, then come back.') }}</p>
        </form>
        <template #footer>
            <ActionButton action="cancel" @click="starting = false" />
            <ActionButton action="save" type="submit" form="togetherForm" :disabled="form.processing || !picked.length">See them together</ActionButton>
        </template>
    </Modal>

    <Modal :model-value="addingTo !== null" :title="`Add to ${addingTo?.name ?? ''}`" size="md" @update:model-value="(open) => open || (addingTo = null)">
        <FilterField :label="w(':Person')" for="togetherAdd" :error="adding.errors.person ?? adding.errors.people" class="is-wide">
            <PersonLookup id="togetherAdd" :exclude="addingTo?.members.map((m) => m.ulid) ?? []" @pick="add" />
        </FilterField>
        <template #footer>
            <ActionButton action="cancel" @click="addingTo = null" />
        </template>
    </Modal>
</template>
