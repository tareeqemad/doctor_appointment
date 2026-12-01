<script setup>
import ActionButton from '@/components/ActionButton.vue';
import FilterField from '@/components/index/FilterField.vue';
import SaveBar from '@/components/settings/SaveBar.vue';
import SettingsHistory from '@/components/settings/SettingsHistory.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { useSettingsForm } from '@/composables/useSettingsForm';
import { success_msg } from '@/helpers';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    values: Object,
    version: String,
    history: Array,
    slotSteps: Array,
    bookingUrl: String,
    onlineTypes: Array,
});

const { form, save } = useSettingsForm(props, '/settings/booking');

const copyLink = async () => {
    await navigator.clipboard.writeText(props.bookingUrl);
    success_msg('Booking link copied.');
};
const show = (field, value) => (field === 'late_cancel_policy' ? (value ?? 'none') : value === 0 && field === 'late_cancel_hours' ? 'no policy' : value);
</script>

<template>
    <SettingsLayout title="Booking & cancellations" description="When times can start, the link patients book with, and what counts as a late cancellation.">
        <template #actions>
            <SettingsHistory :history="history" :format="show" @restore="(field, value) => (form[field] = value)" />
        </template>

        <SettingsSection
            title="Booking times"
            description="Times start on this step, for staff, online booking and Pulse. Therapy practices often use 60 minutes (a 50-minute session on the hour); busy clinics 10 or 15."
            effect="Applies to times offered from now on. Booked visits keep their time."
        >
            <div class="form-grid">
                <FilterField label="Times start every" for="bookingStep" :error="form.errors.slot_step_minutes">
                    <select id="bookingStep" v-model.number="form.slot_step_minutes" v-autofocus class="form-select">
                        <option v-for="step in slotSteps" :key="step" :value="step">{{ step }} minutes</option>
                    </select>
                </FilterField>
            </div>
        </SettingsSection>

        <SettingsSection
            title="Online booking"
            description="Put this link on your website and in your email signature. Patients see the visit types marked “Patients can book it online”, in the hours marked Online."
        >
            <div class="settings-link-row">
                <span class="settings-copy-field">{{ bookingUrl }}</span>
                <ActionButton action="copy" size="sm" @click="copyLink">Copy link</ActionButton>
                <a :href="bookingUrl" target="_blank" rel="noopener" class="plain-link"><i class="ti ti-external-link" aria-hidden="true"></i> Open</a>
            </div>
            <p v-if="onlineTypes.length" class="settings-hint">Patients can book: {{ onlineTypes.join(', ') }}.</p>
            <p v-else class="settings-warning">
                <i class="ti ti-alert-triangle" aria-hidden="true"></i> No visit type can be booked online yet, so the page offers nothing.
                <Link href="/settings/visit-types" class="plain-link">Choose in Visit types</Link>
            </p>
        </SettingsSection>

        <SettingsSection
            title="Late cancellations"
            description="Staff see the policy when a patient cancels late, and the patient sees it before they cancel by link or with Pulse."
            effect="0 hours turns the policy off."
        >
            <div class="form-grid">
                <FilterField label="Late within (hours before the visit)" for="bookingLateHours" :error="form.errors.late_cancel_hours">
                    <input
                        id="bookingLateHours"
                        v-model.number="form.late_cancel_hours"
                        type="number"
                        min="0"
                        max="168"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.late_cancel_hours }"
                    />
                </FilterField>
                <FilterField label="What applies then" for="bookingLatePolicy" :error="form.errors.late_cancel_policy">
                    <input
                        id="bookingLatePolicy"
                        v-model="form.late_cancel_policy"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.late_cancel_policy }"
                        :disabled="!form.late_cancel_hours"
                        maxlength="200"
                        placeholder="$75 late cancellation fee"
                    />
                </FilterField>
            </div>
        </SettingsSection>

        <SaveBar :form="form" @save="save" />
    </SettingsLayout>
</template>
