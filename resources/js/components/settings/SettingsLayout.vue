<!--
    Every Settings page: the Settings menu (groups and pages from App\Support\Settings\SettingsMap,
    shared as `settingsNav` on settings routes) with a search on the left, the page on the right.
    On a phone the menu gives way to the page, with a way back to all settings.

    <SettingsLayout title="Booking & cancellations" description="…">   (bare: a list page whose card has the title)
        <template #actions> <SettingsHistory … /> </template>
        <SettingsSection title="Booking times"> … </SettingsSection>
    </SettingsLayout>
-->
<script setup>
import AppPage from '@/components/AppPage.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    title: { type: String, required: true },
    description: String,
    home: Boolean,
    /** A list page whose own card carries the title (Locations, Visit types, Lookup lists). */
    bare: Boolean,
});

const page = usePage();
const nav = computed(() => page.props.settingsNav ?? []);
const here = computed(() => page.url.split('?')[0]);
const isHere = (url) => url && new URL(url, window.location.origin).pathname === here.value;

/** Search: a page matches on its name, what it's for, its sections or the words people use for it. */
const query = ref('');
const results = computed(() => {
    const words = query.value.trim().toLowerCase();
    if (words.length < 2) return [];
    return nav.value
        .flatMap((group) => group.pages.map((p) => ({ ...p, group: group.label })))
        .map((p) => {
            const section = p.sections.find((s) => s.toLowerCase().includes(words));
            const hit = [p.label, p.description, ...p.keywords].some((text) => text.toLowerCase().includes(words));
            return section || hit ? { ...p, section } : null;
        })
        .filter(Boolean);
});
</script>

<template>
    <AppPage :title="title" :breadcrumbs="home ? [] : [{ label: 'Settings', url: '/settings' }]" trail>
        <div class="settings-shell" :class="{ 'is-home': home }">
            <nav class="settings-nav" aria-label="Settings">
                <div class="settings-search">
                    <i class="ti ti-search" aria-hidden="true"></i>
                    <input v-model="query" type="search" class="form-control" placeholder="Search settings" aria-label="Search settings" autocomplete="off" />
                </div>

                <ul v-if="query.trim().length >= 2" class="settings-results">
                    <li v-for="r in results" :key="r.key">
                        <Link v-if="r.url" :href="r.url">
                            <b>{{ r.label }}</b>
                            <small>{{ r.section ? `${r.group} · ${r.section}` : r.group }}</small>
                        </Link>
                        <span v-else class="is-soon"
                            ><b>{{ r.label }}</b> <small>Coming soon</small></span
                        >
                    </li>
                    <li v-if="!results.length" class="settings-empty">Nothing matches "{{ query }}".</li>
                </ul>

                <template v-else>
                    <Link href="/settings" class="settings-nav-home" :class="{ 'is-current': home }"><i class="ti ti-layout-grid" aria-hidden="true"></i> Overview</Link>
                    <section v-for="group in nav" :key="group.key" class="settings-nav-group">
                        <h2><i class="ti" :class="group.icon" aria-hidden="true"></i> {{ group.label }}</h2>
                        <ul>
                            <li v-for="p in group.pages" :key="p.key">
                                <Link v-if="p.url" :href="p.url" :class="{ 'is-current': isHere(p.url) }" :aria-current="isHere(p.url) ? 'page' : null">{{ p.label }}</Link>
                                <span v-else class="is-soon" title="Coming soon">{{ p.label }} <small>Soon</small></span>
                            </li>
                        </ul>
                    </section>
                </template>
            </nav>

            <main class="settings-main">
                <Link v-if="!home" href="/settings" class="settings-back"><i class="ti ti-arrow-left" aria-hidden="true"></i> All settings</Link>
                <header v-if="!bare" class="settings-head">
                    <div>
                        <h1>{{ title }}</h1>
                        <p v-if="description">{{ description }}</p>
                    </div>
                    <div v-if="$slots.actions" class="settings-head-actions"><slot name="actions" /></div>
                </header>
                <slot />
            </main>
        </div>
    </AppPage>
</template>
