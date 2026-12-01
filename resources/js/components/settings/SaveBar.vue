<!--
    The save bar of a Settings page: it shows only once something changed, and asks before leaving
    the page with changes not saved (another page or closing the tab). A "changed meanwhile" error
    (the version check in SaveSettings) shows here.

    <SaveBar :form="form" @save="save" />
-->
<script setup>
import ActionButton from '@/components/ActionButton.vue';
import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted } from 'vue';

const props = defineProps({
    form: { type: Object, required: true },
    /** False while the page still needs a step before saving (e.g. the test text's code); `waiting` says which. */
    canSave: { type: Boolean, default: true },
    waiting: String,
});
const emit = defineEmits(['save']);

const discard = () => (props.form.reset(), props.form.clearErrors());
const warnOnClose = (event) => props.form.isDirty && event.preventDefault();
let stopBefore = null;

onMounted(() => {
    window.addEventListener('beforeunload', warnOnClose);
    stopBefore = router.on('before', (event) => {
        const leaving = event.detail.visit.method === 'get';
        if (leaving && props.form.isDirty && !window.confirm('You have changes that are not saved. Leave without saving?')) event.preventDefault();
    });
});
onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', warnOnClose);
    stopBefore?.();
});
</script>

<template>
    <Transition name="save-bar">
        <div v-if="form.isDirty || form.errors.version" class="save-bar" role="region" aria-label="Unsaved changes">
            <span class="save-bar-note">
                <i class="ti" :class="form.errors.version ? 'ti-alert-triangle' : 'ti-pencil'" aria-hidden="true"></i>
                {{ form.errors.version ?? (canSave ? 'You have changes that are not saved.' : waiting) }}
            </span>
            <ActionButton action="cancel" size="sm" :disabled="form.processing" @click="discard">Discard</ActionButton>
            <ActionButton action="save" size="sm" :disabled="form.processing || !!form.errors.version || !canSave" @click="emit('save')">Save</ActionButton>
        </div>
    </Transition>
</template>
