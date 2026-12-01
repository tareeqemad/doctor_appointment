<script setup>
import GuestShell from '@/components/auth/GuestShell.vue';
import PulseBuddy from '@/components/auth/PulseBuddy.vue';
import { usePulse } from '@/composables/usePulse';
import { router } from '@inertiajs/vue3';

defineProps({
    clinics: { type: Array, required: true },
});

const choose = (clinic) => router.post(`/clinics/${clinic.ulid}`);
const signOut = () => router.post('/logout');
const pulse = usePulse();
</script>

<template>
    <GuestShell title="Choose a clinic">
        <template #buddy>
            <PulseBuddy
                :mood="pulse.poked.value ? 'happy' : 'idle'"
                :message="pulse.poked.value ? 'Ready when you are!' : 'Where are we working today?'"
                @poke="pulse.poke"
            />
        </template>

        <h1>Choose a clinic</h1>
        <p class="login-sub">You work in more than one clinic. Pick where to start; you can switch any time.</p>

        <div class="clinic-choices">
            <button
                v-for="(clinic, index) in clinics"
                :key="clinic.ulid"
                v-autofocus="index === 0"
                type="button"
                class="clinic-choice"
                @click="choose(clinic)"
            >
                <span class="flow-icon"><i class="ti ti-building-hospital" /></span>
                <strong>{{ clinic.name }}</strong>
                <i class="ti ti-chevron-right" />
            </button>
        </div>

        <div class="login-foot">
            <button type="button" class="login-link login-text-button" @click="signOut"><i class="ti ti-logout" /> Sign out</button>
        </div>
    </GuestShell>
</template>
