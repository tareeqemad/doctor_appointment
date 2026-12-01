<!--
    The filter panel of an index page: labelled fields, then Search and Clear, and a rule that
    separates it from the results below. Nothing is applied until Search (or Enter); Clear empties
    every field and shows everything again.

    <IndexFilters :filters="filters"> <FilterField ...> ... </FilterField> </IndexFilters>
    filters → the object returned by useIndexFilters()
-->
<script setup>
import ActionButton from '@/components/ActionButton.vue';

defineProps({
    filters: { type: Object, required: true },
});
</script>

<template>
    <form class="index-filters" role="search" @submit.prevent="filters.submit">
        <div class="filter-fields">
            <slot />
        </div>
        <div class="filter-actions">
            <ActionButton action="search" type="submit" :disabled="filters.form.processing" />
            <ActionButton action="clear" :disabled="filters.isEmpty || filters.form.processing" @click="filters.clear" />
        </div>
    </form>
    <hr class="index-divider" />
</template>
