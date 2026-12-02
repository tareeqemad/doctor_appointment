<!--
    The filter panel of an index page: labelled fields, then Search and Clear, and a rule that
    separates it from the results below. Nothing is applied until Search (or Enter); Clear empties
    every field and shows everything again.

    <IndexFilters :filters="filters"> <FilterField ...> ... </FilterField> </IndexFilters>
    filters → the object returned by useIndexFilters()
    On a phone the panel folds behind a Filters button (open when a filter is set), so results come first.
-->
<script setup>
import ActionButton from '@/components/ActionButton.vue';
import { ref } from 'vue';

const props = defineProps({
    filters: { type: Object, required: true },
});

const isOpen = ref(!props.filters.isEmpty);
</script>

<template>
    <button type="button" class="filter-toggle" :aria-expanded="isOpen" @click="isOpen = !isOpen">
        <i class="ti ti-adjustments-horizontal" aria-hidden="true"></i> Filters
        <span v-if="!filters.isEmpty" class="filter-toggle-on">on</span>
        <i class="ti ti-chevron-down filter-toggle-chevron" aria-hidden="true"></i>
    </button>
    <form class="index-filters" :class="{ 'is-folded': !isOpen }" role="search" @submit.prevent="filters.submit">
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
