<!--
    Every page starts with this: browser title, then either a full header or a slim trail.
    Flash messages from the server (redirect()->with('success', '…')) are shown as toasts.

    Full header (dashboards, detail pages): title, one line of context, actions on the right.
        <AppPage title="Overview" subtitle="Tuesday, December 1">
            <template #actions> <ActionButton action="add">New …</ActionButton> </template>
        </AppPage>

    Trail (index pages, whose card carries the title and the actions):
        <AppPage title="Clinics" trail> <Card class="index-card" title="Clinics"> … </Card> </AppPage>

    breadcrumbs → the pages above this one: [{ label: 'Clinics', url: '/platform/clinics' }]
-->
<script setup>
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

// "Home" is the platform overview inside the platform console, the clinic dashboard elsewhere.
const page = usePage();
const homeUrl = computed(() => (page.url.startsWith('/platform') ? '/platform' : '/dashboard'));
</script>

<template>
    <Head :title="title" />

    <nav v-if="trail" class="page-trail" aria-label="You are here">
        <Link :href="homeUrl" aria-label="Home"><i class="ti ti-home" aria-hidden="true"></i></Link>
        <template v-for="crumb in breadcrumbs" :key="crumb.label">
            <i class="ti ti-chevron-right" aria-hidden="true"></i>
            <Link :href="crumb.url">{{ crumb.label }}</Link>
        </template>
        <i class="ti ti-chevron-right" aria-hidden="true"></i>
        <span aria-current="page">{{ title }}</span>
    </nav>

    <header v-else class="page-head">
        <div class="min-w-0">
            <ol v-if="breadcrumbs.length" class="page-crumbs">
                <li v-for="crumb in breadcrumbs" :key="crumb.label">
                    <Link :href="crumb.url">{{ crumb.label }}</Link>
                </li>
            </ol>
            <h1>{{ title }}</h1>
            <p v-if="subtitle" class="page-subtitle">{{ subtitle }}</p>
        </div>

        <div v-if="$slots.actions" class="page-head-actions">
            <slot name="actions" />
        </div>
    </header>

    <slot />
</template>
