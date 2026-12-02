<script setup>
import ActionButton from '@/components/ActionButton.vue';
import KpiTile from '@/components/KpiTile.vue';
import Modal from '@/components/Modal.vue';
import ProgressSteps from '@/components/ProgressSteps.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import FilterField from '@/components/index/FilterField.vue';
import MailboxSignInFields from '@/components/settings/MailboxSignInFields.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { focus_first_error } from '@/autofocus';
import { useWords } from '@/composables/useWords';
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const { w } = useWords();

const props = defineProps({
    step: String,
    draft: Object,
    provider: Object,
    account: Object,
    securities: Array,
    month: Object,
    testSentTo: String,
    adminConsentUrl: String,
});

const steps = [
    { key: 'address', label: 'Your address' },
    { key: 'connect', label: 'Connect' },
    { key: 'turn_on', label: 'Test and turn on' },
];
const isSettingUp = computed(() => !props.account || props.account.status.value === 'off' || props.step !== 'on');
/** Each step's forms start from what the server says now; a step that came back with errors keeps what was typed. */
const options = { preserveScroll: true, preserveState: 'errors', onError: () => focus_first_error() };

const addressForm = useForm({ ...props.draft });
const chooseAddress = () => addressForm.post('/settings/email/address', options);

/** The sign-in, filled in for the provider (setting up) or as kept (a new password later). */
const signInForm = (smtp, username) =>
    useForm({ password: '', smtp_host: smtp?.host ?? '', smtp_port: smtp?.port ?? 465, smtp_security: smtp?.security ?? 'ssl', username: username ?? '' });
const connectForm = signInForm(props.provider?.smtp, props.draft.address);
const connect = () => connectForm.post('/settings/email/connect', options);
const replacing = ref(false);
const replaceForm = signInForm(props.account?.smtp, props.account?.smtp?.username);
const replace = () => replaceForm.post('/settings/email/connect', { ...options, onSuccess: () => ((replacing.value = false), replaceForm.reset('password')) });

const testForm = useForm({ to: props.testSentTo ?? props.account?.address ?? '' });
const sendTest = () => testForm.post('/settings/email/test', options);
const onForm = useForm({ code: '', has_baa: false });
const turnOn = () => onForm.post('/settings/email/on', options);
const canTurnOn = computed(() => (props.provider?.free || onForm.has_baa) && onForm.code.trim().length === 6 && !onForm.processing);

/** Off to the provider to sign in (Google, Microsoft); it sends the browser back here. */
const signingIn = ref(false);
const signInWith = (provider) => router.post(`/settings/email/${provider}`, {}, { onStart: () => (signingIn.value = true), onFinish: () => (signingIn.value = false) });
const usePassword = ref(false);
/** Signs in with its provider, unless the clinic chose a password the provider also takes. */
const canSignIn = computed(() => props.provider?.sign_in_ready && !(usePassword.value && props.provider.smtp));
/** Signed in with a provider ('Google', 'Microsoft'): changing anything is signing in again. */
const signedInWith = computed(() => props.account?.signed_in_with);
const changeSignIn = () => (signedInWith.value ? signInWith(signedInWith.value.toLowerCase()) : (replacing.value = true));

const copied = ref(false);
const copyConsentLink = () => navigator.clipboard?.writeText(props.adminConsentUrl).then(() => (copied.value = true));

const checking = ref(false);
const check = () => router.post('/settings/email/check', {}, { preserveScroll: true, onStart: () => (checking.value = true), onFinish: () => (checking.value = false) });

const disconnecting = ref(false);
const disconnect = () => router.delete('/settings/email', { onSuccess: () => (disconnecting.value = false) });
</script>

