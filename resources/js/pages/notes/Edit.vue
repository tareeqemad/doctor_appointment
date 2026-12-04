<script setup>
import { useWords } from '@/composables/useWords';
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { get_data } from '@/helpers';
import { Link, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const { w, peoplePath } = useWords();

const props = defineProps({
    visit: Object,
    client: Object,
    note: Object,
    earlier: Array,
    formats: Array,
    canWrite: Boolean,
    isHeld: Boolean,
    sectionMax: Number,
    aiDrafts: Boolean,
    summaryMax: Number,
    billing: Object, // { procedure_code, procedure_label, fee, fee_label, diagnoses }: what the session is billed as, and for
    procedureCodes: Array, // the clinic's CPT list
});

const isSigned = computed(() => props.note.signed !== null);
const form = useForm({ format: props.note.format, content: { ...props.note.content }, ai_drafted: props.note.ai_drafted });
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

// ── What the session is billed as: its type's code and fee, changed here when the session was different ──
const billingForm = useForm({ procedure_code: props.billing.procedure_code ?? '', fee: props.billing.fee ?? '' });
const saveBilling = () =>
    billingForm
        .transform((d) => ({ procedure_code: d.procedure_code || null, fee: d.fee === '' ? null : d.fee }))
        .patch(`/visits/${props.visit.ulid}/billing`, { preserveScroll: true, only: ['billing'], onSuccess: () => billingForm.defaults() });

// Another visit's note on the same page (Sign → the next one): the form starts again from that note.
watch(
    () => props.visit.ulid,
    (ulid) => {
        clearTimeout(timer);
        editing = ulid;
        form.defaults({ format: props.note.format, content: { ...props.note.content }, ai_drafted: props.note.ai_drafted });
        summary.value = '';
        copiedFrom.value = null;
        form.reset();
        form.clearErrors();
        status.value = savedStatus();
        opened.value = 0;
    },
);

/** The sections still empty: signing needs them all. */
const missing = computed(() => format.value.sections.filter((s) => !(form.content[s.key] ?? '').trim()).map((s) => s.label));
const confirmingSign = ref(false);
const askToSign = () => {
    clearTimeout(timer);
    confirmingSign.value = true;
};
// a full new page after: the next note opens from scratch, nothing carried over
const sign = () => form.post(`${noteUrl(editing)}/sign`, { preserveState: false, onFinish: () => (confirmingSign.value = false) });

/**
 * "Load last note": the client's last signed note as a starting point. The same sections are copied;
 * from another format, its text goes into the first section. Text already written is kept unless replaced.
 */
const last = computed(() => props.earlier[0] ?? null);
/** Set once the last note was copied in: a reminder stays until every copied line was read and changed. */
const copiedFrom = ref(null);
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
    copiedFrom.value = last.value.when;
}

