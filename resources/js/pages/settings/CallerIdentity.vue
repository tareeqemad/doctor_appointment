<script setup>
import { useWords } from '@/composables/useWords';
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
    checks: Array,
});

const { form, save } = useSettingsForm(props, '/settings/caller-identity', { confirm_weaker: false });
const strength = (value) => props.checks.find((c) => c.value === value)?.strength ?? 0;
/** Asking callers less than before needs a yes: it lowers protection against impersonation. */
const isWeaker = computed(() => strength(form.identity_check) < strength(props.values.identity_check));
const label = (field, value) => (field === 'identity_check' ? (props.checks.find((c) => c.value === value)?.label ?? value) : value ? 'shown' : 'hidden');
</script>

<template>
    <SettingsLayout title="Caller identity" :description="w('How sure Pulse must be of a caller before it reads out or changes their :visits.')">
        <template #actions>
            <SettingsHistory :history="history" :format="label" @restore="(field, value) => (form[field] = value)" />
        </template>

        <SettingsSection
            title="Checking callers"
            description="Name and date of birth can be bought from a data breach, and a caller ID can be faked. A code texted to the phone on the chart proves the caller holds it."
            effect="Applies from the next call."
        >
            <div class="settings-choices" role="radiogroup" aria-label="Checking callers">
                <label v-for="c in checks" :key="c.value" class="settings-choice" :class="{ 'is-picked': form.identity_check === c.value }">
                    <input v-model="form.identity_check" type="radio" name="identity_check" :value="c.value" />
                    <span>
                        <b>{{ c.label }} <em v-if="c.recommended">Recommended</em></b>
                        <small>{{ c.description }}</small>
                    </span>
                </label>
            </div>
            <label v-if="isWeaker" class="settings-confirm">
                <input v-model="form.confirm_weaker" type="checkbox" class="form-check-input" />
                <span>{{ w('I understand Pulse will ask callers less than before, so someone with a :person\'s details could hear or change their :visits.') }}</span>
            </label>
            <p v-if="form.errors.confirm_weaker" class="settings-warning">{{ form.errors.confirm_weaker }}</p>
        </SettingsSection>

        <SettingsSection
            title="Names in the inbox"
            description="When Pulse hands over a caller it couldn't verify, the inbox can show the name they gave and the charts on their number, for the front desk to confirm."
        >
            <label class="form-check">
                <input v-model="form.show_caller_name" class="form-check-input" type="checkbox" />
                <span class="form-check-label">Show the name an unverified caller gives, and the charts on their number</span>
            </label>
            <p class="settings-hint">Off: the inbox shows their number only, and the front desk looks the chart up themselves.</p>
        </SettingsSection>

        <SaveBar :form="form" @save="save" />
    </SettingsLayout>
</template>
