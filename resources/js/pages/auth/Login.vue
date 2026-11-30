<script setup>
import CareBot from '@/components/auth/CareBot.vue';
import ClinicScene from '@/components/auth/ClinicScene.vue';
import { danger_msg, info_msg, set_toast_sound, sound_enabled, success_msg } from '@/helpers';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const SCENE_KEY = 'clinic-login-scene';

const form = useForm({ email: '', password: '', remember: false });
const showPassword = ref(false);
const focused = ref(null);
const soundOn = ref(sound_enabled());
const scene = ref(document.documentElement.dataset.scene === 'day' ? 'day' : 'night');

const mood = computed(() => {
    if (form.recentlySuccessful) return 'happy';
    if (form.hasErrors) return 'sad';
    if (focused.value === 'password' && !showPassword.value) return 'shy';
    if (focused.value === 'email') return 'looking';
    return 'idle';
});

const bubble = computed(
    () =>
        ({
            happy: 'Welcome in! Opening your schedule…',
            sad: "Hmm, that didn't work. Check and try again.",
            shy: "I'm not looking, promise!",
            looking: 'Use the email your clinic invited.',
        })[mood.value] ?? "Sign in and let's get the day started.",
);

const greeting = computed(() => {
    const hour = new Date().getHours();
    return hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening';
});

function submit() {
    form.post('/login', {
        onSuccess: () => success_msg('Signed in.'),
        onError: (errors) => danger_msg(errors.email ?? 'Please check the highlighted fields.'),
        onFinish: () => form.reset('password'),
    });
}

function toggleSound() {
    soundOn.value = !soundOn.value;
    set_toast_sound(soundOn.value);
}

function toggleScene() {
    scene.value = scene.value === 'night' ? 'day' : 'night';
    document.documentElement.dataset.scene = scene.value;
    try {
        localStorage.setItem(SCENE_KEY, scene.value);
    } catch {
        // storage unavailable (private mode): the toggle still works for this visit
    }
}
</script>

<template>
    <Head title="Sign in" />

    <main class="login-page">
        <div class="login-sky" aria-hidden="true">
            <span v-for="n in 60" :key="n" class="login-star" :style="{ '--i': n }" />
            <span class="login-moon" />
            <span class="login-comet" />
        </div>

        <div class="login-tools">
            <button type="button" class="login-tool" :title="soundOn ? 'Mute sounds' : 'Turn sounds on'" @click="toggleSound">
                <i class="ti" :class="soundOn ? 'ti-volume' : 'ti-volume-off'" />
            </button>
            <button type="button" class="login-tool" :title="scene === 'night' ? 'Day mode' : 'Night mode'" @click="toggleScene">
                <i class="ti" :class="scene === 'night' ? 'ti-sun' : 'ti-moon'" />
            </button>
        </div>

        <div class="login-layout">
            <section class="login-art">
                <ClinicScene />

                <!-- ECG line from the clinic to the sign-in card -->
                <svg class="login-pulse" viewBox="0 0 300 60" preserveAspectRatio="none" aria-hidden="true">
                    <path d="M0 30 H110 L122 30 L130 8 L140 52 L150 18 L158 30 H300" />
                </svg>

                <div class="login-tagline">
                    <h2>Your clinic, always open.</h2>
                    <p>Patients book with our AI assistant by phone, text or web — your team sees every visit in one calm schedule.</p>
                </div>
            </section>

            <section class="login-panel">
                <div class="login-mascot">
                    <div class="login-bubble" aria-live="polite">{{ bubble }}</div>
                    <CareBot :mood="mood" />
                </div>

                <form class="login-card" novalidate @submit.prevent="submit">
                    <div class="login-brand">
                        <span class="login-logo"><i class="ti ti-heartbeat" /></span>
                        <span>Clinic Desk</span>
                    </div>

                    <h1>{{ greeting }} 👋</h1>
                    <p class="login-sub">Sign in to your clinic workspace.</p>

                    <label class="login-field" :class="{ 'has-error': form.errors.email }">
                        <span>Email</span>
                        <div class="login-input">
                            <i class="ti ti-mail" />
                            <input
                                v-model="form.email"
                                type="email"
                                name="email"
                                autocomplete="username"
                                placeholder="you@clinic.com"
                                autofocus
                                required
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

                <p class="login-copy">© {{ new Date().getFullYear() }} Clinic Desk · Smart scheduling for modern clinics</p>
            </section>
        </div>

        <div class="login-strip" aria-hidden="true" />
    </main>
</template>
