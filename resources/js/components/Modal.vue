<!--
    Modal dialog. Closes with Esc, the × button or a click outside.
    When it opens it focuses the field marked data-autofocus, otherwise its first field.

    <Modal v-model="isOpen" title="Cancellation reasons" subtitle="8 values" icon="ti ti-list" size="lg">
        ...body...
        <template #footer> <button class="btn btn-light" @click="isOpen = false">Close</button> </template>
    </Modal>

    size → sm | md (default) | lg | xl
-->
<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

const open = defineModel({ type: Boolean, default: false });

defineProps({
    title: { type: String, required: true },
    subtitle: String,
    icon: String,
    size: { type: String, default: 'md' },
});

const dialog = ref(null);

const close = () => (open.value = false);
const onKeydown = (event) => event.key === 'Escape' && close();

watch(open, async (isOpen) => {
    document.body.classList.toggle('app-modal-open', isOpen);

    if (isOpen) {
        document.addEventListener('keydown', onKeydown);
        await nextTick();
        const field = dialog.value?.querySelector('[data-autofocus]') ?? dialog.value?.querySelector('input, select, textarea');
        (field ?? dialog.value)?.focus();
    } else {
        document.removeEventListener('keydown', onKeydown);
    }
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
                        <span v-if="icon" class="card-head-icon"><i :class="icon"></i></span>
                        <div class="min-w-0 flex-grow-1">
                            <h2 class="app-modal-title">{{ title }}</h2>
                            <p v-if="subtitle" class="app-modal-subtitle">{{ subtitle }}</p>
                        </div>
                        <button type="button" class="app-modal-close" aria-label="Close" @click="close"><i class="ti ti-x"></i></button>
                    </header>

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
