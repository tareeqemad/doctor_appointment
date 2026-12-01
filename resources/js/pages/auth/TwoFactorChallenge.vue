<script setup>
import { focus_first_error } from '@/autofocus';
import AuthSubmit from '@/components/auth/AuthSubmit.vue';
import GuestShell from '@/components/auth/GuestShell.vue';
import SignInStage from '@/components/auth/SignInStage.vue';
import OtpInput from '@/components/OtpInput.vue';
import { usePulse } from '@/composables/usePulse';
import { danger_msg } from '@/helpers';
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';

defineProps({
    trustDays: { type: Number, required: true },
});

const form = useForm({ code: '', recovery_code: '', trust: false });
const pulse = usePulse();
const usingRecovery = ref(false);
const signedIn = ref(false);
const otp = ref(null);

/** A card under the pointer (on this page Pulse doesn't narrate the story; it helps with the code). */
const scene = ref(null);
const hovering = computed(() => scene.value?.source === 'hover' && !pulse.busy.value);

const mood = computed(() => {
    if (signedIn.value || pulse.poked.value) return 'happy';
    if (form.hasErrors) return 'sad';
    if (form.processing) return 'thinking';
    return pulse.focused.value || hovering.value ? 'looking' : 'idle';
});
const message = computed(() => {
    if (signedIn.value) return "That's you! Opening your clinic…";
    if (form.hasErrors) return usingRecovery.value ? 'That one did not work. Check each letter.' : 'Not that one. Try the newest code.';
    if (form.processing) return 'Checking the code…';
    if (usingRecovery.value) return 'No phone? Each recovery code works once.';
    if (hovering.value) return scene.value.message;
    if (pulse.focused.value) return 'The code changes every 30 seconds.';
    return 'One more step. Open your authenticator app.';
});
const lookAt = computed(() => (hovering.value ? scene.value.lookAt : pulse.lookAt.value));

const buttonState = computed(() => {
    if (signedIn.value) return 'success';
    if (form.processing) return 'loading';
    return form.hasErrors ? 'error' : 'idle';
});

// A right code answers with a full page load (Inertia::location): the "location" event is the moment.
const stopListening = router.on('location', () => (signedIn.value = true));
onBeforeUnmount(stopListening);

async function switchMethod() {
    usingRecovery.value = !usingRecovery.value;
    form.reset('code', 'recovery_code');
    form.clearErrors();
    await nextTick();
    usingRecovery.value ? document.querySelector('input[name="recovery_code"]')?.focus() : otp.value?.focus();
}

function submit() {
    if (form.processing) return;
    form.transform((data) => (usingRecovery.value ? { ...data, code: null } : { ...data, recovery_code: null })).post('/two-factor-challenge', {
        onError: (errors) => {
            danger_msg(Object.values(errors)[0]);
            form.reset('code');
            usingRecovery.value ? focus_first_error() : otp.value?.focus();
        },
    });
}
</script>

<template>
    <GuestShell title="Two-step verification">
        <template #art>
            <SignInStage :mood="mood" :message="message" :look-at="lookAt" :beat="pulse.beat.value" @poke="pulse.poke" @attention="scene = $event" />
        </template>

        <form novalidate @submit.prevent="submit">
            <h1>Two-step verification</h1>
            <p v-if="usingRecovery" class="login-sub">Enter one of the recovery codes you saved when you turned this on.</p>
            <p v-else class="login-sub">Enter the 6-digit code from your authenticator app.</p>

            <OtpInput
                v-if="!usingRecovery"
                ref="otp"
                v-model="form.code"
                v-bind="pulse.field"
                name="code"
                autofocus
                class="login-otp"
                :invalid="Boolean(form.errors.code)"
                @update:model-value="form.clearErrors()"
                @complete="submit"
            />

            <label v-else class="login-field" :class="{ 'has-error': form.errors.recovery_code }">
                <span>Recovery code</span>
                <div class="login-input">
                    <i class="ti ti-key" />
                    <input
                        v-model="form.recovery_code"
                        v-autofocus
                        v-bind="pulse.field"
                        name="recovery_code"
                        autocomplete="off"
                        autocapitalize="characters"
                        spellcheck="false"
                        placeholder="XXXXX-XXXXX"
                        :aria-invalid="Boolean(form.errors.recovery_code)"
                        @input="form.clearErrors()"
                    />
                </div>
            </label>

            <div class="login-row">
                <label class="login-switch">
                    <input v-model="form.trust" type="checkbox" />
                    <span class="login-switch-track" />
                    Trust this device for {{ trustDays }} days
                </label>
            </div>

            <AuthSubmit :state="buttonState" :labels="{ idle: 'Verify', loading: 'Checking', success: 'Welcome back' }" />

            <div class="login-foot">
                <button type="button" class="login-link login-text-button" @click="switchMethod">
                    <i class="ti" :class="usingRecovery ? 'ti-device-mobile' : 'ti-lifebuoy'" />
                    {{ usingRecovery ? 'Use the authenticator app' : 'Use a recovery code' }}
                </button>
                <Link href="/login" class="login-link"><i class="ti ti-arrow-left" /> Back to sign in</Link>
            </div>
        </form>
    </GuestShell>
</template>
