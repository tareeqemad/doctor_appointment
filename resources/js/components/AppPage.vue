<!--
    Every page starts with this: browser title, then the breadcrumb bar; the page's cards follow.
    Flash messages from the server (redirect()->with('success', '…')) are shown as toasts. A clinic
    admin sees a notice above every page while one of the clinic's own accounts is paused (connectionsPaused).

    One layout for every screen: breadcrumb, then <Card title> with its buttons on the right of the
    card header, then the card body. The page itself has no header and no buttons of its own.
        <AppPage title="Clinics"> <Card class="index-card" title="Clinics"> <template #actions> … </template> … </Card> </AppPage>
        <AppPage title="Dashboard" :subtitle="today"> … </AppPage>

    subtitle    → a short note on the right of the bar (today's date, "Last 30 days"); context goes in a card body
    breadcrumbs → the pages above this one: [{ label: 'Clinics', url: '/platform/clinics' }] or a section
                  without url ({ label: 'Settings' }); home › … › this page. A menu category (Main,
                  Administration) is a heading, not a parent: only a dropdown is.
-->
<script setup>
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { useFlashToasts } from '@/composables/useFlashToasts';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps({
    title: { type: String, required: true },
    subtitle: String,
    breadcrumbs: { type: Array, default: () => [] },
});

useFlashToasts();

/** The clinic's own accounts that paused (texting, email): its admins see why on every page, until they're back on. */
const page = usePage();
const connectionsPaused = computed(() => page.props.connectionsPaused ?? []);
</script>

<template>
    <Head :title="title" />

    <div v-for="paused in connectionsPaused" :key="paused.href" class="notice is-inline tone-danger mb-3" role="alert">
        <i :class="['ti', paused.icon]" aria-hidden="true"></i>
        <span><b>{{ paused.what }}</b> {{ paused.why }} {{ paused.meanwhile }}</span>
        <Link :href="paused.href" class="plain-link">Fix it</Link>
    </div>

    <div class="page-bar">
        <Breadcrumbs :items="breadcrumbs" :current="title" />
        <span v-if="subtitle" class="page-bar-note"><i class="ti ti-calendar" aria-hidden="true"></i>{{ subtitle }}</span>
    </div>

    <slot />
</template>
