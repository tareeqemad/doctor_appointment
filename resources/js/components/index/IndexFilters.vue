<!--
    Filter form for an index page: a grid of fields + Search / Clear filters.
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
            <button type="button" class="btn btn-reset" :disabled="filters.isEmpty" @click="filters.clear">
                <i class="ti ti-eraser" aria-hidden="true"></i> Clear filters
            </button>
        </div>
    </form>
</template>
