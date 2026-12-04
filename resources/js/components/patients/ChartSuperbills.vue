<!-- A client's superbills: the latest ones (issued or voided), each downloaded, shared to their portal or voided, and a new one. -->
<script setup>
import ActionButton from '@/components/ActionButton.vue';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import FilterField from '@/components/index/FilterField.vue';
import SuperbillModal from '@/components/patients/SuperbillModal.vue';
import { focus_first_error } from '@/autofocus';
import { useWords } from '@/composables/useWords';
import { money, ordinal } from '@/helpers';
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const { peoplePath } = useWords();

const props = defineProps({
    patient: { type: Object, required: true },
    superbills: { type: Object, required: true },
});

const creating = ref(false);
const voiding = ref(null);
const voidForm = useForm({ reason: '' });

const pathFor = (superbill, action) => peoplePath(`/${props.patient.ulid}/superbills/${superbill.ulid}/${action}`);

function startVoid(superbill) {
    voidForm.reset();
    voidForm.clearErrors();
    voiding.value = superbill;
}
const voidIt = () =>
    voidForm.post(pathFor(voiding.value, 'void'), { preserveScroll: true, onSuccess: () => (voiding.value = null), onError: () => focus_first_error() });
/** A file: the browser saves it and the chart stays open. */
const download = (superbill) => window.location.assign(pathFor(superbill, 'pdf'));
const share = (superbill) => router.post(pathFor(superbill, 'share'), {}, { preserveScroll: true });
const setMonthly = (event) => router.put(peoplePath(`/${props.patient.ulid}/superbills/monthly`), { monthly: event.target.checked }, { preserveScroll: true });
</script>

<template>
    <Card title="Superbills">
        <template v-if="superbills.can_issue" #actions>
            <ActionButton action="add" size="sm" label="New superbill" @click="creating = true" />
        </template>
        <ul v-if="superbills.list.length" class="chart-list">
            <li v-for="superbill in superbills.list" :key="superbill.ulid" :class="{ 'is-voided': superbill.is_voided }">
                <span>
                    <span class="cell-main d-block">{{ superbill.number }} · {{ money(superbill.total_cents) }}</span>
                    <small class="d-block">{{ superbill.period }}<template v-if="superbill.shared"> · in their portal since {{ superbill.shared }}</template></small>
                    <small v-if="superbill.void_reason" class="d-block">Voided: {{ superbill.void_reason }}</small>
                </span>
                <span class="chart-row-actions">
                    <StatusBadge :status="superbill.status" />
                    <ActionButton action="download" size="sm" subtle icon-only label="Download PDF" @click="download(superbill)" />
                    <ActionButton v-if="superbills.can_share && !superbill.shared && !superbill.is_voided" action="send" size="sm" subtle label="Share" @click="share(superbill)" />
                    <ActionButton v-if="superbills.can_issue && !superbill.is_voided" action="delete" size="sm" subtle icon-only label="Void" @click="startVoid(superbill)" />
                </span>
            </li>
        </ul>
        <p v-else class="chart-empty">No superbills yet. Clients paying out of network send one to their insurer to be paid back.</p>
        <p v-if="superbills.count > superbills.list.length" class="chart-more">The latest {{ superbills.list.length }} of {{ superbills.count }}.</p>
        <div v-if="superbills.can_issue" class="superbill-monthly">
            <label class="form-check form-switch mb-0">
                <input class="form-check-input" type="checkbox" role="switch" :checked="superbills.monthly" @change="setMonthly" />
                <span class="form-check-label">Monthly superbill</span>
            </label>
            <small class="text-muted">{{
                superbills.monthly_day
                    ? `Made for last month on the ${superbills.monthly_day === 31 ? 'last day' : ordinal(superbills.monthly_day)}.`
                    : 'Turn on monthly superbills in Settings, Billing.'
            }}</small>
        </div>
    </Card>

    <SuperbillModal v-if="superbills.can_issue" v-model="creating" :patient="patient" />

    <Modal v-if="superbills.can_issue" :model-value="voiding !== null" :title="`Void ${voiding?.number ?? ''}`" size="md" @update:model-value="voiding = null">
        <form id="voidSuperbillForm" class="form-grid" novalidate @submit.prevent="voidIt">
            <p class="form-note is-wide">It stays in the chart's history, marked voided, and its sessions can go on a new superbill.</p>
            <FilterField label="Why" for="voidReason" :error="voidForm.errors.reason" class="is-wide">
                <input id="voidReason" v-model="voidForm.reason" v-autofocus class="form-control" :class="{ 'is-invalid': voidForm.errors.reason }" maxlength="300" placeholder="Wrong session dates" />
            </FilterField>
        </form>
        <template #footer>
            <ActionButton action="cancel" @click="voiding = null" />
            <ActionButton action="delete" type="submit" form="voidSuperbillForm" label="Void it" :disabled="voidForm.processing || voidForm.reason.trim().length < 3" />
        </template>
    </Modal>
</template>
