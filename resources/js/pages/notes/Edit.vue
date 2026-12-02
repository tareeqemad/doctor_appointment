<script setup>
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Link, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    visit: Object,
    client: Object,
    note: Object,
    earlier: Array,
    formats: Array,
    canWrite: Boolean,
    sectionMax: Number,
});

const isSigned = computed(() => props.note.signed !== null);
const form = useForm({ format: props.note.format, content: { ...props.note.content } });
const format = computed(() => props.formats.find((f) => f.value === form.format));
const formatOf = (value) => props.formats.find((f) => f.value === value);

// ── Saved as it's typed: a pause of a second and a half sends the draft ──
const savedStatus = () => (props.note.saved ? `Draft saved ${props.note.saved}` : 'Not saved yet');
const status = ref(savedStatus());
let timer = null;
/** The visit the text on screen belongs to: a save always goes to that visit's note, never another's. */
let editing = props.visit.ulid;
const noteUrl = (ulid) => `/visits/${ulid}/note`;
function saveDraft() {
    clearTimeout(timer);
    if (isSigned.value || !props.canWrite || !form.isDirty) return;
    status.value = 'Saving…';
    form.put(noteUrl(editing), {
        preserveScroll: true,
        preserveState: true,
        only: ['note'],
        onSuccess: () => (form.defaults(), (status.value = 'Draft saved just now')),
        onError: () => (status.value = 'Not saved: check the note'),
    });
}
watch(
    () => [form.format, JSON.stringify(form.content)],
    () => {
        if (isSigned.value || !props.canWrite || !form.isDirty) return;
        status.value = 'Unsaved changes';
        clearTimeout(timer);
        timer = setTimeout(saveDraft, 1500);
    },
);
onBeforeUnmount(saveDraft);

// Another visit's note on the same page (Sign → the next one): the form starts again from that note.
watch(
    () => props.visit.ulid,
    (ulid) => {
        clearTimeout(timer);
        editing = ulid;
        form.defaults({ format: props.note.format, content: { ...props.note.content } });
        form.reset();
        form.clearErrors();
        status.value = savedStatus();
        opened.value = 0;
    },
);

/** The sections still empty: signing needs them all. */
const missing = computed(() => format.value.sections.filter((s) => !(form.content[s.key] ?? '').trim()).map((s) => s.label));
const sign = () => {
    clearTimeout(timer);
    // a full new page after: the next note opens from scratch, nothing carried over
    if (confirm('Sign this note? A signed note can\'t be changed; anything later is an addendum.')) form.post(`${noteUrl(editing)}/sign`, { preserveState: false });
};

/**
 * "Load last note": the client's last signed note as a starting point. The same sections are copied;
 * from another format, its text goes into the first section. Text already written is kept unless replaced.
 */
const last = computed(() => props.earlier[0] ?? null);
function loadLast() {
    const written = Object.values(form.content).some((text) => (text ?? '').trim());
    if (written && !confirm('Replace what you wrote with the last note?')) return;
    const sections = format.value.sections.map((s) => s.key);
    const shared = sections.filter((key) => last.value.content[key]);
    form.content = Object.fromEntries(sections.map((key) => [key, '']));
    if (shared.length) {
        shared.forEach((key) => (form.content[key] = last.value.content[key]));
    } else {
        form.content[sections[0]] = Object.values(last.value.content).filter(Boolean).join('\n\n');
    }
}

// ── After signing: an addendum ──
const addendum = useForm({ body: '' });
const addAddendum = () => addendum.post(`${noteUrl(editing)}/addenda`, { preserveScroll: true, onSuccess: () => addendum.reset() });

const opened = ref(0); // the earlier note shown in full
</script>