<template>
    <SettingsLayout title="Email (your mailbox)" :description="w('Emails to :people go from your own mailbox: your address and name, kept in your Sent folder, with replies back to you. Until it’s on, they go from Vistora.')">
        <template v-if="step === 'on'" #actions>
            <ActionButton action="check" size="sm" :disabled="checking" @click="check">Check now</ActionButton>
        </template>

        <!-- setting up -->
        <ProgressSteps v-if="isSettingUp" :steps="steps.map((s) => s.label)" :current="steps.findIndex((s) => s.key === step)" label="Setting up email" class="connect-progress" />

        <SettingsSection v-if="step === 'address'" title="The address emails come from" :description="w(':People see this address and name, and their replies come back to it.')">
            <form class="form-grid" novalidate @submit.prevent="chooseAddress">
                <FilterField label="Email address" for="mailboxAddress" :error="addressForm.errors.address" class="is-wide">
                    <input id="mailboxAddress" v-model="addressForm.address" v-autofocus type="email" class="form-control" :class="{ 'is-invalid': addressForm.errors.address }" placeholder="hello@yourclinic.com" autocomplete="email" spellcheck="false" />
                </FilterField>
                <FilterField :label="w('Name :people see')" for="mailboxName" :error="addressForm.errors.sender_name" class="is-wide">
                    <input id="mailboxName" v-model="addressForm.sender_name" class="form-control" :class="{ 'is-invalid': addressForm.errors.sender_name }" maxlength="100" />
                </FilterField>
                <div class="is-wide connect-actions">
                    <ActionButton v-if="account" action="cancel" @click="router.visit('/settings/email')" />
                    <ActionButton action="next" type="submit" :disabled="addressForm.processing">Continue</ActionButton>
                </div>
            </form>
        </SettingsSection>

        <SettingsSection
            v-if="step === 'connect'"
            title="Connect your mailbox"
            :description="canSignIn ? `${provider.sign_in_name} asks you to let Vistora send email as you. Vistora can’t read your mailbox, and you can take it back in your ${provider.sign_in_name} account at any time.` : 'The password is checked with your mail server before it’s kept, encrypted, and never shown again. Nothing is sent yet.'"
        >
            <div class="connect-turn-on">
                <p class="connect-found">
                    <i class="ti ti-mail" aria-hidden="true"></i>
                    <span><b>{{ draft.address }}</b> is at <b>{{ provider.name }}</b>.</span>
                    <Link href="/settings/email?change=address" class="plain-link">Change</Link>
                </p>
                <div v-if="provider.free" class="notice tone-warning" role="note">
                    <p>{{ w(`${provider.name} is a free account: it has no BAA, so it isn’t meant for health information about :people. An address at your clinic’s own domain can be covered. You can still use it.`) }}</p>
                </div>
                <div v-if="provider.smtp === null && !provider.sign_in_ready" class="notice tone-warning" role="note">
                    <p>{{ provider.name }} sends only with “Sign in with {{ provider.sign_in_name }}”, which isn’t set up on Vistora yet: until it is, emails go from Vistora. If your mail server also takes a password, fill in its settings below.</p>
                </div>
                <div v-if="adminConsentUrl" class="notice tone-warning" role="alert">
                    <p><b>Your Microsoft 365 admin approves Vistora first.</b> Send them this link; once they approve it, sign in again.</p>
                    <div class="connect-consent">
                        <input :value="adminConsentUrl" class="form-control connect-id" readonly aria-label="Link for your admin" @focus="$event.target.select()" />
                        <ActionButton action="copy" size="sm" @click="copyConsentLink">{{ copied ? 'Copied' : 'Copy' }}</ActionButton>
                    </div>
                </div>
                <template v-if="canSignIn">
                    <div class="connect-actions">
                        <ActionButton action="previous" subtle @click="router.visit('/settings/email?change=address')">Back</ActionButton>
                        <ActionButton :action="provider.sign_in" :disabled="signingIn" @click="signInWith(provider.sign_in)" />
                    </div>
                    <p v-if="provider.smtp" class="connect-alternative">Or <button type="button" class="plain-link" @click="usePassword = true">use an app password</button> instead.</p>
                </template>
                <form v-else class="form-grid" novalidate @submit.prevent="connect">
                    <MailboxSignInFields :form="connectForm" :provider="provider" :securities="securities" id-prefix="connect" />
                    <div class="is-wide connect-actions">
                        <ActionButton action="previous" subtle @click="router.visit('/settings/email?change=address')">Back</ActionButton>
                        <ActionButton action="confirm" type="submit" :disabled="connectForm.processing">{{ connectForm.processing ? 'Signing in…' : 'Sign in and connect' }}</ActionButton>
                    </div>
                </form>
            </div>
        </SettingsSection>

        <SettingsSection v-if="step === 'turn_on'" title="Test it and turn email on" :description="`A test email from ${account.address} first: a wrong setup should fail now, not on a reminder.`">
            <div class="connect-turn-on">
                <p class="connect-found">
                    <i class="ti ti-mail-forward" aria-hidden="true"></i>
                    <span>{{ w(':People see it from') }} <b>{{ account.from }}</b>.</span>
                    <Link href="/settings/email?change=address" class="plain-link">Change</Link>
                </p>

                <form class="form-grid" novalidate @submit.prevent="sendTest">
                    <FilterField label="Send the test to" for="mailboxTestTo" :error="testForm.errors.to">
                        <input id="mailboxTestTo" v-model="testForm.to" type="email" class="form-control" :class="{ 'is-invalid': testForm.errors.to }" autocomplete="email" />
                    </FilterField>
                    <div class="align-self-end">
                        <ActionButton action="send" type="submit" :disabled="testForm.processing">{{ testSentTo ? 'Send again' : 'Send a test email' }}</ActionButton>
                    </div>
                </form>

                <form class="form-grid" novalidate @submit.prevent="turnOn">
                    <FilterField label="Code from the test email" for="mailboxCode" :error="onForm.errors.code">
                        <input id="mailboxCode" v-model="onForm.code" class="form-control" :class="{ 'is-invalid': onForm.errors.code }" inputmode="numeric" maxlength="6" autocomplete="one-time-code" :disabled="!testSentTo" :placeholder="testSentTo ? `Sent to ${testSentTo}` : 'Send the test first'" />
                    </FilterField>
                    <div v-if="provider.free" class="notice tone-warning is-wide" role="note">
                        <p>{{ w(`A free ${provider.name} account has no BAA for health information about :people.`) }}</p>
                    </div>
                    <label v-else class="form-check is-wide connect-baa">
                        <input v-model="onForm.has_baa" type="checkbox" class="form-check-input" />
                        <span>
                            We have a signed BAA with {{ provider.name }} for this mailbox.
                            <a v-if="provider.baa_how" :href="provider.baa_how" target="_blank" rel="noopener" class="plain-link">How <i class="ti ti-external-link" aria-hidden="true"></i></a>
                            <small class="d-block text-muted">Emails carry who has an appointment and when. Your name and today’s date are kept with this.</small>
                        </span>
                    </label>
                    <small v-if="onForm.errors.has_baa" class="invalid-feedback d-block is-wide">{{ onForm.errors.has_baa }}</small>
                    <div class="is-wide connect-actions">
                        <ActionButton action="edit" subtle @click="changeSignIn">{{ signedInWith ? 'Sign in again' : 'Change settings' }}</ActionButton>
                        <ActionButton action="enable" type="submit" :disabled="!canTurnOn">Turn email on</ActionButton>
                    </div>
                </form>
            </div>
        </SettingsSection>

        <!-- on, or paused -->
        <template v-if="step === 'on'">
            <div v-if="account.status.value === 'paused'" class="notice tone-danger connect-notice" role="alert">
                <p><b><i class="ti ti-alert-triangle" aria-hidden="true"></i> Email is paused.</b> {{ account.paused_reason }}</p>
                <p>{{ w('Meanwhile nothing goes by email: :people get texts where they agreed to them, and the messages that must reach them become calls in your inbox.') }}</p>
                <div class="connect-actions">
                    <ActionButton action="check" subtle :disabled="checking" @click="check">Check again</ActionButton>
                    <ActionButton :action="signedInWith ? signedInWith.toLowerCase() : 'edit'" @click="changeSignIn">{{ signedInWith ? `Sign in with ${signedInWith} again` : 'Sign in again' }}</ActionButton>
                </div>
            </div>

            <div class="kpi-row connect-kpis">
                <KpiTile label="Emails this month" :value="month.sent" />
                <KpiTile label="Not sent" :value="month.failed" />
            </div>

            <SettingsSection title="Mailbox" :description="w('What emails to :people go from. Nothing here changes anything in your mailbox.')">
                <dl class="connect-facts">
                    <dt>Status</dt>
                    <dd><StatusBadge :status="account.status" /></dd>
                    <dt>{{ w(':People see') }}</dt>
                    <dd>{{ account.from }} <Link href="/settings/email?change=address" class="plain-link ms-2">Change</Link></dd>
                    <dt>Provider</dt>
                    <dd>{{ provider.name }}</dd>
                    <template v-if="account.server">
                        <dt>Mail server</dt>
                        <dd class="connect-id">{{ account.server }}</dd>
                    </template>
                    <template v-else>
                        <dt>Sends with</dt>
                        <dd>Sign in with {{ account.signed_in_with }}</dd>
                    </template>
                    <dt>BAA</dt>
                    <dd>{{ account.baa ? `Confirmed by ${account.baa}` : 'None: a free account' }}</dd>
                    <dt>Checked</dt>
                    <dd>{{ account.checked ?? 'Not yet' }}</dd>
                </dl>
                <div class="connect-actions mt-3">
                    <ActionButton action="edit" subtle @click="changeSignIn">{{ signedInWith ? `Sign in with ${signedInWith} again` : 'Change the password or server' }}</ActionButton>
                    <ActionButton action="disable" subtle @click="disconnecting = true">Disconnect</ActionButton>
                </div>
            </SettingsSection>
        </template>

        <Modal v-if="account?.smtp" v-model="replacing" title="The password or server" size="md">
            <form id="replaceForm" class="form-grid" novalidate @submit.prevent="replace">
                <p class="form-note is-wide">After you change the mailbox’s password, emails stop until it’s changed here too. It’s checked with your mail server first.</p>
                <MailboxSignInFields :form="replaceForm" :provider="provider" :securities="securities" id-prefix="replace" />
            </form>
            <template #footer>
                <ActionButton action="cancel" @click="replacing = false" />
                <ActionButton action="save" type="submit" form="replaceForm" :disabled="replaceForm.processing">{{ replaceForm.processing ? 'Signing in…' : 'Sign in and save' }}</ActionButton>
            </template>
        </Modal>

        <Modal v-model="disconnecting" title="Disconnect your mailbox?" size="sm">
            <p>{{ w(signedInWith ? `Emails to :people go from Vistora again, at once. Vistora’s sign-in is deleted here; you can also remove Vistora from your ${signedInWith} account. Nothing changes in your mailbox.` : 'Emails to :people go from Vistora again, at once. The password is deleted here; nothing changes in your mailbox.') }}</p>
            <template #footer>
                <ActionButton action="cancel" @click="disconnecting = false" />
                <ActionButton action="disable" @click="disconnect">Disconnect</ActionButton>
            </template>
        </Modal>
    </SettingsLayout>
</template>
