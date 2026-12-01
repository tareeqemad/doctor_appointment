<script setup>
import GuestShell from '@/components/auth/GuestShell.vue';
import SignInStage from '@/components/auth/SignInStage.vue';
import { usePulse } from '@/composables/usePulse';
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

defineProps({
    clinics: { type: Array, required: true },
});

const pulse = usePulse();

/** A card under the pointer (on this page Pulse doesn't narrate the story; it helps with the choice). */
const scene = ref(null);
const hovering = computed(() => scene.value?.source === 'hover');

const mood = computed(() => (pulse.poked.value ? 'happy' : hovering.value ? 'looking' : 'idle'));
const message = computed(() => {
    if (pulse.poked.value) return 'Ready when you are!';
    return hovering.value ? scene.value.message : 'Where are we working today?';
});

/** "Sunrise Family Clinic" → "SF", like the clinic switcher in the app. */
const initials = (name) =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join('');

const choose = (clinic) => router.post(`/clinics/${clinic.ulid}`);
const signOut = () => router.post('/logout');
</script>

<template>
    <GuestShell title="Choose a clinic">
        <template #art>
            <SignInStage :mood="mood" :message="message" :look-at="hovering ? scene.lookAt : null" @poke="pulse.poke" @attention="scene = $event" />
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
                <span class="clinic-choice-mark">{{ initials(clinic.name) }}</span>
                <strong>{{ clinic.name }}</strong>
                <i class="ti ti-chevron-right" />
            </button>
        </div>

        <div class="login-foot">
            <button type="button" class="login-link login-text-button" @click="signOut"><i class="ti ti-logout" /> Sign out</button>
        </div>
    </GuestShell>
</template>
