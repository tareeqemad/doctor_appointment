<!--
  Where help is now (988, 911), on any page a client may reach in distress: the booking page, their
  forms, a questionnaire. The clinic doesn't read the page as it is filled in, so it says so.
-->
<script setup>
defineProps({
    /** what this page is not, after the numbers */
    note: { type: String, default: 'This page is not for emergencies.' },
});
</script>

<template>
    <aside class="crisis-line" role="note">
        <i class="ti ti-heart-handshake" aria-hidden="true" />
        <p><b>In crisis or thinking about suicide?</b> Call or text <a href="tel:988">988</a> any time, or call <a href="tel:911">911</a>. {{ note }}</p>
    </aside>
</template>
