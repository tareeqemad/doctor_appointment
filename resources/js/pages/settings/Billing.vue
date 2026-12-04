<!-- Settings → Billing: what every superbill prints, how video sessions are billed, and monthly superbills. -->
<script setup>
import { useWords } from '@/composables/useWords';
import FilterField from '@/components/index/FilterField.vue';
import SaveBar from '@/components/settings/SaveBar.vue';
import SettingsHistory from '@/components/settings/SettingsHistory.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { useSettingsForm } from '@/composables/useSettingsForm';
import { ordinal } from '@/helpers';

const { w } = useWords();

const props = defineProps({
    values: Object,
    version: String,
    history: Array,
    payTo: Array,
    states: Array,
    locationAddress: String,
    places: Array,
    shareChoices: Array,
});

const { form, save } = useSettingsForm(props, '/settings/billing');

// days of the month: 29 and 30 would skip February, so the month's end is "the last day"
const days = [{ value: 0, label: 'Off' }, ...Array.from({ length: 28 }, (_, i) => ({ value: i + 1, label: `The ${ordinal(i + 1)}` })), { value: 31, label: 'The last day' }];

const show = (field, value) => {
    if (field === 'superbill_pay_to') return props.payTo.find((p) => p.value === value)?.label ?? value;
    if (field === 'superbill_signature') return value ? 'on' : 'off';
    if (field === 'telehealth_place_of_service') return props.places.find((p) => p.value === value)?.label ?? value;
    if (field === 'superbill_monthly_day') return days.find((d) => d.value === value)?.label ?? value;
    if (field === 'superbill_share_after_hours') return props.shareChoices.find((c) => c.value === value)?.label ?? `${value} hours`;
    return value ?? 'empty';
};
</script>

<template>
    <SettingsLayout title="Superbills" :description="w('What every superbill prints, how :visits by video are billed, and monthly superbills for :people who get one.')">
        <template #actions>
            <SettingsHistory :history="history" :format="show" @restore="(field, value) => (form[field] = value)" />
        </template>

        <SettingsSection title="On every superbill" description="The clinic's name, NPI and tax id come from Clinic profile; each provider's NPI and license from Providers.">
            <div class="form-grid">
                <FilterField label="Billing address" for="billingLine1" :error="form.errors.billing_address_line1" class="is-wide">
                    <input
                        id="billingLine1"
                        v-model="form.billing_address_line1"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.billing_address_line1 }"
                        maxlength="200"
                        :placeholder="locationAddress ? `Empty: ${locationAddress}` : 'Street address'"
                        autocomplete="off"
                    />
                </FilterField>
                <template v-if="form.billing_address_line1">
                    <FilterField label="Suite, unit (optional)" for="billingLine2" :error="form.errors.billing_address_line2" class="is-wide">
                        <input id="billingLine2" v-model="form.billing_address_line2" class="form-control" maxlength="200" autocomplete="off" />
                    </FilterField>
                    <FilterField label="City" for="billingCity" :error="form.errors.billing_city">
                        <input id="billingCity" v-model="form.billing_city" class="form-control" :class="{ 'is-invalid': form.errors.billing_city }" maxlength="100" />
                    </FilterField>
                    <FilterField label="State" for="billingState" :error="form.errors.billing_state">
                        <select id="billingState" v-model="form.billing_state" class="form-select" :class="{ 'is-invalid': form.errors.billing_state }">
                            <option :value="null" disabled>Choose…</option>
                            <option v-for="state in states" :key="state.value" :value="state.value">{{ state.label }}</option>
                        </select>
                    </FilterField>
                    <FilterField label="ZIP" for="billingZip" :error="form.errors.billing_postal_code">
                        <input id="billingZip" v-model="form.billing_postal_code" class="form-control" :class="{ 'is-invalid': form.errors.billing_postal_code }" inputmode="numeric" maxlength="10" />
                    </FilterField>
                </template>
                <FilterField label="Billing email" for="billingEmail" :error="form.errors.billing_email">
                    <input id="billingEmail" v-model="form.billing_email" type="email" class="form-control" :class="{ 'is-invalid': form.errors.billing_email }" maxlength="255" placeholder="Empty: not printed" />
                </FilterField>
                <FilterField label="Make payments to" for="billingPayTo" :error="form.errors.superbill_pay_to">
                    <select id="billingPayTo" v-model="form.superbill_pay_to" class="form-select">
                        <option v-for="option in payTo" :key="option.value" :value="option.value">{{ option.label }}</option>
                    </select>
                </FilterField>
                <FilterField label="A line at the bottom (optional)" for="billingFooter" :error="form.errors.superbill_footer" class="is-wide">
                    <input id="billingFooter" v-model="form.superbill_footer" class="form-control" :class="{ 'is-invalid': form.errors.superbill_footer }" maxlength="300" placeholder="Payment is due at the time of service." />
                </FilterField>
            </div>
            <label class="form-check form-switch mt-2">
                <input v-model="form.superbill_signature" class="form-check-input" type="checkbox" role="switch" />
                <span class="form-check-label">Signed by the provider (their name and the date it was issued)</span>
            </label>
            <p class="settings-hint">
                {{ form.superbill_pay_to === 'none' ? w('Not printed: the insurer pays the :person, who already paid you.') : 'Insurers that pay out of network send the money to whoever is printed here.' }}
            </p>
        </SettingsSection>

        <SettingsSection
            :title="w(':Visits by video')"
            description="The place of service code a video session is billed with. Sessions in an office are always 11; each line can still be changed before a superbill is issued."
        >
            <div class="form-grid">
                <FilterField label="Billed as" for="billingPlace" :error="form.errors.telehealth_place_of_service">
                    <select id="billingPlace" v-model="form.telehealth_place_of_service" class="form-select">
                        <option v-for="place in places" :key="place.value" :value="place.value">{{ place.label }}</option>
                    </select>
                </FilterField>
            </div>
            <p class="settings-hint">Video sessions also carry modifier 95, which most insurers ask for.</p>
        </SettingsSection>

        <SettingsSection
            title="Monthly superbills"
            :description="w('For :people marked “Monthly superbill” on their chart: one superbill for the month before, made on this day, with every :visit held, coded and not on a superbill yet.')"
        >
            <div class="form-grid">
                <FilterField label="Made on" for="billingDay" :error="form.errors.superbill_monthly_day">
                    <select id="billingDay" v-model.number="form.superbill_monthly_day" class="form-select">
                        <option v-for="day in days" :key="day.value" :value="day.value">{{ day.label }}</option>
                    </select>
                </FilterField>
                <FilterField v-if="form.superbill_monthly_day" :label="w('In the :person\'s portal')" for="billingShare" :error="form.errors.superbill_share_after_hours">
                    <select id="billingShare" v-model="form.superbill_share_after_hours" class="form-select">
                        <option v-for="choice in shareChoices" :key="choice.value" :value="choice.value">{{ choice.label }}</option>
                    </select>
                </FilterField>
            </div>
            <p v-if="form.superbill_monthly_day" class="settings-hint">
                {{ w('A :person with something missing (a diagnosis, their address) gets none that month: issue theirs from the chart once it is fixed.') }}
            </p>
        </SettingsSection>

        <SaveBar :form="form" @save="save" />
    </SettingsLayout>
</template>
