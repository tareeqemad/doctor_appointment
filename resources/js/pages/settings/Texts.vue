<script setup>
import { useWords } from '@/composables/useWords';
import FilterField from '@/components/index/FilterField.vue';
import SaveBar from '@/components/settings/SaveBar.vue';
import SettingsHistory from '@/components/settings/SettingsHistory.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { useSettingsForm } from '@/composables/useSettingsForm';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const { w } = useWords();

const props = defineProps({
    values: Object,
    version: String,
    history: Array,
    clinic: String,
    suggestedReply: String,
    pulseNotReady: String,
    pulseNeedsRules: Boolean,
    keywords: Object,
    privacyLevels: Array,
    minorChoices: Array,
});

const { form, save } = useSettingsForm(props, '/settings/texts');
/** "21:00:00" → "9:00 PM" */
const clock = (time) => new Date(`2000-01-01T${time}`).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
const show = (field, value) => {
    if (field === 'reminder_hours') return value ? `${value} hours` : 'off';
    if (field === 'text_reply') return value || 'no reply';
    if (field === 'pulse_answers_texts') return value ? 'on' : 'off';
    if (field === 'message_privacy') return props.privacyLevels.find((l) => l.value === value)?.label ?? value;
    if (field === 'message_name') return value || clinic;
    if (field === 'teen_from_age') return `${value}`;
    if (field.startsWith('minor_messages')) return props.minorChoices.find((c) => c.value === value)?.label ?? value;
    return clock(value);
};
/** The examples come from the server with the saved name: shown with the name being typed. */
const savedName = props.values.message_name || props.clinic;
const named = (text) => `${form.message_name || props.clinic}${text.slice(savedName.length)}`;
const chosen = computed(() => props.privacyLevels.find((l) => l.value === form.message_privacy));
const example = computed(() => (chosen.value ? named(chosen.value.reminder) : ''));
</script>

