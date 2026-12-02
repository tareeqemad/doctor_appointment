<!-- Initials chip + name + MRN (when the clinic shows record numbers), wherever a table shows a person; with href, the name opens their chart. -->
<script setup>
import { useWords } from '@/composables/useWords';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    name: { type: String, required: true },
    mrn: String,
    initials: String,
    href: String,
});

const { showMrn } = useWords();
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
            <Link v-if="href" :href="href" class="fw-semibold plain-link">{{ name }}</Link>
            <div v-else class="fw-semibold">{{ name }}</div>
            <div v-if="mrn && showMrn()" class="fs-12 text-muted">{{ mrn }}</div>
        </div>
    </div>
</template>
