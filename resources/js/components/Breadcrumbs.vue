<!--
    Where the page sits: home › parents › this page, in one bordered bar.
    Used by <AppPage>; pages pass their parents as breadcrumbs.

    items → [{ label, url? }] the pages above this one (no url = a section, shown as text)
    current → this page's title
-->
<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps({
    items: { type: Array, default: () => [] },
    current: { type: String, required: true },
});

// "Home" is the platform overview inside the platform console, the clinic dashboard elsewhere.
const page = usePage();
const homeUrl = computed(() => (page.url.startsWith('/platform') ? '/platform' : '/dashboard'));
</script>

<template>
    <nav class="crumbs" aria-label="Breadcrumb">
        <ol>
            <li>
                <Link :href="homeUrl" class="crumb crumb-home" aria-label="Home"><i class="ti ti-smart-home" aria-hidden="true"></i></Link>
            </li>
            <li v-for="item in items" :key="item.label">
                <i class="ti ti-chevron-right crumb-sep" aria-hidden="true"></i>
                <Link v-if="item.url" :href="item.url" class="crumb">{{ item.label }}</Link>
                <span v-else class="crumb is-section">{{ item.label }}</span>
            </li>
            <li>
                <i class="ti ti-chevron-right crumb-sep" aria-hidden="true"></i>
                <span class="crumb is-current" aria-current="page">{{ current }}</span>
            </li>
        </ol>
    </nav>
</template>
