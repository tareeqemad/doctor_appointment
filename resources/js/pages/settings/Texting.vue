<script setup>
import ActionButton from '@/components/ActionButton.vue';
import KpiTile from '@/components/KpiTile.vue';
import Modal from '@/components/Modal.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import FilterField from '@/components/index/FilterField.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { focus_first_error } from '@/autofocus';
import { useWords } from '@/composables/useWords';
import { money } from '@/helpers';
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const { w } = useWords();

const props = defineProps({
    step: String,
    account: Object,
    numbers: Object,
    month: Object,
    testSentTo: String,
});

/** Setting up: before you start, connect, a number, turn on. Before you start is a page of its own until they say they're ready. */
const ready = ref(props.account !== null);
const steps = [
    { key: 'before', label: 'Before you start' },
    { key: 'connect', label: 'Connect' },
    { key: 'number', label: 'Number' },
    { key: 'turn_on', label: 'Turn on' },
];
const current = computed(() => (props.step === 'connect' && !ready.value ? 'before' : props.step));
const position = (key) => steps.findIndex((s) => s.key === key);
const isSettingUp = computed(() => props.step !== 'on' && !(props.step === 'number' && props.account?.status.value !== 'off'));

const options = { preserveScroll: true, onError: () => focus_first_error() };

const connectForm = useForm({ account_sid: '', auth_token: '' });
const showToken = ref(false);
const replacing = ref(false);
const connect = () => connectForm.post('/settings/texting/connect', { ...options, onSuccess: () => ((replacing.value = false), connectForm.reset()) });

const numberForm = useForm({ number_sid: props.numbers?.numbers.find((n) => n.sms)?.sid ?? '' });
const chooseNumber = () => numberForm.post('/settings/texting/number', options);

const testForm = useForm({ phone: '' });
const sendTest = () => testForm.post('/settings/texting/test', options);
const onForm = useForm({ code: '', has_baa: false });
const turnOn = () => onForm.post('/settings/texting/on', options);
const canTurnOn = computed(() => onForm.has_baa && onForm.code.trim().length === 6 && !onForm.processing);

const checking = ref(false);
const check = () => router.post('/settings/texting/check', {}, { preserveScroll: true, onStart: () => (checking.value = true), onFinish: () => (checking.value = false) });

const disconnecting = ref(false);
const disconnect = () => router.delete('/settings/texting', { onSuccess: () => (disconnecting.value = false) });

const balance = computed(() => (props.account?.balance_cents == null ? '—' : money(props.account.balance_cents)));
const deliveredShare = computed(() => {
    const finished = props.month.delivered + props.month.failed;
    return finished ? `${Math.round((props.month.delivered / finished) * 1000) / 10}%` : '—';
});

const TWILIO = {
    console: 'https://console.twilio.com/',
    hipaa: 'https://www.twilio.com/docs/iam/twilio-editions/hippa',
    numbers: 'https://console.twilio.com/us1/develop/phone-numbers/manage/search',
    registration: 'https://console.twilio.com/us1/develop/sms/regulatory-compliance/a2p-10dlc-overview',
    billing: 'https://console.twilio.com/us1/billing/manage-billing/billing-overview',
};
</script>

