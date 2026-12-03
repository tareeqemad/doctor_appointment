<!--
    Modal dialog, used for every pop-up in the app.

    <Modal v-model="isOpen" title="Cancellation reasons" size="xl"
           @opened="reloadData" @closed="forgetUnsavedChanges">
        <template #toolbar> search / filters that stay visible while the body scrolls </template>
        ...body...
        <template #footer> <ActionButton action="close" @click="isOpen = false" /> </template>
    </Modal>

    size → sm | md (default) | lg | xl. On phones every size fills the screen.
    Closes with Esc, the × button or a click outside; with `unsaved` (a form changed and not saved), those
    ask first, so a long form isn't lost to a stray click. Its own Cancel button closes it at once. Focuses the v-autofocus field, otherwise the first field.
    Nothing is cached: the body is created again on every open, so it never shows the last visit's state.
    Looks like a card: tinted title row (no description), toolbar like an index filter panel, then the body.
-->
<script setup>
import { focus_field } from '@/autofocus';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

const open = defineModel({ type: Boolean, default: false });

const props = defineProps({
    title: { type: String, required: true },
    size: { type: String, default: 'md' },
    unsaved: Boolean,
});

const emit = defineEmits(['opened', 'closed']);

const dialog = ref(null);

function close() {
    if (props.unsaved && !confirm('Close without saving your changes?')) return;
    open.value = false;
}
// a field that used Esc itself (clearing a search, closing a calendar) said so with preventDefault
const onKeydown = (event) => event.key === 'Escape' && !event.defaultPrevented && close();

watch(open, async (isOpen) => {
    document.body.classList.toggle('app-modal-open', isOpen);

    if (!isOpen) {
        document.removeEventListener('keydown', onKeydown);
        emit('closed');
        return;
    }

    document.addEventListener('keydown', onKeydown);
    emit('opened');
    await nextTick();
    // A v-autofocus field inside has already taken focus; otherwise the first field, else the dialog itself.
    if (dialog.value?.contains(document.activeElement)) return;
    const field = dialog.value?.querySelector('input:not([type=hidden]):not(:disabled), select, textarea');
    field ? focus_field(field) : dialog.value?.focus();
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKeydown);
    document.body.classList.remove('app-modal-open');
});
</script>

<template>
    <Teleport to="body">
        <Transition name="app-modal">
            <div v-if="open" class="app-modal-backdrop" @mousedown.self="close">
                <div ref="dialog" :class="`app-modal app-modal-${size}`" role="dialog" aria-modal="true" :aria-label="title" tabindex="-1">
                    <header class="app-modal-header">
                        <h2 class="app-modal-title">{{ title }}</h2>
                        <div v-if="$slots.actions" class="d-flex gap-2"><slot name="actions" /></div>
                        <button type="button" class="app-modal-close" aria-label="Close" title="Close (Esc)" @click="close">
                            <i class="ti ti-x"></i>
                        </button>
                    </header>

                    <div v-if="$slots.toolbar" class="app-modal-toolbar">
                        <slot name="toolbar" />
                    </div>

                    <div class="app-modal-body">
                        <slot />
                    </div>

                    <footer v-if="$slots.footer" class="app-modal-footer">
                        <slot name="footer" />
                    </footer>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
