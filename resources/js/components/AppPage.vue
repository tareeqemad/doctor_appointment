<!--
    Every page starts with this: browser title, then either a full header or a slim trail.
    Flash messages from the server (redirect()->with('success', '…')) are shown as toasts. A clinic
    admin sees a notice above every page while one of the clinic's own accounts is paused (connectionsPaused).

    Full header (dashboards, detail pages): title, one line of context, actions on the right.
        <AppPage title="Overview" subtitle="Tuesday, December 1">
            <template #actions> <ActionButton action="add">New …</ActionButton> </template>
        </AppPage>

    Trail (index pages and dashboards): the breadcrumb bar, with the subtitle (e.g. today's date)
    and the actions on its right; the page's cards carry their own titles.
        <AppPage title="Clinics" trail> <Card class="index-card" title="Clinics"> … </Card> </AppPage>
        <AppPage title="Dashboard" :subtitle="today" trail> … </AppPage>

    breadcrumbs → the pages above this one: [{ label: 'Clinics', url: '/platform/clinics' }] or a section
                  without url ({ label: 'Settings' }). Shown as <Breadcrumbs> on every page: in the bar on
                  trail pages, above the title on full-header pages (home › this page when it has no parents).
                  A menu category (Main, Administration) is a heading, not a parent: only a dropdown is.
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

    <div v-if="trail" class="page-bar">
        <Breadcrumbs :items="breadcrumbs" :current="title" />
        <div v-if="subtitle || $slots.actions" class="page-bar-aside">
            <span v-if="subtitle" class="page-bar-note"><i class="ti ti-calendar" aria-hidden="true"></i>{{ subtitle }}</span>
            <slot name="actions" />
        </div>
    </div>
    <Breadcrumbs v-else :items="breadcrumbs" :current="title" />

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
