<!--
    How to reach a client and what they agreed to: their numbers (and whether texts reach them), their
    emails (only to an address they agreed to, after hearing what they are), what their messages say,
    how they found the clinic, and their consents. Each changed from here by whoever may edit the chart.
-->
<script setup>
import ActionButton from '@/components/ActionButton.vue';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import FilterField from '@/components/index/FilterField.vue';
import { focus_first_error } from '@/autofocus';
import { useWords } from '@/composables/useWords';
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const { w, peoplePath } = useWords();

const props = defineProps({
    patient: { type: Object, required: true },
    phones: { type: Array, required: true },
    consents: { type: Array, required: true },
    mergedFrom: { type: Array, required: true },
    canEdit: Boolean,
    emailConsent: Object,
    privacyLevels: Array,
    referralSources: Array,
});

const options = { preserveScroll: true, onError: () => focus_first_error() };
const url = (path) => peoplePath(`/${props.patient.ulid}/${path}`);

// ── Emails: only to an address the client agreed to, after hearing what they are ──
const recordingEmail = ref(false);
const emailForm = useForm({ email: '', agreed: false, instead_of_texts: false });
function recordEmailConsent(email) {
    emailForm.defaults({ email, agreed: false, instead_of_texts: !props.emailConsent.takes_texts }).reset();
    emailForm.clearErrors();
    recordingEmail.value = true;
}
const saveEmailConsent = () => emailForm.post(url('email-consent'), { ...options, onSuccess: () => (recordingEmail.value = false) });
const stopEmails = () => confirm(`Stop the clinic's emails to ${props.patient.name}?`) && router.delete(url('email-consent'), { preserveScroll: true });

// ── What their messages say: as they asked, else the clinic's way ──
const editingPrivacy = ref(false);
const privacyForm = useForm({ message_privacy: '' });
function editPrivacy() {
    privacyForm.defaults({ message_privacy: props.patient.message_privacy ?? '' }).reset();
    editingPrivacy.value = true;
}
const savePrivacy = () => privacyForm.patch(url('message-privacy'), { preserveScroll: true, onSuccess: () => (editingPrivacy.value = false) });

// ── How they found the clinic (Clients → Journey counts it) ──
const editingReferral = ref(false);
const referral = useForm({ referral_source: '', referral_note: '' });
function editReferral() {
    referral.defaults({ referral_source: props.patient.referral_source ?? '', referral_note: props.patient.referral_note ?? '' }).reset();
    referral.clearErrors();
    editingReferral.value = true;
}
const saveReferral = () => referral.patch(url('referral'), { ...options, onSuccess: () => (editingReferral.value = false) });
</script>

