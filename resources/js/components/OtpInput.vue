<!--
  Six boxes for a one-time code (two-step verification). Typing moves to the next box, Backspace
  goes back, a pasted or autofilled code fills them all; `complete` fires once all six are there.

  <OtpInput v-model="form.code" :invalid="Boolean(form.errors.code)" @complete="submit" />

  Other attributes (name, v-bind="pulse.field", v-autofocus is not needed: `autofocus` focuses box one)
  go on every box.
-->
<script setup>
import { focus_field } from '@/autofocus';
import { nextTick, onMounted, ref } from 'vue';

defineOptions({ inheritAttrs: false });

const LENGTH = 6;
const code = defineModel({ type: String, default: '' });
const props = defineProps({
    invalid: Boolean,
    autofocus: Boolean,
    label: { type: String, default: '6-digit code' },
});
const emit = defineEmits(['complete']);

const boxes = ref([]);
const digits = () => code.value.padEnd(LENGTH, ' ').slice(0, LENGTH).split('');

function setCode(value, focusAt) {
    code.value = value.replace(/\D/g, '').slice(0, LENGTH);
    nextTick(() => {
        focus_field(boxes.value[Math.min(focusAt ?? code.value.length, LENGTH - 1)]);
        if (code.value.length === LENGTH) emit('complete', code.value);
    });
}

function onInput(index, event) {
    const typed = event.target.value.replace(/\D/g, '');
    if (typed.length > 1) return setCode(code.value.slice(0, index) + typed); // autofill or a fast typist
    const next = digits();
    next[index] = typed || ' ';
    event.target.value = typed;
    setCode(next.join('').trimEnd().replace(/ /g, ''), typed ? index + 1 : index);
}

function onKeydown(index, event) {
    if (event.key === 'Backspace' && !event.target.value && index > 0) {
        event.preventDefault();
        setCode(code.value.slice(0, index - 1) + code.value.slice(index), index - 1);
    } else if (event.key === 'ArrowLeft' && index > 0) {
        focus_field(boxes.value[index - 1]);
    } else if (event.key === 'ArrowRight' && index < LENGTH - 1) {
        focus_field(boxes.value[index + 1]);
    }
}

const onPaste = (event) => {
    event.preventDefault();
    setCode(event.clipboardData.getData('text'));
};

onMounted(() => props.autofocus && nextTick(() => focus_field(boxes.value[0])));

defineExpose({ focus: () => focus_field(boxes.value[Math.min(code.value.length, LENGTH - 1)]) });
</script>

<template>
    <div class="otp" :class="{ 'is-invalid': invalid }" role="group" :aria-label="label">
        <input
            v-for="(digit, index) in digits()"
            :key="index"
            :ref="(el) => (boxes[index] = el)"
            v-bind="$attrs"
            class="otp-box"
            :class="{ 'is-filled': digit.trim() }"
            :value="digit.trim()"
            type="text"
            inputmode="numeric"
            pattern="[0-9]*"
            :autocomplete="index === 0 ? 'one-time-code' : 'off'"
            :aria-label="`Digit ${index + 1} of ${LENGTH}`"
            :aria-invalid="invalid"
            @input="onInput(index, $event)"
            @keydown="onKeydown(index, $event)"
            @paste="onPaste"
            @focus="$event.target.select()"
        />
    </div>
</template>
