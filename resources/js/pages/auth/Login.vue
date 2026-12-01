<script setup>
import { focus_first_error } from '@/autofocus';
import AuthSubmit from '@/components/auth/AuthSubmit.vue';
import BookingFlow from '@/components/auth/BookingFlow.vue';
import GuestShell from '@/components/auth/GuestShell.vue';
import { usePulse } from '@/composables/usePulse';
import { danger_msg } from '@/helpers';
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';

const form = useForm({ email: '', password: '', remember: false });
const showPassword = ref(false);
const signedIn = ref(false);
const pulse = usePulse();

/** Pulse reacts to what the user is doing. */
const mood = computed(() => {
    if (signedIn.value || pulse.poked.value) return 'happy';
    if (form.hasErrors) return 'sad';
    if (pulse.focused.value === 'password') return showPassword.value ? 'peek' : 'shy';
    if (pulse.focused.value === 'email') return 'looking';
    return 'idle';
});

const bubbles = {
    idle: "Hi, I'm Pulse. I book your patients' visits.",
    looking: 'Use the email your clinic invited.',
    shy: "I'm not looking, promise!",
    peek: "Just a peek to check it. I won't remember it.",
    sad: "Oops. Let's try that once more.",
    happy: 'Welcome back! Opening your clinic…',
};
const message = computed(() => (pulse.poked.value && !signedIn.value ? "That tickles! I'm here day and night." : bubbles[mood.value]));

const buttonState = computed(() => {
    if (signedIn.value) return 'success';
    if (form.processing) return 'loading';
    return form.hasErrors ? 'error' : 'idle';
});

// Signing in answers with a full page load (Inertia::location), which has no onSuccess: Inertia's
// "location" event is the moment the app starts loading.
const stopListening = router.on('location', () => (signedIn.value = true));
onBeforeUnmount(stopListening);

/** Typing again clears the error: "wrong email or password" is about both fields (and Pulse cheers up). */
const edited = () => form.hasErrors && form.clearErrors();

function submit() {
    form.post('/login', {
        onError: (errors) => {
            danger_msg(errors.email ?? errors.password ?? 'Please check the highlighted fields.');
            focus_first_error();
        },
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <GuestShell title="Sign in">
        <template #art>
            <div class="login-intro">
                <h2 class="login-tagline">Your clinic, always open.</h2>
                <p>Pulse answers calls, texts and online requests day and night, and books each visit into your schedule.</p>
            </div>
            <BookingFlow :mood="mood" :message="message" :look-at="pulse.lookAt.value" :beat="pulse.beat.value" @poke="pulse.poke" />
        </template>

        <form novalidate @submit.prevent="submit">
            <h1>Sign in</h1>
            <p class="login-sub">Access your clinic workspace.</p>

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
                        @input="edited"
                    />
                </div>
            </label>

            <label class="login-field" :class="{ 'has-error': form.errors.password }">
                <span>Password</span>
                <div class="login-input">
                    <i class="ti ti-lock" />
                    <input
                        v-model="form.password"
                        v-bind="pulse.field"
                        :type="showPassword ? 'text' : 'password'"
                        name="password"
                        autocomplete="current-password"
                        placeholder="••••••••"
                        required
                        :aria-invalid="Boolean(form.errors.password)"
                        @input="edited"
                    />
                    <button
                        type="button"
                        class="login-eye"
                        :aria-label="showPassword ? 'Hide password' : 'Show password'"
                        :title="showPassword ? 'Hide password' : 'Show password'"
                        @mousedown.prevent
                        @click="showPassword = !showPassword"
                    >
                        <i class="ti" :class="showPassword ? 'ti-eye-off' : 'ti-eye'" />
                    </button>
                </div>
            </label>

            <div class="login-row">
                <label class="login-switch">
                    <input v-model="form.remember" type="checkbox" />
                    <span class="login-switch-track" />
                    Keep me signed in
                </label>
                <Link href="/forgot-password" class="login-link">Forgot password?</Link>
            </div>

            <AuthSubmit :state="buttonState" :labels="{ idle: 'Sign in', loading: 'Checking', success: 'Welcome back' }" />

            <div class="login-foot">
                <span><i class="ti ti-shield-check" /> HIPAA-ready · encrypted</span>
                <span>No account? Ask your clinic admin.</span>
            </div>
        </form>
    </GuestShell>
</template>
