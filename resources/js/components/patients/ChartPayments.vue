<!--
    A client's card on file in the clinic's own Stripe, what they paid there in all (every charge, however it
    was made: read from Stripe after the chart shows), the latest payments, and charging the card (at once:
    they aren't asked). Until Stripe answers, or if it can't, the charges made from Vistora show.
-->
<script setup>
import ActionButton from '@/components/ActionButton.vue';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import FilterField from '@/components/index/FilterField.vue';
import { focus_first_error } from '@/autofocus';
import { useWords } from '@/composables/useWords';
import { money } from '@/helpers';
import { Deferred, Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const { w, peoplePath } = useWords();

const props = defineProps({
    patient: { type: Object, required: true },
    payments: { type: Object, required: true },
    /** { error, needs_permission, can_fix, summary, payments } from Stripe; undefined while it loads, null where there's none to read */
    stripeHistory: Object,
});

/** The latest payments shown on the card; the rest in "All payments". */
const LATEST = 5;
const stripe = computed(() => (props.stripeHistory && !props.stripeHistory.error && props.stripeHistory.summary ? props.stripeHistory : null));
const showingAll = ref(false);
/** "Paid $1,240 in 18 payments since Mar 4, 2025" */
const paidLine = computed(() => {
    const summary = stripe.value?.summary;
    if (!summary || !summary.payments) return 'Nothing paid in Stripe yet.';
    const count = summary.payments === 1 ? '1 payment' : `${summary.payments} payments`;
    return `Paid ${money(summary.paid_cents)} in ${count} since ${summary.since}`;
});
const details = (payment) => [payment.what, payment.card, payment.date, payment.by].filter(Boolean).join(' · ');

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
        <Deferred data="stripeHistory">
            <template #fallback>
                <p class="chart-stripe-note"><i class="ti ti-loader" aria-hidden="true"></i> Reading their history from Stripe…</p>
            </template>
            <p v-if="stripeHistory?.needs_permission" class="chart-stripe-note">
                <i class="ti ti-lock" aria-hidden="true"></i>
                <span>Their whole Stripe history needs one more permission on the Vistora key. <Link v-if="stripeHistory.can_fix" href="/settings/payments" class="plain-link">Add it</Link><template v-else>Ask your clinic's admin to add it.</template></span>
            </p>
            <p v-else-if="stripeHistory?.error" class="chart-stripe-note is-warning"><i class="ti ti-alert-triangle" aria-hidden="true"></i> {{ stripeHistory.error }}</p>
            <template v-else-if="stripe">
                <p class="chart-stripe-total">{{ paidLine }}</p>
                <p v-if="stripe.summary.refunded_cents || stripe.summary.disputed" class="chart-stripe-note">
                    <template v-if="stripe.summary.refunded_cents">{{ money(stripe.summary.refunded_cents) }} refunded</template>
                    <template v-if="stripe.summary.refunded_cents && stripe.summary.disputed"> · </template>
                    <span v-if="stripe.summary.disputed" class="is-warning">{{ stripe.summary.disputed === 1 ? '1 payment disputed' : `${stripe.summary.disputed} payments disputed` }}</span>
                </p>
                <ul v-if="stripe.payments.length" class="chart-list">
                    <li v-for="payment in stripe.payments.slice(0, LATEST)" :key="payment.id">
                        <span>
                            <span class="cell-main d-block">{{ money(payment.amount_cents) }}<small v-if="payment.refunded_cents"> · {{ money(payment.refunded_cents) }} refunded</small></span>
                            <small class="d-block">{{ details(payment) }}</small>
                            <small v-if="payment.failure" class="text-danger d-block">{{ payment.failure }}</small>
                        </span>
                        <StatusBadge :status="payment.state" />
                    </li>
                </ul>
                <p v-if="stripe.payments.length > LATEST" class="chart-more">
                    The latest {{ LATEST }} of {{ stripe.payments.length }}.
                    <button type="button" class="plain-link" @click="showingAll = true">All payments</button>
                </p>
            </template>
        </Deferred>
        <ul v-if="!stripe && payments.history.length" class="chart-list">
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

    <Modal v-if="stripe" v-model="showingAll" :title="`${patient.name} in Stripe`" size="lg">
        <p class="form-note">{{ paidLine }}<template v-if="stripe.summary.is_partial">. The latest {{ stripe.payments.length }} payments are here; older ones are in Stripe.</template></p>
        <ul class="chart-list chart-stripe-all">
            <li v-for="payment in stripe.payments" :key="payment.id">
                <span>
                    <span class="cell-main d-block">{{ money(payment.amount_cents) }}<small v-if="payment.refunded_cents"> · {{ money(payment.refunded_cents) }} refunded</small></span>
                    <small class="d-block">{{ details(payment) }}</small>
                    <small v-if="payment.failure" class="text-danger d-block">{{ payment.failure }}</small>
                    <a v-if="payment.receipt_url" :href="payment.receipt_url" target="_blank" rel="noopener" class="plain-link small">Receipt <i class="ti ti-external-link" aria-hidden="true"></i></a>
                </span>
                <StatusBadge :status="payment.state" />
            </li>
        </ul>
        <template #footer>
            <ActionButton action="close" @click="showingAll = false" />
        </template>
    </Modal>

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
