<!--
    Every Settings page: the Settings menu (five places and the tools, from App\Support\Settings\SettingsMap,
    shared as `settingsNav` on settings routes) with a search on the left, the page on the right, under
    the breadcrumb (Settings › place › page). A place with several pages shows them as tabs above the
    page. On a phone the menu gives way to the page; the breadcrumb leads back to all settings.

    <SettingsLayout title="Booking & cancellations" description="…">   → one <Card>: the title and actions in its header,
                                                                       the description and sections in its body
    (bare: a list page that brings its own card; home: the Settings home)
        <template #actions> <SettingsHistory … /> </template>
        <SettingsSection title="Booking times"> … </SettingsSection>
    </SettingsLayout>
-->
<script setup>
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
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
const pathOf = (url) => new URL(url, window.location.origin).pathname;

/** This page, or the page it belongs to (a location's own page counts as Locations). */
const isWithin = (url) => url && (here.value === pathOf(url) || here.value.startsWith(`${pathOf(url)}/`));
const openPages = (group) => group.pages.filter((p) => p.url);
const places = computed(() => nav.value.filter((g) => !g.tools && openPages(g).length));
const tools = computed(() => nav.value.find((g) => g.tools && openPages(g).length));
const currentPlace = computed(() => nav.value.find((g) => g.pages.some((p) => isWithin(p.url))));
/** The place's pages as tabs, when it has more than one. */
const tabs = computed(() => (currentPlace.value && !currentPlace.value.tools ? openPages(currentPlace.value) : []));

/** The trail: Settings › the place this page is in. */
const crumbs = computed(() => {
    if (props.home) return [];
    return [{ label: 'Settings', url: '/settings' }, ...(currentPlace.value ? [{ label: currentPlace.value.label }] : [])];
});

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
    <AppPage :title="home ? 'Settings' : title" :breadcrumbs="crumbs">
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
                    <Link href="/settings" class="settings-nav-link" :class="{ 'is-current': home }" :aria-current="home ? 'page' : null"
                        ><i class="ti ti-layout-grid" aria-hidden="true"></i> Overview</Link
                    >
                    <Link
                        v-for="place in places"
                        :key="place.key"
                        :href="openPages(place)[0].url"
                        class="settings-nav-link"
                        :class="{ 'is-current': currentPlace?.key === place.key }"
                        :aria-current="currentPlace?.key === place.key ? 'page' : null"
                        ><i class="ti" :class="place.icon" aria-hidden="true"></i> {{ place.label }}</Link
                    >
                    <section v-if="tools" class="settings-nav-group">
                        <h2>{{ tools.label }}</h2>
                        <ul>
                            <li v-for="p in openPages(tools)" :key="p.key">
                                <Link :href="p.url" class="settings-nav-link" :class="{ 'is-current': isWithin(p.url) }" :aria-current="isWithin(p.url) ? 'page' : null"
                                    ><i class="ti" :class="p.icon" aria-hidden="true"></i> {{ p.label }}</Link
                                >
                            </li>
                        </ul>
                    </section>
                </template>
            </nav>

            <main class="settings-main">
                <nav v-if="tabs.length > 1" class="settings-tabs" :aria-label="currentPlace.label">
                    <Link
                        v-for="p in tabs"
                        :key="p.key"
                        :href="p.url"
                        class="settings-tab"
                        :class="{ 'is-current': isWithin(p.url) }"
                        :aria-current="isWithin(p.url) ? 'page' : null"
                        >{{ p.label }}</Link
                    >
                </nav>
                <!-- a list page (bare) brings its own card; the home lays out cards of its own -->
                <slot v-if="bare || home" />
                <Card v-else :title="title" flush class="settings-card">
                    <template v-if="$slots.actions" #actions><slot name="actions" /></template>
                    <p v-if="description" class="card-intro">{{ description }}</p>
                    <slot />
                </Card>
            </main>
        </div>
    </AppPage>
</template>
