<!--
    "History" on a Settings page: who changed what, from what, to what (SaveSettings keeps it).
    Loaded only when opened. "Use this" puts an earlier value back in the form; it is saved like
    any change, so nothing is restored by mistake.

    <SettingsHistory :history="history" :format="(field, value) => …" @restore="(field, value) => (form[field] = value)" />
-->
<script setup>
import ActionButton from '@/components/ActionButton.vue';
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({
    history: Array,
    format: { type: Function, default: (field, value) => (value === null || value === '' ? 'empty' : String(value)) },
});
const emit = defineEmits(['restore']);

const isOpen = ref(false);
function toggle() {
    isOpen.value = !isOpen.value;
    if (isOpen.value) router.reload({ only: ['history'] });
}
</script>

<template>
    <div class="settings-history">
        <ActionButton action="history" size="sm" :class="{ 'is-on': isOpen }" :aria-expanded="isOpen" @click="toggle" />
        <div v-if="isOpen" class="settings-history-panel" role="dialog" aria-label="History">
            <p v-if="!history" class="form-note mb-0">Loading…</p>
            <p v-else-if="!history.length" class="form-note mb-0">No changes yet. Everything is as the clinic started.</p>
            <ol v-else>
                <li v-for="(change, index) in history" :key="index">
                    <div>
                        <b>{{ change.label }}</b
                        >: {{ format(change.field, change.from) }} → {{ format(change.field, change.to) }}
                        <small
                            >{{ change.by }} · <time :datetime="change.at_iso">{{ change.at }}</time></small
                        >
                    </div>
                    <button
                        v-if="change.from !== '•••'"
                        type="button"
                        class="plain-link"
                        :title="`Put back ${format(change.field, change.from)}`"
                        @click="emit('restore', change.field, change.from)"
                    >
                        <i class="ti ti-arrow-back-up" aria-hidden="true"></i> Use this
                    </button>
                </li>
            </ol>
        </div>
    </div>
</template>
