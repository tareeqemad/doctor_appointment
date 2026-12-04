<!--
    A client's diagnoses (ICD-10-CM), for their clinicians: the current ones, the primary first (the one a
    superbill names first), and what was resolved, folded away. A clinician adds one in a click from the codes
    they give most, or by typing a code or words ("F41", "anxiety") and picking with the arrows; makes another
    primary, or resolves one from a date; nothing is deleted.
-->
<script setup>
import ActionButton from '@/components/ActionButton.vue';
import Card from '@/components/Card.vue';
import DateInput from '@/components/DateInput.vue';
import { useWords } from '@/composables/useWords';
import { focus_first_error } from '@/autofocus';
import { get_data } from '@/helpers';
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    patientUlid: { type: String, required: true },
    /** { current, resolved (the latest), resolved_count, can_add } (PatientChart::diagnoses) */
    diagnoses: { type: Object, required: true },
});
const { peoplePath, oneProvider } = useWords();
const url = (path = '') => peoplePath(`/${props.patientUlid}/diagnoses${path}`);
const today = () => new Date().toLocaleDateString('en-CA'); // YYYY-MM-DD, the browser's own day

// ── Add: find a code, pick it, say since when ──────────────────────────
const adding = ref(false);
const search = ref('');
const found = ref([]);
const active = ref(0); // the match Enter picks, moved with the arrows
const picked = ref(null);
// what this clinician gives most: asked once, when Add first opens (not with every chart); less what the client has
// a long list stays short until asked: the primary and the first few, then "Show all"
const CURRENT_SHOWN = 5;
const showingAll = ref(false);
const currentShown = computed(() => (showingAll.value ? props.diagnoses.current : props.diagnoses.current.slice(0, CURRENT_SHOWN)));
const OFTEN_SHOWN = 6;
const often = ref([]);
let oftenAsked = false;
const oftenShown = computed(() => often.value.filter((code) => !props.diagnoses.current.some((diagnosis) => diagnosis.code === code.code)).slice(0, OFTEN_SHOWN));
const addForm = useForm({ code: '', diagnosed_on: today(), is_primary: false });
let timer = null;
let asked = 0; // the newest search: an older answer arriving late is dropped
watch(search, (text) => {
    clearTimeout(timer);
    const mine = ++asked;
    if (text.trim().length < 2) return (found.value = []);
    timer = setTimeout(async () => {
        const codes = await get_data('/diagnosis-codes/search', { search: text }, { loading: false });
        if (mine === asked) {
            found.value = codes;
            active.value = 0;
        }
    }, 250);
});
function startAdding() {
    addForm.reset();
    addForm.clearErrors();
    addForm.diagnosed_on = today();
    picked.value = null;
    search.value = '';
    adding.value = true;
    if (!oftenAsked) {
        oftenAsked = true;
        get_data('/diagnosis-codes/search', {}, { loading: false }).then((codes) => (often.value = codes));
    }
}
function pick(code) {
    picked.value = code;
    addForm.code = code.code;
    search.value = '';
    found.value = [];
}
function onSearchKey(event) {
    if (event.key === 'Escape') {
        event.preventDefault();
        return search.value ? (search.value = '') : (adding.value = false);
    }
    if (!found.value.length) return;
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        active.value = (active.value + (event.key === 'ArrowDown' ? 1 : -1) + found.value.length) % found.value.length;
    } else if (event.key === 'Enter') {
        event.preventDefault();
        pick(found.value[active.value]);
    }
}
const add = () => addForm.post(url(), { preserveScroll: true, onSuccess: () => (adding.value = false), onError: () => focus_first_error() });

// ── A current one: primary, or resolved from a date ────────────────────
const resolving = ref(null); // the ulid being resolved
const resolveForm = useForm({ change: 'resolve', resolved_on: today() });
function startResolving(diagnosis) {
    resolveForm.reset();
    resolveForm.clearErrors();
    resolveForm.resolved_on = today();
    resolving.value = diagnosis.ulid;
}
const resolve = (diagnosis) => resolveForm.patch(url(`/${diagnosis.ulid}`), { preserveScroll: true, onSuccess: () => (resolving.value = null) });
const makePrimary = (diagnosis) => router.patch(url(`/${diagnosis.ulid}`), { change: 'primary' }, { preserveScroll: true });
</script>

