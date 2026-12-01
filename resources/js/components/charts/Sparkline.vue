<!--
    The trend behind a KPI: a thin grey line, the latest point in the accent colour.
    <Sparkline :values="[3, 5, 4, 8]" label="Appointments per day, last 12 weekdays" />
-->
<script setup>
import { computed } from 'vue';

const props = defineProps({
    values: { type: Array, required: true },
    label: { type: String, required: true },
    width: { type: Number, default: 88 },
    height: { type: Number, default: 28 },
});

const points = computed(() => {
    const max = Math.max(...props.values, 1);
    const min = Math.min(...props.values, 0);
    const step = props.values.length > 1 ? props.width / (props.values.length - 1) : 0;
    return props.values.map((value, index) => [
        index * step,
        props.height - 3 - ((value - min) / (max - min || 1)) * (props.height - 6),
    ]);
});
const last = computed(() => points.value.at(-1));
</script>

<template>
    <svg v-if="values.length > 1" class="sparkline" :width="width" :height="height" :viewBox="`0 0 ${width} ${height}`" role="img" :aria-label="label">
        <polyline :points="points.map((p) => p.join(',')).join(' ')" />
        <circle :cx="last[0]" :cy="last[1]" r="3" />
    </svg>
</template>
