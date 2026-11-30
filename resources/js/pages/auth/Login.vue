<script setup>
import { focus_first_error } from '@/autofocus';
import BookingFlow from '@/components/auth/BookingFlow.vue';
import { app_name, danger_msg, info_msg, set_toast_sound, sound_enabled, success_msg } from '@/helpers';
import { setThemeMode } from '@/theme';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const form = useForm({ email: '', password: '', remember: false });
const showPassword = ref(false);
const focused = ref(null);
const soundOn = ref(sound_enabled());
const isDark = ref(document.documentElement.getAttribute('data-theme-mode') === 'dark');

/** Pulse reacts to what the user is doing. */
const mood = computed(() => {
    if (form.recentlySuccessful) return 'happy';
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
    happy: 'Welcome in. Opening your schedule…',
};

function submit() {
    form.post('/login', {
        onSuccess: () => success_msg('Signed in.'),
        onError: (errors) => {
            danger_msg(errors.email ?? 'Please check the highlighted fields.');
            focus_first_error();
        },
        onFinish: () => form.reset('password'),
    });
}

function toggleSound() {
    soundOn.value = !soundOn.value;
    set_toast_sound(soundOn.value);
}

/** Same light/dark preference as the rest of the app. */
function toggleTheme() {
    isDark.value = !isDark.value;
    setThemeMode(isDark.value ? 'dark' : 'light');
}
</script>

<template>
    <Head title="Sign in" />

    <main class="login-page">
        <div class="login-sky" aria-hidden="true">
            <span v-for="n in 60" :key="n" class="login-star" :style="{ '--i': n }" />
            <span class="login-moon" />
        </div>

        <div class="login-tools">
            <button type="button" class="login-tool" :title="soundOn ? 'Mute sounds' : 'Turn sounds on'" @click="toggleSound">
                <i class="ti" :class="soundOn ? 'ti-volume' : 'ti-volume-off'" />
            </button>
            <button type="button" class="login-tool" :title="isDark ? 'Light mode' : 'Dark mode'" @click="toggleTheme">
                <i class="ti" :class="isDark ? 'ti-sun' : 'ti-moon'" />
            </button>
        </div>

        <div class="login-layout">
            <section class="login-art">
                <BookingFlow :mood="mood" :message="bubbles[mood]" />
                <h2 class="login-tagline">Your clinic, always open.</h2>
            </section>

            <section class="login-panel">
                <form class="login-card" novalidate @submit.prevent="submit">
                    <div class="login-brand">
                        <span class="login-logo"><i class="ti ti-heartbeat" /></span>
                        <span>{{ app_name }}</span>
                    </div>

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
                            <button
                                type="button"
                                class="login-eye"
                                :title="showPassword ? 'Hide password' : 'Show password'"
                                @click="showPassword = !showPassword"
                            >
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
                        <a href="#" class="login-link" @click.prevent="info_msg('Ask your clinic admin to reset your password.', 'Forgot password')">
                            Forgot password?
                        </a>
                    </div>

                    <button type="submit" class="login-submit" :disabled="form.processing">
                        <span v-if="form.processing" class="login-spinner" />
                        <i v-else class="ti ti-heart-rate-monitor" />
                        {{ form.processing ? 'Signing in…' : 'Sign in' }}
                    </button>

                    <div class="login-foot">
                        <span><i class="ti ti-shield-check" /> HIPAA-ready · encrypted</span>
                        <span>No account? Ask your clinic admin.</span>
                    </div>
                </form>

                <p class="login-copy">© {{ new Date().getFullYear() }} {{ app_name }} · Smart scheduling for modern clinics</p>
            </section>
        </div>

        <div class="login-strip" aria-hidden="true" />
    </main>
</template>
