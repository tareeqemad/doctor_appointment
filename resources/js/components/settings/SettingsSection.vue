<!--
    One subject on a Settings page: what it is and what changing it does on the left, the fields on
    the right. Say in `effect` when a change applies (e.g. "Applies to visits booked from now on").

    <SettingsSection title="Reminders" description="…" effect="…"> …fields… </SettingsSection>
-->
<script setup>
defineProps({
    title: { type: String, required: true },
    description: String,
    effect: String,
});
</script>

<template>
    <section class="settings-section">
        <div class="settings-section-about">
            <h2>{{ title }}</h2>
            <p v-if="description">{{ description }}</p>
            <p v-if="effect" class="settings-effect"><i class="ti ti-info-circle" aria-hidden="true"></i> {{ effect }}</p>
        </div>
        <div class="settings-section-body">
            <slot />
        </div>
    </section>
</template>
