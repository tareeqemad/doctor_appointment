<!--
    Modal dialog, used for every pop-up in the app.

    <Modal v-model="isOpen" title="Cancellation reasons" subtitle="8 active values" icon="ti ti-list" size="xl"
           @opened="reloadData" @closed="forgetUnsavedChanges">
        <template #toolbar> search / filters that stay visible while the body scrolls </template>
        ...body...
        <template #footer> <button class="btn btn-light" @click="isOpen = false">Close</button> </template>
    </Modal>

    size → sm | md (default) | lg | xl. On phones every size fills the screen.
    Closes with Esc, the × button or a click outside. Focuses the v-autofocus field, otherwise the first field.
    Nothing is cached: the body is created again on every open, so it never shows the last visit's state.
-->
<script setup>
import { focus_field } from '@/autofocus';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

const open = defineModel({ type: Boolean, default: false });

defineProps({
    title: { type: String, required: true },
    subtitle: String,
    icon: String,
    size: { type: String, default: 'md' },
});

const emit = defineEmits(['opened', 'closed']);

const dialog = ref(null);

const close = () => (open.value = false);
const onKeydown = (event) => event.key === 'Escape' && close();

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
                        <span v-if="icon" class="app-modal-icon"><i :class="icon"></i></span>
                        <div class="min-w-0 flex-grow-1">
                            <h2 class="app-modal-title">{{ title }}</h2>
                            <p v-if="subtitle" class="app-modal-subtitle">{{ subtitle }}</p>
                        </div>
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
