<script setup>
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
    clinic: String,
});

const { form, save } = useSettingsForm(props, '/settings/texts');
const example = computed(() => `${props.clinic}: reminder of your visit Tue, Mar 2 at 9:00 AM with Dana Hart. Confirm or cancel: [link]`);
</script>

<template>
    <SettingsLayout title="Patient texts" description="What patients get by text, and when. Texts go only to a number the patient agreed to.">
        <template #actions>
            <SettingsHistory :history="history" :format="(field, value) => (value ? `${value} hours` : 'off')" @restore="(field, value) => (form[field] = value)" />
        </template>

        <SettingsSection
            title="Reminders"
            description="A text before each visit with a link to confirm or cancel. Patients also get a text when they are booked."
            effect="Applies to visits booked from now on. Reminders already scheduled keep their time."
        >
            <div class="form-grid">
                <FilterField label="Hours before the visit (0 = no reminders)" for="textsReminder" :error="form.errors.reminder_hours">
                    <input
                        id="textsReminder"
                        v-model.number="form.reminder_hours"
                        v-autofocus
                        type="number"
                        min="0"
                        max="168"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.reminder_hours }"
                    />
                </FilterField>
            </div>
            <figure v-if="form.reminder_hours" class="settings-sms">
                <figcaption>What the patient gets</figcaption>
                <p>{{ example }}</p>
            </figure>
        </SettingsSection>

        <SaveBar :form="form" @save="save" />
    </SettingsLayout>
</template>
