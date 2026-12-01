<!--
    The filter panel of an index page: labelled fields, then Search and Clear, and a rule that
    separates it from the results below. Nothing is applied until Search (or Enter); Clear empties
    every field and shows everything again.

    <IndexFilters :filters="filters"> <FilterField ...> ... </FilterField> </IndexFilters>
    filters → the object returned by useIndexFilters()
-->
<script setup>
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
            <button type="submit" class="btn btn-primary" :disabled="filters.form.processing">
                <i class="ti ti-search" aria-hidden="true"></i> Search
            </button>
            <button type="button" class="btn btn-light" :disabled="filters.isEmpty || filters.form.processing" @click="filters.clear">
                <i class="ti ti-eraser" aria-hidden="true"></i> Clear
            </button>
        </div>
    </form>
    <hr class="index-divider" />
</template>
