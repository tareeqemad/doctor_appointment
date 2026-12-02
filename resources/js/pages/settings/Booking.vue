<script setup>
import { useWords } from '@/composables/useWords';
import ActionButton from '@/components/ActionButton.vue';
import FilterField from '@/components/index/FilterField.vue';
import SaveBar from '@/components/settings/SaveBar.vue';
import SettingsHistory from '@/components/settings/SettingsHistory.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { useSettingsForm } from '@/composables/useSettingsForm';
import { success_msg } from '@/helpers';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const { w } = useWords();

const props = defineProps({
    values: Object,
    version: String,
    history: Array,
    slotSteps: Array,
    approvalWindows: Array,
    unansweredChoices: Array,
    typesWithApproval: Array,
    returningWindows: Array,
    crisisPauses: Array,
    followUpAfter: Array,
    alertLeads: Array,
    peoplePerNumber: Number,
    typesForNewPatients: Array,
    bookingUrl: String,
    onlineTypes: Array,
});

const { form, save } = useSettingsForm(props, '/settings/booking');

const copyLink = async () => {
    await navigator.clipboard.writeText(props.bookingUrl);
    success_msg('Booking link copied.');
};
/** 8 → "8 working hours (1 day)" */
const workingTime = (hours) => `${hours} working hours${hours % 8 === 0 ? ` (${hours / 8} ${hours === 8 ? 'day' : 'days'})` : ''}`;
/** The rule in one sentence, as the clinic sets it. */
const atOnceRule = computed(
    () =>
        `A patient who proved who they are (on a call, or online with a code to the phone on their chart) is booked at once when they were seen${form.returning_same_provider ? ' by the same provider' : ''} in the last ${form.returning_within_months} months, ` +
        `have fewer than ${form.auto_approve_upcoming_limit} visits ahead${form.crisis_pause_days ? `, and made no crisis call in ${form.crisis_pause_days} days` : ''}. Everyone else waits for you.`,
);
const show = (field, value) =>
    field === 'returning_same_provider'
        ? value ? 'yes' : 'no'
        : field === 'late_cancel_policy'
        ? (value ?? 'none')
        : field === 'unanswered_request'
          ? (props.unansweredChoices.find((c) => c.value === value)?.label ?? value)
          : value === 0 && field === 'late_cancel_hours'
            ? 'no policy'
            : value;
</script>

