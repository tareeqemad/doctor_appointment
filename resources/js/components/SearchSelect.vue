<!--
    Dropdown with a search box (the select2 role), built on Choices.js from public/theme/libs.

    <SearchSelect id="filterPlan" v-model="filters.form.plan" :options="plans" empty-label="Any plan" />

    options     → [{ value, label, detail? }] (detail is shown after the label: "Growth · $249.00 per provider")
    empty-label → first choice meaning "none / any" (value ''); leave it out to require a choice
    invalid     → red border, like .form-select.is-invalid

    When to use it instead of a plain <select class="form-select">:
      - the list comes from the database and grows (plans, providers, payers, clinics), or
      - it has more than ~7 options.
    Short fixed lists (statuses, yes/no, time zones) stay plain selects: nothing to search.
-->
<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

defineOptions({ inheritAttrs: false }); // id, aria-* go on the <select>, not the wrapper

const model = defineModel({ type: [String, Number], default: '' });

const props = defineProps({
    options: { type: Array, required: true },
    emptyLabel: String,
    placeholder: { type: String, default: 'Type to search' },
    invalid: Boolean,
});

const select = ref(null);
let choices = null;

/** Choices works with strings; give the model back the option's own value (numbers stay numbers). */
const toModel = (value) => props.options.find((option) => String(option.value) === value)?.value ?? '';

const choiceList = () => [
    ...(props.emptyLabel !== undefined ? [{ value: '', label: props.emptyLabel }] : []),
    ...props.options.map((option) => ({ value: String(option.value), label: option.detail ? `${option.label} · ${option.detail}` : option.label })),
].map((choice) => ({ ...choice, selected: choice.value === String(model.value ?? '') }));

onMounted(() => {
    choices = new window.Choices(select.value, {
        choices: choiceList(),
        allowHTML: false,
        shouldSort: false,
        itemSelectText: '',
        searchPlaceholderValue: props.placeholder,
        searchResultLimit: 50,
        noResultsText: 'Nothing matches',
        // Plain "contains" matching: the default fuzzy search lets "gro" match "provider".
        searchFields: ['label'],
        fuseOptions: { threshold: 0, ignoreLocation: true },
    });
    select.value.addEventListener('change', () => (model.value = toModel(select.value.value)));
});

watch(model, (value) => choices && String(value ?? '') !== select.value.value && choices.setChoiceByValue(String(value ?? '')));
watch(
    () => props.options,
    () => nextTick(() => choices?.setChoices(choiceList(), 'value', 'label', true)),
    { deep: true },
);

onBeforeUnmount(() => choices?.destroy());
</script>

<template>
    <div class="search-select" :class="{ 'is-invalid': invalid }">
        <select ref="select" v-bind="$attrs"></select>
    </div>
</template>
