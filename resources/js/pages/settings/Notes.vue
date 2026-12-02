<script setup>
import { useWords } from '@/composables/useWords';
import DateInput from '@/components/DateInput.vue';
import FilterField from '@/components/index/FilterField.vue';
import SaveBar from '@/components/settings/SaveBar.vue';
import SettingsHistory from '@/components/settings/SettingsHistory.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { useSettingsForm } from '@/composables/useSettingsForm';
import { computed } from 'vue';

const { w } = useWords();

const props = defineProps({
    values: Object,
    version: String,
    history: Array,
    formats: Array,
    modelReady: Boolean,
});

const { form, save } = useSettingsForm(props, '/settings/notes');
const format = computed(() => props.formats.find((f) => f.value === form.note_format));
const show = (field, value) =>
    field === 'note_format' ? (props.formats.find((f) => f.value === value)?.label ?? value) : field === 'ai_note_drafts' ? (value ? 'on' : 'off') : value;
</script>

<template>
    <SettingsLayout title="Progress notes" :description="w('The format a new note starts in, and which :visits need a note in Vistora.')">
        <template #actions>
            <SettingsHistory :history="history" :format="show" @restore="(field, value) => (form[field] = value)" />
        </template>

        <SettingsSection title="Note format" :description="w('A provider\'s new note starts in the format they last used for that :person; a :person\'s first note starts in this one. Anyone can switch format on the note.')">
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
            :title="w('Which :visits need a note, and by when')"
            :description="w('Every :visit held from this day on needs a signed note (Notes). Notes from before stay in your old system. A note not signed in time shows as overdue.')"
        >
            <div class="form-grid">
                <FilterField label="Notes tracked from" for="notesFrom" :error="form.errors.notes_from">
                    <DateInput id="notesFrom" v-model="form.notes_from" max-date="today" />
                </FilterField>
                <FilterField label="Due within (days)" for="noteDueDays" :error="form.errors.note_due_days">
                    <input id="noteDueDays" v-model.number="form.note_due_days" type="number" min="1" max="30" class="form-control" :class="{ 'is-invalid': form.errors.note_due_days }" />
                </FilterField>
            </div>
        </SettingsSection>

        <SettingsSection
            title="Drafts from your own notes (AI)"
            :description="w('A provider types a few lines about the :visit; AI lays them out in the note\'s format, and they read, correct and sign it.')"
        >
            <label class="form-check form-switch">
                <input v-model="form.ai_note_drafts" class="form-check-input" type="checkbox" role="switch" :disabled="!modelReady && !form.ai_note_drafts" />
                <span class="form-check-label">Offer a draft on each note</span>
            </label>
            <ul class="settings-hint notes-ai-promises">
                <li><i class="ti ti-microphone-off" aria-hidden="true"></i> Nothing is recorded. Only the lines the provider types are sent, never the chart.</li>
                <li><i class="ti ti-user-off" aria-hidden="true"></i> {{ w('The :person\'s name is taken out before anything is sent.') }}</li>
                <li><i class="ti ti-shield-lock" aria-hidden="true"></i> Sent to Anthropic under a business associate agreement (BAA); your data is not used to train AI.</li>
                <li><i class="ti ti-writing" aria-hidden="true"></i> AI only rewrites what was typed: it adds no symptoms, diagnoses or risk statements. Every draft is reviewed and signed by the provider, and marked as drafted.</li>
            </ul>
            <p v-if="!modelReady" class="settings-hint">Not available yet: Vistora's AI connection isn't set up on this server.</p>
        </SettingsSection>

        <SaveBar :form="form" @save="save" />
    </SettingsLayout>
</template>
