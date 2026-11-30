<!--
    KPI tile.
    <StatCard label="Today's appointments" :value="18" icon="ti ti-calendar" color="primary" hint="6 remaining" />

    color → primary | success | info | warning | danger | purple
-->
<script setup>
defineProps({
    label: { type: String, required: true },
    value: { type: [Number, String], required: true },
    icon: { type: String, required: true },
    color: { type: String, default: 'primary' },
    hint: String,
});
</script>

<template>
    <div :class="`card app-card stat-card tone-${color}`">
        <div class="card-body d-flex align-items-center gap-3">
            <span class="stat-icon"><i :class="icon"></i></span>
            <div class="min-w-0">
                <div class="stat-label">{{ label }}</div>
                <div class="stat-value">{{ value }}</div>
                <span v-if="hint" class="stat-hint">{{ hint }}</span>
            </div>
        </div>
    </div>
</template>
