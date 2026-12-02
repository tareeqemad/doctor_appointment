<!--
    The words of one client message, written once for every privacy level. Beside them, as they're
    typed: what a client at each level gets (filled in by the server, MessageWords), what it costs as a
    text, and what's wrong. Used by Settings → Message wording and the platform's.

    <form id="wordingForm" @submit.prevent="save">
        <WordingEditor :form="form" :kind="kind" :sent-when="…" :tokens="tokens" preview-url="/settings/messages/preview" />
    </form>
    form: useForm({ subject, body, seen })
-->
<script setup>
import FilterField from '@/components/index/FilterField.vue';
import { get_data } from '@/helpers';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    form: { type: Object, required: true },
    kind: { type: String, required: true },
    sentWhen: String,
    tokens: { type: Array, required: true },
    previewUrl: { type: String, required: true },
    /** The level shown first: the clinic's own. */
    privacy: { type: String, default: 'discreet' },
});

const level = ref(props.privacy);
const preview = ref(null);
const subjectInput = ref(null);
const bodyInput = ref(null);
const fields = { subject: subjectInput, body: bodyInput };
const lastField = ref('body');

/** A fact goes where the cursor was, in the field last used, with a space from the word before it. */
async function insert(token) {
    const field = lastField.value;
    const input = fields[field].value;
    const value = props.form[field] ?? '';
    const [start, end] = [input.selectionStart ?? value.length, input.selectionEnd ?? value.length];
    const added = (start > 0 && !/\s/.test(value[start - 1]) ? ' ' : '') + token;
    props.form[field] = value.slice(0, start) + added + value.slice(end);
    await nextTick();
    input.focus();
    input.setSelectionRange(start + added.length, start + added.length);
}

/** Only the latest words are previewed: new typing calls off the request still on its way. */
let pending = null;
let timer = null;
async function load() {
    pending?.abort();
    const request = (pending = new AbortController());
    try {
        preview.value = await get_data(props.previewUrl, { kind: props.kind, subject: props.form.subject, body: props.form.body }, { loading: false, signal: request.signal });
    } catch {
        // called off, or the toast said it; the last preview stays
    }
}
watch(
    () => [props.form.subject, props.form.body],
    () => {
        clearTimeout(timer);
        timer = setTimeout(load, preview.value ? 250 : 0);
    },
    { immediate: true },
);
onBeforeUnmount(() => {
    clearTimeout(timer);
    pending?.abort();
});

const shown = computed(() => preview.value?.levels.find((l) => l.level === level.value));
const problems = computed(() => preview.value?.problems ?? []);
/** The text around its link, to show the link as one. */
const parts = computed(() => shown.value?.text.split('[link]') ?? []);
const cost = computed(() => {
    const segments = shown.value?.segments;
    if (!segments) return '';
    return `${segments.characters} characters · ${segments.parts === 1 ? '1 text' : `${segments.parts} texts`}`;
});
</script>

<template>
    <div class="wording-editor">
        <div class="wording-write">
            <p v-if="sentWhen" class="form-note"><i class="ti ti-send" aria-hidden="true"></i> {{ sentWhen }}</p>

            <FilterField label="Message" for="wordingBody" :error="form.errors.body">
                <textarea
                    id="wordingBody"
                    ref="bodyInput"
                    v-model="form.body"
                    v-autofocus
                    class="form-control wording-body"
                    :class="{ 'is-invalid': form.errors.body }"
                    rows="4"
                    maxlength="320"
                    @focus="lastField = 'body'"
                ></textarea>
            </FilterField>

            <div class="wording-tokens" role="group" aria-label="Add a fact where the cursor is">
                <span class="wording-tokens-label">Add</span>
                <button v-for="token in tokens" :key="token.token" type="button" class="wording-token" :title="`${token.token}: ${token.hint}`" @mousedown.prevent @click="insert(token.token)">
                    {{ token.label }}
                </button>
            </div>

            <FilterField label="Email subject" for="wordingSubject" :error="form.errors.subject">
                <input
                    id="wordingSubject"
                    ref="subjectInput"
                    v-model="form.subject"
                    class="form-control"
                    :class="{ 'is-invalid': form.errors.subject }"
                    maxlength="80"
                    @focus="lastField = 'subject'"
                />
            </FilterField>

            <ul v-if="problems.length" class="wording-problems" aria-live="polite">
                <li v-for="problem in problems" :key="problem"><i class="ti ti-alert-triangle" aria-hidden="true"></i> {{ problem }}</li>
            </ul>

            <p class="form-note">
                Every message starts with the clinic's name and ends with its private link (a first message also says how to stop texts). Who it's with, a greeting and the
                video link appear only for clients who chose to see them: write it once, it reads right at every level.
            </p>
        </div>

        <aside class="wording-preview" aria-label="As clients get it">
            <div class="segmented" role="radiogroup" aria-label="Privacy level">
                <button
                    v-for="option in preview?.levels ?? []"
                    :key="option.level"
                    type="button"
                    role="radio"
                    :aria-checked="level === option.level"
                    :class="{ 'is-current': level === option.level }"
                    @click="level = option.level"
                >
                    {{ option.label }}
                </button>
            </div>

            <template v-if="shown">
                <p class="message-bubble" aria-live="polite">
                    <template v-for="(part, i) in parts" :key="i">
                        {{ part }}<span v-if="i < parts.length - 1" class="wording-link">link</span>
                    </template>
                </p>
                <p class="wording-cost" :class="{ 'is-costly': shown.segments.parts > 1 }">
                    <i class="ti ti-message" aria-hidden="true"></i> {{ cost }}<template v-if="shown.segments.parts > 1">: each counts as a text</template>
                </p>
                <p v-if="shown.segments.unicode.length" class="wording-cost is-costly">
                    <i class="ti ti-alert-triangle" aria-hidden="true"></i> {{ shown.segments.unicode.join(' ') }} isn't in the plain text alphabet: each text holds 70
                    characters instead of 160.
                </p>
                <p class="wording-email"><i class="ti ti-mail" aria-hidden="true"></i> {{ shown.subject }}</p>
            </template>
        </aside>
    </div>
</template>
