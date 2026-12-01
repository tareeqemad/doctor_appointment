<!--
  Sign-in illustration: how a booking happens. A call, a text and a web visit reach Pulse,
  and Pulse puts the visit in the doctor's schedule. Sample data only (no real patients).

  <BookingFlow :mood="mood" :message="bubble" :look-at="caret" :beat="keys" @poke="…" />   all passed to <PulseBuddy>

  The box keeps a 16:10 shape and its text is sized in container units, so it scales like a picture;
  the SVG behind the cards uses the same 1000 × 625 grid as the card positions.
-->
<script setup>
import PulseBuddy from '@/components/auth/PulseBuddy.vue';

defineProps({
    mood: { type: String, default: 'idle' },
    message: { type: String, required: true },
    lookAt: { type: Object, default: null },
    beat: { type: Number, default: 0 },
});

defineEmits(['poke']);

/** Lines from each channel to Pulse, then Pulse to the schedule (1000 × 625 grid). */
const links = [
    'M300 95 C380 95 380 300 440 300',
    'M330 312 C390 312 400 312 440 312',
    'M300 530 C380 530 380 325 440 325',
    'M560 312 C610 312 620 312 668 312',
];

/** The heartbeat cable: from the booked 10:30 visit to the sign-in card (Noor's power cable, as a pulse). */
const cable = 'M1000 238 h12 l6 -14 l8 28 l6 -20 l5 6 h6 c34 0 8 170 52 170 h70';

const schedule = [
    { time: '9:00', label: 'Follow-up', tone: 'confirmed' },
    { time: '10:30', label: 'New patient', tone: 'new' },
    { time: '11:15', label: 'Open', tone: 'open' },
    { time: '1:00', label: 'Telehealth', tone: 'confirmed' },
];
</script>

<template>
    <div class="flow">
        <svg class="flow-links" viewBox="0 0 1000 625" aria-hidden="true">
            <g v-for="(path, index) in links" :key="index">
                <path :d="path" />
                <circle r="5">
                    <animateMotion :path="path" dur="2.4s" :begin="`${index * 0.5}s`" repeatCount="indefinite" />
                </circle>
            </g>
            <path class="flow-cable" :d="cable" />
            <path class="flow-cable-pulse" :d="cable" pathLength="100" />
        </svg>

        <div class="flow-card flow-channel is-call">
            <span class="flow-icon"><i class="ti ti-phone-call" /></span>
            <div>
                <strong>Incoming call</strong>
                <span class="flow-wave"><i v-for="n in 7" :key="n" :style="{ '--n': n }" /></span>
            </div>
        </div>

        <div class="flow-card flow-channel is-text">
            <span class="flow-icon"><i class="ti ti-message-circle" /></span>
            <div>
                <strong>Text message</strong>
                <span class="flow-sms">Can I come in tomorrow morning?</span>
            </div>
        </div>

        <div class="flow-card flow-channel is-web">
            <span class="flow-icon"><i class="ti ti-world" /></span>
            <div>
                <strong>Online booking</strong>
                <span class="flow-pills"><i /><i class="is-picked" /><i /><i /></span>
            </div>
        </div>

        <PulseBuddy class="flow-hub" :mood="mood" :message="message" :look-at="lookAt" :beat="beat" @poke="$emit('poke')" />

        <div class="flow-card flow-schedule">
            <header>
                <i class="ti ti-calendar-event" />
                <strong>Today</strong>
                <span>Dr. Rivera</span>
            </header>
            <div v-for="slot in schedule" :key="slot.time" class="flow-slot" :class="`is-${slot.tone}`">
                <time>{{ slot.time }}</time>
                <span>{{ slot.label }}</span>
                <em v-if="slot.tone === 'new'"><i class="ti ti-circle-check" /> Booked by Pulse</em>
            </div>
        </div>
    </div>
</template>
