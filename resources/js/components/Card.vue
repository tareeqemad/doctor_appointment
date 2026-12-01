<!--
    A surface with a title row.

    <Card title="Today's schedule" subtitle="Monday, December 1" flush>
        <template #actions> <a class="btn btn-sm btn-light">Calendar</a> </template>
        ...body...
        <template #footer> ... </template>
    </Card>

    flush → body without padding (tables, lists that run edge to edge)
-->
<script setup>
defineProps({
    title: String,
    subtitle: String,
    flush: Boolean,
});
</script>

<template>
    <section class="card app-card">
        <div v-if="title || $slots.actions" class="card-header">
            <div class="card-head-main">
                <h2 class="card-title">{{ title }}</h2>
                <span v-if="subtitle" class="card-subtitle">{{ subtitle }}</span>
            </div>
            <div v-if="$slots.actions" class="card-head-actions"><slot name="actions" /></div>
        </div>

        <div class="card-body" :class="{ 'p-0': flush }">
            <slot />
        </div>

        <div v-if="$slots.footer" class="card-footer"><slot name="footer" /></div>
    </section>
</template>
