<!--
    The submit button of the pages before the app. While the request runs, a heartbeat runs across it;
    on success it turns green with a check (the page then moves on); after an error it says so.

    <AuthSubmit :state="state" :labels="{ idle: 'Sign in', loading: 'Checking', success: 'Welcome back', error: 'Try again' }" />
    state: idle | loading | success | error
-->
<script setup>
defineProps({
    state: { type: String, default: 'idle' },
    labels: { type: Object, required: true },
});
</script>

<template>
    <button type="submit" class="login-submit" :class="`is-${state}`" :disabled="state === 'loading' || state === 'success'" :aria-busy="state === 'loading'">
        <span>{{ labels[state] ?? labels.idle }}</span>
        <svg v-if="state === 'loading'" class="login-submit-beat" viewBox="0 0 48 16" aria-hidden="true"><path d="M0 8h14l3-6 5 12 3-6h23" /></svg>
        <i v-else-if="state === 'success'" class="ti ti-check" aria-hidden="true" />
        <i v-else class="ti ti-arrow-right login-submit-arrow" aria-hidden="true" />
    </button>
</template>
