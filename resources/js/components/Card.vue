<!--
    Standard card: tinted header with optional icon chip, title, subtitle, actions on the right.

    <Card title="Today's schedule" subtitle="12 appointments" icon="ti ti-calendar-time" flush>
        <template #actions> <a class="btn btn-sm btn-light">View all</a> </template>
        ...body...
        <template #footer> ... </template>
    </Card>

    flush → body without padding (full-width tables / lists)
-->
<script setup>
defineProps({
    title: String,
    subtitle: String,
    icon: String,
    flush: Boolean,
});
</script>

<template>
    <section class="card app-card">
        <div v-if="title || $slots.actions" class="card-header">
            <div class="card-head-main">
                <span v-if="icon" class="card-head-icon"><i :class="icon"></i></span>
                <div class="min-w-0">
                    <h3 class="card-title">{{ title }}</h3>
                    <span v-if="subtitle" class="card-subtitle">{{ subtitle }}</span>
                </div>
            </div>
            <div v-if="$slots.actions" class="card-head-actions"><slot name="actions" /></div>
        </div>

        <div class="card-body" :class="{ 'p-0': flush }">
            <slot />
        </div>

        <div v-if="$slots.footer" class="card-footer"><slot name="footer" /></div>
    </section>
</template>
