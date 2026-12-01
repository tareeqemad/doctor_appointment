<!--
    Pulse with its speech bubble, on the pages before the app. Click Pulse to say hi.

    <PulseBuddy mood="looking" message="Use the email your clinic invited." :look-at="caret" :beat="keys" @poke="…" />
-->
<script setup>
import Mascot from '@/components/Mascot.vue';

defineProps({
    mood: { type: String, default: 'idle' },
    message: { type: String, required: true },
    lookAt: { type: Object, default: null },
    beat: { type: Number, default: 0 },
});

defineEmits(['poke']);
</script>

<template>
    <div class="pulse-buddy">
        <p class="pulse-bubble" aria-live="polite">{{ message }}</p>
        <button type="button" class="pulse-poke" aria-label="Say hi to Pulse" @click="$emit('poke')">
            <Mascot :mood="mood" :look-at="lookAt" :beat="beat" />
        </button>
    </div>
</template>