<template>
    <Card title="Contact">
        <dl class="chart-facts">
            <template v-for="phone in phones" :key="phone.number">
                <dt>{{ phone.type }}{{ phone.is_primary && phones.length > 1 ? ' · main' : '' }}</dt>
                <dd>
                    <a :href="`tel:${phone.number}`" class="plain-link">{{ phone.number }}</a>
                    <small class="d-block" :class="phone.texts_blocked ? 'chart-texts-no' : 'text-muted'">{{ phone.texts }}</small>
                </dd>
            </template>

            <template v-for="email in patient.emails" :key="email.email">
                <dt>Email</dt>
                <dd>
                    <span class="chart-wrap">{{ email.email }}</span>
                    <small class="d-block text-muted">
                        {{ email.takes_email ? (patient.prefers_email ? 'Messages come here' : 'Takes emails') : 'No emails' }}
                        <button v-if="emailConsent && !email.takes_email" type="button" class="chart-edit" @click="recordEmailConsent(email.email)">They agreed</button>
                        <button v-else-if="emailConsent" type="button" class="chart-edit" @click="stopEmails">Stop emails</button>
                    </small>
                </dd>
            </template>
            <template v-if="!patient.emails.length">
                <dt>Email</dt>
                <dd>
                    <span class="text-muted">None</span>
                    <button v-if="emailConsent" type="button" class="chart-edit" @click="recordEmailConsent('')">Add, with their agreement</button>
                </dd>
            </template>

            <template v-for="guardian in patient.guardians" :key="guardian.name">
                <dt>Guardian</dt>
                <dd>
                    {{ guardian.name }}<small class="text-muted"> · {{ guardian.relationship }}</small>
                    <a v-if="guardian.phone" :href="`tel:${guardian.phone}`" class="plain-link d-block">{{ guardian.phone }}</a>
                    <span v-if="guardian.email" class="chart-wrap d-block">{{ guardian.email }}</span>
                    <small class="d-block text-muted">{{ guardian.reached_by ? `Takes the clinic's ${guardian.reached_by}` : 'Agreed to no texts or emails' }}</small>
                </dd>
            </template>
            <template v-if="patient.minor_messages">
                <dt>Messages go to</dt>
                <dd>{{ patient.minor_messages }}</dd>
            </template>
            <template v-if="patient.address">
                <dt>Home</dt>
                <dd>{{ patient.address }}</dd>
            </template>
            <template v-if="patient.emergency">
                <dt>In an emergency</dt>
                <dd>
                    {{ patient.emergency.name }}<small class="text-muted"> · {{ patient.emergency.relationship }}</small>
                    <a v-if="patient.emergency.phone" :href="`tel:${patient.emergency.phone}`" class="plain-link d-block">{{ patient.emergency.phone }}</a>
                </dd>
            </template>
            <template v-if="patient.language">
                <dt>Language</dt>
                <dd>{{ patient.language }}</dd>
            </template>

            <dt>Messages say</dt>
            <dd>
                {{ patient.message_privacy_label }}
                <button v-if="privacyLevels" type="button" class="chart-edit" @click="editPrivacy">Change</button>
            </dd>

            <dt>Agreed to</dt>
            <dd>
                <ul v-if="consents.length" class="chart-consents">
                    <li v-for="consent in consents" :key="consent.what" :class="{ 'is-no': !consent.granted }">
                        <i class="ti" :class="consent.granted ? 'ti-circle-check' : 'ti-circle-x'" aria-hidden="true"></i>
                        <span>{{ consent.what }}<small> · {{ consent.granted ? '' : 'declined · ' }}{{ consent.how }}, {{ consent.when }}</small></span>
                    </li>
                </ul>
                <span v-else class="text-muted">Nothing recorded</span>
            </dd>

            <dt>Found you via</dt>
            <dd>
                <span :class="{ 'text-muted': !patient.referral }">{{ patient.referral ?? 'Not recorded' }}</span>
                <small v-if="patient.referral_note" class="text-muted"> · {{ patient.referral_note }}</small>
                <button v-if="canEdit" type="button" class="chart-edit" @click="editReferral">{{ patient.referral ? 'Change' : 'Add' }}</button>
            </dd>

            <dt>Chart since</dt>
            <dd>{{ patient.since }}</dd>
        </dl>
        <p v-if="mergedFrom.length" class="chart-more">
            <i class="ti ti-git-merge" aria-hidden="true"></i>
            Merged into this chart: {{ mergedFrom.map((m) => `${m.mrn} (${m.when})`).join(', ') }}
        </p>
    </Card>

    <Modal v-model="recordingEmail" :title="`Emails to ${patient.name}`">
        <form id="emailConsentForm" class="form-grid" novalidate @submit.prevent="saveEmailConsent">
            <FilterField label="Email" for="consentEmail" :error="emailForm.errors.email" class="is-wide">
                <input id="consentEmail" v-model="emailForm.email" v-autofocus type="email" class="form-control" :class="{ 'is-invalid': emailForm.errors.email }" maxlength="254" />
            </FilterField>
            <p class="form-note is-wide"><i class="ti ti-info-circle" aria-hidden="true"></i> Read or show them this first: “{{ emailConsent?.disclosure }}”</p>
            <label class="form-check is-wide">
                <input v-model="emailForm.agreed" class="form-check-input" type="checkbox" :class="{ 'is-invalid': emailForm.errors.agreed }" />
                <span class="form-check-label">They heard it and agreed to the clinic's emails</span>
            </label>
            <p v-if="emailForm.errors.agreed" class="invalid-feedback d-block is-wide">{{ emailForm.errors.agreed }}</p>
            <label v-if="emailConsent?.takes_texts" class="form-check is-wide">
                <input v-model="emailForm.instead_of_texts" class="form-check-input" type="checkbox" />
                <span class="form-check-label">Email them instead of texting</span>
            </label>
        </form>
        <template #footer>
            <ActionButton action="cancel" @click="recordingEmail = false" />
            <ActionButton action="save" type="submit" form="emailConsentForm" :disabled="emailForm.processing || !emailForm.agreed">Record</ActionButton>
        </template>
    </Modal>

    <Modal v-model="editingPrivacy" :title="`What ${patient.name}'s messages say`">
        <form id="privacyForm" novalidate @submit.prevent="savePrivacy">
            <p class="form-note"><i class="ti ti-lock" aria-hidden="true"></i> {{ w('A :person may ask for more, or less: someone else may read their texts, emails or calendar. Their link always has the details.') }}</p>
            <div class="settings-choices" role="radiogroup" aria-label="What their messages say">
                <label class="settings-choice" :class="{ 'is-picked': privacyForm.message_privacy === '' }">
                    <input v-model="privacyForm.message_privacy" type="radio" name="privacy" value="" class="form-check-input" />
                    <span><b>The clinic's way</b><small>As set in Settings → Client texts.</small></span>
                </label>
                <label v-for="level in privacyLevels" :key="level.value" class="settings-choice" :class="{ 'is-picked': privacyForm.message_privacy === level.value }">
                    <input v-model="privacyForm.message_privacy" type="radio" name="privacy" :value="level.value" class="form-check-input" />
                    <span><b>{{ level.label }}</b><small>{{ level.description }}</small></span>
                </label>
            </div>
        </form>
        <template #footer>
            <ActionButton action="cancel" @click="editingPrivacy = false" />
            <ActionButton action="save" type="submit" form="privacyForm" :disabled="privacyForm.processing || !privacyForm.isDirty" />
        </template>
    </Modal>

    <Modal v-model="editingReferral" title="How they found you">
        <form id="referralForm" class="form-grid" novalidate @submit.prevent="saveReferral">
            <FilterField label="Found you via" for="referralSource" :error="referral.errors.referral_source">
                <select id="referralSource" v-model="referral.referral_source" v-autofocus class="form-select" :class="{ 'is-invalid': referral.errors.referral_source }">
                    <option value="">Not recorded</option>
                    <option v-for="source in referralSources" :key="source.value" :value="source.value">{{ source.label }}</option>
                </select>
            </FilterField>
            <FilterField label="Who referred them (optional)" for="referralNote" :error="referral.errors.referral_note">
                <input id="referralNote" v-model="referral.referral_note" class="form-control" :class="{ 'is-invalid': referral.errors.referral_note }" maxlength="200" placeholder="e.g. Dr. Lee, their PCP" />
            </FilterField>
            <p class="form-note is-wide">The list of sources is yours to change in Settings → Lookup lists.</p>
        </form>
        <template #footer>
            <ActionButton action="cancel" @click="editingReferral = false" />
            <ActionButton action="save" type="submit" form="referralForm" :disabled="referral.processing || !referral.isDirty" />
        </template>
    </Modal>
</template>
