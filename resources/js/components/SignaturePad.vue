<!--
    A box to sign in with a finger, a pen or the mouse. v-model is what was drawn, as an SVG path in a
    600×200 box ("M x y L x y …"), '' when empty; Clear starts again.

    <SignaturePad v-model="form.signature" :invalid="Boolean(form.errors.signature)" />
-->
<script setup>
import { onMounted, ref } from 'vue';

const model = defineModel({ type: String, default: '' });
defineProps({ invalid: Boolean });

const WIDTH = 600;
const HEIGHT = 200;
const canvas = ref(null);
let drawing = false;
let path = model.value;

const pointOf = (event) => {
    const box = canvas.value.getBoundingClientRect();
    return [Math.round(((event.clientX - box.left) / box.width) * WIDTH), Math.round(((event.clientY - box.top) / box.height) * HEIGHT)];
};

function stroke(from, to) {
    const ctx = canvas.value.getContext('2d');
    ctx.strokeStyle = getComputedStyle(canvas.value).color;
    ctx.lineWidth = 3;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.beginPath();
    ctx.moveTo(...from);
    ctx.lineTo(...to);
    ctx.stroke();
}

let last = null;
function start(event) {
    canvas.value.setPointerCapture(event.pointerId);
    drawing = true;
    last = pointOf(event);
    path += `${path ? ' ' : ''}M ${last[0]} ${last[1]}`;
    stroke(last, [last[0] + 0.1, last[1] + 0.1]);
}
function move(event) {
    if (!drawing) return;
    const point = pointOf(event);
    if (Math.abs(point[0] - last[0]) + Math.abs(point[1] - last[1]) < 2) return;
    stroke(last, point);
    path += ` L ${point[0]} ${point[1]}`;
    last = point;
}
function end() {
    if (!drawing) return;
    drawing = false;
    model.value = path;
}
function clear() {
    canvas.value.getContext('2d').clearRect(0, 0, WIDTH, HEIGHT);
    path = '';
    model.value = '';
}

onMounted(() => {
    // what was drawn before (the box comes back after a refused send)
    let at = null;
    path.split(/(?=[ML])/).forEach((part) => {
        const [cmd, x, y] = part.trim().split(/\s+/);
        const point = [Number(x), Number(y)];
        if (cmd === 'L' && at) stroke(at, point);
        at = point;
    });
});
</script>

<template>
    <div class="signature-pad" :class="{ 'is-invalid': invalid }">
        <canvas
            ref="canvas"
            :width="WIDTH"
            :height="HEIGHT"
            role="img"
            aria-label="Signature box: sign here with your finger or mouse"
            @pointerdown.prevent="start"
            @pointermove.prevent="move"
            @pointerup="end"
            @pointercancel="end"
            @pointerleave="end"
        ></canvas>
        <span class="signature-pad-line" aria-hidden="true">Sign here</span>
        <button v-if="model" type="button" class="login-link login-text-button signature-pad-clear" @click="clear">Clear</button>
    </div>
</template>
