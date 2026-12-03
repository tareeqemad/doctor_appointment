<!--
    One labelled field with its validation error: filter grids and forms (inside .form-grid).
    `required`: a field the form can't be saved without gets a red * (read out as "required").
-->
<script setup>
defineProps({
    label: { type: String, required: true },
    for: { type: String, required: true },
    error: String,
    required: Boolean,
});
</script>

<template>
    <div class="filter-field">
        <label class="form-label" :for="$props.for"
            >{{ label }}<template v-if="required"> <span class="required-mark" aria-hidden="true">*</span><span class="visually-hidden-label">(required)</span></template></label
        >
        <slot />
        <small v-if="error" class="invalid-feedback d-block">{{ error }}</small>
    </div>
</template>
