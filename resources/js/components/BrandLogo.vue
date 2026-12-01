<!--
    The Vistora logo for Vue pages (sign-in). Same source files as the Blade <x-brand-logo>
    (resources/images/brand), inlined so the wordmark takes the text colour and the headset --brand-gear.
-->
<script setup>
import mark from '../../images/brand/mark.svg?raw';
import wordmark from '../../images/brand/wordmark.svg?raw';

defineProps({ name: { type: String, required: true } });
</script>

<template>
    <span class="brand" role="img" :aria-label="name" v-html="mark + wordmark" />
</template>
