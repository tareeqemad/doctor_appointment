<!--
  Frame of every client portal page: the guest look (GuestShell), with a calm panel beside the card (their
  clinic, what the portal is for, that only the clinic sees it), never Pulse: a client is with their clinic
  here, not an assistant. Once signed in, the portal's own bar on the card: their clinic, Home, My account,
  Sign out.

  <PortalShell title="Your details" :clinic="clinic" signed-in>
      ...card content...
  </PortalShell>
-->
<script setup>
import GuestShell from '@/components/auth/GuestShell.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    title: { type: String, required: true },
    clinic: { type: String, default: '' },
    signedIn: { type: Boolean, default: false },
});

const page = usePage();
const here = computed(() => page.url.split('?')[0]);
const initials = computed(() =>
    props.clinic
        .split(/\s+/)
        .filter((word) => /^[A-Za-z]/.test(word))
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join(''),
);
const signOut = () => router.post('/portal/logout');
</script>

<template>
    <GuestShell :title="clinic ? `${title} · ${clinic}` : title">
        <template #art>
            <div class="portal-welcome">
                <span class="portal-welcome-mark" aria-hidden="true">
                    <template v-if="initials">{{ initials }}</template>
                    <i v-else class="ti ti-heart-handshake" />
                </span>
                <p class="portal-welcome-clinic">{{ clinic || 'Your clinic' }}</p>
                <h2 class="portal-welcome-title">Your client portal</h2>
                <ul class="portal-welcome-points">
                    <li><i class="ti ti-file-text" aria-hidden="true" /> Your details and forms, before your first session</li>
                    <li><i class="ti ti-calendar-event" aria-hidden="true" /> Your upcoming sessions in one place</li>
                    <li><i class="ti ti-shield-lock" aria-hidden="true" /> Only {{ clinic || 'your clinic' }} sees what you enter</li>
                </ul>
            </div>
        </template>

        <nav v-if="signedIn" class="portal-bar" aria-label="Your portal">
            <span class="portal-bar-clinic"><i class="ti ti-building-hospital" aria-hidden="true" /> {{ clinic }}</span>
            <span class="portal-bar-links">
                <Link href="/portal" class="login-link" :aria-current="here === '/portal' ? 'page' : undefined">Home</Link>
                <Link href="/portal/account" class="login-link" :aria-current="here === '/portal/account' ? 'page' : undefined">My account</Link>
                <button type="button" class="login-link login-text-button" @click="signOut">Sign out</button>
            </span>
        </nav>

        <slot />

        <div class="login-foot portal-foot">
            <span><i class="ti ti-shield-check" aria-hidden="true" /> Private and encrypted</span>
            <span v-if="clinic">Only {{ clinic }} sees what you enter.</span>
        </div>
    </GuestShell>
</template>
