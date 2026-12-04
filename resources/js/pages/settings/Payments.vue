<script setup>
import ActionButton from '@/components/ActionButton.vue';
import KpiTile from '@/components/KpiTile.vue';
import Modal from '@/components/Modal.vue';
import PersonLookup from '@/components/PersonLookup.vue';
import SecretInput from '@/components/SecretInput.vue';
import FilterField from '@/components/index/FilterField.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { focus_first_error } from '@/autofocus';
import { useWords } from '@/composables/useWords';
import { router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const { w } = useWords();

const props = defineProps({
    account: Object,
    counts: Object,
    unmatched: Array,
});

const connectForm = useForm({ secret_key: '' });
const replacing = ref(false);
const connect = () => connectForm.post('/settings/payments/connect', { preserveScroll: true, onSuccess: () => ((replacing.value = false), connectForm.reset()), onError: () => focus_first_error() });

const sync = () => router.post('/settings/payments/sync', {}, { preserveScroll: true });

const checking = ref(false);
const check = () => router.post('/settings/payments/check', {}, { preserveScroll: true, onStart: () => (checking.value = true), onFinish: () => (checking.value = false) });
const missing = computed(() => props.account?.permissions.filter((permission) => !permission.has) ?? []);

/** While Stripe's customers are being read: ask only whether it's done, then show what came in. */
let timer = null;
watch(
    () => props.account?.is_syncing,
    (syncing, wasSyncing) => {
        clearInterval(timer);
        if (syncing) timer = setInterval(() => router.reload({ only: ['account'] }), 5000);
        else if (wasSyncing) router.reload({ only: ['counts', 'unmatched'] });
    },
    { immediate: true },
);
onBeforeUnmount(() => clearInterval(timer));

const match = (customer, person) => router.patch(`/settings/payments/customers/${customer.id}`, { patient: person.ulid }, { preserveScroll: true });
const setAside = (customer) => router.patch(`/settings/payments/customers/${customer.id}`, { ignore: true }, { preserveScroll: true });

const disconnecting = ref(false);
const disconnect = () => router.delete('/settings/payments', { onSuccess: () => (disconnecting.value = false) });

const STRIPE_KEYS = 'https://dashboard.stripe.com/apikeys';
</script>

<template>
    <SettingsLayout title="Payments (Stripe)" :description="w('Clients pay on the card they already saved in your Stripe account. The money goes straight to your bank, as it does now: Vistora never holds it, and no client enters a card again.')">
        <template v-if="account" #actions>
            <ActionButton action="retry" size="sm" :disabled="account.is_syncing" @click="sync">{{ account.is_syncing ? 'Reading…' : 'Read customers again' }}</ActionButton>
        </template>

        <SettingsSection v-if="!account" title="Connect your Stripe account" description="With a key you make for Vistora: it can read your customers, their saved cards and what they paid, and charge them. Nothing else.">
            <ol class="payments-steps">
                <li>Open <a :href="STRIPE_KEYS" target="_blank" rel="noopener" class="plain-link">Stripe → Developers → API keys <i class="ti ti-external-link" aria-hidden="true"></i></a> and choose <b>Create restricted key</b>.</li>
                <li>Name it <b>Vistora</b>. Give it <b>Customers: Read</b>, <b>PaymentMethods: Read</b>, <b>Charges: Read</b> and <b>PaymentIntents: Write</b>; leave the rest at None.</li>
                <li>Copy the key (it starts with <code>rk_live_</code>) and paste it here.</li>
            </ol>
            <form class="form-grid mt-3" novalidate @submit.prevent="connect">
                <FilterField label="Restricted key" for="paymentsKey" :error="connectForm.errors.secret_key" class="is-wide">
                    <SecretInput id="paymentsKey" v-model="connectForm.secret_key" v-autofocus :invalid="Boolean(connectForm.errors.secret_key)" placeholder="rk_live_…" />
                </FilterField>
                <div class="is-wide connect-actions">
                    <ActionButton action="confirm" type="submit" :disabled="connectForm.processing">Check and connect</ActionButton>
                </div>
            </form>
        </SettingsSection>

        <template v-else>
            <div class="kpi-row connect-kpis">
                <KpiTile label="Stripe customers" :value="counts.customers" :hint="account.is_syncing ? 'Reading from Stripe…' : account.synced ? `Read ${account.synced}` : 'Not read yet'" />
                <KpiTile :label="w('Linked to :people')" :value="counts.matched" :hint="`${counts.with_card} with a saved card`" />
                <KpiTile label="To match" :value="counts.unmatched" :hint="counts.ignored ? `${counts.ignored} set aside` : 'By email or phone, else here'" />
            </div>

            <SettingsSection :title="w('Match them to your :people')" :description="w('Most link by email or phone. These didn\'t: pick who each is, or set it aside if they\'re not a :person of yours.')">
                <p v-if="!unmatched.length" class="settings-ready"><i class="ti ti-circle-check" aria-hidden="true"></i> {{ account.is_syncing ? 'Reading…' : 'Every customer is matched.' }}</p>
                <ul v-else class="payments-unmatched">
                    <li v-for="customer in unmatched" :key="customer.id">
                        <span class="payments-who">
                            <b>{{ customer.name }}</b>
                            <small>{{ [customer.email, customer.card].filter(Boolean).join(' · ') || 'No email or card' }}</small>
                        </span>
                        <PersonLookup :id="`match${customer.id}`" @pick="(person) => match(customer, person)" />
                        <ActionButton action="clear" size="sm" subtle @click="setAside(customer)">Not a client</ActionButton>
                    </li>
                </ul>
            </SettingsSection>

            <SettingsSection title="What the key may do" description="Checked with Stripe every day, and whenever you ask. One missing stops only what needs it.">
                <ul class="payments-permissions">
                    <li v-for="permission in account.permissions" :key="permission.key" :class="{ 'is-missing': !permission.has }">
                        <i class="ti" :class="permission.has ? 'ti-circle-check' : 'ti-alert-triangle'" aria-hidden="true"></i>
                        <span class="payments-who">
                            <b>{{ permission.label }}</b>
                            <small v-if="!permission.has">Missing: {{ permission.without }}.</small>
                        </span>
                    </li>
                </ul>
                <p v-if="missing.length" class="form-note mt-3">
                    <i class="ti ti-info-circle" aria-hidden="true"></i>
                    <span>In <a :href="STRIPE_KEYS" target="_blank" rel="noopener" class="plain-link">Stripe → Developers → API keys <i class="ti ti-external-link" aria-hidden="true"></i></a>, open the Vistora key, choose <b>Edit</b>, and give it {{ missing.map((permission) => permission.label).join(' and ') }}. Then check again.</span>
                </p>
                <div class="connect-actions mt-3">
                    <ActionButton action="retry" subtle :disabled="checking" @click="check">{{ checking ? 'Checking…' : 'Check again' }}</ActionButton>
                    <span class="text-muted small">{{ account.checked ? `Checked ${account.checked}` : 'Not checked yet' }}</span>
                </div>
            </SettingsSection>

            <SettingsSection title="Account" description="Charges go to this account; refunds and payouts stay in Stripe, as now.">
                <dl class="connect-facts">
                    <dt>Stripe account</dt>
                    <dd>
                        {{ account.name ?? 'Your account' }}<span v-if="account.id" class="text-muted"> · {{ account.id }}</span>
                        <span class="status ms-2" :class="account.is_live ? 'tone-success' : 'tone-warning'">{{ account.is_live ? 'Live' : 'Test mode: nothing real is charged' }}</span>
                    </dd>
                </dl>
                <div class="connect-actions mt-3">
                    <ActionButton action="edit" subtle @click="replacing = true">Replace the key</ActionButton>
                    <ActionButton action="disable" subtle @click="disconnecting = true">Disconnect Stripe</ActionButton>
                </div>
            </SettingsSection>
        </template>

        <Modal v-model="replacing" title="Replace the key" size="md">
            <form id="replaceKeyForm" class="form-grid" novalidate @submit.prevent="connect">
                <FilterField label="New restricted key" for="replaceKey" :error="connectForm.errors.secret_key" class="is-wide">
                    <SecretInput id="replaceKey" v-model="connectForm.secret_key" v-autofocus :invalid="Boolean(connectForm.errors.secret_key)" placeholder="rk_live_…" />
                </FilterField>
            </form>
            <template #footer>
                <ActionButton action="cancel" @click="replacing = false" />
                <ActionButton action="save" type="submit" form="replaceKeyForm" :disabled="connectForm.processing">Check and save</ActionButton>
            </template>
        </Modal>

        <Modal v-model="disconnecting" title="Disconnect Stripe?" size="sm">
            <p>{{ w('No one can charge a card from Vistora until it is connected again. Nothing changes in Stripe, and the links to your :people stay.') }}</p>
            <template #footer>
                <ActionButton action="cancel" @click="disconnecting = false" />
                <ActionButton action="disable" @click="disconnect">Disconnect</ActionButton>
            </template>
        </Modal>
    </SettingsLayout>
</template>
