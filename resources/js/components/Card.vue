<!--
    A surface with a tinted title row: the title on one side, the actions on the other.
    No description under the title (FrontendConventionsTest checks it): context goes in the body.

    <Card title="Today's schedule" flush>
        <template #actions> <ActionButton action="open" size="sm">Calendar</ActionButton> </template>
        ...body...
        <template #footer> ... </template>
    </Card>

    flush → body without padding (tables, lists that run edge to edge)
-->
<script setup>
defineProps({
    title: String,
    flush: Boolean,
});
</script>

<template>
    <section class="card app-card">
        <div v-if="title || $slots.actions" class="card-header">
            <div class="card-head-main">
                <h2 class="card-title">{{ title }}</h2>
            </div>
            <div v-if="$slots.actions" class="card-head-actions"><slot name="actions" /></div>
        </div>

        <div class="card-body" :class="{ 'p-0': flush }">
            <slot />
        </div>

        <div v-if="$slots.footer" class="card-footer"><slot name="footer" /></div>
    </section>
</template>
