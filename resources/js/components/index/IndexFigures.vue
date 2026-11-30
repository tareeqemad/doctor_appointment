<!--
    One slim line of key numbers under the filters.
    <IndexFigures :items="[{ label: 'Total', value: 60 }, { label: 'Active', value: 48, tone: 'success' }]" />
-->
<script setup>
defineProps({
    items: { type: Array, required: true },
});
</script>

<template>
    <dl class="index-figures">
        <div v-for="item in items" :key="item.label" class="index-figure" :class="item.tone && `tone-${item.tone}`">
            <dt>{{ item.label }}</dt>
            <dd>{{ Number(item.value).toLocaleString('en-US') }}</dd>
        </div>
    </dl>
</template>
