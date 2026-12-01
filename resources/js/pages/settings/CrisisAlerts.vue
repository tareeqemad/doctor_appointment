<script setup>
import ActionButton from '@/components/ActionButton.vue';
import FilterField from '@/components/index/FilterField.vue';
import SaveBar from '@/components/settings/SaveBar.vue';
import SettingsHistory from '@/components/settings/SettingsHistory.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { useSettingsForm } from '@/composables/useSettingsForm';
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    values: Object,
    version: String,
    history: Array,
});

const { form, save } = useSettingsForm(props, '/settings/crisis-alerts', { code: '' });
const digits = (phone) => (phone ?? '').replace(/\D/g, '').slice(-10);
/** A new number needs a test text first: a wrong number fails silently on the day it matters. */
const isNewNumber = computed(() => digits(form.urgent_alert_phone).length > 0 && digits(form.urgent_alert_phone) !== digits(props.values.urgent_alert_phone));
const testedFor = ref(null);
const isTested = computed(() => testedFor.value === digits(form.urgent_alert_phone));
const testForm = useForm({ urgent_alert_phone: '' });
const sendTest = () =>
    testForm
        .transform(() => ({ urgent_alert_phone: form.urgent_alert_phone }))
        .post('/settings/crisis-alerts/test', { preserveScroll: true, onSuccess: () => (testedFor.value = digits(form.urgent_alert_phone)) });
const isRemoving = computed(() => !digits(form.urgent_alert_phone) && digits(props.values.urgent_alert_phone));
</script>

<template>
    <SettingsLayout
        title="Crisis alerts"
        description="When Pulse takes a crisis call, a clinician is texted at once with the number to call back. Nothing the caller said, no name."
    >
        <template #actions>
            <SettingsHistory :history="history" :format="(field, value) => value ?? 'no one'" @restore="(field, value) => (form[field] = value)" />
        </template>

        <SettingsSection
            title="Who is texted"
            description="A clinician's mobile, ideally whoever is on call. Pulse takes no live calls until someone is set here."
            effect="A new number is saved only after a test text reaches it and its code is typed here."
        >
            <div class="form-grid">
                <FilterField label="Clinician's mobile" for="alertsPhone" :error="form.errors.urgent_alert_phone ?? testForm.errors.urgent_alert_phone">
                    <input
                        id="alertsPhone"
                        v-model="form.urgent_alert_phone"
                        v-autofocus
                        type="tel"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.urgent_alert_phone || testForm.errors.urgent_alert_phone }"
                        placeholder="(555) 010-1234"
                    />
                </FilterField>
                <div v-if="isNewNumber" class="settings-test">
                    <ActionButton action="send-code" size="sm" :disabled="testForm.processing" @click="sendTest">{{ isTested ? 'Send again' : 'Send a test text' }}</ActionButton>
                    <FilterField v-if="isTested" label="Code from the test text" for="alertsCode" :error="form.errors.code">
                        <input
                            id="alertsCode"
                            v-model="form.code"
                            class="form-control"
                            :class="{ 'is-invalid': form.errors.code }"
                            inputmode="numeric"
                            maxlength="6"
                            autocomplete="one-time-code"
                        />
                    </FilterField>
                </div>
            </div>
            <p v-if="isRemoving" class="settings-warning">
                <i class="ti ti-alert-triangle" aria-hidden="true"></i> With no one here, no one is texted in a crisis and Pulse stops taking live calls.
            </p>
        </SettingsSection>

        <SaveBar
            :form="form"
            :can-save="!isNewNumber || (isTested && form.code.trim().length === 6)"
            waiting="Send a test text and type its code to save this number."
            @save="save"
        />
    </SettingsLayout>
</template>
