/*
 | Links a sign-in form to Pulse: which field has the focus, where its caret is (Pulse looks at it),
 | a beat per keystroke, and a short "poked" moment when someone clicks Pulse.
 |
 |   const pulse = usePulse();
 |   <input name="email" v-bind="pulse.field" />
 |   <PulseBuddy :look-at="pulse.lookAt.value" :beat="pulse.beat.value" @poke="pulse.poke" />
 */
import { ref } from 'vue';

const POKE_MS = 2400;
let measure;

/** Screen position of the caret in a text field (password fields measure their bullets). */
function caretPoint(input) {
    const style = getComputedStyle(input);
    measure ??= document.createElement('canvas').getContext('2d');
    measure.font = style.font;

    const typed = input.value.slice(0, input.selectionStart ?? input.value.length);
    const text = input.type === 'password' ? '•'.repeat(typed.length) : typed;
    const box = input.getBoundingClientRect();
    const x = box.left + parseFloat(style.paddingLeft) + measure.measureText(text).width - input.scrollLeft;

    return { x: Math.min(x, box.right), y: box.top + box.height / 2 };
}

export function usePulse() {
    const focused = ref(null);
    const lookAt = ref(null);
    const beat = ref(0);
    const poked = ref(false);
    let pokeTimer;

    const track = (event) => {
        focused.value = event.target.name;
        lookAt.value = caretPoint(event.target);
    };

    const field = {
        onFocus: track,
        onClick: track,
        onKeyup: track,
        onInput: (event) => {
            beat.value++;
            track(event);
        },
        onBlur: () => {
            focused.value = null;
            lookAt.value = null;
        },
    };

    const poke = () => {
        poked.value = true;
        clearTimeout(pokeTimer);
        pokeTimer = setTimeout(() => (poked.value = false), POKE_MS);
    };

    return { focused, lookAt, beat, poked, poke, field };
}
