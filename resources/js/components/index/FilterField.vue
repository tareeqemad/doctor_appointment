<!-- One labelled field with its validation error: filter grids and forms (inside .form-grid). -->
<script setup>
defineProps({
    label: { type: String, required: true },
    for: { type: String, required: true },
    error: String,
});
</script>

<template>
    <div class="filter-field">
        <label class="form-label" :for="$props.for">{{ label }}</label>
        <slot />
        <small v-if="error" class="invalid-feedback d-block">{{ error }}</small>
    </div>
</template>
