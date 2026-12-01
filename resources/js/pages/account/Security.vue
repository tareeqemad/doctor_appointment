<script setup>
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import Mascot from '@/components/Mascot.vue';
import Modal from '@/components/Modal.vue';
import OtpInput from '@/components/OtpInput.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { focus_first_error } from '@/autofocus';
import { app_name, success_msg } from '@/helpers';
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    urls: { type: Object, required: true },
    twoFactor: { type: Object, required: true },
    setup: { type: Object, default: null },
    recoveryCodes: { type: Array, default: null },
});

const status = computed(() => (props.twoFactor.enabled ? { label: 'On', color: 'success' } : { label: 'Off', color: 'secondary' }));

const start = () => router.post(props.urls.twoFactor, {}, { preserveScroll: true });

/** Setting up: the first code from the app proves it has the key. */
const confirmForm = useForm({ code: '' });
const otp = ref(null);
const confirm = () =>
    confirmForm.put(props.urls.twoFactor, {
        preserveScroll: true,
        onError: () => {
            confirmForm.reset('code');
            otp.value?.focus();
        },
    });

const copyKey = async () => {
    await navigator.clipboard.writeText(props.setup.key.replace(/ /g, ''));
    success_msg('Key copied.');
};

/** Turning off and new recovery codes ask for the password again (one modal, two uses). */
const PASSWORD_STEPS = {
    disable: {
        title: 'Turn off two-step verification',
        method: 'delete',
        url: () => props.urls.twoFactor,
        action: 'disable',
        note: 'Signing in will only need your password again, and every trusted device is forgotten.',
    },
    renew: {
        title: 'New recovery codes',
        method: 'post',
        url: () => props.urls.recoveryCodes,
        action: 'renew',
        note: 'You will get 8 new codes. The ones you have now stop working.',
    },
};
const step = ref(null);
const isAsking = computed({ get: () => step.value !== null, set: (open) => open || (step.value = null) });
const passwordForm = useForm({ password: '' });

const ask = (name) => (step.value = PASSWORD_STEPS[name]);
const sendPassword = () =>
    passwordForm.submit(step.value.method, step.value.url(), {
        preserveScroll: true,
        onSuccess: () => (step.value = null),
        onError: () => focus_first_error(),
    });

/** Recovery codes: shown once, right after they are made. */
const codesText = computed(() => props.recoveryCodes?.join('\n') ?? '');
const copyCodes = async () => {
    await navigator.clipboard.writeText(codesText.value);
    success_msg('Recovery codes copied.');
};
function downloadCodes() {
    const file = new Blob([`${app_name} recovery codes\nEach code works once.\n\n${codesText.value}\n`], { type: 'text/plain' });
    const link = Object.assign(document.createElement('a'), { href: URL.createObjectURL(file), download: `${app_name.toLowerCase()}-recovery-codes.txt` });
    link.click();
    URL.revokeObjectURL(link.href);
}
</script>

<template>
    <AppPage title="Sign-in security" subtitle="How you prove it's you when you sign in.">
        <div class="security-page">
            <Card title="Two-step verification">
                <template #actions><StatusBadge :status="status" /></template>

                <!-- Recovery codes, just made: the only time they are shown -->
                <section v-if="recoveryCodes" class="recovery-codes" aria-labelledby="recoveryTitle">
                    <h3 id="recoveryTitle"><i class="ti ti-lifebuoy" aria-hidden="true"></i>Save your recovery codes</h3>
                    <p class="security-note">If you lose your phone, each code lets you sign in once. This is the only time you will see them.</p>
                    <ol class="recovery-code-list">
                        <li v-for="code in recoveryCodes" :key="code">
                            <code>{{ code }}</code>
                        </li>
                    </ol>
                    <div class="security-actions">
                        <ActionButton action="copy" size="sm" @click="copyCodes" />
                        <ActionButton action="download" size="sm" @click="downloadCodes" />
                    </div>
                </section>

                <!-- On -->
                <div v-if="twoFactor.enabled" class="security-state">
                    <Mascot class="security-mascot" mood="happy" />
                    <div>
                        <p class="security-lead">Signing in asks for a code from your authenticator app.</p>
                        <ul class="security-facts">
                            <li><i class="ti ti-calendar" aria-hidden="true"></i>On since {{ twoFactor.enabledOn }}</li>
                            <li><i class="ti ti-lifebuoy" aria-hidden="true"></i>{{ twoFactor.recoveryCodesLeft }} of 8 recovery codes left</li>
                            <li><i class="ti ti-device-laptop" aria-hidden="true"></i>A device you trust skips the code for {{ twoFactor.trustDays }} days</li>
                        </ul>
                        <div class="security-actions">
                            <ActionButton action="renew" @click="ask('renew')" />
                            <ActionButton action="disable" @click="ask('disable')" />
                        </div>
                    </div>
                </div>

                <!-- Setting up -->
                <form v-else-if="setup" class="security-setup" novalidate @submit.prevent="confirm">
                    <div class="security-step">
                        <span class="security-step-no">1</span>
                        <div>
                            <h3>Scan this with your authenticator app</h3>
                            <p class="security-note">Google Authenticator, Microsoft Authenticator, 1Password or any app that shows 6-digit codes.</p>
                            <img class="security-qr" :src="setup.qr" width="192" height="192" alt="QR code to add your account to an authenticator app" />
                            <p class="security-note">Can't scan? Enter this key instead:</p>
                            <div class="security-key">
                                <code>{{ setup.key }}</code>
                                <ActionButton action="copy" size="sm" icon-only label="Copy key" @click="copyKey" />
                            </div>
                        </div>
                    </div>
                    <div class="security-step">
                        <span class="security-step-no">2</span>
                        <div>
                            <h3>Enter the code it shows</h3>
                            <OtpInput ref="otp" v-model="confirmForm.code" autofocus :invalid="Boolean(confirmForm.errors.code)" @complete="confirm" />
                            <p v-if="confirmForm.errors.code" class="invalid-feedback d-block">{{ confirmForm.errors.code }}</p>
                            <div class="security-actions">
                                <ActionButton action="enable" type="submit" :disabled="confirmForm.processing" />
                            </div>
                        </div>
                    </div>
                </form>

                <!-- Off -->
                <div v-else class="security-state">
                    <Mascot class="security-mascot" mood="looking" />
                    <div>
                        <p class="security-lead">Add a second step: a 6-digit code from an app on your phone.</p>
                        <p class="security-note">Even if someone learns your password, they can't sign in without your phone. It takes a minute to set up.</p>
                        <div class="security-actions">
                            <ActionButton action="enable" @click="start" />
                        </div>
                    </div>
                </div>
            </Card>
        </div>

        <Modal v-model="isAsking" :title="step?.title ?? ''" size="sm" @closed="passwordForm.reset()">
            <form v-if="step" id="passwordStep" novalidate @submit.prevent="sendPassword">
                <p class="form-note">{{ step.note }}</p>
                <label class="form-label" for="confirmPassword">Your password</label>
                <input
                    id="confirmPassword"
                    v-model="passwordForm.password"
                    v-autofocus
                    type="password"
                    autocomplete="current-password"
                    class="form-control"
                    :class="{ 'is-invalid': passwordForm.errors.password }"
                />
                <div v-if="passwordForm.errors.password" class="invalid-feedback">{{ passwordForm.errors.password }}</div>
            </form>
            <template #footer>
                <ActionButton action="cancel" @click="isAsking = false" />
                <ActionButton v-if="step" :action="step.action" type="submit" form="passwordStep" :disabled="passwordForm.processing" />
            </template>
        </Modal>
    </AppPage>
</template>
