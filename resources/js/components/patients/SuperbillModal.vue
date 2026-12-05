<!--
    A new superbill for a client: the provider and the period (last month to start), the sessions in it,
    each line as it will be billed (place of service, modifiers and paid can be changed), the diagnoses by
    letter, and what is still missing. Issued only when nothing is: what is shown here is what is issued.
-->
<script setup>
import ActionButton from '@/components/ActionButton.vue';
import DateInput from '@/components/DateInput.vue';
import Modal from '@/components/Modal.vue';
import FilterField from '@/components/index/FilterField.vue';
import { useWords } from '@/composables/useWords';
import { get_data, money } from '@/helpers';
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const { peoplePath } = useWords();

const props = defineProps({
    modelValue: Boolean,
    patient: { type: Object, required: true },
});
const emit = defineEmits(['update:modelValue']);

const draft = ref(null);
const loading = ref(false);
const query = ref({ provider: null, from: null, to: null, sessions: null });
const changes = ref({});

/**
 * Asks the server what the superbill would be. Fresh: a new provider or period, so what staff changed on
 * the lines starts over. The new lines' values are filled in before they are shown.
 */
async function load(fresh = false) {
    loading.value = true;
    try {
        // what isn't chosen yet is left out, so the server picks it (a provider, last month, every session)
        const chosen = Object.fromEntries(Object.entries(query.value).filter(([, value]) => value !== null));
        const kept = fresh ? {} : changes.value;
        const next = await get_data(peoplePath(`/${props.patient.ulid}/superbills/preview`), { ...chosen, changes: kept }, { loading: false });
        // each line starts as previewed; what staff change stays theirs until the period or provider changes
        changes.value = Object.fromEntries(
            next.lines.map((line) => [line.key, kept[line.key] ?? { place_of_service: line.place_of_service, modifiers: line.modifiers ?? '', paid: line.paid }]),
        );
        draft.value = next;
        query.value = { provider: next.provider, from: next.from, to: next.to, sessions: next.sessions.filter((s) => s.chosen).map((s) => s.ulid) };
    } finally {
        loading.value = false;
    }
}

watch(() => props.modelValue, (open) => {
    if (open) {
        draft.value = null;
        query.value = { provider: null, from: null, to: null, sessions: null };
        form.clearErrors();
        load(true);
    }
});

/** A new provider or period lists its own sessions, all chosen. */
function reload() {
    query.value.sessions = null;
    load(true);
}
/** A whole new period only: not the dates the preview just set, nor a date half typed. */
function changePeriod() {
    if (!query.value.from || !query.value.to || (query.value.from === draft.value?.from && query.value.to === draft.value?.to)) {
        return;
    }
    reload();
}
function toggle(session) {
    const chosen = new Set(query.value.sessions);
    chosen.has(session.ulid) ? chosen.delete(session.ulid) : chosen.add(session.ulid);
    query.value.sessions = [...chosen];
    load();
}

const paidCents = computed(() => (draft.value?.lines ?? []).reduce((sum, line) => sum + Math.round(Number(changes.value[line.key]?.paid ?? 0) * 100), 0));
const canIssue = computed(() => !loading.value && draft.value && draft.value.lines.length > 0 && draft.value.missing.length === 0);

const form = useForm({});
function issue() {
    form.transform(() => ({
        provider: query.value.provider,
        sessions: [...new Set(draft.value.lines.map((line) => line.session))], // a session with an add-on has two lines
        changes: Object.fromEntries(draft.value.lines.map((line) => [line.key, { ...changes.value[line.key], modifiers: (changes.value[line.key].modifiers || '').toUpperCase().replace(/\s/g, '') || null }])),
    })).post(peoplePath(`/${props.patient.ulid}/superbills`), { preserveScroll: true, onSuccess: () => emit('update:modelValue', false) });
}
const errors = computed(() => Object.values(form.errors));
</script>

