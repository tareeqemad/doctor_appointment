<script setup>
import { focus_first_error } from '@/autofocus';
import AuthSubmit from '@/components/auth/AuthSubmit.vue';
import GuestShell from '@/components/auth/GuestShell.vue';
import SignInStage from '@/components/auth/SignInStage.vue';
import { usePulse } from '@/composables/usePulse';
import { danger_msg } from '@/helpers';
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';

const props = defineProps({
    // why they were just signed out (App\Actions\Auth\SignOut): Pulse says goodbye, or why
    signedOut: { type: String, default: null },
});

/** Pulse's line, and the card's, right after signing out. */
const GOODBYES = {
    you: { bubble: 'See you soon! Everything is put away safely.', sub: 'You’re signed out. Sign in again whenever you’re ready.' },
    tries: { bubble: 'Too many wrong passwords, so I signed you out to be safe.', sub: 'For safety we signed you out. Sign in again to carry on.' },
};
const goodbye = GOODBYES[props.signedOut] ?? null;

const form = useForm({ email: '', password: '', remember: false });
const showPassword = ref(false);
const signedIn = ref(false);
const pulse = usePulse();

/** What the scene wants Pulse to look at and say (the card under the pointer, or the story). */
const scene = ref(null);

/**
 * Pulse reacts to the person first (typing, the password, an error, a click on Pulse). When they are
 * not busy (the email field only has the focus it gets on load) it tells what happens in the scene.
 */
const mood = computed(() => {
    if (signedIn.value || pulse.poked.value) return 'happy';
    if (form.hasErrors) return 'sad';
    if (pulse.focused.value === 'password') return showPassword.value ? 'peek' : 'shy';
    if (pulse.busy.value) return 'looking';
    return scene.value?.mood ?? 'idle';
});

const bubbles = {
    idle: "Hi, I'm Pulse. I book your patients' visits.",
    looking: 'Use the email your clinic invited.',
    shy: "I'm not looking, promise!",
    peek: "Just a peek to check it. I won't remember it.",
    sad: "Oops. Let's try that once more.",
    happy: 'Welcome back! Opening your clinic…',
};
const message = computed(() => {
    if (pulse.poked.value && !signedIn.value) return "That tickles! I'm here day and night.";
    if (pulse.focused.value === 'password' && pulse.capsLock.value) return 'Caps Lock is on!';
    if (goodbye && !pulse.busy.value && !form.hasErrors && !signedIn.value && !form.isDirty) return goodbye.bubble;
    if (!pulse.busy.value && !form.hasErrors && !signedIn.value && scene.value) return scene.value.message;
    return bubbles[mood.value] ?? bubbles.idle;
});
const lookAt = computed(() => (pulse.busy.value ? pulse.lookAt.value : (scene.value?.lookAt ?? pulse.lookAt.value)));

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
            <SignInStage :mood="mood" :message="message" :look-at="lookAt" :beat="pulse.beat.value" @poke="pulse.poke" @attention="scene = $event" />
        </template>

        <form novalidate @submit.prevent="submit">
            <h1>{{ goodbye ? 'See you soon' : 'Welcome back' }}</h1>
            <p class="login-sub">{{ goodbye?.sub ?? 'Sign in to your clinic workspace.' }}</p>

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
