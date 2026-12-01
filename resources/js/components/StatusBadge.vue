<!--
    Status: a coloured dot and its label (never colour alone).
    The server sends it with badge($enum): { value, label, color }.
    <StatusBadge :status="patient.status" />
-->
<script setup>
defineProps({
    status: { type: Object, required: true },
});
</script>

<template>
    <span class="status" :class="`tone-${status.color}`">{{ status.label }}</span>
</template>
