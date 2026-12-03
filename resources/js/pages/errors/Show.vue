<!--
    A screen's error (App\Http\Responses\ErrorPage): Pulse says it kindly, the card says what happened
    and gives one clear way on. Staff get "Take me home"; a client (who came from a text or the booking
    link, and has no sign-in) gets what to do instead.
-->
<script setup>
import GuestShell from '@/components/auth/GuestShell.vue';
import PulseBuddy from '@/components/auth/PulseBuddy.vue';
import { computed, onBeforeUnmount, ref } from 'vue';

const props = defineProps({
    status: { type: Number, required: true },
    forClient: { type: Boolean, default: false },
});

/** What each error says: Pulse's line, the heading, the sentence (for staff, and for a client when it differs). */
const PAGES = {
    403: {
        mood: 'shy',
        icon: 'ti-lock',
        bubble: "Oops! I'll cover my eyes.",
        title: "This page isn't open to you",
        staff: "Your role doesn't include it. If you need it, ask your clinic's admin to give you access.",
        client: "This link can't be opened. Please contact your clinic and they'll help you.",
    },
    404: {
        mood: 'looking',
        icon: 'ti-map-search',
        bubble: "I looked everywhere. It isn't here!",
        title: "We can't find that page",
        staff: 'The link may be old, or the page has moved. Let’s get you back on track.',
        client: 'The link may be old or not quite complete. If it came in a text from your clinic, ask them to send a new one.',
    },
    419: {
        mood: 'peek',
        icon: 'ti-clock',
        bubble: 'Let’s start fresh.',
        title: 'This page expired',
        staff: 'It was open for a long time, so it timed out to keep things safe. Reload it and try again.',
    },
    429: {
        mood: 'idle',
        icon: 'ti-hourglass',
        bubble: 'Phew, that was a lot. One minute!',
        title: 'Let’s take a short break',
        staff: 'There were a lot of tries in a row. Wait a minute, then try again.',
    },
    500: {
        mood: 'sad',
        icon: 'ti-plug-connected-x',
        bubble: 'Sorry! I tripped over a cable.',
        title: 'Something went wrong on our side',
        staff: 'It isn’t anything you did. We’ve noted it and will look into it. Please try again in a moment.',
    },
    503: {
        mood: 'happy',
        icon: 'ti-rocket',
        bubble: 'Back in a few minutes!',
        title: 'We’re making Vistora better',
        staff: 'A short update is under way. Please check back in a few minutes.',
    },
};

const page = computed(() => PAGES[props.status] ?? PAGES[500]);
const sentence = computed(() => (props.forClient && page.value.client) || page.value.staff);

/** Reloading fixes an expired page, a short break, our error and an update; not a missing or closed one. */
const canRetry = computed(() => [419, 429, 500, 503].includes(props.status));
const canGoBack = window.history.length > 1;

/** Click Pulse: a smile and a hello, then back to the page's mood. */
const poked = ref(false);
let pokeTimer;
function poke() {
    poked.value = true;
    clearTimeout(pokeTimer);
    pokeTimer = setTimeout(() => (poked.value = false), 1800);
}
onBeforeUnmount(() => clearTimeout(pokeTimer));

const mood = computed(() => (poked.value ? 'happy' : page.value.mood));
const bubble = computed(() => (poked.value ? 'Hi! Let’s find our way together.' : page.value.bubble));

const reload = () => window.location.reload();
const goBack = () => window.history.back();
</script>

<template>
    <GuestShell :title="page.title">
        <template #art>
            <div class="booking-art">
                <PulseBuddy :mood="mood" :message="bubble" @poke="poke" />
            </div>
        </template>

        <div class="login-sent error-page">
            <p class="error-code" aria-hidden="true">
                <i class="ti" :class="page.icon" /><span>{{ status }}</span>
            </p>
            <h1>{{ page.title }}</h1>
            <p class="login-sub">{{ sentence }}</p>

            <button v-if="canRetry" type="button" class="login-submit is-idle" @click="reload">
                <span class="login-submit-label">Try again</span>
                <span class="login-submit-chip" aria-hidden="true"><i class="ti ti-refresh login-submit-arrow" /></span>
            </button>
            <a v-else-if="!forClient" href="/" class="login-submit is-idle">
                <span class="login-submit-label">Take me home</span>
                <span class="login-submit-chip" aria-hidden="true"><i class="ti ti-arrow-right login-submit-arrow" /></span>
            </a>

            <div v-if="canGoBack || (canRetry && !forClient)" class="login-foot">
                <button v-if="canGoBack" type="button" class="login-link login-text-button" @click="goBack"><i class="ti ti-arrow-left" /> Go back</button>
                <a v-if="canRetry && !forClient" href="/" class="login-link">Home</a>
            </div>
        </div>
    </GuestShell>
</template>