<template>
    <SettingsLayout title="Texting (Twilio)" :description="w('Texts to :people go from your own Twilio account and number: you pay Twilio directly, per text. Until texting is on, messages go by email to :people who agreed, or become a call in your inbox.')">
        <template v-if="step === 'on'" #actions>
            <ActionButton action="check" size="sm" :disabled="checking" @click="check">Check now</ActionButton>
        </template>

        <!-- setting up -->
        <ol v-if="isSettingUp" class="texting-steps" aria-label="Setting up">
            <li v-for="(s, i) in steps" :key="s.key" :class="{ 'is-current': s.key === current, 'is-done': position(s.key) < position(current) }" :aria-current="s.key === current ? 'step' : null">
                <span class="texting-step-dot"><i v-if="position(s.key) < position(current)" class="ti ti-check" aria-hidden="true"></i><template v-else>{{ i + 1 }}</template></span>
                {{ s.label }}
            </li>
        </ol>

        <SettingsSection v-if="current === 'before'" title="Before you start" description="Four things in Twilio, once. Each opens the page in Twilio where it’s done.">
            <ul class="texting-checklist">
                <li>
                    <b>A Twilio account</b> on the Security or Enterprise edition: the ones Twilio signs a BAA for.
                    <a :href="TWILIO.console" target="_blank" rel="noopener" class="plain-link">Open Twilio <i class="ti ti-external-link" aria-hidden="true"></i></a>
                </li>
                <li>
                    <b>A signed BAA</b>, and the project marked HIPAA in Twilio.
                    <a :href="TWILIO.hipaa" target="_blank" rel="noopener" class="plain-link">How <i class="ti ti-external-link" aria-hidden="true"></i></a>
                </li>
                <li>
                    <b>A US number that can text.</b>
                    <a :href="TWILIO.numbers" target="_blank" rel="noopener" class="plain-link">Get one <i class="ti ti-external-link" aria-hidden="true"></i></a>
                </li>
                <li>
                    <b>The number registered for business texting</b> (A2P 10DLC). US carriers block texts from numbers that aren’t.
                    <a :href="TWILIO.registration" target="_blank" rel="noopener" class="plain-link">Register <i class="ti ti-external-link" aria-hidden="true"></i></a>
                </li>
            </ul>
            <div class="connect-actions mt-3">
                <ActionButton action="next" @click="ready = true">I have these</ActionButton>
            </div>
        </SettingsSection>

        <SettingsSection v-if="current === 'connect'" title="Connect your Twilio account" description="Both are on the first page of Twilio Console, under Account info. They’re checked with Twilio before they’re kept, encrypted, and never shown again.">
            <form class="form-grid" novalidate @submit.prevent="connect">
                <FilterField label="Account SID" for="textingSid" :error="connectForm.errors.account_sid" class="is-wide">
                    <input id="textingSid" v-model="connectForm.account_sid" v-autofocus class="form-control connect-secret" :class="{ 'is-invalid': connectForm.errors.account_sid }" placeholder="AC…" autocomplete="off" spellcheck="false" />
                </FilterField>
                <FilterField label="Auth Token" for="textingToken" :error="connectForm.errors.auth_token" class="is-wide">
                    <div class="connect-reveal">
                        <input id="textingToken" v-model="connectForm.auth_token" :type="showToken ? 'text' : 'password'" class="form-control connect-secret" :class="{ 'is-invalid': connectForm.errors.auth_token }" autocomplete="off" spellcheck="false" />
                        <button type="button" class="plain-link" :aria-label="showToken ? 'Hide the token' : 'Show the token'" @click="showToken = !showToken">
                            <i :class="showToken ? 'ti ti-eye-off' : 'ti ti-eye'" aria-hidden="true"></i>
                        </button>
                    </div>
                </FilterField>
                <div class="is-wide connect-actions">
                    <ActionButton action="previous" subtle @click="ready = false">Back</ActionButton>
                    <ActionButton action="confirm" type="submit" :disabled="connectForm.processing">Check and connect</ActionButton>
                </div>
            </form>
        </SettingsSection>

        <SettingsSection v-if="step === 'number'" title="The number texts go from" :description="w('Replies to it come to your inbox. :People see it as the clinic’s number, so keep it.')">
            <p v-if="numbers.error" class="settings-warning"><i class="ti ti-alert-triangle" aria-hidden="true"></i> {{ numbers.error }}</p>
            <template v-else-if="numbers.numbers.length">
                <form novalidate @submit.prevent="chooseNumber">
                    <div class="settings-choices" role="radiogroup" aria-label="Number">
                        <label v-for="n in numbers.numbers" :key="n.sid" class="settings-choice" :class="{ 'is-picked': numberForm.number_sid === n.sid, 'is-disabled': !n.sms }">
                            <input v-model="numberForm.number_sid" type="radio" name="textingNumber" :value="n.sid" :disabled="!n.sms" class="form-check-input" />
                            <span>
                                <b>{{ n.label }}</b>
                                <small>{{ n.sms ? 'Can text' : 'Can’t text: calls only' }}</small>
                            </span>
                        </label>
                    </div>
                    <small v-if="numberForm.errors.number_sid" class="invalid-feedback d-block">{{ numberForm.errors.number_sid }}</small>
                    <p class="settings-hint mt-3">Choosing it points the number’s incoming texts to Vistora in Twilio. Anything set there now is replaced.</p>
                    <div class="connect-actions">
                        <ActionButton v-if="account.status.value !== 'off'" action="cancel" @click="router.visit('/settings/texting')" />
                        <ActionButton action="confirm" type="submit" :disabled="!numberForm.number_sid || numberForm.processing">Use this number</ActionButton>
                    </div>
                </form>
            </template>
            <p v-else class="settings-warning">
                <i class="ti ti-alert-triangle" aria-hidden="true"></i> This Twilio account has no numbers yet.
                <a :href="TWILIO.numbers" target="_blank" rel="noopener" class="plain-link">Get one in Twilio</a>, then
                <Link href="/settings/texting" class="plain-link" preserve-scroll>look again</Link>.
            </p>
        </SettingsSection>

        <SettingsSection v-if="step === 'turn_on'" title="Turn texting on" :description="`Texts go from ${account.number}. A test text first: a wrong setup should fail now, not on a reminder.`">
            <div class="texting-turn-on">
                <form class="form-grid" novalidate @submit.prevent="sendTest">
                    <FilterField label="Your mobile, for the test" for="textingTestPhone" :error="testForm.errors.phone">
                        <input id="textingTestPhone" v-model="testForm.phone" v-autofocus class="form-control" :class="{ 'is-invalid': testForm.errors.phone }" inputmode="tel" autocomplete="tel" placeholder="(801) 555-0123" />
                    </FilterField>
                    <div class="align-self-end">
                        <ActionButton action="send-code" type="submit" :disabled="testForm.processing">{{ testSentTo ? 'Send again' : 'Send a test text' }}</ActionButton>
                    </div>
                </form>

                <form class="form-grid" novalidate @submit.prevent="turnOn">
                    <FilterField label="Code from the test text" for="textingCode" :error="onForm.errors.code">
                        <input id="textingCode" v-model="onForm.code" class="form-control" :class="{ 'is-invalid': onForm.errors.code }" inputmode="numeric" maxlength="6" autocomplete="one-time-code" :disabled="!testSentTo" :placeholder="testSentTo ? `Sent to ${testSentTo}` : 'Send the test first'" />
                    </FilterField>
                    <label class="form-check is-wide texting-baa">
                        <input v-model="onForm.has_baa" type="checkbox" class="form-check-input" />
                        <span>
                            We have a signed BAA with Twilio for this account, and its project is marked HIPAA.
                            <small class="d-block text-muted">Texts carry who has an appointment and when. Your name and today’s date are kept with this.</small>
                        </span>
                    </label>
                    <small v-if="onForm.errors.has_baa" class="invalid-feedback d-block is-wide">{{ onForm.errors.has_baa }}</small>
                    <div class="is-wide connect-actions">
                        <ActionButton action="edit" subtle @click="router.visit('/settings/texting?change=number')">Change number</ActionButton>
                        <ActionButton action="enable" type="submit" :disabled="!canTurnOn">Turn texting on</ActionButton>
                    </div>
                </form>
            </div>
        </SettingsSection>

        <!-- on, or paused -->
        <template v-if="step === 'on'">
            <div v-if="account.status.value === 'paused'" class="texting-paused tone-danger" role="alert">
                <p><b><i class="ti ti-alert-triangle" aria-hidden="true"></i> Texting is paused.</b> {{ account.paused_reason }}</p>
                <p>{{ w('Meanwhile messages go by email to :people who agreed, and the ones that must reach them become calls in your inbox.') }}</p>
                <div class="connect-actions">
                    <a :href="TWILIO.billing" target="_blank" rel="noopener" class="plain-link align-self-center">Open Twilio billing <i class="ti ti-external-link" aria-hidden="true"></i></a>
                    <ActionButton action="check" :disabled="checking" @click="check">Check again</ActionButton>
                </div>
            </div>

            <div class="kpi-row connect-kpis">
                <KpiTile label="Twilio balance" :value="balance" :hint="`${account.checked ? `Checked ${account.checked}` : 'Not checked yet'} · we email you below ${money(account.low_balance_cents)}`" />
                <KpiTile label="Texts this month" :value="month.sent" />
                <KpiTile label="Delivered" :value="deliveredShare" :hint="`${month.delivered} confirmed by carriers`" />
                <KpiTile label="Not delivered" :value="month.failed" />
            </div>

            <SettingsSection title="Account" description="What texts go from. Nothing here changes anything in Twilio but the number’s incoming texts.">
                <dl class="connect-facts">
                    <dt>Status</dt>
                    <dd><StatusBadge :status="account.status" /></dd>
                    <dt>Twilio account</dt>
                    <dd>{{ account.name }} <span class="text-muted">· {{ account.sid }}</span></dd>
                    <dt>Texts go from</dt>
                    <dd>{{ account.number }} <Link href="/settings/texting?change=number" class="plain-link ms-2">Change</Link></dd>
                    <dt>Business texting</dt>
                    <dd>
                        <StatusBadge v-if="account.registration" :status="account.registration" />
                        <span v-else class="text-muted">Not checked yet</span>
                        <small v-if="account.registration_advice" class="d-block text-muted mt-1">
                            {{ account.registration_advice }}
                            <a :href="TWILIO.registration" target="_blank" rel="noopener" class="plain-link">Open in Twilio <i class="ti ti-external-link" aria-hidden="true"></i></a>
                        </small>
                    </dd>
                    <dt>BAA confirmed</dt>
                    <dd>{{ account.baa }}</dd>
                </dl>
                <div class="connect-actions mt-3">
                    <ActionButton action="edit" subtle @click="replacing = true">Replace the Auth Token</ActionButton>
                    <ActionButton action="disable" subtle @click="disconnecting = true">Disconnect Twilio</ActionButton>
                </div>
            </SettingsSection>
        </template>

        <Modal v-model="replacing" title="Replace the Auth Token" size="md">
            <form id="replaceForm" class="form-grid" novalidate @submit.prevent="connect">
                <p class="form-note is-wide">After you change the token in Twilio, texts stop until it’s replaced here. Both are checked with Twilio first.</p>
                <FilterField label="Account SID" for="replaceSid" :error="connectForm.errors.account_sid" class="is-wide">
                    <input id="replaceSid" v-model="connectForm.account_sid" v-autofocus class="form-control connect-secret" :class="{ 'is-invalid': connectForm.errors.account_sid }" placeholder="AC…" autocomplete="off" />
                </FilterField>
                <FilterField label="New Auth Token" for="replaceToken" :error="connectForm.errors.auth_token" class="is-wide">
                    <input id="replaceToken" v-model="connectForm.auth_token" type="password" class="form-control connect-secret" :class="{ 'is-invalid': connectForm.errors.auth_token }" autocomplete="off" />
                </FilterField>
            </form>
            <template #footer>
                <ActionButton action="cancel" @click="replacing = false" />
                <ActionButton action="save" type="submit" form="replaceForm" :disabled="connectForm.processing">Check and save</ActionButton>
            </template>
        </Modal>

        <Modal v-model="disconnecting" title="Disconnect Twilio?" size="sm">
            <p>{{ w('Texts stop at once: messages go by email to :people who agreed, or become calls in your inbox. The token is deleted here; nothing changes in Twilio.') }}</p>
            <template #footer>
                <ActionButton action="cancel" @click="disconnecting = false" />
                <ActionButton action="disable" @click="disconnect">Disconnect</ActionButton>
            </template>
        </Modal>
    </SettingsLayout>
</template>
