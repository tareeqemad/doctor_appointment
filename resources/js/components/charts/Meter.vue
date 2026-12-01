<!--
    Used against a limit, e.g. active providers against paid seats. Turns red when over.
    <Meter :used="5" :limit="4" label="providers" />
-->
<script setup>
import { computed } from 'vue';

const props = defineProps({
    used: { type: Number, required: true },
    limit: Number,
    label: { type: String, default: '' },
});

const percent = computed(() => (props.limit ? Math.min(100, (props.used / props.limit) * 100) : 0));
const isOver = computed(() => props.limit !== null && props.limit !== undefined && props.used > props.limit);
</script>

<template>
    <div class="meter" :class="{ 'is-over': isOver }" role="meter" :aria-valuenow="used" :aria-valuemax="limit" :aria-label="`${used} of ${limit ?? '—'} ${label}`">
        <span class="meter-label">{{ used }} / {{ limit ?? '—' }} {{ label }}</span>
        <div class="meter-track"><div class="meter-fill" :style="{ width: `${percent}%` }"></div></div>
    </div>
</template>
