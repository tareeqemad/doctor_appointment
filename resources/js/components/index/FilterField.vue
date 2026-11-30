<!-- One labelled field in the filter grid, with its validation error. -->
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