// ── A draft from the provider's own lines about the session (only those go; the name is taken out) ──
const summary = ref('');
const drafting = ref(false);
const draftError = ref('');
async function draftNote() {
    const written = Object.values(form.content).some((text) => (text ?? '').trim());
    if (written && !confirm('Replace what you wrote with the draft?')) return;
    drafting.value = true;
    draftError.value = '';
    try {
        const { content } = await get_data(`${noteUrl(editing)}/draft`, { format: form.format, summary: summary.value }, { loading: false });
        form.content = { ...content };
        form.ai_drafted = true;
    } catch (error) {
        draftError.value = error.errors?.summary?.[0] ?? '';
    } finally {
        drafting.value = false;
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
        :subtitle="`${visit.when} · ${visit.what} #${visit.session}${visit.together ? ' together' : ''}`"
        :breadcrumbs="[{ label: 'Notes', url: '/notes' }]"
    >
        <div class="row g-3">
            <div class="col-xl-8">
                <Card :title="isSigned ? 'Signed note' : 'Progress note'">
                    <template #actions>
                        <StatusBadge :status="visit.status" />
                        <Link v-if="visit.group" :href="peoplePath(`/together/${visit.group}`)" class="plain-link"><i class="ti ti-users" aria-hidden="true"></i> {{ visit.together }}'s page</Link>
                        <Link v-else :href="peoplePath(`/${client.ulid}`)" class="plain-link"><i class="ti ti-id" aria-hidden="true"></i> Chart</Link>
                        <div v-if="!isSigned && canWrite" class="segmented" role="group" aria-label="Note format">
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

                    <!-- a draft from a few lines (when the clinic turned it on) -->
                    <div v-if="aiDrafts && !isSigned" class="note-draft">
                        <b><i class="ti ti-wand" aria-hidden="true"></i> Draft from your notes</b>
                        <textarea
                            v-model="summary"
                            class="form-control"
                            rows="3"
                            :maxlength="summaryMax"
                            :placeholder="w('A few lines about the :visit, as you\'d jot them: what came up, what you did, how they responded, what\'s next. No names.')"
                            :aria-label="w('Your notes from the :visit')"
                        ></textarea>
                        <div class="note-draft-actions">
                            <ActionButton action="write" size="sm" :disabled="drafting || summary.trim().length < 20" @click="draftNote">
                                {{ drafting ? 'Drafting…' : `Draft as ${format.label}` }}
                            </ActionButton>
                            <small>{{ w('Only these lines are sent, without the :person\'s name. Nothing is recorded; nothing is used to train AI.') }}</small>
                        </div>
                        <p v-if="draftError" class="invalid-feedback d-block mb-0">{{ draftError }}</p>
                    </div>
                    <p v-if="form.ai_drafted" class="note-ai-flag">
                        <i class="ti ti-wand" aria-hidden="true"></i>
                        <span v-if="!isSigned">Drafted by AI from your notes. Read and correct every section before you sign.</span>
                        <span v-else>Started from an AI draft of the provider's notes; reviewed and signed by the provider.</span>
                    </p>

                    <!-- writing -->
                    <form v-if="!isSigned && canWrite" id="noteForm" class="note-sections" novalidate @submit.prevent="askToSign">
                        <p v-if="copiedFrom" class="note-copied">
                            <i class="ti ti-copy" aria-hidden="true"></i>
                            <span>Copied from the note of <b>{{ copiedFrom }}</b>{{ w('. Update every section to today\'s :visit before you sign.') }}</span>
                        </p>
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
                        <small v-else class="text-muted">{{ isHeld ? w("Only the :visit's provider writes this note.") : w('A note is written once the :visit has happened.') }}</small>
                    </template>
                </Card>

                <Modal v-model="confirmingSign" title="Sign this note?" size="sm">
                    <p class="mb-2">
                        {{ client.name }} · {{ visit.when }}<br />
                        <small class="text-muted">{{ format.label }}<template v-if="form.ai_drafted"> · started from an AI draft</template></small>
                    </p>
                    <p class="note-sign-final"><i class="ti ti-lock" aria-hidden="true"></i> Once signed it can't be changed. Anything later is added as a dated addendum.</p>
                    <p v-if="copiedFrom" class="note-copied mb-0"><i class="ti ti-copy" aria-hidden="true"></i> Parts were copied from {{ copiedFrom }}: be sure they describe today.</p>
                    <template #footer>
                        <ActionButton action="cancel" @click="confirmingSign = false">Keep writing</ActionButton>
                        <ActionButton action="sign" :disabled="form.processing" @click="sign">{{ form.processing ? 'Signing…' : 'Sign note' }}</ActionButton>
                    </template>
                </Modal>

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
                <Card title="Billing" class="mb-3">
                    <div class="note-billing">
                        <span class="note-billing-label">Diagnoses</span>
                        <ul v-if="billing.diagnoses.length" class="note-billing-diagnoses">
                            <li v-for="diagnosis in billing.diagnoses" :key="diagnosis.code" :class="{ 'is-primary': diagnosis.is_primary }">
                                <code class="constant-code">{{ diagnosis.code }}</code>
                                <span>{{ diagnosis.description }}<small v-if="diagnosis.is_primary" class="text-muted"> · primary</small></span>
                            </li>
                        </ul>
                        <p v-else class="note-billing-missing">None on the chart yet: a superbill needs one.</p>
                        <Link :href="peoplePath(`/${client.ulid}`)" class="plain-link">{{ billing.diagnoses.length ? 'Change on the chart' : 'Add on the chart' }}</Link>
                    </div>
                    <form v-if="canWrite" class="note-billing" novalidate @submit.prevent="saveBilling">
                        <label for="billingCode" class="note-billing-label">Billed as</label>
                        <select id="billingCode" v-model="billingForm.procedure_code" class="form-select" :class="{ 'is-invalid': billingForm.errors.procedure_code }">
                            <option value="">Not set</option>
                            <option v-for="code in procedureCodes" :key="code.value" :value="code.value">{{ code.value }} · {{ code.label }}</option>
                        </select>
                        <label for="billingFee" class="note-billing-label">Fee (USD)</label>
                        <input id="billingFee" v-model="billingForm.fee" type="number" min="0" max="99999" step="0.01" inputmode="decimal" class="form-control" :class="{ 'is-invalid': billingForm.errors.fee }" placeholder="No fee yet" />
                        <div v-if="billingForm.errors.fee || billingForm.errors.procedure_code" class="invalid-feedback d-block">{{ billingForm.errors.fee || billingForm.errors.procedure_code }}</div>
                        <ActionButton v-if="billingForm.isDirty" action="save" size="sm" type="submit" :disabled="billingForm.processing" />
                    </form>
                    <dl v-else class="note-billing">
                        <dt class="note-billing-label">Billed as</dt>
                        <dd>{{ billing.procedure_code ? `${billing.procedure_code} · ${billing.procedure_label}` : 'Not set' }}</dd>
                        <dt class="note-billing-label">Fee</dt>
                        <dd>{{ billing.fee_label ?? 'No fee yet' }}</dd>
                    </dl>
                </Card>
                <Card title="Earlier notes">
                    <p v-if="!earlier.length" class="text-muted mb-0">No earlier signed notes for {{ client.name }}.</p>
                    <ul v-else class="note-earlier">
                        <li v-for="(n, i) in earlier" :key="i" :class="{ 'is-open': opened === i }">
                            <button type="button" @click="opened = opened === i ? -1 : i">
                                <b>{{ n.when }}</b>
                                <small>{{ formatOf(n.format).label }}<template v-if="n.by"> · {{ n.by }}</template></small>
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