<template>
    <SettingsLayout :title="w(':Person texts')" :description="w('What :people get by text, and when. Texts go only to a number the :person agreed to.')">
        <template #actions>
            <SettingsHistory :history="history" :format="show" @restore="(field, value) => (form[field] = value)" />
        </template>

        <SettingsSection
            title="What messages say"
            :description="w('Someone else may see a :person\'s texts and emails: on a lock screen, a shared phone, a family calendar. That they see you is theirs to tell. A :person can ask for another level on their chart.')"
            effect="Applies to every message from now on. The link always holds the details."
        >
            <div class="settings-choices" role="radiogroup" aria-label="What messages say">
                <label v-for="level in privacyLevels" :key="level.value" class="settings-choice" :class="{ 'is-picked': form.message_privacy === level.value }">
                    <input v-model="form.message_privacy" type="radio" name="messagePrivacy" :value="level.value" class="form-check-input" />
                    <span>
                        <b>{{ level.label }}</b>
                        <small>{{ level.description }}</small>
                        <span class="message-bubble mt-2">{{ named(level.booked) }}</span>
                    </span>
                </label>
            </div>
            <div class="form-grid mt-3">
                <FilterField label="Name messages start with" for="textsName" :error="form.errors.message_name">
                    <input id="textsName" v-model="form.message_name" class="form-control" maxlength="30" :placeholder="clinic" :class="{ 'is-invalid': form.errors.message_name }" />
                </FilterField>
            </div>
            <p class="settings-hint">A short, plain name (initials, say) keeps even the sender from telling much. Empty: {{ clinic }}.</p>
            <p class="settings-hint"><Link href="/settings/messages">Change what each message says</Link>: in your words, at every level.</p>
        </SettingsSection>

        <SettingsSection
            title="Reminders"
            :description="w('A text before each :visit with a link to confirm or cancel. :People also get a text when they are booked.')"
            effect="Applies to visits booked from now on. Reminders already scheduled keep their time."
        >
            <div class="form-grid">
                <FilterField :label="w('Hours before the :visit (0 = no reminders)')" for="textsReminder" :error="form.errors.reminder_hours">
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
                <figcaption>{{ w('What the :person gets') }}</figcaption>
                <p class="message-bubble">{{ example }}</p>
            </figure>
        </SettingsSection>

        <SettingsSection
            :title="w(':People under 18')"
            :description="w('Who gets the messages about a :person under 18: their guardian, both, or them alone. A teen may consent to their own care in some states. Each :person\'s chart can say otherwise.')"
            effect="Applies to every message from now on. Guardians get messages only once they agreed to them."
        >
            <div class="form-grid">
                <FilterField label="A child (under the teen age)" for="minorChild" :error="form.errors.minor_messages_child" class="is-wide">
                    <select id="minorChild" v-model="form.minor_messages_child" class="form-select">
                        <option v-for="choice in minorChoices" :key="choice.value" :value="choice.value">{{ choice.label }}</option>
                    </select>
                </FilterField>
                <FilterField label="A teen" for="minorTeen" :error="form.errors.minor_messages_teen" class="is-wide">
                    <select id="minorTeen" v-model="form.minor_messages_teen" class="form-select">
                        <option v-for="choice in minorChoices" :key="choice.value" :value="choice.value">{{ choice.label }}</option>
                    </select>
                </FilterField>
                <FilterField label="A teen from age" for="minorTeenAge" :error="form.errors.teen_from_age">
                    <input id="minorTeenAge" v-model.number="form.teen_from_age" type="number" min="10" max="17" class="form-control" :class="{ 'is-invalid': form.errors.teen_from_age }" />
                </FilterField>
            </div>
        </SettingsSection>

        <SettingsSection
            title="Texting hours"
            :description="w('When texts the clinic sends on its own go out: reminders, and answers to :visit requests no one answered in time. Outside these hours they wait for the next morning. Texts your team or Pulse send while talking to a :person go at once.')"
            effect="In each person's own time zone (from their address). 8 AM to 9 PM is the usual rule for automated texts in the US."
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

        <SettingsSection
            title="Pulse answers texts"
            :description="w('Pulse texts back with :people who text the clinic\'s number: it checks who they are, finds times, books and moves :visits, with the same rules as on a call. What it can\'t do, or when they ask for a person, goes to the inbox. A crisis goes to the on-call clinician at once.')"
            effect="Every conversation is kept: the inbox shows it on the call-back."
        >
            <label class="form-check form-switch">
                <input v-model="form.pulse_answers_texts" class="form-check-input" type="checkbox" role="switch" :disabled="!!pulseNotReady && !form.pulse_answers_texts" />
                <span class="form-check-label">{{ w('Pulse answers :people\' texts') }}</span>
            </label>
            <p v-if="form.errors.pulse_answers_texts" class="invalid-feedback d-block">{{ form.errors.pulse_answers_texts }}</p>
            <p v-if="pulseNotReady" class="settings-warning">
                <i class="ti ti-alert-triangle" aria-hidden="true"></i> {{ pulseNotReady }}
                <Link v-if="pulseNeedsRules" href="/settings/pulse-safety" class="plain-link">Pulse safety</Link>
            </p>
        </SettingsSection>

        <SettingsSection
            :title="w('When a :person texts')"
            :description="w('When Pulse isn\'t answering, a text to the clinic\'s number goes to the inbox as a call-back (added to the one already open for that :person or number), and is still read for a crisis. The first one gets this reply; so does a :person Pulse hands to a person.')"
            effect="Leave it empty to send no reply. Mental health clinics usually say the number isn't watched for emergencies."
        >
            <FilterField label="Reply" for="textsReply" :error="form.errors.text_reply">
                <textarea id="textsReply" v-model="form.text_reply" rows="3" maxlength="300" class="form-control" :class="{ 'is-invalid': form.errors.text_reply }"></textarea>
            </FilterField>
            <p v-if="form.text_reply !== suggestedReply" class="settings-hint">
                <button type="button" class="plain-link" @click="form.text_reply = suggestedReply">Use the suggested wording</button>
            </p>
            <figure v-if="form.text_reply" class="settings-sms">
                <figcaption>{{ w('What the :person gets') }}</figcaption>
                <p class="message-bubble">{{ clinic }}: {{ form.text_reply }}</p>
            </figure>
            <p class="settings-hint">
                {{ keywords.stop }}, {{ keywords.start }} and {{ keywords.help }} are answered for you, as US rules require: {{ keywords.stop }} ends texts to that number (recorded on every chart it's on), {{ keywords.start }} brings them back, {{ keywords.help }} says how to reach you.
            </p>
        </SettingsSection>

        <SaveBar :form="form" @save="save" />
    </SettingsLayout>
</template>
