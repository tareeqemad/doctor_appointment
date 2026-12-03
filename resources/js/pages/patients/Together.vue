<script setup>
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import PersonLookup from '@/components/PersonLookup.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import FilterField from '@/components/index/FilterField.vue';
import { useWords } from '@/composables/useWords';
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

/*
 | A couple or family seen together: its people (each with their own chart), the sessions they have
 | together and who came, and the notes of those. Individual sessions never show here.
 */
const props = defineProps({
    group: Object,
    upcoming: Array,
    past: Array,
    canEdit: Boolean,
    canBook: Boolean,
});
const { w, oneProvider, peoplePath } = useWords();

const main = () => props.group.members.find((m) => m.is_main);
const bookTogether = () => `/appointments/calendar?view=week&book=${main().ulid}&together=${props.group.ulid}`;

const adding = ref(false);
const addForm = useForm({ person: '' });
const add = (person) => addForm.transform(() => ({ person: person.ulid })).post(peoplePath(`/together/${props.group.ulid}/members`), { preserveScroll: true, onSuccess: () => (adding.value = false) });

const stopping = ref(false);
const stopForm = useForm({});
const stop = () => stopForm.delete(peoplePath(`/together/${props.group.ulid}`), { preserveScroll: true, onFinish: () => (stopping.value = false) });

/**
 * What every session of theirs has in common (type, provider) is said once, in the header; rows say only what
 * differs. Their type is always a couple's (or family's) type (TypeAudience), so a shared type says the kind too.
 */
const all = computed(() => [...props.upcoming, ...props.past]);
const sameOf = (field) => (all.value.length && all.value.every((s) => s[field] === all.value[0][field]) ? all.value[0][field] : null);
const sameWhat = computed(() => sameOf('what'));
const sameWith = computed(() => sameOf('with'));
/** What they're seen for, with whom, and since when they no longer are: under the group's name. */
const about = computed(() =>
    [sameWhat.value ?? props.group.kind, sameWith.value && !oneProvider() ? `with ${sameWith.value}` : null, props.group.ended ? `not seen together since ${props.group.ended}` : null]
        .filter(Boolean)
        .join(' · '),
);
const sessionLine = (session) => [!sameWhat.value && session.what, !sameWith.value && !oneProvider() && `with ${session.with}`].filter(Boolean).join(' ');
</script>

<template>
    <AppPage :title="group.name" :breadcrumbs="[{ label: w(':People') }, { label: w('All :people'), url: peoplePath() }]">
        <div class="row g-3">
            <div class="col-xl-4">
                <Card :title="group.name">
                    <template v-if="canEdit && !group.ended" #actions>
                        <ActionButton action="add" size="sm" subtle @click="adding = true">Add someone</ActionButton>
                    </template>
                    <p class="form-note mt-0">{{ about }}</p>
                    <ul class="together-members">
                        <li v-for="person in group.members" :key="person.ulid">
                            <Link :href="peoplePath(`/${person.ulid}`)" class="plain-link"><b>{{ person.name }}</b></Link>
                            <span v-if="person.is_main" class="chip">Main contact</span>
                            <small>{{ person.detail }}<template v-if="person.phone"> · {{ person.phone }}</template></small>
                        </li>
                    </ul>
                    <p class="form-note mb-0">
                        <i class="ti ti-lock" aria-hidden="true"></i>
                        {{ w('Each :person keeps their own chart; their individual :visits and notes never show here. The main contact gets the texts and the bill for :visits together.') }}
                    </p>
                    <template v-if="canEdit && !group.ended" #footer>
                        <ActionButton action="end" size="sm" subtle @click="stopping = true">No longer seen together</ActionButton>
                    </template>
                </Card>
            </div>

            <div class="col-xl-8">
                <Card :title="w('Upcoming :visits')">
                    <template v-if="canBook" #actions>
                        <ActionButton action="book" size="sm" @click="router.visit(bookTogether())">{{ w('Book :a_visit together') }}</ActionButton>
                    </template>
                    <ul v-if="upcoming.length" class="chart-list">
                        <li v-for="session in upcoming" :key="session.ulid">
                            <span><b>{{ session.when }}</b><template v-if="sessionLine(session)"> · {{ sessionLine(session) }}</template></span>
                            <StatusBadge :status="session.status" />
                        </li>
                    </ul>
                    <p v-else class="chart-empty">Nothing booked together.</p>
                </Card>

                <Card :title="w('Past :visits')" class="mt-3">
                    <ul v-if="past.length" class="chart-list">
                        <li v-for="session in past" :key="session.ulid">
                            <span>
                                {{ session.when }}<template v-if="sessionLine(session)"> · {{ sessionLine(session) }}</template>
                                <small v-if="session.absent.length" class="chart-late">{{ session.absent.join(' & ') }} didn't come</small>
                            </span>
                            <span class="chart-session-marks">
                                <Link v-if="session.note" :href="`/visits/${session.ulid}/note`" class="plain-link" :class="{ 'notes-late': session.note.value === 'due' }">{{ session.note.label }}</Link>
                                <StatusBadge :status="session.status" />
                            </span>
                        </li>
                    </ul>
                    <p v-else class="chart-empty">{{ w('No :visits together yet.') }}</p>
                </Card>
            </div>
        </div>

        <Modal v-model="stopping" :title="`Stop seeing ${group.name} together?`" size="sm">
            <p>{{ w('Their charts, their :visits together and the notes of those all stay. Nothing more can be booked for them together.') }}</p>
            <p v-if="upcoming.length" class="invalid-feedback d-block mb-0">{{ w('They have :visits together ahead: cancel or move them first.') }}</p>
            <p v-if="stopForm.errors.group" class="invalid-feedback d-block mb-0">{{ stopForm.errors.group }}</p>
            <template #footer>
                <ActionButton action="cancel" @click="stopping = false">Keep them together</ActionButton>
                <ActionButton action="end" :disabled="stopForm.processing || upcoming.length > 0" @click="stop">Stop seeing them together</ActionButton>
            </template>
        </Modal>

        <Modal v-model="adding" :title="`Add to ${group.name}`" size="md">
            <FilterField :label="w(':Person')" for="togetherAdd" :error="addForm.errors.person ?? addForm.errors.people" class="is-wide">
                <PersonLookup id="togetherAdd" :exclude="group.members.map((m) => m.ulid)" @pick="add" />
            </FilterField>
            <p class="form-note">{{ w('They\'ll be expected at the :visits together still ahead, too.') }}</p>
            <template #footer>
                <ActionButton action="cancel" @click="adding = false" />
            </template>
        </Modal>
    </AppPage>
</template>
