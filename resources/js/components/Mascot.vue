<!--
  Pulse: Vistora's assistant, and the logo (its head: resources/images/brand/mark.svg, same colours).
  The same character answers patients' calls and texts, so it wears a headset; the scrubs cap and
  the heartbeat mouth say "clinic".

  <Mascot mood="idle" :look-at="{ x, y }" :beat="keystrokes" />

  mood    idle | looking | shy (covers its eyes) | peek (one eye through its fingers) | sad | happy
  look-at a point on screen (client px) to look at, e.g. the caret; without it Pulse follows the pointer
  beat    any number; each change makes the heartbeat on its screen jump once (one per keystroke)
-->
<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    mood: { type: String, default: 'idle' },
    lookAt: { type: Object, default: null },
    beat: { type: Number, default: 0 },
});

const root = ref(null);
const pointer = ref(null);
const beating = ref(false);
const stillMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const followPointer = (event) => (pointer.value = { x: event.clientX, y: event.clientY });
onMounted(() => stillMotion || window.addEventListener('pointermove', followPointer, { passive: true }));
onBeforeUnmount(() => window.removeEventListener('pointermove', followPointer));

/** Direction of the eyes, -1…1 on each axis: towards the given point, else the pointer. Far away = full turn. */
const gaze = computed(() => {
    const target = props.lookAt ?? pointer.value;
    if (!target || !root.value || stillMotion) return { x: 0, y: 0 };

    const box = root.value.getBoundingClientRect();
    const dx = target.x - (box.left + box.width / 2);
    const dy = target.y - (box.top + box.height * 0.4);
    const distance = Math.hypot(dx, dy) || 1;
    const reach = Math.min(1, distance / 260);

    return { x: (dx / distance) * reach, y: (dy / distance) * reach };
});

let beatTimer;
watch(
    () => props.beat,
    () => {
        beating.value = false;
        requestAnimationFrame(() => (beating.value = true));
        clearTimeout(beatTimer);
        beatTimer = setTimeout(() => (beating.value = false), 260);
    },
);
</script>

<template>
    <svg ref="root" class="mascot" :class="[`is-${mood}`, { 'is-beating': beating }]" viewBox="0 0 140 150" aria-hidden="true">
        <!-- the head turns a little towards what Pulse looks at -->
        <g class="mascot-head" :style="{ transform: `rotate(${gaze.x * 6}deg)` }">
            <!-- headset band (behind the head) -->
            <path d="M27 58Q27 14 70 14Q113 14 113 58" stroke="#2f7fc1" stroke-width="5" fill="none" stroke-linecap="round" />

            <rect x="26" y="30" width="88" height="66" rx="28" fill="#f4f6ff" />
            <rect x="26" y="30" width="88" height="66" rx="28" fill="url(#mascot-shade)" />

            <!-- scrubs cap with a cross -->
            <path d="M44 38Q46 18 70 18Q94 18 96 38Q70 30 44 38z" fill="#5aa9e6" />
            <rect x="67" y="21" width="6" height="14" rx="1.5" fill="#fff" />
            <rect x="63" y="25" width="14" height="6" rx="1.5" fill="#fff" />

            <!-- face screen; the eyes follow the gaze and blink -->
            <rect x="37" y="44" width="66" height="40" rx="17" fill="#12185a" />
            <g class="mascot-gaze" :style="{ transform: `translate(${gaze.x * 5}px, ${gaze.y * 4}px)` }">
                <g class="mascot-eyes">
                    <rect x="51" y="53" width="11" height="14" rx="5.5" fill="#9fd3ff" />
                    <rect x="78" y="53" width="11" height="14" rx="5.5" fill="#9fd3ff" />
                    <circle cx="59" cy="56.5" r="1.8" fill="#fff" />
                    <circle cx="86" cy="56.5" r="1.8" fill="#fff" />
                </g>
            </g>
            <circle cx="46" cy="72" r="3" fill="#ff6b81" opacity=".5" />
            <circle cx="94" cy="72" r="3" fill="#ff6b81" opacity=".5" />

            <!-- mouth: a heartbeat line, a smile when happy, a frown when sad -->
            <path v-if="mood === 'happy'" d="M59 72Q70 82 81 72" stroke="#9fd3ff" stroke-width="2.6" fill="none" stroke-linecap="round" />
            <path v-else-if="mood === 'sad'" d="M60 77Q70 70 80 77" stroke="#9fd3ff" stroke-width="2.6" fill="none" stroke-linecap="round" />
            <path
                v-else
                class="mascot-beat"
                d="M55 74H63L66 69L69.5 79L73 74H85"
                stroke="#9fd3ff"
                stroke-width="2.4"
                fill="none"
                stroke-linecap="round"
                stroke-linejoin="round"
            />

            <!-- headset ear cups and microphone -->
            <rect x="18" y="50" width="14" height="24" rx="7" fill="#5aa9e6" />
            <rect x="108" y="50" width="14" height="24" rx="7" fill="#5aa9e6" />
            <path d="M24 72Q24 92 44 92" stroke="#2f7fc1" stroke-width="3" fill="none" stroke-linecap="round" />
            <circle class="mascot-mic" cx="46" cy="92" r="4" fill="#ff6b81" />
        </g>

        <!-- body in scrubs, with a heart badge -->
        <rect x="61" y="94" width="18" height="6" rx="2" fill="#c5ccf2" />
        <rect x="42" y="98" width="56" height="34" rx="15" fill="#f4f6ff" />
        <path d="M54 99L70 114L86 99z" fill="#5aa9e6" />
        <path class="mascot-heart" d="M86 120c-1.5-3-6-2-5.5 1.2.4 2.4 5.5 4.8 5.5 4.8s5.1-2.4 5.5-4.8c.5-3.2-4-4.2-5.5-1.2z" fill="#ff6b81" />

        <!-- hands: by its sides, over its eyes while a password is typed (one lowered to peek) -->
        <rect class="mascot-hand left" x="28" y="102" width="14" height="20" rx="7" fill="#e3e8fb" />
        <rect class="mascot-hand right" x="98" y="102" width="14" height="20" rx="7" fill="#e3e8fb" />

        <!-- hover glow (it floats, no legs) -->
        <ellipse class="mascot-glow" cx="70" cy="143" rx="22" ry="4" fill="#9fd3ff" />

        <defs>
            <linearGradient id="mascot-shade" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#fff" stop-opacity="0" />
                <stop offset="1" stop-color="#9fb0e8" stop-opacity=".45" />
            </linearGradient>
        </defs>
    </svg>
</template>