<template>
    <AppPage
        :title="`Note: ${client.name}`"
        :subtitle="`${visit.when} · ${visit.what} · session ${visit.session}`"
        :breadcrumbs="[{ label: 'Notes', url: '/notes' }]"
        trail
    >
        <template #actions>
            <StatusBadge :status="visit.status" />
            <Link :href="`/patients/${client.ulid}`" class="plain-link"><i class="ti ti-id" aria-hidden="true"></i> Chart</Link>
        </template>

        <div class="row g-3">
            <div class="col-xl-8">
                <Card :title="isSigned ? 'Signed note' : 'Progress note'">
                    <template v-if="!isSigned && canWrite" #actions>
                        <div class="segmented" role="group" aria-label="Note format">
                            <button
                                v-for="f in formats"
                                :key="f.value"
                                type="button"
                                :class="{ 'is-current': form.format === f.value }"
                                :aria-pressed="form.format === f.value"
                                @click="form.format = f.value"
                            >
                                {{ f.label }}
                            </button>
                        </div>
                    </template>

                    <!-- writing -->
                    <form v-if="!isSigned && canWrite" id="noteForm" class="note-sections" novalidate @submit.prevent="sign">
                        <label v-for="section in format.sections" :key="section.key" class="note-section">
                            <span>{{ section.label }}</span>
                            <textarea
                                v-model="form.content[section.key]"
                                class="form-control"
                                rows="4"
                                :maxlength="sectionMax"
                                :placeholder="section.hint"
                                :aria-label="section.label"
                            ></textarea>
                        </label>
                        <p v-if="form.errors.content" class="invalid-feedback d-block">{{ form.errors.content }}</p>
                    </form>

                    <!-- signed, or someone else's: read only -->
                    <dl v-else class="note-read">
                        <template v-for="section in formatOf(note.format).sections" :key="section.key">
                            <dt>{{ section.label }}</dt>
                            <dd>{{ note.content[section.key] || '—' }}</dd>
                        </template>
                    </dl>

                    <template #footer>
                        <div v-if="!isSigned && canWrite" class="note-footer">
                            <small class="note-status" :class="{ 'is-busy': form.processing }"><i class="ti ti-device-floppy" aria-hidden="true"></i> {{ status }}</small>
                            <ActionButton v-if="last" action="copy" size="sm" @click="loadLast">Load last note</ActionButton>
                            <ActionButton action="sign" type="submit" form="noteForm" :disabled="form.processing || missing.length > 0" :title="missing.length ? `Still to write: ${missing.join(', ')}` : ''">
                                Sign note
                            </ActionButton>
                        </div>
                        <small v-else-if="isSigned" class="text-muted">
                            <i class="ti ti-lock" aria-hidden="true"></i> Signed {{ note.signed.at }}{{ note.signed.by ? ` by ${note.signed.by}` : '' }}. A signed note doesn't change.
                        </small>
                        <small v-else class="text-muted">Only the visit's provider writes this note.</small>
                    </template>
                </Card>

                <Card v-if="isSigned" title="Addenda" class="mt-3">
                    <ul v-if="note.addenda.length" class="note-addenda">
                        <li v-for="(a, i) in note.addenda" :key="i">
                            <small>{{ a.at }} · {{ a.by }}</small>
                            <p>{{ a.body }}</p>
                        </li>
                    </ul>
                    <p v-else class="text-muted">Nothing added since it was signed.</p>
                    <form v-if="canWrite" class="note-addendum" novalidate @submit.prevent="addAddendum">
                        <textarea v-model="addendum.body" class="form-control" rows="2" maxlength="5000" placeholder="Something to add, correct or clarify (dated and signed with your name)" aria-label="Addendum"></textarea>
                        <p v-if="addendum.errors.body" class="invalid-feedback d-block">{{ addendum.errors.body }}</p>
                        <ActionButton action="add" type="submit" size="sm" :disabled="addendum.processing || !addendum.body.trim()">Add addendum</ActionButton>
                    </form>
                </Card>
            </div>

            <div class="col-xl-4">
                <Card title="Earlier notes">
                    <p v-if="!earlier.length" class="text-muted mb-0">No earlier signed notes for {{ client.name }}.</p>
                    <ul v-else class="note-earlier">
                        <li v-for="(n, i) in earlier" :key="i" :class="{ 'is-open': opened === i }">
                            <button type="button" @click="opened = opened === i ? -1 : i">
                                <b>{{ n.when }}</b>
                                <small>{{ formatOf(n.format).label }} · {{ n.by }}</small>
                                <i class="ti ti-chevron-down" aria-hidden="true"></i>
                            </button>
                            <dl v-if="opened === i">
                                <template v-for="section in formatOf(n.format).sections" :key="section.key">
                                    <dt>{{ section.label }}</dt>
                                    <dd>{{ n.content[section.key] || '—' }}</dd>
                                </template>
                            </dl>
                        </li>
                    </ul>
                </Card>
            </div>
        </div>
    </AppPage>
</template>
