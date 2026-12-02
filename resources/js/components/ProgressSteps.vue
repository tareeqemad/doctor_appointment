<!--
    Where someone is in a few steps: a bar for each, filled up to the one they're on.
    The page sets the colours through --steps-line, --steps-fill, --steps-muted and --steps-text.

    <ProgressSteps :steps="['Visit', 'Time', 'Your details']" :current="step - 1" label="Booking steps" />
-->
<script setup>
defineProps({
    steps: { type: Array, required: true },
    /** the index of the step they're on */
    current: { type: Number, required: true },
    label: { type: String, required: true },
});
</script>

<template>
    <ol class="progress-steps" :aria-label="label">
        <li v-for="(name, index) in steps" :key="name" :class="{ 'is-current': index === current, 'is-done': index < current }" :aria-current="index === current ? 'step' : null">
            {{ name }}
        </li>
    </ol>
</template>
