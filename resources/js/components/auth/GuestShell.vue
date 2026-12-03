<!--
  Frame of every page before the app (sign in, forgot / reset password, choose a clinic, the lock
  screen): the page title, the server's messages as toasts, and the sky and card of AuthFrame.

  <GuestShell title="Sign in">
      <template #art> the left side: <SignInStage> </template>
      ...card content...
  </GuestShell>
-->
<script setup>
import AuthFrame from '@/components/auth/AuthFrame.vue';
import { useFlashToasts } from '@/composables/useFlashToasts';
import { Head } from '@inertiajs/vue3';

defineProps({
    title: { type: String, required: true },
});

useFlashToasts();
</script>

<template>
    <Head :title="title" />

    <AuthFrame>
        <template #art><slot name="art" /></template>
        <slot />
    </AuthFrame>
</template>
