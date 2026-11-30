/*
 | v-autofocus: the field that gets the cursor when a page or a modal opens.
 |
 |   <input v-autofocus ...>
 |
 | The HTML autofocus attribute only works on the first page load; Inertia swaps pages
 | without reloading, so every page and modal uses this directive instead.
 | Skipped on touch screens: opening the keyboard by itself would cover half the page.
 */
import { nextTick } from 'vue';

const isTouchScreen = () => window.matchMedia?.('(pointer: coarse)').matches;

export function focus_field(field) {
    if (!field || isTouchScreen()) return;

    field.focus({ preventScroll: true });

    // Cursor at the end of any text already there (e.g. a remembered search).
    if (typeof field.setSelectionRange === 'function' && /^(text|search|tel|url|password)$/.test(field.type)) {
        const end = field.value.length;
        field.setSelectionRange(end, end);
    }
}

/** v-autofocus, or v-autofocus="condition" (e.g. only the first item of a list). */
export const autofocus = {
    mounted: (el, binding) => binding.value !== false && nextTick(() => focus_field(el)),
};

/** After a failed submit: put the cursor in the first field marked invalid (.is-invalid or aria-invalid). */
export function focus_first_error(root = document) {
    nextTick(() => focus_field(root.querySelector('.is-invalid, [aria-invalid="true"]')));
}
