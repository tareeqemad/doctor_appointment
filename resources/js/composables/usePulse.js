/*
 | Links a sign-in form to Pulse: which field has the focus, where its caret is (Pulse looks at it),
 | a beat per keystroke, whether someone is typing right now, whether Caps Lock is on, and a short
 | "poked" moment when someone clicks Pulse.
 |
 |   const pulse = usePulse();
 |   <input name="email" v-bind="pulse.field" />
 |   <PulseBuddy :look-at="pulse.lookAt.value" :beat="pulse.beat.value" @poke="pulse.poke" />
 */
import { computed, ref } from 'vue';

const POKE_MS = 2400;
/** After this long without a key, the person counts as not typing any more. */
const TYPING_MS = 2500;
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
    const capsLock = ref(false);
    const typing = ref(false);
    let pokeTimer;
    let typingTimer;

    const track = (event) => {
        focused.value = event.target.name;
        lookAt.value = caretPoint(event.target);
        // keys and clicks know the Caps Lock state; a focus event doesn't, so it keeps the last one
        if (event.getModifierState) capsLock.value = event.getModifierState('CapsLock');
    };

    const field = {
        onFocus: track,
        onClick: track,
        onKeyup: track,
        onKeydown: track,
        onInput: (event) => {
            beat.value++;
            typing.value = true;
            clearTimeout(typingTimer);
            typingTimer = setTimeout(() => (typing.value = false), TYPING_MS);
            track(event);
        },
        onBlur: () => {
            focused.value = null;
            lookAt.value = null;
            typing.value = false;
        },
    };

    const poke = () => {
        poked.value = true;
        clearTimeout(pokeTimer);
        pokeTimer = setTimeout(() => (poked.value = false), POKE_MS);
    };

    /** Busy with the form: typing, or in a password field (where Pulse looks away). */
    const busy = computed(() => /password/.test(focused.value ?? '') || (focused.value !== null && typing.value));

    return { focused, lookAt, beat, poked, capsLock, typing, busy, poke, field };
}
