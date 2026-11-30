<!--
    Every page starts with this: browser title, page title, breadcrumbs, action buttons, flash messages.

    <AppPage title="Patients" :breadcrumbs="[{ label: 'Patients' }]">
        <template #actions> <a class="btn btn-primary">New patient</a> </template>
        ...page...
    </AppPage>

    breadcrumbs → [{ label, url? }] (the last one usually has no url)
-->
<script setup>
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps({
    title: { type: String, required: true },
    subtitle: String,
    breadcrumbs: { type: Array, default: () => [] },
});

const page = usePage();

const flashes = computed(() =>
    [
        { type: 'success', alert: 'success', icon: 'ti-circle-check' },
        { type: 'error', alert: 'danger', icon: 'ti-alert-circle' },
        { type: 'warning', alert: 'warning', icon: 'ti-alert-triangle' },
    ]
        .map((flash) => ({ ...flash, message: page.props.flash?.[flash.type] }))
        .filter((flash) => flash.message),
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

    <div
        v-for="flash in flashes"
        :key="flash.type"
        :class="`alert alert-${flash.alert} alert-dismissible fade show d-flex align-items-center gap-2`"
        role="alert"
    >
        <i :class="`ti ${flash.icon} fs-18`"></i>
        <span>{{ flash.message }}</span>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>

    <slot />
</template>
