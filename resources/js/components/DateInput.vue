<!--
    Date field: staff see and type MM/DD/YYYY, v-model holds YYYY-MM-DD (what the server expects).
    <DateInput v-model="form.date_of_birth" id="filterDob" max-date="today" />

    min-date / max-date → "today" or YYYY-MM-DD

    Typed dates are read strictly (@/dates): slashes appear as digits are typed (04121992 → 04/12/1992),
    and text that isn't a real day, or is outside min/max, is never guessed: the field keeps what was
    typed, turns red and says why, and v-model stays empty.
-->
<script setup>
import flatpickr from 'flatpickr';
import 'flatpickr/dist/flatpickr.css';
import { normalizeClass, onBeforeUnmount, onMounted, ref, useAttrs, watch, watchEffect } from 'vue';
import { maskTypedDate, parseIsoDate, parseUsDate } from '@/dates';

defineOptions({ inheritAttrs: false });

const model = defineModel({ type: String, default: '' });

const props = defineProps({
    minDate: String,
    maxDate: String,
    placeholder: { type: String, default: 'MM/DD/YYYY' },
});

const attrs = useAttrs();
const input = ref(null);
const problem = ref('');
const altInput = ref(null);
let picker = null;
let typed = '';

const shortDate = (date) => date.toLocaleDateString('en-US', { month: '2-digit', day: '2-digit', year: 'numeric' });

/** After flatpickr has read the field: typed text it couldn't take stays in view, with the reason. */
function checkTyped() {
    const text = typed.trim();
    if (!picker || !text || picker.selectedDates.length) {
        return;
    }
    const date = parseUsDate(text);
    const { minDate, maxDate } = picker.config;
    problem.value = !date
        ? 'Type the date as MM/DD/YYYY.'
        : minDate && date < minDate
          ? `Pick a date from ${shortDate(minDate)} on.`
          : maxDate && date > maxDate
            ? `Pick a date up to ${shortDate(maxDate)}.`
            : 'Type the date as MM/DD/YYYY.';
    picker.altInput.value = text;
}

function onTyping(event) {
    const field = event.target;
    if (!event.inputType?.startsWith('delete') && field.selectionStart === field.value.length) {
        field.value = maskTypedDate(field.value);
    }
    typed = field.value;
    problem.value = '';
}

const afterFlatpickr = () => setTimeout(checkTyped);
function onKeydown(event) {
    if (event.key === 'Enter') afterFlatpickr();
    // Esc closes the open calendar only, not the pop-up the field is in (Modal)
    if (event.key === 'Escape' && picker?.isOpen) event.preventDefault();
}

onMounted(() => {
    picker = flatpickr(input.value, {
        dateFormat: 'Y-m-d',
        altInput: true,
        altFormat: 'm/d/Y',
        allowInput: true,
        disableMobile: true,
        monthSelectorType: 'dropdown',
        minDate: props.minDate ?? null,
        maxDate: props.maxDate ?? null,
        defaultDate: model.value || null,
        prevArrow: '<i class="ti ti-chevron-left"></i>',
        nextArrow: '<i class="ti ti-chevron-right"></i>',
        parseDate: (text, format) => (format === 'Y-m-d' ? parseIsoDate(text) : parseUsDate(text)) ?? undefined,
        errorHandler: () => {},   // checkTyped says what was wrong, next to the field
        onChange: (_dates, value) => {
            model.value = value;
            if (value) {
                typed = '';
                problem.value = '';
            }
        },
        onReady(_dates, _value, instance) {
            instance.calendarContainer.classList.add('app-datepicker');
            instance.altInput.placeholder = props.placeholder;
            instance.altInput.classList.add('datepicker-input');
            instance.altInput.addEventListener('input', onTyping);
            instance.altInput.addEventListener('blur', afterFlatpickr);
            instance.altInput.addEventListener('keydown', onKeydown);
            altInput.value = instance.altInput;
        },
    });
});

watch(model, (value) => {
    if (picker && value !== picker.input.value) {
        picker.setDate(value || null, false);
        typed = '';
        problem.value = '';
    }
});

/** The visible field is flatpickr's copy: it gets the red border, from our check or from the page's errors. */
watchEffect(() => {
    altInput.value?.classList.toggle('is-invalid', !!problem.value || normalizeClass(attrs.class).split(' ').includes('is-invalid'));
});

onBeforeUnmount(() => picker?.destroy());
</script>

<template>
    <input ref="input" v-bind="$attrs" type="text" class="form-control" autocomplete="off" />
    <small v-if="problem" class="invalid-feedback d-block" role="alert">{{ problem }}</small>
</template>
