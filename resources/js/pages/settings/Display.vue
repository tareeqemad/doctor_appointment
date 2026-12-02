<script setup>
import FilterField from '@/components/index/FilterField.vue';
import SaveBar from '@/components/settings/SaveBar.vue';
import SettingsHistory from '@/components/settings/SettingsHistory.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { useSettingsForm } from '@/composables/useSettingsForm';

const props = defineProps({
    values: Object,
    version: String,
    history: Array,
    terms: Array,
    visitTerms: Array,
});

const { form, save } = useSettingsForm(props, '/settings/display');
const shown = (field, value) =>
    field === 'show_mrn' ? (value ? 'shown' : 'hidden') : ([...props.terms, ...props.visitTerms].find((t) => t.value === value)?.label ?? value);
</script>

<template>
    <SettingsLayout title="Words & display" description="How the screens speak about the people you see, and what they show about them.">
        <template #actions>
            <SettingsHistory :history="history" :format="shown" @restore="(field, value) => (form[field] = value)" />
        </template>

        <SettingsSection title="What you call them" description="Every screen, menu and message uses this word. Therapy practices usually say client; medical clinics, patient.">
            <div class="segmented" role="radiogroup" aria-label="The people you see are">
                <button
                    v-for="term in terms"
                    :key="term.value"
                    type="button"
                    role="radio"
                    :aria-checked="form.people_term === term.value"
                    :class="{ 'is-current': form.people_term === term.value }"
                    @click="form.people_term = term.value"
                >
                    {{ term.label }}s
                </button>
            </div>
            <p v-if="form.errors.people_term" class="invalid-feedback d-block">{{ form.errors.people_term }}</p>
        </SettingsSection>

        <SettingsSection title="What you call a booked time" description="On the calendar, charts, the inbox and every message to your team. Therapy practices usually say session; clinics, visit or appointment.">
            <div class="segmented" role="radiogroup" aria-label="A booked time is a">
                <button
                    v-for="term in visitTerms"
                    :key="term.value"
                    type="button"
                    role="radio"
                    :aria-checked="form.visit_term === term.value"
                    :class="{ 'is-current': form.visit_term === term.value }"
                    @click="form.visit_term = term.value"
                >
                    {{ term.label }}s
                </button>
            </div>
            <p v-if="form.errors.visit_term" class="invalid-feedback d-block">{{ form.errors.visit_term }}</p>
        </SettingsSection>

        <SettingsSection title="Record numbers" description="Each chart has a record number (MRN). Practices that don't use it can keep it off screens; it stays on the chart and in exports.">
            <FilterField label="Record numbers" for="showMrn">
                <label class="form-check form-switch">
                    <input id="showMrn" v-model="form.show_mrn" class="form-check-input" type="checkbox" role="switch" />
                    <span class="form-check-label">Show the MRN beside names</span>
                </label>
            </FilterField>
        </SettingsSection>

        <SaveBar :form="form" @save="save" />
    </SettingsLayout>
</template>