<template>
    <Modal :model-value="modelValue" :title="`New superbill for ${patient.name}`" size="xl" @update:model-value="emit('update:modelValue', $event)">
        <template #toolbar>
            <div v-if="draft" class="superbill-query">
                <FilterField v-if="draft.providers.length > 1" label="Provider" for="superbillProvider">
                    <select id="superbillProvider" v-model="query.provider" class="form-select" @change="reload">
                        <option v-for="provider in draft.providers" :key="provider.value" :value="provider.value">{{ provider.label }}</option>
                    </select>
                </FilterField>
                <FilterField label="From" for="superbillFrom">
                    <DateInput id="superbillFrom" v-model="query.from" :max-date="query.to || 'today'" @update:model-value="changePeriod" />
                </FilterField>
                <FilterField label="To" for="superbillTo">
                    <DateInput id="superbillTo" v-model="query.to" :min-date="query.from" max-date="today" @update:model-value="changePeriod" />
                </FilterField>
            </div>
        </template>

        <p v-if="!draft" class="chart-empty">Loading…</p>
        <template v-else>
            <section v-if="draft.sessions.length" class="superbill-block">
                <h3 class="superbill-heading">Sessions in this period</h3>
                <div class="superbill-sessions">
                    <button v-for="session in draft.sessions" :key="session.ulid" type="button" class="superbill-session" :class="{ 'is-chosen': session.chosen }" :aria-pressed="session.chosen" @click="toggle(session)">
                        <i class="ti" :class="session.chosen ? 'ti-square-check' : 'ti-square'" aria-hidden="true"></i> {{ session.label }}
                    </button>
                </div>
            </section>

            <section v-if="draft.lines.length" class="superbill-block">
                <h3 class="superbill-heading">As billed</h3>
                <div class="table-responsive">
                    <table class="table superbill-lines">
                        <thead>
                            <tr><th>Date</th><th>Place</th><th>CPT</th><th>Modifiers</th><th>Diagnoses</th><th class="text-end">Minutes</th><th class="text-end">Fee</th><th class="text-end">Paid</th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="line in draft.lines" :key="line.key">
                                <td>{{ line.date }}</td>
                                <td>
                                    <select v-model="changes[line.key].place_of_service" class="form-select form-select-sm" :aria-label="`Place of service, ${line.date} ${line.procedure_code}`">
                                        <option v-for="place in draft.places" :key="place.value" :value="place.value">{{ place.label }}</option>
                                    </select>
                                </td>
                                <td>{{ line.procedure_code }}</td>
                                <td><input v-model="changes[line.key].modifiers" class="form-control form-control-sm superbill-modifiers" placeholder="None" maxlength="11" :aria-label="`Modifiers, ${line.date} ${line.procedure_code}`" /></td>
                                <td>
                                    <span v-if="line.pointers">{{ line.pointers }} <small class="text-muted">({{ line.diagnoses.join(', ') }})</small></span>
                                    <span v-else class="text-danger">None</span>
                                </td>
                                <td class="text-end">{{ line.minutes ?? '' }}</td>
                                <td class="text-end">{{ money(line.fee_cents) }}</td>
                                <td class="text-end"><input v-model="changes[line.key].paid" class="form-control form-control-sm superbill-paid" inputmode="decimal" :aria-label="`Paid, ${line.date} ${line.procedure_code}`" /></td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr><td colspan="6" class="text-end">Total</td><td class="text-end">{{ money(draft.totals.fee_cents) }}</td><td class="text-end">{{ money(paidCents) }}</td></tr>
                        </tfoot>
                    </table>
                </div>
            </section>

            <section v-if="draft.diagnoses.length" class="superbill-block">
                <h3 class="superbill-heading">Diagnoses</h3>
                <ul class="superbill-diagnoses">
                    <li v-for="diagnosis in draft.diagnoses" :key="diagnosis.letter"><strong>{{ diagnosis.letter }}</strong> {{ diagnosis.code }} · {{ diagnosis.description }}</li>
                </ul>
                <p v-if="draft.orders.length" class="text-muted mb-0">
                    Each session's order is set by its provider beside the note:
                    <template v-for="(order, index) in draft.orders" :key="order.note"><template v-if="index">, </template><Link :href="order.note">{{ order.date }} {{ order.pointers || 'none' }}</Link></template>.
                </p>
            </section>

            <section v-if="draft.missing.length" class="superbill-missing" role="status">
                <h3 class="superbill-heading"><i class="ti ti-alert-triangle" aria-hidden="true"></i> Before it can be issued</h3>
                <ul><li v-for="item in draft.missing" :key="item">{{ item }}</li></ul>
            </section>
            <p v-else class="superbill-ready"><i class="ti ti-circle-check" aria-hidden="true"></i> Ready: everything an insurer asks for is here.</p>

            <ul v-if="errors.length" class="superbill-missing"><li v-for="error in errors" :key="error">{{ error }}</li></ul>
        </template>

        <template #footer>
            <ActionButton action="cancel" @click="emit('update:modelValue', false)" />
            <ActionButton action="save" label="Issue superbill" :disabled="!canIssue || form.processing" @click="issue" />
        </template>
    </Modal>
</template>
