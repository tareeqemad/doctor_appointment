<script setup>
import { focus_first_error } from '@/autofocus';
import AuthSubmit from '@/components/auth/AuthSubmit.vue';
import GuestShell from '@/components/auth/GuestShell.vue';
import PulseBuddy from '@/components/auth/PulseBuddy.vue';
import { usePulse } from '@/composables/usePulse';
import { danger_msg } from '@/helpers';
import { Link, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';

/** Seconds before "Resend" works again: the password broker sends one link per email per minute (config/auth.php throttle). */
const RESEND_AFTER = 60;

const form = useForm({ email: '' });
const pulse = usePulse();
const sent = ref(false);
const wait = ref(0);
let timer;

const mood = computed(() => {
    if (sent.value || pulse.poked.value) return 'happy';
    if (form.hasErrors) return 'sad';
    return pulse.focused.value ? 'looking' : 'idle';
});
const message = computed(() => {
    if (sent.value) return 'Sent! Check your inbox, and the spam folder too.';
    if (form.hasErrors) return 'Let me know the right address.';
    if (pulse.focused.value) return "I'll send a link to this address.";
    return 'Forgot it? It happens to everyone.';
});

function startWait() {
    wait.value = RESEND_AFTER;
    clearInterval(timer);
    timer = setInterval(() => (wait.value = Math.max(0, wait.value - 1)) || clearInterval(timer), 1000);
}
onBeforeUnmount(() => clearInterval(timer));

function submit() {
    form.post('/forgot-password', {
        preserveScroll: true,
        onSuccess: () => {
            sent.value = true;
            startWait();
        },
        onError: (errors) => {
            danger_msg(Object.values(errors)[0]);
            focus_first_error();
        },
    });
}

function useAnotherEmail() {
    sent.value = false;
    form.reset();
}
</script>

<template>
    <GuestShell title="Forgot password">
        <template #buddy>
            <PulseBuddy :mood="mood" :message="message" :look-at="pulse.lookAt.value" :beat="pulse.beat.value" @poke="pulse.poke" />
        </template>

        <form v-if="!sent" novalidate @submit.prevent="submit">
            <h1>Forgot password</h1>
            <p class="login-sub">Enter your work email and we'll send a link to set a new password.</p>

            <label class="login-field" :class="{ 'has-error': form.errors.email }">
                <span>Email</span>
                <div class="login-input">
                    <i class="ti ti-mail" />
                    <input
                        v-model="form.email"
                        v-autofocus
                        v-bind="pulse.field"
                        type="email"
                        name="email"
                        autocomplete="username"
                        placeholder="you@clinic.com"
                        required
                        :aria-invalid="Boolean(form.errors.email)"
                        @input="form.clearErrors('email')"
                    />
                </div>
            </label>

            <AuthSubmit :state="form.processing ? 'loading' : 'idle'" :labels="{ idle: 'Send link', loading: 'Sending' }" />

            <div class="login-foot">
                <Link href="/login" class="login-link"><i class="ti ti-arrow-left" /> Back to sign in</Link>
            </div>
        </form>

        <div v-else class="login-sent">
            <span class="login-sent-icon" aria-hidden="true"><i class="ti ti-mail-opened" /></span>
            <h1>Check your inbox</h1>
            <p class="login-sub">
                If <b>{{ form.email }}</b> has an account, a link to set a new password is on its way. It works for 60 minutes.
            </p>

            <Link href="/login" class="login-submit is-idle">
                <span class="login-submit-label">Back to sign in</span>
                <span class="login-submit-chip" aria-hidden="true"><i class="ti ti-arrow-right login-submit-arrow" /></span>
            </Link>

            <div class="login-foot">
                <button type="button" class="login-link login-text-button" :disabled="wait > 0 || form.processing" @click="submit">
                    {{ wait > 0 ? `Resend in ${wait}s` : "Didn't get it? Resend" }}
                </button>
                <button type="button" class="login-link login-text-button" @click="useAnotherEmail">Use another email</button>
            </div>
        </div>
    </GuestShell>
</template>
