<!--
    The left side of the pages before the app (sign in, forgot / reset password): the logo that draws
    itself, the line, and the live booking scene with Pulse. Each page decides what Pulse says.

    <SignInStage :mood :message :look-at :beat @poke @attention />   all passed to <BookingFlow>
-->
<script setup>
import BookingFlow from '@/components/auth/BookingFlow.vue';
import DrawnLogo from '@/components/auth/DrawnLogo.vue';
import { app_name } from '@/helpers';

defineProps({
    mood: { type: String, default: 'idle' },
    message: { type: String, required: true },
    lookAt: { type: Object, default: null },
    beat: { type: Number, default: 0 },
});

defineEmits(['poke', 'attention']);
</script>

<template>
    <div class="login-intro">
        <DrawnLogo :name="app_name" />
        <h2 class="login-tagline">Patients call. Pulse books.</h2>
        <p>Calls, texts and online requests become booked visits, day and night.</p>
    </div>
    <BookingFlow :mood="mood" :message="message" :look-at="lookAt" :beat="beat" @poke="$emit('poke')" @attention="$emit('attention', $event)" />
</template>
