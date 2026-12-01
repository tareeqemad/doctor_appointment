<!--
    Toolbar above an index table: search first, then filters. A filter applies as soon as it
    changes (a select or a date) or when Enter is pressed in the search; "Clear" shows only
    while something is filtered.

    <IndexFilters :filters="filters"> <FilterField ...> ... </FilterField> </IndexFilters>
    filters → the object returned by useIndexFilters()
-->
<script setup>
defineProps({
    filters: { type: Object, required: true },
});
</script>

<template>
    <form class="index-filters" role="search" @submit.prevent="filters.submit" @change="filters.submit">
        <div class="filter-fields">
            <slot />
        </div>
        <div class="filter-actions">
            <button v-if="!filters.isEmpty" type="button" class="btn btn-ghost" :disabled="filters.form.processing" @click="filters.clear">
                <i class="ti ti-x" aria-hidden="true"></i> Clear
            </button>
            <slot name="actions" />
        </div>
    </form>
</template>
