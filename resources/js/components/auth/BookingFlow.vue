<!--
  Sign-in illustration: how a booking happens, played live (composables/useBookingStory.js). A call,
  a text or a web request lights up, travels to Pulse, Pulse thinks, and the visit lands in the
  schedule; a pulse then runs down the cable into the sign-in card. Sample data only.

  <BookingFlow :mood :message :look-at :beat @poke @attention />
      mood / message / look-at / beat  passed to <PulseBuddy> (the page decides what Pulse says)
      attention  what the scene wants Pulse to look at and say, with its source: 'hover' (the card
                 under the pointer) first, else 'story' (its current step); null when there is nothing

  The box keeps a 16:10 shape and its text is sized in container units, so it scales like a picture;
  the SVG behind the cards uses the same 1000 × 625 grid as the card positions.
-->
<script setup>
import PulseBuddy from '@/components/auth/PulseBuddy.vue';
import { useBookingStory } from '@/composables/useBookingStory';
import { computed, ref, watch } from 'vue';

defineProps({
    mood: { type: String, default: 'idle' },
    message: { type: String, required: true },
    lookAt: { type: Object, default: null },
    beat: { type: Number, default: 0 },
});

const emit = defineEmits(['poke', 'attention']);

/** Lines from each channel to Pulse, then Pulse to the schedule (1000 × 625 grid). */
const LINKS = {
    call: 'M300 86 C380 86 380 300 440 300',
    text: 'M300 302 C390 302 400 312 440 312',
    web: 'M300 517 C380 517 380 325 440 325',
    schedule: 'M560 312 C610 312 620 312 668 312',
};

/** The heartbeat cable: from the schedule to the sign-in card (it runs on under the card). */
const CABLE = 'M1000 238 h12 l6 -14 l8 28 l6 -20 l5 6 h6 c34 0 8 170 52 170 h70';

/** What Pulse says about each card while the pointer is on it. */
const EXPLAINS = {
    call: 'I answer every call, day and night.',
    text: 'I reply to texts in seconds.',
    web: 'I turn online requests into visits.',
    schedule: 'This is where I put every visit.',
};

const stillMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const story = useBookingStory({ live: () => !stillMotion });

const cards = { call: ref(null), text: ref(null), web: ref(null), schedule: ref(null) };
const hovered = ref(null);

const activeChannel = computed(() => (['incoming', 'travel'].includes(story.state.phase) ? story.scenario.value?.channel : null));
const activeLink = computed(() => {
    if (story.state.phase === 'travel') return story.scenario.value.channel;
    return story.state.phase === 'thinking' ? 'schedule' : null;
});

/** Screen point at the middle of a card, for Pulse's eyes (none for a card hidden on phones). */
function middleOf(name) {
    const box = cards[name].value?.getBoundingClientRect();
    return box?.width ? { x: box.left + box.width / 2, y: box.top + box.height / 2 } : null;
}

/** Phones: the one slot this round is about, shown small next to Pulse (open, then booked). */
const mini = computed(() => {
    const time = story.scenario.value?.slot;
    const slot = story.state.slots.find((s) => (time ? s.time === time : s.by === 'pulse'));
    return slot ? { time: slot.time, booked: slot.by === 'pulse', who: slot.label.split(' · ')[0] } : null;
});

const attention = computed(() => {
    if (hovered.value) {
        return { source: 'hover', lookAt: middleOf(hovered.value), message: EXPLAINS[hovered.value], mood: 'looking' };
    }
    if (!story.narration.value) return null;

    const watching = activeChannel.value ?? 'schedule';
    const mood = { thinking: 'thinking', booked: 'happy' }[story.state.phase] ?? 'looking';

    return { source: 'story', lookAt: middleOf(watching), message: story.narration.value, mood };
});

watch(attention, (value) => emit('attention', value), { immediate: true });

const hover = (name) => (hovered.value = name);
const leave = () => (hovered.value = null);
</script>

<template>
    <div class="flow">
        <svg class="flow-links" viewBox="0 0 1000 625" aria-hidden="true">
            <g v-for="(path, name) in LINKS" :key="name" :class="{ 'is-active': activeLink === name }">
                <path :d="path" />
                <circle v-if="activeLink === name" r="6">
                    <animateMotion :path="path" dur="0.8s" repeatCount="indefinite" />
                </circle>
            </g>
            <path class="flow-cable" :d="CABLE" />
            <path :key="story.state.cableShot" class="flow-cable-pulse" :d="CABLE" pathLength="100" />
        </svg>

        <div :ref="cards.call" class="flow-card flow-channel is-call" :class="{ 'is-active': activeChannel === 'call' }" @mouseenter="hover('call')" @mouseleave="leave">
            <span class="flow-icon"><i class="ti ti-phone-call" /></span>
            <div>
                <strong>Incoming call</strong>
                <span class="flow-wave"><i v-for="n in 7" :key="n" :style="{ '--n': n }" /></span>
            </div>
        </div>

        <div :ref="cards.text" class="flow-card flow-channel is-text" :class="{ 'is-active': activeChannel === 'text' }" @mouseenter="hover('text')" @mouseleave="leave">
            <span class="flow-icon"><i class="ti ti-message-circle" /></span>
            <div>
                <strong>Text message</strong>
                <span class="flow-sms">{{ story.state.typed }}<i v-if="activeChannel === 'text'" class="flow-caret" /></span>
            </div>
        </div>

        <div :ref="cards.web" class="flow-card flow-channel is-web" :class="{ 'is-active': activeChannel === 'web' }" @mouseenter="hover('web')" @mouseleave="leave">
            <span class="flow-icon"><i class="ti ti-world" /></span>
            <div>
                <strong>Online booking</strong>
                <span class="flow-pills"><i v-for="n in 4" :key="n" :class="{ 'is-picked': story.state.picked === n - 1 }" /></span>
            </div>
        </div>

        <div v-if="mini" class="flow-mini" :class="{ 'is-booked': mini.booked }" aria-hidden="true">
            <i class="ti ti-calendar-event" />
            <div>
                <b>{{ mini.time }}</b>
                <small>{{ mini.booked ? mini.who : 'Open' }}</small>
            </div>
            <em v-if="mini.booked"><i class="ti ti-check" /></em>
        </div>

        <PulseBuddy class="flow-hub" :mood="mood" :message="message" :look-at="lookAt" :beat="beat" @poke="$emit('poke')" />

        <div :ref="cards.schedule" class="flow-card flow-schedule" @mouseenter="hover('schedule')" @mouseleave="leave">
            <header>
                <i class="ti ti-calendar-event" />
                <strong>{{ story.state.day }}</strong>
                <span>Dr. Rivera</span>
            </header>
            <div
                v-for="slot in story.state.slots"
                :key="`${story.state.day}-${slot.time}`"
                class="flow-slot"
                :class="{ 'is-open': !slot.by, 'is-pulse': slot.by === 'pulse', 'is-new': slot.fresh }"
            >
                <time>{{ slot.time }}</time>
                <span>{{ slot.label }}</span>
                <em v-if="slot.by === 'pulse'"><i class="ti ti-circle-check" /> Booked by Pulse</em>
            </div>
        </div>
    </div>
</template>
