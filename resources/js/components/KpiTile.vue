<!--
    One headline number with its context. Goes in a <div class="kpi-row">.

    <KpiTile label="Appointments today" :value="42" :delta="{ value: 12, unit: '%', period: 'vs last Monday', upIsGood: true }"
             :trend="[30, 34, 41, 42]" trend-label="Appointments per day, last 12 weekdays" hint="9 still to come" />

    value → a number (formatted here: 1,284 · 12.9K) or an already formatted string ("$3,837", "4.1%")
    delta → { value, unit?, period, upIsGood } · the colour is direction × whether up is good
-->
<script setup>
import Sparkline from '@/components/charts/Sparkline.vue';
import { computed } from 'vue';

const props = defineProps({
    label: { type: String, required: true },
    value: { type: [Number, String], required: true },
    delta: Object,
    trend: Array,
    trendLabel: String,
    hint: String,
});

const shown = computed(() =>
    typeof props.value === 'number'
        ? new Intl.NumberFormat('en-US', { notation: props.value >= 10000 ? 'compact' : 'standard', maximumFractionDigits: 1 }).format(props.value)
        : props.value,
);

const deltaClass = computed(() => {
    const value = props.delta?.value ?? 0;
    if (value === 0) return 'is-flat';
    return value > 0 === props.delta.upIsGood ? 'is-good' : 'is-bad';
});
</script>

<template>
    <div class="kpi">
        <div class="kpi-label">{{ label }}</div>
        <div class="kpi-value">{{ shown }}</div>
        <Sparkline v-if="trend?.length > 1" :values="trend" :label="trendLabel ?? `${label} trend`" />
        <div v-if="delta || hint" class="kpi-foot">
            <span v-if="delta" class="delta" :class="deltaClass">
                <i class="ti" :class="delta.value > 0 ? 'ti-arrow-up-right' : delta.value < 0 ? 'ti-arrow-down-right' : 'ti-minus'" aria-hidden="true"></i>
                {{ delta.value > 0 ? '+' : '' }}{{ delta.value }}{{ delta.unit ?? '' }}
            </span>
            <span v-if="delta">{{ delta.period }}</span>
            <span v-if="hint">{{ hint }}</span>
        </div>
    </div>
</template>
