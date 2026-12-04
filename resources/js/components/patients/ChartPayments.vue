<!-- A client's card on file in the clinic's own Stripe, what was charged lately, and charging it (at once: they aren't asked). -->
<script setup>
import ActionButton from '@/components/ActionButton.vue';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import FilterField from '@/components/index/FilterField.vue';
import { focus_first_error } from '@/autofocus';
import { useWords } from '@/composables/useWords';
import { money } from '@/helpers';
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const { w, peoplePath } = useWords();

const props = defineProps({
    patient: { type: Object, required: true },
    payments: { type: Object, required: true },
});

const charging = ref(false);
const chargeForm = useForm({ amount: '', session: '' });
/** What a session still owes, in dollars as the field shows them ('' when it has no fee). */
const dueFor = (ulid) => {
    const cents = props.payments.sessions.find((s) => s.ulid === ulid)?.due_cents;
    return cents ? (cents / 100).toFixed(2) : '';
};
function startCharge() {
    const session = props.payments.sessions.find((s) => !s.is_paid)?.ulid ?? '';
    chargeForm.defaults({ amount: dueFor(session), session }).reset();
    chargeForm.clearErrors();
    charging.value = true;
}
// another session: the amount follows what it owes, unless it has no fee (then what was typed stays)
watch(() => chargeForm.session, (ulid) => dueFor(ulid) && (chargeForm.amount = dueFor(ulid)));
const charge = () => chargeForm.post(peoplePath(`/${props.patient.ulid}/payments`), { preserveScroll: true, onSuccess: () => (charging.value = false), onError: () => focus_first_error() });
const chargeLabel = computed(() => (Number(chargeForm.amount) > 0 ? `Charge ${money(Math.round(Number(chargeForm.amount) * 100))}` : 'Charge'));
</script>

<template>
    <Card title="Payments">
        <template v-if="payments.can_charge" #actions>
            <ActionButton action="charge" size="sm" @click="startCharge" />
        </template>
        <p v-if="payments.card" class="chart-card" :class="{ 'is-expired': payments.card_expired }">
            <i class="ti ti-credit-card" aria-hidden="true"></i> {{ payments.card }}<template v-if="payments.card_expired"> · expired</template>
        </p>
        <p v-else class="chart-empty">No card saved for them in your Stripe account.</p>
        <p v-if="payments.balance_cents" class="chart-balance">Owes {{ money(payments.balance_cents) }} {{ w('for :visits held') }}</p>
        <ul v-if="payments.history.length" class="chart-list">
            <li v-for="payment in payments.history" :key="payment.ulid">
                <span>
                    <span class="cell-main d-block">{{ money(payment.amount_cents) }}</span>
                    <small class="d-block">{{ [payment.session && `for ${payment.session}`, payment.card, payment.when, payment.by].filter(Boolean).join(' · ') }}</small>
                    <small v-if="payment.reason" class="text-danger d-block">{{ payment.reason }}</small>
                </span>
                <StatusBadge :status="payment.status" />
            </li>
        </ul>
    </Card>

    <Modal v-if="payments.can_charge" v-model="charging" :title="`Charge ${patient.name}`" size="md">
        <form id="chargeForm" class="form-grid" novalidate @submit.prevent="charge">
            <p class="form-note is-wide"><i class="ti ti-credit-card" aria-hidden="true"></i> {{ payments.card }}, in your Stripe account. It's charged at once: they aren't asked.</p>
            <FilterField label="Amount (USD)" for="chargeAmount" :error="chargeForm.errors.amount">
                <input id="chargeAmount" v-model="chargeForm.amount" v-autofocus class="form-control" :class="{ 'is-invalid': chargeForm.errors.amount }" inputmode="decimal" placeholder="150.00" />
            </FilterField>
            <FilterField :label="w('For the :visit')" for="chargeSession" :error="chargeForm.errors.session">
                <select id="chargeSession" v-model="chargeForm.session" class="form-select">
                    <option value="">{{ w('No :visit') }}</option>
                    <option v-for="session in payments.sessions" :key="session.ulid" :value="session.ulid">{{ session.label }}</option>
                </select>
            </FilterField>
        </form>
        <template #footer>
            <ActionButton action="cancel" @click="charging = false" />
            <ActionButton action="charge" type="submit" form="chargeForm" :disabled="chargeForm.processing || !(Number(chargeForm.amount) > 0)">{{ chargeLabel }}</ActionButton>
        </template>
    </Modal>
</template>