<template>
    <SettingsLayout title="Booking & cancellations" :description="w('When times can start, the link :people book with, how long :visit requests wait, and what counts as a late cancellation.')">
        <template #actions>
            <SettingsHistory :history="history" :format="show" @restore="(field, value) => (form[field] = value)" />
        </template>

        <SettingsSection
            title="Booking times"
            :description="w('Times start on this step, for staff, online booking and Pulse. Therapy practices often use 60 minutes (a 50-minute :visit on the hour); busy clinics 10 or 15.')"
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
            :description="w('Put this link on your website and in your email signature. :People see the :visit types marked “:People can book it online”, in the hours marked Online.')"
        >
            <div class="settings-link-row">
                <span class="settings-copy-field">{{ bookingUrl }}</span>
                <ActionButton action="copy" size="sm" @click="copyLink">Copy link</ActionButton>
                <a :href="bookingUrl" target="_blank" rel="noopener" class="plain-link"><i class="ti ti-external-link" aria-hidden="true"></i> Open</a>
            </div>
            <p v-if="onlineTypes.length" class="settings-hint">{{ w(':People can book:') }} {{ onlineTypes.join(', ') }}.</p>
            <p v-else class="settings-warning">
                <i class="ti ti-alert-triangle" aria-hidden="true"></i> {{ w('No :visit type can be booked online yet, so the page offers nothing.') }}
                <Link href="/settings/visit-types" class="plain-link">{{ w('Choose in :Visit types') }}</Link>
            </p>
            <p class="settings-hint">{{ w('Before booking, the page texts a code to the number the :person gives: whoever books holds that phone. A returning :person booking from the phone on their chart can then be booked at once, like a caller Pulse confirmed.') }}</p>
            <div class="form-grid">
                <FilterField label="Requests waiting at once, per person" for="bookingOnlineLimit" :error="form.errors.online_request_limit">
                    <input id="bookingOnlineLimit" v-model.number="form.online_request_limit" type="number" min="1" max="10" class="form-control" :class="{ 'is-invalid': form.errors.online_request_limit }" />
                </FilterField>
            </div>
            <p class="settings-hint">A family can share one phone: one number holds up to {{ form.online_request_limit * peoplePerNumber }} waiting requests in all.</p>
        </SettingsSection>

        <SettingsSection
            :title="w(':Visit requests')"
            :description="w(':Visit types can ask for approval before a booking by Pulse or online is confirmed (:Visit types → Who waits for approval). The :person is told it\'s a request, and gets a text with the answer.')"
            effect="Working hours: each location's office hours (Locations), closures skipped (Time off). A request made Friday evening waits from Monday morning. One whose visit starts sooner waits only until then."
        >
            <div class="form-grid">
                <FilterField label="A request waits up to" for="bookingWindow" :error="form.errors.approval_window_hours">
                    <select id="bookingWindow" v-model.number="form.approval_window_hours" class="form-select">
                        <option v-for="hours in approvalWindows" :key="hours" :value="hours">{{ workingTime(hours) }}</option>
                    </select>
                </FilterField>
                <FilterField label="If no one answers by then" for="bookingUnanswered" :error="form.errors.unanswered_request">
                    <select id="bookingUnanswered" v-model="form.unanswered_request" class="form-select">
                        <option v-for="choice in unansweredChoices" :key="choice.value" :value="choice.value">{{ choice.label }}</option>
                    </select>
                </FilterField>
            </div>
            <div class="form-grid">
                <FilterField label="Raise a request this long before it runs out" for="bookingAlertLead" :error="form.errors.request_alert_minutes">
                    <select id="bookingAlertLead" v-model.number="form.request_alert_minutes" class="form-select">
                        <option v-for="minutes in alertLeads" :key="minutes" :value="minutes">{{ minutes < 60 ? `${minutes} minutes` : minutes === 60 ? '1 hour' : `${minutes / 60} hours` }}</option>
                    </select>
                </FilterField>
                <FilterField label="And text this number (optional)" for="bookingAlertPhone" :error="form.errors.request_alert_phone">
                    <input id="bookingAlertPhone" v-model="form.request_alert_phone" type="tel" class="form-control" :class="{ 'is-invalid': form.errors.request_alert_phone }" placeholder="(555) 010-1234" autocomplete="off" />
                </FilterField>
            </div>
            <p class="settings-hint">Then it moves up in the inbox, and this number gets a text with how many (never names or times).</p>
            <p v-if="typesWithApproval.length" class="settings-hint">Waiting for approval: {{ typesWithApproval.join(', ') }}.</p>
            <p v-else class="settings-hint">{{ w('No :visit type asks for approval: every booking is confirmed at once.') }}</p>
        </SettingsSection>

        <SettingsSection
            title="Booked at once"
            :description="w('For :visit types set to “New :people only”: who counts as a returning :person that Pulse or the booking page can book without you. Online, the number confirmed with a code must be the one on their chart.')"
            effect="Each request shows these checks in the inbox: what passed, and what made it wait."
        >
            <div class="form-grid">
                <FilterField label="Seen within" for="bookingReturning" :error="form.errors.returning_within_months">
                    <select id="bookingReturning" v-model.number="form.returning_within_months" class="form-select">
                        <option v-for="months in returningWindows" :key="months" :value="months">{{ months }} months{{ months === 36 ? ' (US standard)' : '' }}</option>
                    </select>
                </FilterField>
                <FilterField :label="w('Fewer :visits ahead than')" for="bookingUpcoming" :error="form.errors.auto_approve_upcoming_limit">
                    <input id="bookingUpcoming" v-model.number="form.auto_approve_upcoming_limit" type="number" min="1" max="10" class="form-control" :class="{ 'is-invalid': form.errors.auto_approve_upcoming_limit }" />
                </FilterField>
                <FilterField label="After a crisis call, wait for you for" for="bookingCrisis" :error="form.errors.crisis_pause_days">
                    <select id="bookingCrisis" v-model.number="form.crisis_pause_days" class="form-select">
                        <option v-for="days in crisisPauses" :key="days" :value="days">{{ days ? `${days} days` : 'that call only' }}</option>
                    </select>
                </FilterField>
                <label class="form-check form-switch align-self-end">
                    <input v-model="form.returning_same_provider" class="form-check-input" type="checkbox" role="switch" />
                    <span class="form-check-label">Seen by the provider they're booking with</span>
                </label>
            </div>
            <p class="settings-hint">{{ atOnceRule }}</p>
            <p v-if="!typesForNewPatients.length" class="settings-hint">{{ w('No :visit type is set to “New :people only” yet (:Visit types).') }}</p>
        </SettingsSection>

        <SettingsSection
            title="Late cancellations"
            :description="w('Staff see the policy when a :person cancels late, and the :person sees it before they cancel by link or with Pulse.')"
            effect="0 hours turns the policy off."
        >
            <div class="form-grid">
                <FilterField :label="w('Late within (hours before the :visit)')" for="bookingLateHours" :error="form.errors.late_cancel_hours">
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

        <SettingsSection
            :title="w(':People to follow up')"
            :description="w('An active :person whose last :visit was this long ago, with nothing booked ahead, shows on their chart and in :People → Journey, so no one quietly drops off.')"
        >
            <div class="form-grid">
                <FilterField label="Follow up after" for="bookingFollowUp" :error="form.errors.follow_up_after_days">
                    <select id="bookingFollowUp" v-model.number="form.follow_up_after_days" class="form-select" :class="{ 'is-invalid': form.errors.follow_up_after_days }">
                        <option v-for="days in followUpAfter" :key="days" :value="days">{{ days ? `${days} days without ${w(':a_visit')} ahead` : 'Off' }}</option>
                    </select>
                </FilterField>
                <label class="form-check form-switch align-self-end">
                    <input v-model="form.follow_up_to_inbox" class="form-check-input" type="checkbox" role="switch" :disabled="!form.follow_up_after_days" />
                    <span class="form-check-label">Put them in the inbox each morning, to call or text</span>
                </label>
            </div>
            <p class="settings-hint">Someone the desk already tried waits a full {{ form.follow_up_after_days || '—' }} days before coming back.</p>
        </SettingsSection>

        <SaveBar :form="form" @save="save" />
    </SettingsLayout>
</template>
