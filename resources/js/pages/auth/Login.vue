<script setup>
import { focus_first_error } from '@/autofocus';
import BookingFlow from '@/components/auth/BookingFlow.vue';
import GuestShell from '@/components/auth/GuestShell.vue';
import { danger_msg } from '@/helpers';
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const form = useForm({ email: '', password: '', remember: false });
const showPassword = ref(false);
const focused = ref(null);

/** Pulse reacts to what the user is doing. (On success the browser loads the app, so there is no happy state here.) */
const mood = computed(() => {
    if (form.hasErrors) return 'sad';
    if (focused.value === 'password' && !showPassword.value) return 'shy';
    if (focused.value === 'email') return 'looking';
    return 'idle';
});

const bubbles = {
    idle: "Hi, I'm Pulse. I book your patients' visits.",
    looking: 'Use the email your clinic invited.',
    shy: "I'm not looking, promise!",
    sad: "That didn't work. Check and try again.",
};

function submit() {
    form.post('/login', {
        onError: (errors) => {
            danger_msg(errors.email ?? 'Please check the highlighted fields.');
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
            <BookingFlow :mood="mood" :message="bubbles[mood]" />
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
                        type="email"
                        name="email"
                        autocomplete="username"
                        placeholder="you@clinic.com"
                        required
                        :aria-invalid="Boolean(form.errors.email)"
                        @focus="focused = 'email'"
                        @blur="focused = null"
                    />
                </div>
                <small v-if="form.errors.email">{{ form.errors.email }}</small>
            </label>

            <label class="login-field" :class="{ 'has-error': form.errors.password }">
                <span>Password</span>
                <div class="login-input">
                    <i class="ti ti-lock" />
                    <input
                        v-model="form.password"
                        :type="showPassword ? 'text' : 'password'"
                        name="password"
                        autocomplete="current-password"
                        placeholder="••••••••"
                        required
                        :aria-invalid="Boolean(form.errors.password)"
                        @focus="focused = 'password'"
                        @blur="focused = null"
                    />
                    <button type="button" class="login-eye" :title="showPassword ? 'Hide password' : 'Show password'" @click="showPassword = !showPassword">
                        <i class="ti" :class="showPassword ? 'ti-eye-off' : 'ti-eye'" />
                    </button>
                </div>
                <small v-if="form.errors.password">{{ form.errors.password }}</small>
            </label>

            <div class="login-row">
                <label class="login-switch">
                    <input v-model="form.remember" type="checkbox" />
                    <span class="login-switch-track" />
                    Keep me signed in
                </label>
                <Link href="/forgot-password" class="login-link">Forgot password?</Link>
            </div>

            <button type="submit" class="login-submit" :disabled="form.processing">
                <span v-if="form.processing" class="login-spinner" />
                {{ form.processing ? 'Signing in…' : 'Sign in' }}
                <i v-if="!form.processing" class="ti ti-arrow-right" />
            </button>

            <div class="login-foot">
                <span><i class="ti ti-shield-check" /> HIPAA-ready · encrypted</span>
                <span>No account? Ask your clinic admin.</span>
            </div>
        </form>
    </GuestShell>
</template>
