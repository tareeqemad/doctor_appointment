<!--
    The submit button of the pages before the app: the label in the middle, an icon chip at the end.
    While the request runs a heartbeat runs in the chip; on success it turns green with a check (the
    page then moves on); after an error it shakes.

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
        <span class="login-submit-label">{{ labels[state] ?? labels.idle }}</span>
        <span class="login-submit-chip" aria-hidden="true">
            <svg v-if="state === 'loading'" class="login-submit-beat" viewBox="0 0 48 16"><path d="M0 8h14l3-6 5 12 3-6h23" /></svg>
            <i v-else-if="state === 'success'" class="ti ti-check" />
            <i v-else class="ti ti-arrow-right login-submit-arrow" />
        </span>
    </button>
</template>
