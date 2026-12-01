<script setup>
import GuestShell from '@/components/auth/GuestShell.vue';
import PulseBuddy from '@/components/auth/PulseBuddy.vue';
import { Link } from '@inertiajs/vue3';

defineProps({
    clinic: Object,
    booking: Object,
});
</script>

<template>
    <GuestShell :title="`Booked · ${clinic.name}`">
        <template #art>
            <div class="booking-art">
                <PulseBuddy mood="happy" :message="booking.needs_approval ? 'Got it! The clinic will confirm soon.' : 'You are booked. See you then!'" />
            </div>
        </template>

        <div class="booking-done">
            <span class="booking-done-mark" aria-hidden="true"><i class="ti ti-check" /></span>
            <h1>{{ booking.needs_approval ? 'Request sent' : "You're booked" }}</h1>
            <p class="login-sub">{{ clinic.name }}</p>

            <dl class="booking-facts">
                <dt>When</dt>
                <dd>{{ booking.when }}</dd>
                <dt>With</dt>
                <dd>{{ booking.with }}</dd>
                <dt>Where</dt>
                <dd>{{ booking.where }}</dd>
            </dl>

            <p class="booking-hint">
                {{
                    booking.needs_approval
                        ? 'The clinic reviews each request and will confirm by text.'
                        : "We'll text you a reminder. To change or cancel, reply to it or call the clinic."
                }}
            </p>
            <Link :href="`/book/${clinic.ulid}`" class="login-link"><i class="ti ti-arrow-left" /> Book another visit</Link>
        </div>
    </GuestShell>
</template>
