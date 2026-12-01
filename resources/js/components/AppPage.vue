<!--
    Every page starts with this: browser title, page title, one line of context, action buttons.
    Flash messages from the server (redirect()->with('success', '…')) are shown as toasts.

    <AppPage title="Patients" subtitle="Everyone registered at this clinic.">
        <template #actions> <button class="btn btn-primary">New patient</button> </template>
        ...page...
    </AppPage>

    breadcrumbs → only on pages inside a list: [{ label: 'Clinics', url: '/platform/clinics' }, { label: 'Harbor' }]
-->
<script setup>
import { useFlashToasts } from '@/composables/useFlashToasts';
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    title: { type: String, required: true },
    subtitle: String,
    breadcrumbs: { type: Array, default: () => [] },
});

useFlashToasts();
</script>

<template>
    <Head :title="title" />

    <header class="page-head">
        <div class="min-w-0">
            <ol v-if="breadcrumbs.length > 1" class="page-crumbs">
                <li v-for="crumb in breadcrumbs.slice(0, -1)" :key="crumb.label">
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
