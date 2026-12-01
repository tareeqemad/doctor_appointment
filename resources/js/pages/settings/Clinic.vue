<script setup>
import { focus_first_error } from '@/autofocus';
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import FilterField from '@/components/index/FilterField.vue';
import { success_msg } from '@/helpers';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
    settings: Object,
    slotSteps: Array,
    identityChecks: Array,
    bookingUrl: String,
});

const form = useForm({ ...props.settings, late_cancel_policy: props.settings.late_cancel_policy ?? '', urgent_alert_phone: props.settings.urgent_alert_phone ?? '' });

const copyLink = async () => {
    await navigator.clipboard.writeText(props.bookingUrl);
    success_msg('Booking link copied.');
};

const save = () => form.put('/settings/clinic', { preserveScroll: true, onError: () => focus_first_error() });
</script>

<template>
    <AppPage title="Clinic" :breadcrumbs="[{ label: 'Settings' }]" trail>
        <form class="settings-page" novalidate @submit.prevent="save">
            <Card title="Booking">
                <div class="form-grid">
                    <FilterField label="Booking times start every" for="settingStep" :error="form.errors.slot_step_minutes">
                        <select id="settingStep" v-model.number="form.slot_step_minutes" v-autofocus class="form-select">
                            <option v-for="step in slotSteps" :key="step" :value="step">{{ step }} minutes</option>
                        </select>
                    </FilterField>
                    <p class="form-note align-self-end">Therapy practices often use 60 minutes (a 50-minute session on the hour); busy clinics 10 or 15.</p>
                </div>
            </Card>

            <Card title="Online booking">
                <p class="form-note mb-3">
                    Put this link on your website and in your email signature. Patients see the visit types marked "Patients can book it online", in the hours marked Online.
                </p>
                <div class="booking-link">
                    <code>{{ bookingUrl }}</code>
                    <ActionButton action="copy" size="sm" @click="copyLink">Copy link</ActionButton>
                    <a :href="bookingUrl" target="_blank" rel="noopener" class="plain-link"><i class="ti ti-external-link" aria-hidden="true"></i> Open</a>
                </div>
            </Card>

            <Card title="Reminders">
                <div class="form-grid">
                    <FilterField label="Text a reminder before each visit (hours)" for="settingReminder" :error="form.errors.reminder_hours">
                        <input
                            id="settingReminder"
                            v-model.number="form.reminder_hours"
                            type="number"
                            min="0"
                            max="168"
                            class="form-control"
                            :class="{ 'is-invalid': form.errors.reminder_hours }"
                        />
                    </FilterField>
                    <p class="form-note align-self-end">Patients also get a text when they are booked. Both have a link to confirm or cancel. 0 turns reminders off.</p>
                </div>
            </Card>

            <Card title="Urgent alerts">
                <div class="form-grid">
                    <FilterField label="Text urgent alerts to (a clinician's mobile)" for="settingAlertPhone" :error="form.errors.urgent_alert_phone">
                        <input
                            id="settingAlertPhone"
                            v-model="form.urgent_alert_phone"
                            type="tel"
                            class="form-control"
                            :class="{ 'is-invalid': form.errors.urgent_alert_phone }"
                            placeholder="(555) 010-1234"
                        />
                    </FilterField>
                    <p class="form-note align-self-end">
                        When Pulse takes a crisis call, this phone gets a text at once with the number to call back. No name, nothing the caller said.
                    </p>
                </div>
            </Card>

            <Card title="Caller identity">
                <div class="form-grid">
                    <FilterField label="Before Pulse shows or changes a caller's visits, ask for" for="settingIdentityCheck" :error="form.errors.identity_check">
                        <select id="settingIdentityCheck" v-model="form.identity_check" class="form-select" :class="{ 'is-invalid': form.errors.identity_check }">
                            <option v-for="c in identityChecks" :key="c.value" :value="c.value">{{ c.label }}</option>
                        </select>
                    </FilterField>
                    <p class="form-note align-self-end">
                        Recommended: a texted code if something looks off. Name and date of birth can be bought from a data breach. A code texted to the phone on the chart proves
                        the caller holds it. "Something looks off": the call comes from a number not on the chart, the phone company couldn't confirm the number, or the same number
                        answered as someone else today.
                    </p>
                    <label class="form-check">
                        <input v-model="form.show_caller_name" class="form-check-input" type="checkbox" />
                        <span class="form-check-label">Show the name an unverified caller gives, and the charts on their number, in the inbox</span>
                    </label>
                    <p class="form-note align-self-end">Off: the inbox shows their number only, and the front desk looks the chart up themselves.</p>
                </div>
            </Card>

            <Card title="Late cancellations">
                <div class="form-grid">
                    <FilterField label="A cancellation is late within (hours)" for="settingLateHours" :error="form.errors.late_cancel_hours">
                        <input
                            id="settingLateHours"
                            v-model.number="form.late_cancel_hours"
                            type="number"
                            min="0"
                            max="168"
                            class="form-control"
                            :class="{ 'is-invalid': form.errors.late_cancel_hours }"
                        />
                    </FilterField>
                    <FilterField label="What applies then" for="settingLatePolicy" :error="form.errors.late_cancel_policy">
                        <input
                            id="settingLatePolicy"
                            v-model="form.late_cancel_policy"
                            class="form-control"
                            :class="{ 'is-invalid': form.errors.late_cancel_policy }"
                            maxlength="200"
                            placeholder="$75 late cancellation fee"
                            :disabled="!form.late_cancel_hours"
                        />
                    </FilterField>
                    <p class="form-note is-wide">0 hours turns the policy off. Staff see the policy when a patient cancels late, so they can tell them.</p>
                </div>
            </Card>

            <div class="settings-actions">
                <ActionButton action="save" type="submit" :disabled="form.processing">Save settings</ActionButton>
            </div>
        </form>
    </AppPage>
</template>
