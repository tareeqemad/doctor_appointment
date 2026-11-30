<!--
    Coloured status pill. The server sends the status with badge($enum): { value, label, color }.
    <StatusBadge :status="patient.status" />
-->
<script setup>
defineProps({
    status: { type: Object, required: true },
});
</script>

<template>
    <span :class="`badge badge-status bg-${status.color}-transparent text-${status.color}`">{{ status.label }}</span>
</template>
