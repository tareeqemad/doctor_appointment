<!--
  Frame of every page before the app (sign in, forgot / reset password, choose a clinic):
  a calm night (or day) sky, the light/dark button, the card with the logo, and the footer.

  <GuestShell title="Sign in">
      <template #art> picture on the left (optional; without it the card is centred) </template>
      ...card content...
  </GuestShell>
-->
<script setup>
import BrandLogo from '@/components/BrandLogo.vue';
import { useFlashToasts } from '@/composables/useFlashToasts';
import { app_name } from '@/helpers';
import { setThemeMode } from '@/shell';
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({
    title: { type: String, required: true },
});

useFlashToasts();

const isDark = ref(document.documentElement.getAttribute('data-theme-mode') === 'dark');

/** Same light/dark preference as the rest of the app. */
function toggleTheme() {
    isDark.value = !isDark.value;
    setThemeMode(isDark.value ? 'dark' : 'light');
}
</script>

<template>
    <Head :title="title" />

    <main class="login-page">
        <div class="login-sky" aria-hidden="true">
            <span v-for="n in 26" :key="n" class="login-star" :style="{ '--i': n }" />

            <!-- the moon by night, the sun by day: switching the mode sets one and raises the other -->
            <svg class="login-moon" viewBox="0 0 80 80">
                <defs>
                    <radialGradient id="moon-halo">
                        <stop offset="0.45" stop-color="#fff1c7" stop-opacity=".22" />
                        <stop offset="1" stop-color="#fff1c7" stop-opacity="0" />
                    </radialGradient>
                    <mask id="moon-crescent">
                        <rect width="80" height="80" fill="#fff" />
                        <circle cx="52" cy="30" r="24" fill="#000" />
                    </mask>
                </defs>
                <circle cx="40" cy="40" r="40" fill="url(#moon-halo)" />
                <g mask="url(#moon-crescent)">
                    <circle cx="40" cy="40" r="26" fill="#fff1c7" />
                    <circle cx="30" cy="48" r="3.5" fill="#efdca4" />
                    <circle cx="24" cy="36" r="2" fill="#efdca4" />
                    <circle cx="36" cy="58" r="2.4" fill="#efdca4" />
                </g>
            </svg>
            <svg class="login-sun" viewBox="0 0 80 80">
                <defs>
                    <radialGradient id="sun-halo">
                        <stop offset="0.3" stop-color="#ffd56b" stop-opacity=".45" />
                        <stop offset="1" stop-color="#ffd56b" stop-opacity="0" />
                    </radialGradient>
                </defs>
                <circle cx="40" cy="40" r="40" fill="url(#sun-halo)" />
                <g class="login-sun-rays" stroke="#ffc53d" stroke-width="3.5" stroke-linecap="round">
                    <path v-for="n in 8" :key="n" d="M40 6v7" :transform="`rotate(${n * 45} 40 40)`" />
                </g>
                <circle cx="40" cy="40" r="17" fill="#ffcf4d" />
                <circle cx="35" cy="35" r="6" fill="#ffe08a" />
            </svg>
            <svg v-for="n in 2" :key="`cloud-${n}`" class="login-cloud" :class="`is-${n}`" viewBox="0 0 120 50">
                <path d="M22 44h76a16 16 0 0 0 0-32 22 22 0 0 0-41-6 17 17 0 0 0-30 13A13 13 0 0 0 22 44z" fill="#fff" />
            </svg>
        </div>

        <div class="login-tools">
            <button type="button" class="login-tool" :title="isDark ? 'Light mode' : 'Dark mode'" :aria-label="isDark ? 'Light mode' : 'Dark mode'" @click="toggleTheme">
                <i class="ti" :class="isDark ? 'ti-sun' : 'ti-moon'" />
            </button>
        </div>

        <div class="login-layout" :class="{ 'is-single': !$slots.art }">
            <section v-if="$slots.art" class="login-art">
                <slot name="art" />
            </section>

            <section class="login-panel">
                <div class="login-card">
                    <div class="login-brand"><BrandLogo :name="app_name" /></div>
                    <slot />
                </div>

                <p class="login-copy">© {{ new Date().getFullYear() }} {{ app_name }} · Smart scheduling for modern clinics</p>
            </section>
        </div>

    </main>
</template>
