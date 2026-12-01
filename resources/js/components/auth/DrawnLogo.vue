<!--
    The logo as the sign-in page's title: the wordmark writes itself stroke by stroke, the dot of
    the i lights up like an LED, then Pulse's head arrives and blinks. Click it to draw it again.
    Same source files as every other logo (resources/images/brand); with reduced motion it is simply there.
-->
<script setup>
import mark from '../../../images/brand/mark.svg?raw';
import wordmark from '../../../images/brand/wordmark.svg?raw';
import { ref } from 'vue';

defineProps({ name: { type: String, required: true } });

/**
 * The word as separate strokes, in writing order (v, i, s, t, …), each with pathLength="1" so the CSS
 * draws it with one dash, and --stroke to start it a beat after the one before.
 */
const word = wordmark.replace(/<path class="brand-word" d="([^"]+)"([^>]*)\/>/, (tag, d, rest) =>
    d
        .split(/(?=M)/)
        .map((stroke, index) => `<path class="brand-word" d="${stroke.trim()}" pathLength="1" style="--stroke:${index}"${rest}/>`)
        .join(''),
);
const drawing = ref(0);
</script>

<template>
    <button :key="drawing" type="button" class="drawn-logo" :aria-label="`${name}. Click to draw the logo again.`" @click="drawing++">
        <span v-html="mark" />
        <span v-html="word" />
    </button>
</template>
