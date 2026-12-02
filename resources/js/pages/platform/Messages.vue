<script setup>
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import WordingEditor from '@/components/messages/WordingEditor.vue';
import { focus_first_error } from '@/autofocus';
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    messages: Array,
    clinics: Number,
    tokens: Array,
    versions: Array,
});

const groups = [
    { key: 'booking', title: 'When it’s booked' },
    { key: 'before', title: 'Before the visit' },
    { key: 'changes', title: 'Changes and cancellations' },
];
const inGroup = (key) => props.messages.filter((message) => message.group === key);

const editing = ref(null);
const isOpen = computed({ get: () => editing.value !== null, set: (open) => !open && (editing.value = null) });
const message = computed(() => props.messages.find((m) => m.kind === editing.value));
const form = useForm({ subject: '', body: '', seen: '' });
/** The clinics a save reaches now: the active ones that kept the suggestion. */
const reaches = computed(() => Math.max(props.clinics - (message.value?.own_clinics ?? 0), 0));
const plural = (count, one, many) => `${count} ${count === 1 ? one : many}`;

function open(row) {
    editing.value = row.kind;
    form.defaults({ subject: row.subject, body: row.body, seen: row.seen });
    form.reset();
    form.clearErrors();
}

/** Every version, loaded when the editor opens (a few rows a kind). */
function loadVersions() {
    router.reload({ only: ['versions'], data: { kind: editing.value } });
}

function use(version) {
    form.subject = version.subject;
    form.body = version.body;
}

function save() {
    form.put(`/platform/messages/${editing.value}`, { preserveScroll: true, onSuccess: () => (editing.value = null), onError: () => focus_first_error() });
}
</script>

<template>
    <AppPage title="Message wording" subtitle="The words every clinic’s messages to clients say until it writes its own. A save reaches those clinics at once; the others are told.">
        <Card flush>
            <div class="data-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Message</th>
                            <th>What a discreet client gets</th>
                            <th>Version</th>
                            <th class="num">Clinics with their own words</th>
                        </tr>
                    </thead>
                    <tbody v-for="group in groups" :key="group.key">
                        <tr class="wording-group">
                            <th colspan="4">{{ group.title }}</th>
                        </tr>
                        <tr v-for="row in inGroup(group.key)" :key="row.kind" class="is-clickable" tabindex="0" @click="open(row)" @keydown.enter="open(row)">
                            <td>
                                <span class="cell-main">{{ row.label }}</span>
                                <span class="cell-sub">{{ row.sent_when }}</span>
                            </td>
                            <td class="wording-example">{{ row.example }}</td>
                            <td>
                                <span class="cell-main">{{ row.version ? `Version ${row.version}` : 'Original' }}</span>
                                <span v-if="row.by" class="cell-sub">{{ row.by }}, {{ row.at }}</span>
                            </td>
                            <td class="num">{{ row.own_clinics }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>

        <Modal v-model="isOpen" :title="message?.label ?? ''" size="xl" @opened="loadVersions">
            <template v-if="message">
                <p v-if="form.errors.seen" class="wording-alert tone-warning" role="alert"><i class="ti ti-alert-triangle" aria-hidden="true"></i> {{ form.errors.seen }}</p>

                <form id="wordingForm" novalidate @submit.prevent="save">
                    <WordingEditor :form="form" :kind="message.kind" :sent-when="message.sent_when" :tokens="tokens" preview-url="/platform/messages/preview" />
                </form>

                <h3 class="form-section-title mt-4">Versions</h3>
                <ol class="wording-versions">
                    <li v-for="version in versions ?? []" :key="version.version">
                        <span class="wording-version-head">
                            <b>{{ version.version ? `Version ${version.version}` : 'Original' }}</b>
                            <span v-if="version.by" class="text-muted">{{ version.by }}, {{ version.at }}</span>
                            <ActionButton action="edit" size="sm" subtle @click="use(version)">Use these words</ActionButton>
                        </span>
                        <span>{{ version.body }}</span>
                    </li>
                </ol>
            </template>

            <template #footer>
                <span class="wording-changed">
                    Reaches {{ plural(reaches, 'clinic', 'clinics') }} now<template v-if="message?.own_clinics">; {{ plural(message.own_clinics, 'clinic', 'clinics') }} with their own words are told</template>.
                </span>
                <ActionButton action="cancel" @click="editing = null" />
                <ActionButton action="save" type="submit" form="wordingForm" :disabled="!form.isDirty || form.processing">Save as a new version</ActionButton>
            </template>
        </Modal>
    </AppPage>
</template>
