<!--
  Frame of every page before the app (sign in, forgot / reset password, choose a clinic):
  night sky, sound and light/dark buttons, the card with the product name, and the footer.

  <GuestShell title="Sign in">
      <template #art> picture on the left (optional; without it the card is centred) </template>
      ...card content...
  </GuestShell>
-->
<script setup>
import { useFlashToasts } from '@/composables/useFlashToasts';
import { app_name, set_toast_sound, sound_enabled } from '@/helpers';
import { setThemeMode } from '@/theme';
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({
    title: { type: String, required: true },
});

useFlashToasts();

const soundOn = ref(sound_enabled());
const isDark = ref(document.documentElement.getAttribute('data-theme-mode') === 'dark');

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
    <Head :title="title" />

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

        <div class="login-layout" :class="{ 'is-single': !$slots.art }">
            <section v-if="$slots.art" class="login-art">
                <slot name="art" />
            </section>

            <section class="login-panel">
                <div class="login-card">
                    <div class="login-brand">
                        <span class="login-logo"><i class="ti ti-heartbeat" /></span>
                        <span>{{ app_name }}</span>
                    </div>
                    <slot />
                </div>

                <p class="login-copy">© {{ new Date().getFullYear() }} {{ app_name }} · Smart scheduling for modern clinics</p>
            </section>
        </div>

        <div class="login-strip" aria-hidden="true" />
    </main>
</template>
