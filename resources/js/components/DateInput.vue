<!--
    Date field: staff see and type MM/DD/YYYY, v-model holds YYYY-MM-DD (what the server expects).
    <DateInput v-model="form.date_of_birth" id="filterDob" max-date="today" />

    min-date / max-date → "today" or YYYY-MM-DD
-->
<script setup>
import flatpickr from 'flatpickr';
import 'flatpickr/dist/flatpickr.css';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const model = defineModel({ type: String, default: '' });

const props = defineProps({
    minDate: String,
    maxDate: String,
    placeholder: { type: String, default: 'MM/DD/YYYY' },
});

const input = ref(null);
let picker = null;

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
        onChange: (_dates, value) => (model.value = value),
        onReady(_dates, _value, instance) {
            instance.calendarContainer.classList.add('app-datepicker');
            instance.altInput.placeholder = props.placeholder;
            instance.altInput.classList.add('datepicker-input');
        },
    });
});

watch(model, (value) => {
    if (picker && value !== picker.input.value) {
        picker.setDate(value || null, false);
    }
});

onBeforeUnmount(() => picker?.destroy());
</script>

<template>
    <input ref="input" type="text" class="form-control" autocomplete="off" />
</template>
