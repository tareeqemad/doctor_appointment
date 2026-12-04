<!-- A client of several clinics picks the one to open. -->
<script setup>
import PortalShell from '@/components/portal/PortalShell.vue';
import { router } from '@inertiajs/vue3';

defineProps({
    clinics: Array,
});

const initials = (name) =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join('');
const choose = (ulid) => router.post(`/portal/clinics/${ulid}`);
</script>

<template>
    <PortalShell title="Choose a clinic">
        <h1>Choose a clinic</h1>
        <p class="login-sub">Your portal account opens at these clinics.</p>

        <div class="portal-clinics">
            <button v-for="clinic in clinics" :key="clinic.ulid" type="button" class="clinic-choice" @click="choose(clinic.ulid)">
                <span class="clinic-choice-mark" aria-hidden="true">{{ initials(clinic.name) }}</span>
                <strong>{{ clinic.name }}</strong>
                <i class="ti ti-arrow-right" aria-hidden="true" />
            </button>
        </div>

        <button type="button" class="login-link login-text-button portal-back" @click="router.post('/portal/logout')">Sign out</button>
    </PortalShell>
</template>
