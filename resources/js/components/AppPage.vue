<!--
    Every page starts with this: browser title, then either a full header or a slim trail.
    Flash messages from the server (redirect()->with('success', '…')) are shown as toasts. A clinic
    admin sees a notice above every page while the clinic's texting is paused (textingPaused).

    Full header (dashboards, detail pages): title, one line of context, actions on the right.
        <AppPage title="Overview" subtitle="Tuesday, December 1">
            <template #actions> <ActionButton action="add">New …</ActionButton> </template>
        </AppPage>

    Trail (index pages and dashboards): the breadcrumb bar, with the subtitle (e.g. today's date)
    and the actions on its right; the page's cards carry their own titles.
        <AppPage title="Clinics" trail> <Card class="index-card" title="Clinics"> … </Card> </AppPage>
        <AppPage title="Dashboard" :subtitle="today" trail> … </AppPage>

    breadcrumbs → the pages above this one: [{ label: 'Clinics', url: '/platform/clinics' }] or a section
                  without url ({ label: 'Settings' }). Shown as <Breadcrumbs> on trail pages, and above
                  the title on full-header pages that have parents.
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
    trail: Boolean,
});

useFlashToasts();

/** The clinic's texting paused: its admins see why on every page, until it's back on. */
const page = usePage();
const textingPaused = computed(() => (page.url.startsWith('/settings/texting') ? null : page.props.textingPaused));   // that page says it itself
</script>

<template>
    <Head :title="title" />

    <div v-if="textingPaused" class="app-notice tone-danger" role="alert">
        <i class="ti ti-message-off" aria-hidden="true"></i>
        <span><b>Texting is paused.</b> {{ textingPaused }} Clients get email or a call meanwhile.</span>
        <Link href="/settings/texting" class="plain-link">Fix it</Link>
    </div>

    <div v-if="trail" class="page-bar">
        <Breadcrumbs :items="breadcrumbs" :current="title" />
        <div v-if="subtitle || $slots.actions" class="page-bar-aside">
            <span v-if="subtitle" class="page-bar-note"><i class="ti ti-calendar" aria-hidden="true"></i>{{ subtitle }}</span>
            <slot name="actions" />
        </div>
    </div>
    <Breadcrumbs v-else-if="breadcrumbs.length" :items="breadcrumbs" :current="title" />

    <header v-if="!trail" class="page-head">
        <div class="min-w-0">
            <h1>{{ title }}</h1>
            <p v-if="subtitle" class="page-subtitle">{{ subtitle }}</p>
        </div>

        <div v-if="$slots.actions" class="page-head-actions">
            <slot name="actions" />
        </div>
    </header>

    <slot />
</template>
