<!--
    Ranked horizontal bars, one hue: compare a few named amounts (revenue by plan, clinics by status).
    <BarList :items="[{ label: 'Growth', value: 99600, display: '$996' }]" />
    Largest first unless keep-order is set (for parts with a natural order).
-->
<script setup>
import { computed } from 'vue';

const props = defineProps({
    items: { type: Array, required: true },
    keepOrder: Boolean,
});

const rows = computed(() => {
    const list = props.keepOrder ? [...props.items] : [...props.items].sort((a, b) => b.value - a.value);
    const max = Math.max(...list.map((item) => item.value), 1);
    return list.map((item) => ({ ...item, width: (item.value / max) * 100 }));
});
</script>

<template>
    <ul class="bar-list">
        <li v-for="row in rows" :key="row.label">
            <span class="bar-name">{{ row.label }}</span>
            <span class="bar-track"><span class="bar-fill d-block" :style="{ width: `${row.width}%` }"></span></span>
            <span class="bar-value">{{ row.display ?? row.value.toLocaleString('en-US') }}</span>
        </li>
    </ul>
</template>
