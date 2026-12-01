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
/** "21:00:00" → "9:00 PM" */
const clock = (time) => new Date(`2000-01-01T${time}`).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
const show = (field, value) => (field === 'reminder_hours' ? (value ? `${value} hours` : 'off') : clock(value));
const example = computed(() => `${props.clinic}: reminder of your visit Tue, Mar 2 at 9:00 AM with Dana Hart. Confirm or cancel: [link]`);
</script>

<template>
    <SettingsLayout title="Patient texts" description="What patients get by text, and when. Texts go only to a number the patient agreed to.">
        <template #actions>
            <SettingsHistory :history="history" :format="show" @restore="(field, value) => (form[field] = value)" />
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

        <SettingsSection
            title="Texting hours"
            description="When texts the clinic sends on its own go out: reminders, and answers to visit requests no one answered in time. Outside these hours they wait for the next morning. Texts your team or Pulse send while talking to a patient go at once."
            effect="Clinic time. 8 AM to 9 PM is the usual rule for automated texts in the US."
        >
            <div class="form-grid">
                <FilterField label="From" for="textsFrom" :error="form.errors.texts_from">
                    <input id="textsFrom" v-model="form.texts_from" type="time" step="900" class="form-control" :class="{ 'is-invalid': form.errors.texts_from }" />
                </FilterField>
                <FilterField label="Until" for="textsUntil" :error="form.errors.texts_until">
                    <input id="textsUntil" v-model="form.texts_until" type="time" step="900" class="form-control" :class="{ 'is-invalid': form.errors.texts_until }" />
                </FilterField>
            </div>
            <p v-if="form.texts_until" class="settings-hint">A reminder that would fall outside these hours goes earlier: at {{ clock(form.texts_until) }} the evening before.</p>
        </SettingsSection>

        <SaveBar :form="form" @save="save" />
    </SettingsLayout>
</template>
