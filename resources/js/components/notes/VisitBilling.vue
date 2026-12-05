<script setup>
// The Billing card beside a note: the diagnoses the session is billed for, in the order its provider sets
// (A to D, what every superbill line points at), and the codes it is billed as (the main one, then add-ons).
// Both are fixed while the session is on an issued superbill.
import ActionButton from '@/components/ActionButton.vue';
import { useWords } from '@/composables/useWords';
import { Link, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

const { peoplePath } = useWords();

const props = defineProps({
    visit: Object,
    client: Object,
    // { procedures: [{ procedure_code, label, units, fee, fee_label }], total_label, is_locked,
    //   diagnoses: [{ id, code, description, is_primary }] (A first), diagnosis_choices: same shape }
    billing: Object,
    procedureCodes: Array, // the clinic's CPT list, each with is_add_on
    feesByCode: Object, // code => the clinic's fee for it, in dollars
    canWrite: Boolean,
});

const MAX_PROCEDURES = 4; // UpdateVisitBillingRequest::MAX_PROCEDURES
const MAX_DIAGNOSES = 4; // PointDiagnoses::MAX
const LETTERS = ['A', 'B', 'C', 'D'];
const editable = computed(() => props.canWrite && !props.billing.is_locked);

// ── The diagnoses, A first: picked from the client's of that day, moved up and down ──
const idsFromBilling = () => props.billing.diagnoses.map((diagnosis) => diagnosis.id);
const diagnosesForm = useForm({ diagnoses: idsFromBilling() });
const choiceOf = (id) => props.billing.diagnosis_choices.find((diagnosis) => diagnosis.id === id) ?? props.billing.diagnoses.find((diagnosis) => diagnosis.id === id);
const unchosen = computed(() => props.billing.diagnosis_choices.filter((diagnosis) => !diagnosesForm.diagnoses.includes(diagnosis.id)));
const moveDiagnosis = (index, by) => {
    const list = [...diagnosesForm.diagnoses];
    [list[index], list[index + by]] = [list[index + by], list[index]];
    diagnosesForm.diagnoses = list;
};
const addDiagnosis = (event) => {
    if (event.target.value) diagnosesForm.diagnoses.push(Number(event.target.value));
    event.target.value = '';
};
const saveDiagnoses = () =>
    diagnosesForm.patch(`/visits/${props.visit.ulid}/diagnoses`, {
        preserveScroll: true,
        only: ['billing'],
        onSuccess: () => diagnosesForm.defaults({ diagnoses: idsFromBilling() }).reset(),
    });

// ── The codes: the type's code and fee, then add-ons (90785); a code's fee starts as the clinic's fee for it ──
const isAddOn = (code) => props.procedureCodes.find((option) => option.value === code)?.is_add_on ?? false;
const linesFromBilling = () => props.billing.procedures.map((line) => ({ procedure_code: line.procedure_code, units: line.units, fee: line.fee ?? '' }));
const codesForm = useForm({ procedures: linesFromBilling() });
const addLine = () => codesForm.procedures.push({ procedure_code: '', units: 1, fee: '' });
const removeLine = (index) => codesForm.procedures.splice(index, 1);
const pickCode = (line) => {
    if (line.fee === '' || line.fee === null) line.fee = props.feesByCode[line.procedure_code] ?? '';
};
const lineError = (index) => ['procedure_code', 'units', 'fee'].map((field) => codesForm.errors[`procedures.${index}.${field}`]).find(Boolean);
const addOnFirst = computed(() => codesForm.procedures.length > 0 && isAddOn(codesForm.procedures[0].procedure_code));
const saveCodes = () =>
    codesForm
        .transform((data) => ({ procedures: data.procedures.map((line) => ({ ...line, fee: line.fee === '' ? null : line.fee })) }))
        .patch(`/visits/${props.visit.ulid}/billing`, {
            preserveScroll: true,
            only: ['billing'],
            onSuccess: () => codesForm.defaults({ procedures: linesFromBilling() }).reset(),
        });

// Another visit's note on the same page (Sign → the next one): both forms start again from that visit.
watch(
    () => props.visit.ulid,
    () => {
        diagnosesForm.defaults({ diagnoses: idsFromBilling() }).reset();
        codesForm.defaults({ procedures: linesFromBilling() }).reset();
    },
);
</script>

<template>
    <div class="note-billing">
        <span class="note-billing-label">Diagnoses</span>
        <template v-if="editable && billing.diagnosis_choices.length">
            <ol v-if="diagnosesForm.diagnoses.length" class="note-billing-diagnoses">
                <li v-for="(id, index) in diagnosesForm.diagnoses" :key="id" :class="{ 'is-primary': choiceOf(id)?.is_primary }">
                    <b class="note-billing-letter">{{ LETTERS[index] }}</b>
                    <code class="constant-code">{{ choiceOf(id)?.code }}</code>
                    <span>{{ choiceOf(id)?.description }}</span>
                    <span class="note-billing-moves">
                        <ActionButton action="move-up" size="sm" icon-only :label="`Move ${choiceOf(id)?.code} up`" :disabled="index === 0" @click="moveDiagnosis(index, -1)" />
                        <ActionButton action="move-down" size="sm" icon-only :label="`Move ${choiceOf(id)?.code} down`" :disabled="index === diagnosesForm.diagnoses.length - 1" @click="moveDiagnosis(index, 1)" />
                        <ActionButton action="delete" size="sm" icon-only :label="`Leave out ${choiceOf(id)?.code}`" @click="diagnosesForm.diagnoses.splice(index, 1)" />
                    </span>
                </li>
            </ol>
            <p v-else class="note-billing-missing">None picked: a superbill needs one.</p>
            <select v-if="unchosen.length && diagnosesForm.diagnoses.length < MAX_DIAGNOSES" class="form-select" aria-label="Add a diagnosis" @change="addDiagnosis">
                <option value="">Add a diagnosis…</option>
                <option v-for="diagnosis in unchosen" :key="diagnosis.id" :value="diagnosis.id">{{ diagnosis.code }} · {{ diagnosis.description }}{{ diagnosis.is_primary ? ' (primary)' : '' }}</option>
            </select>
            <div v-if="diagnosesForm.errors.diagnoses" class="invalid-feedback d-block">{{ diagnosesForm.errors.diagnoses }}</div>
            <div class="note-billing-actions">
                <Link :href="peoplePath(`/${client.ulid}`)" class="plain-link">Change on the chart</Link>
                <ActionButton v-if="diagnosesForm.isDirty" action="save" size="sm" :disabled="diagnosesForm.processing" @click="saveDiagnoses" />
            </div>
        </template>
        <template v-else>
            <ol v-if="billing.diagnoses.length" class="note-billing-diagnoses">
                <li v-for="(diagnosis, index) in billing.diagnoses" :key="diagnosis.id" :class="{ 'is-primary': diagnosis.is_primary }">
                    <b class="note-billing-letter">{{ LETTERS[index] }}</b>
                    <code class="constant-code">{{ diagnosis.code }}</code>
                    <span>{{ diagnosis.description }}<small v-if="diagnosis.is_primary" class="text-muted"> · primary</small></span>
                </li>
            </ol>
            <p v-else class="note-billing-missing">None on the chart yet: a superbill needs one.</p>
            <Link :href="peoplePath(`/${client.ulid}`)" class="plain-link">{{ billing.diagnoses.length ? 'Change on the chart' : 'Add on the chart' }}</Link>
        </template>
    </div>

    <form v-if="editable" class="note-billing" novalidate @submit.prevent="saveCodes">
        <span class="note-billing-label">Billed as</span>
        <div v-for="(line, index) in codesForm.procedures" :key="index" class="note-billing-line">
            <label :for="`billingCode-${index}`" class="visually-hidden-label">{{ index === 0 ? 'Main code' : 'Add-on code' }}</label>
            <select :id="`billingCode-${index}`" v-model="line.procedure_code" class="form-select" :class="{ 'is-invalid': codesForm.errors[`procedures.${index}.procedure_code`] }" @change="pickCode(line)">
                <option value="" disabled>{{ index === 0 ? 'Choose a code' : 'Choose an add-on' }}</option>
                <option v-for="code in procedureCodes" :key="code.value" :value="code.value">{{ code.value }} · {{ code.label }}{{ code.is_add_on ? ' (add-on)' : '' }}</option>
            </select>
            <label :for="`billingUnits-${index}`" class="visually-hidden-label">Units</label>
            <input :id="`billingUnits-${index}`" v-model.number="line.units" type="number" min="1" max="99" class="form-control note-billing-units" :class="{ 'is-invalid': codesForm.errors[`procedures.${index}.units`] }" title="Units" />
            <label :for="`billingFee-${index}`" class="visually-hidden-label">Fee (USD)</label>
            <input :id="`billingFee-${index}`" v-model="line.fee" type="number" min="0" max="99999" step="0.01" inputmode="decimal" class="form-control" :class="{ 'is-invalid': codesForm.errors[`procedures.${index}.fee`] }" placeholder="Fee, USD" />
            <ActionButton action="delete" size="sm" icon-only :label="`Remove ${line.procedure_code || 'this code'}`" @click="removeLine(index)" />
            <div v-if="lineError(index)" class="invalid-feedback d-block">{{ lineError(index) }}</div>
        </div>
        <p v-if="!codesForm.procedures.length" class="note-billing-missing">Not billed: add the code it is billed as.</p>
        <div v-if="codesForm.errors.procedures || addOnFirst" class="invalid-feedback d-block">{{ codesForm.errors.procedures || 'An add-on code needs a main code before it.' }}</div>
        <div class="note-billing-actions">
            <button v-if="codesForm.procedures.length < MAX_PROCEDURES" type="button" class="plain-link" @click="addLine">
                {{ codesForm.procedures.length ? 'Add an add-on code' : 'Add a code' }}
            </button>
            <ActionButton v-if="codesForm.isDirty" action="save" size="sm" type="submit" :disabled="codesForm.processing || addOnFirst" />
        </div>
    </form>
    <dl v-else class="note-billing">
        <dt class="note-billing-label">Billed as</dt>
        <dd v-if="!billing.procedures.length">Not set</dd>
        <dd v-for="line in billing.procedures" :key="line.procedure_code">
            <code class="constant-code">{{ line.procedure_code }}</code> {{ line.label }}<template v-if="line.units > 1"> × {{ line.units }}</template> ·
            {{ line.fee_label ?? 'No fee yet' }}
        </dd>
        <template v-if="billing.total_label">
            <dt class="note-billing-label">Total</dt>
            <dd>{{ billing.total_label }}</dd>
        </template>
        <dd v-if="billing.is_locked" class="text-muted">On an issued superbill: void it to change what it is billed as, or for.</dd>
    </dl>
</template>
