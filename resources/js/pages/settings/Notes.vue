<script setup>
import DateInput from '@/components/DateInput.vue';
import FilterField from '@/components/index/FilterField.vue';
import SaveBar from '@/components/settings/SaveBar.vue';
import SettingsHistory from '@/components/settings/SettingsHistory.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { useSettingsForm } from '@/composables/useSettingsForm';
import { computed } from 'vue';

const props = defineProps({
    values: Object,
    version: String,
    history: Array,
    formats: Array,
});

const { form, save } = useSettingsForm(props, '/settings/notes');
const format = computed(() => props.formats.find((f) => f.value === form.note_format));
const show = (field, value) => (field === 'note_format' ? (props.formats.find((f) => f.value === value)?.label ?? value) : value);
</script>

<template>
    <SettingsLayout title="Progress notes" description="The format a new note starts in, and which sessions need a note in Vistora.">
        <template #actions>
            <SettingsHistory :history="history" :format="show" @restore="(field, value) => (form[field] = value)" />
        </template>

        <SettingsSection title="Note format" description="A provider's new note starts in the format they last used for that client; a client's first note starts in this one. Anyone can switch format on the note.">
            <div class="form-grid">
                <FilterField label="New notes start as" for="notesFormat" :error="form.errors.note_format">
                    <select id="notesFormat" v-model="form.note_format" class="form-select" :class="{ 'is-invalid': form.errors.note_format }">
                        <option v-for="f in formats" :key="f.value" :value="f.value">{{ f.label }}</option>
                    </select>
                </FilterField>
            </div>
            <p class="settings-hint">{{ format?.label }}: {{ format?.sections.map((s) => s.label).join(', ') }}.</p>
        </SettingsSection>

        <SettingsSection
            title="Which sessions need a note"
            description="Every session held from this day on needs a signed note (Notes). Notes from before stay in your old system."
        >
            <div class="form-grid">
                <FilterField label="Notes tracked from" for="notesFrom" :error="form.errors.notes_from">
                    <DateInput id="notesFrom" v-model="form.notes_from" max-date="today" />
                </FilterField>
            </div>
        </SettingsSection>

        <SaveBar :form="form" @save="save" />
    </SettingsLayout>
</template>