<template>
    <Card title="Diagnoses">
        <template v-if="diagnoses.can_add && !adding" #actions>
            <ActionButton action="add" size="sm" @click="startAdding" />
        </template>

        <form v-if="adding" class="diagnosis-add" novalidate @submit.prevent="add">
            <div v-if="!picked" class="patient-lookup">
                <label for="diagnosisSearch" class="visually-hidden-label">Code or words</label>
                <input
                    id="diagnosisSearch"
                    v-model="search"
                    v-autofocus
                    type="search"
                    class="form-control"
                    :class="{ 'is-invalid': addForm.errors.code }"
                    placeholder="Code or words, e.g. F41.1 or anxiety"
                    autocomplete="off"
                    role="combobox"
                    aria-controls="diagnosisMatches"
                    :aria-expanded="found.length > 0"
                    :aria-activedescendant="found.length ? `diagnosisMatch-${active}` : undefined"
                    @keydown="onSearchKey"
                />
                <ul v-if="found.length" id="diagnosisMatches" class="patient-matches diagnosis-matches" role="listbox">
                    <li v-for="(code, index) in found" :id="`diagnosisMatch-${index}`" :key="code.code" role="option" :aria-selected="index === active">
                        <button type="button" :class="{ 'is-active': index === active }" tabindex="-1" @click="pick(code)" @mouseenter="active = index">
                            <code class="constant-code">{{ code.code }}</code>
                            <span>{{ code.description }}</span>
                        </button>
                    </li>
                </ul>
                <small v-else-if="search.trim().length >= 2" class="text-muted">No code matches yet.</small>
                <div v-else-if="oftenShown.length" class="diagnosis-often">
                    <small class="text-muted">Often given</small>
                    <button v-for="code in oftenShown" :key="code.code" type="button" class="diagnosis-often-code" :title="code.description" @click="pick(code)">
                        <code class="constant-code">{{ code.code }}</code>
                        <span>{{ code.description }}</span>
                    </button>
                </div>
                <div v-if="addForm.errors.code" class="invalid-feedback d-block">{{ addForm.errors.code }}</div>
            </div>
            <template v-else>
                <p class="diagnosis-picked">
                    <code class="constant-code">{{ picked.code }}</code> {{ picked.description }}
                    <button type="button" class="plain-link" @click="picked = null">Change</button>
                </p>
                <div class="diagnosis-add-row">
                    <label for="diagnosisSince">Since</label>
                    <DateInput id="diagnosisSince" v-model="addForm.diagnosed_on" max-date="today" :class="{ 'is-invalid': addForm.errors.diagnosed_on }" />
                    <label v-if="diagnoses.current.length" class="form-check">
                        <input v-model="addForm.is_primary" class="form-check-input" type="checkbox" />
                        <span class="form-check-label">Primary</span>
                    </label>
                </div>
                <div v-if="addForm.errors.diagnosed_on" class="invalid-feedback d-block">{{ addForm.errors.diagnosed_on }}</div>
            </template>
            <div class="diagnosis-add-row">
                <ActionButton action="save" size="sm" type="submit" :disabled="!picked || addForm.processing" />
                <ActionButton action="cancel" size="sm" @click="adding = false" />
            </div>
        </form>

        <ul v-if="diagnoses.current.length" class="diagnosis-list">
            <li v-for="diagnosis in currentShown" :key="diagnosis.ulid" class="diagnosis-row" :class="{ 'is-primary': diagnosis.is_primary }">
                <code class="constant-code">{{ diagnosis.code }}</code>
                <div class="diagnosis-body">
                    <span class="diagnosis-name">{{ diagnosis.description }}<span v-if="diagnosis.is_primary" class="status tone-primary">Primary</span></span>
                    <small class="diagnosis-meta">Since {{ diagnosis.since }}<template v-if="!oneProvider()"> · {{ diagnosis.by }}</template></small>
                    <form v-if="resolving === diagnosis.ulid" class="diagnosis-add-row" novalidate @submit.prevent="resolve(diagnosis)">
                        <label :for="`resolvedOn-${diagnosis.ulid}`">Resolved on</label>
                        <DateInput :id="`resolvedOn-${diagnosis.ulid}`" v-model="resolveForm.resolved_on" :min-date="diagnosis.since_date" max-date="today" :class="{ 'is-invalid': resolveForm.errors.resolved_on }" />
                        <ActionButton action="save" size="sm" type="submit" :disabled="resolveForm.processing" />
                        <ActionButton action="cancel" size="sm" @click="resolving = null" />
                        <div v-if="resolveForm.errors.resolved_on" class="invalid-feedback d-block">{{ resolveForm.errors.resolved_on }}</div>
                    </form>
                </div>
                <div v-if="diagnoses.can_add && resolving !== diagnosis.ulid" class="diagnosis-actions">
                    <button v-if="!diagnosis.is_primary" type="button" class="plain-link" @click="makePrimary(diagnosis)">Make primary</button>
                    <button type="button" class="plain-link" @click="startResolving(diagnosis)">Resolve</button>
                </div>
            </li>
        </ul>
        <p v-else-if="!adding" class="chart-empty">No diagnoses yet.</p>
        <button v-if="diagnoses.current.length > CURRENT_SHOWN" type="button" class="plain-link diagnosis-more" @click="showingAll = !showingAll">
            {{ showingAll ? 'Show fewer' : `Show all ${diagnoses.current.length}` }}
        </button>

        <details v-if="diagnoses.resolved.length" class="diagnosis-resolved">
            <summary>Resolved ({{ diagnoses.resolved_count.toLocaleString() }})<template v-if="diagnoses.resolved_count > diagnoses.resolved.length"> · the latest {{ diagnoses.resolved.length }}</template></summary>
            <ul class="diagnosis-list">
                <li v-for="diagnosis in diagnoses.resolved" :key="diagnosis.ulid" class="diagnosis-row">
                    <code class="constant-code">{{ diagnosis.code }}</code>
                    <div class="diagnosis-body">
                        <span class="diagnosis-name">{{ diagnosis.description }}</span>
                        <small class="diagnosis-meta">{{ diagnosis.since }} – {{ diagnosis.until }}<template v-if="!oneProvider()"> · {{ diagnosis.by }}</template></small>
                    </div>
                </li>
            </ul>
        </details>
    </Card>
</template>
