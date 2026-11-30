<!--
    Every page starts with this: browser title, page title, breadcrumbs, action buttons.
    Flash messages from the server (redirect()->with('success', '…')) are shown as toasts.

    <AppPage title="Patients" :breadcrumbs="[{ label: 'Patients' }]">
        <template #actions> <a class="btn btn-primary">New patient</a> </template>
        ...page...
    </AppPage>

    breadcrumbs → [{ label, url? }] (the last one usually has no url)
-->
<script setup>
import { show_msg } from '@/helpers';
import { Head, usePage } from '@inertiajs/vue3';
import { watch } from 'vue';

defineProps({
    title: { type: String, required: true },
    subtitle: String,
    breadcrumbs: { type: Array, default: () => [] },
});

const page = usePage();

watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) show_msg('success', flash.success);
        if (flash?.warning) show_msg('warning', flash.warning);
        if (flash?.error) show_msg('danger', flash.error);
    },
    { immediate: true },
);
</script>

<template>
    <Head :title="title" />

    <div class="breadcrumb-header justify-content-between align-items-center">
        <div class="left-content">
            <h1 class="main-content-title mb-1">{{ title }}</h1>
            <p v-if="subtitle" class="page-subtitle mb-2">{{ subtitle }}</p>
            <ol v-if="breadcrumbs.length" class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="/dashboard">Home</a></li>
                <li
                    v-for="crumb in breadcrumbs"
                    :key="crumb.label"
                    class="breadcrumb-item"
                    :class="{ active: !crumb.url }"
                    :aria-current="crumb.url ? null : 'page'"
                >
                    <a v-if="crumb.url" :href="crumb.url">{{ crumb.label }}</a>
                    <template v-else>{{ crumb.label }}</template>
                </li>
            </ol>
        </div>

        <div v-if="$slots.actions" class="d-flex gap-2 flex-wrap">
            <slot name="actions" />
        </div>
    </div>

    <slot />
</template>
