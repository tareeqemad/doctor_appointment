<!--
  Frame of every page before the app (sign in, forgot / reset password, choose a clinic):
  a quiet night (or day) sky, the light/dark button, the card with the logo, and the footer.

  <GuestShell title="Sign in">
      <template #art> the left side: <SignInStage> </template>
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
            <span v-for="n in 12" :key="n" class="login-star" :style="{ '--i': n }" />

            <svg v-for="n in 2" :key="`cloud-${n}`" class="login-cloud" :class="`is-${n}`" viewBox="0 0 120 50">
                <path d="M22 44h76a16 16 0 0 0 0-32 22 22 0 0 0-41-6 17 17 0 0 0-30 13A13 13 0 0 0 22 44z" fill="#fff" />
            </svg>
        </div>

        <div class="login-tools">
            <button type="button" class="login-tool" :title="isDark ? 'Light mode' : 'Dark mode'" :aria-label="isDark ? 'Light mode' : 'Dark mode'" @click="toggleTheme">
                <i class="ti" :class="isDark ? 'ti-sun' : 'ti-moon'" />
            </button>
        </div>

        <div class="login-layout">
            <section class="login-art">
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
