<!-- Initials chip + name + MRN, used wherever a table shows a patient. -->
<script setup>
import { computed } from 'vue';

const props = defineProps({
    name: { type: String, required: true },
    mrn: String,
    initials: String,
});

const shownInitials = computed(
    () =>
        props.initials ??
        props.name
            .split(' ')
            .map((part) => part[0])
            .slice(-2)
            .join(''),
);
</script>

<template>
    <div class="patient-cell">
        <span class="patient-initials">{{ shownInitials }}</span>
        <div>
            <div class="fw-semibold">{{ name }}</div>
            <div v-if="mrn" class="fs-12 text-muted">{{ mrn }}</div>
        </div>
    </div>
</template>
