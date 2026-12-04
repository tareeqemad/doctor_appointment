<!-- Signed in, but no clinic opens to the account any more (its access was turned off). -->
<script setup>
import PortalShell from '@/components/portal/PortalShell.vue';
import { router } from '@inertiajs/vue3';
</script>

<template>
    <PortalShell title="No clinic">
        <h1>No clinic to show</h1>
        <p class="login-sub">Your portal account isn’t open at any clinic right now. If you think it should be, call your clinic and ask them to invite you again.</p>
        <button type="button" class="login-submit" @click="router.post('/portal/logout')">Sign out</button>
    </PortalShell>
</template>
