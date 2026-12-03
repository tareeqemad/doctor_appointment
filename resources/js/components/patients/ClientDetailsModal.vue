<!--
    A client's details: a new client (with a look, as they're typed, for a chart they may already have),
    or changes to one. Who they are, their numbers (the main one, and which agreed to texts after hearing
    what they are), their home address and emergency contact; a new client's email too.

    <ClientDetailsModal v-model="editing" :form="clientForm" :client-ulid="patient.ulid" />   (edit)
    <ClientDetailsModal v-model="adding" :form="clientForm" />                                  (new)
-->
<script setup>
import ActionButton from '@/components/ActionButton.vue';
import DateInput from '@/components/DateInput.vue';
import Modal from '@/components/Modal.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import FilterField from '@/components/index/FilterField.vue';
import { focus_first_error } from '@/autofocus';
import { useWords } from '@/composables/useWords';
import { get_data } from '@/helpers';
import { Link, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const { w } = useWords();

const open = defineModel({ type: Boolean, default: false });
const props = defineProps({
    /** values (an existing client's) and the lists the fields offer (ClientForm) */
    form: { type: Object, required: true },
    clientUlid: String,
});

const isNew = computed(() => !props.clientUlid);
const blankPhone = () => ({ number: '', type: 'mobile', texts: false });
const details = useForm(
    props.form.values ?? {
        first_name: '',
        middle_name: '',
        last_name: '',
        preferred_name: '',
        pronouns: '',
        date_of_birth: '',
        sex_at_birth: '',
        gender_identity: '',
        preferred_language: 'en',
        provider: props.form.providers.length === 1 ? props.form.providers[0].value : '',
        phones: [blankPhone()],
        main: 0,
        address: { line1: '', line2: '', city: '', state: '', postal_code: '' },
        emergency: { name: '', relationship: '', phone: '' },
        email: '',
        email_agreed: false,
        confirm_new: false,
    },
);

const addPhone = () => details.phones.push(blankPhone());
function removePhone(index) {
    details.phones.splice(index, 1);
    if (details.main >= details.phones.length) details.main = 0;
}
/** The numbers that agreed to texts already: the wording is read to a number agreeing now. */
const digits = (number) => String(number ?? '').replace(/\D/g, '').slice(-10);
const agreedBefore = new Set((props.form.values?.phones ?? []).filter((phone) => phone.texts).map((phone) => digits(phone.number)));
const asksTexts = computed(() => details.phones.some((phone) => phone.texts && !agreedBefore.has(digits(phone.number))));

// ── a new client: the charts they may already have, looked up as name, birth date and numbers are typed ──
const matches = ref([]);
let pending = null;
let timer = null;
function lookUp() {
    clearTimeout(timer);
    if (!isNew.value || !details.last_name.trim() || !details.date_of_birth) {
        matches.value = [];
        return;
    }
    timer = setTimeout(async () => {
        pending?.abort();
        pending = new AbortController();
        try {
            matches.value = await get_data('/patients/matches', { last_name: details.last_name, date_of_birth: details.date_of_birth, phones: details.phones.map((p) => p.number) }, { loading: false, signal: pending.signal });
        } catch {
            // called off, or the toast said it
        }
    }, 400);
}
watch(() => [details.last_name, details.date_of_birth, details.phones.map((p) => p.number).join()], lookUp);
onBeforeUnmount(() => {
    clearTimeout(timer);
    pending?.abort();
});

const options = { preserveScroll: true, onSuccess: () => (open.value = false), onError: () => focus_first_error() };
function save() {
    if (isNew.value) {
        // the charts were shown (here, or by the server's own look): creating now says it's someone else
        details.transform((data) => ({ ...data, confirm_new: matches.value.length > 0 || Boolean(details.errors.confirm_new) })).post('/patients', options);
    } else {
        details.put(`/patients/${props.clientUlid}`, options);
    }
}
const saveLabel = computed(() => (isNew.value ? (matches.value.length || details.errors.confirm_new ? 'Create a new chart anyway' : 'Create the chart') : 'Save'));
</script>

<template>
    <Modal v-model="open" :title="isNew ? w('New :person') : 'Edit details'" size="lg" :unsaved="details.isDirty && !details.processing">
        <form id="clientDetailsForm" class="form-grid client-form" novalidate @submit.prevent="save">
            <div v-if="details.errors.version" class="notice tone-danger is-wide" role="alert">
                <p>{{ details.errors.version }}</p>
            </div>
            <h3 class="form-section-title">Who they are</h3>
            <FilterField label="First name" for="clientFirst" :error="details.errors.first_name">
                <input id="clientFirst" v-model="details.first_name" v-autofocus class="form-control" :class="{ 'is-invalid': details.errors.first_name }" maxlength="100" autocomplete="off" />
            </FilterField>
            <FilterField label="Last name" for="clientLast" :error="details.errors.last_name">
                <input id="clientLast" v-model="details.last_name" class="form-control" :class="{ 'is-invalid': details.errors.last_name }" maxlength="100" autocomplete="off" />
            </FilterField>
            <FilterField label="Goes by (optional)" for="clientPreferred" :error="details.errors.preferred_name">
                <input id="clientPreferred" v-model="details.preferred_name" class="form-control" maxlength="100" autocomplete="off" />
            </FilterField>
            <FilterField label="Pronouns (optional)" for="clientPronouns" :error="details.errors.pronouns">
                <input id="clientPronouns" v-model="details.pronouns" class="form-control" list="clientPronounList" maxlength="40" autocomplete="off" />
                <datalist id="clientPronounList">
                    <option v-for="pronoun in form.pronouns" :key="pronoun" :value="pronoun" />
                </datalist>
            </FilterField>
            <FilterField label="Date of birth" for="clientDob" :error="details.errors.date_of_birth">
                <DateInput id="clientDob" v-model="details.date_of_birth" max-date="today" :class="{ 'is-invalid': details.errors.date_of_birth }" />
            </FilterField>
            <FilterField label="Sex at birth" for="clientSex" :error="details.errors.sex_at_birth">
                <select id="clientSex" v-model="details.sex_at_birth" class="form-select" :class="{ 'is-invalid': details.errors.sex_at_birth }">
                    <option value="" disabled>Choose</option>
                    <option v-for="sex in form.sexes" :key="sex.value" :value="sex.value">{{ sex.label }}</option>
                </select>
            </FilterField>
            <FilterField label="Gender identity (optional)" for="clientGender" :error="details.errors.gender_identity">
                <select id="clientGender" v-model="details.gender_identity" class="form-select">
                    <option value="">Not recorded</option>
                    <option v-for="gender in form.genderIdentities" :key="gender.value" :value="gender.value">{{ gender.label }}</option>
                </select>
            </FilterField>
            <FilterField label="Language" for="clientLanguage" :error="details.errors.preferred_language">
                <select id="clientLanguage" v-model="details.preferred_language" class="form-select">
                    <option v-for="language in form.languages" :key="language.value" :value="language.value">{{ language.label }}</option>
                </select>
            </FilterField>
            <FilterField label="Provider" for="clientProvider" :error="details.errors.provider" class="is-wide">
                <select id="clientProvider" v-model="details.provider" class="form-select">
                    <option value="">None yet</option>
                    <option v-for="provider in form.providers" :key="provider.value" :value="provider.value">{{ provider.label }}</option>
                </select>
            </FilterField>

            <div v-if="isNew && (matches.length || details.errors.confirm_new)" class="notice tone-warning is-wide" role="alert">
                <p><b>{{ w('They may already have a chart.') }}</b> Open it instead, or create a new one if it's someone else.</p>
                <p v-if="!matches.length">{{ details.errors.confirm_new }}</p>
                <ul v-else class="client-matches">
                    <li v-for="match in matches" :key="match.ulid">
                        <Link :href="`/patients/${match.ulid}`" class="plain-link">{{ match.name }}</Link>
                        <small>born {{ match.born }}</small>
                        <StatusBadge :status="match.status" />
                    </li>
                </ul>
            </div>

            <h3 class="form-section-title">How to reach them</h3>
            <div class="is-wide client-phones" role="group" aria-label="Phone numbers">
                <div v-for="(phone, index) in details.phones" :key="index" class="client-phone">
                    <input :id="`clientPhone${index}`" v-model="phone.number" class="form-control" :class="{ 'is-invalid': details.errors[`phones.${index}.number`] }" inputmode="tel" autocomplete="off" placeholder="(801) 555-0123" :aria-label="`Phone ${index + 1}`" />
                    <select v-model="phone.type" class="form-select" :aria-label="`Phone ${index + 1} type`">
                        <option v-for="type in form.phoneTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                    </select>
                    <label v-if="details.phones.length > 1" class="form-check" title="The number to call first">
                        <input v-model="details.main" type="radio" name="clientMainPhone" :value="index" class="form-check-input" />
                        <span class="form-check-label">Main</span>
                    </label>
                    <label class="form-check">
                        <input v-model="phone.texts" type="checkbox" class="form-check-input" />
                        <span class="form-check-label">Agreed to texts</span>
                    </label>
                    <ActionButton v-if="details.phones.length > 1" action="delete" size="sm" icon-only subtle :label="`Remove phone ${index + 1}`" @click="removePhone(index)" />
                    <small v-if="details.errors[`phones.${index}.number`] || details.errors[`phones.${index}.texts`]" class="invalid-feedback d-block client-phone-error">
                        {{ details.errors[`phones.${index}.number`] ?? details.errors[`phones.${index}.texts`] }}
                    </small>
                </div>
                <small v-if="details.errors.phones" class="invalid-feedback d-block">{{ details.errors.phones }}</small>
                <button v-if="details.phones.length < 4" type="button" class="plain-link client-add" @click="addPhone"><i class="ti ti-plus" aria-hidden="true"></i> Another number</button>
                <small v-if="!isNew" class="form-note">Agreeing to texts goes with the number: a number changed here takes no texts until they agree for it.</small>
            </div>
            <p v-if="asksTexts" class="form-note is-wide"><i class="ti ti-info-circle" aria-hidden="true"></i> Before they agree to texts, read or show them this: “{{ form.textsDisclosure }}”</p>

            <template v-if="isNew">
                <FilterField label="Email (optional)" for="clientEmail" :error="details.errors.email" class="is-wide">
                    <input id="clientEmail" v-model="details.email" type="email" class="form-control" :class="{ 'is-invalid': details.errors.email }" maxlength="254" autocomplete="off" />
                </FilterField>
                <label v-if="details.email" class="form-check is-wide">
                    <input v-model="details.email_agreed" type="checkbox" class="form-check-input" />
                    <span class="form-check-label">
                        They agreed to the clinic's emails
                        <small class="d-block text-muted">Read or show them this first: “{{ form.emailDisclosure }}”</small>
                    </span>
                </label>
            </template>

            <h3 class="form-section-title">Home address (optional)</h3>
            <FilterField label="Street" for="clientLine1" :error="details.errors['address.line1']" class="is-wide">
                <input id="clientLine1" v-model="details.address.line1" class="form-control" maxlength="200" autocomplete="off" />
            </FilterField>
            <FilterField label="Apartment, suite (optional)" for="clientLine2" :error="details.errors['address.line2']" class="is-wide">
                <input id="clientLine2" v-model="details.address.line2" class="form-control" maxlength="200" autocomplete="off" />
            </FilterField>
            <FilterField label="City" for="clientCity" :error="details.errors['address.city']">
                <input id="clientCity" v-model="details.address.city" class="form-control" maxlength="100" autocomplete="off" />
            </FilterField>
            <div class="client-state-zip">
                <FilterField label="State" for="clientState" :error="details.errors['address.state']">
                    <select id="clientState" v-model="details.address.state" class="form-select">
                        <option value=""></option>
                        <option v-for="state in form.states" :key="state.value" :value="state.value">{{ state.value }}</option>
                    </select>
                </FilterField>
                <FilterField label="ZIP" for="clientZip" :error="details.errors['address.postal_code']">
                    <input id="clientZip" v-model="details.address.postal_code" class="form-control" :class="{ 'is-invalid': details.errors['address.postal_code'] }" inputmode="numeric" maxlength="10" autocomplete="off" />
                </FilterField>
            </div>

            <h3 class="form-section-title">Emergency contact (optional)</h3>
            <FilterField label="Name" for="clientEmergencyName" :error="details.errors['emergency.name']">
                <input id="clientEmergencyName" v-model="details.emergency.name" class="form-control" :class="{ 'is-invalid': details.errors['emergency.name'] }" maxlength="150" autocomplete="off" />
            </FilterField>
            <FilterField label="Relationship" for="clientEmergencyRelation" :error="details.errors['emergency.relationship']">
                <select id="clientEmergencyRelation" v-model="details.emergency.relationship" class="form-select" :class="{ 'is-invalid': details.errors['emergency.relationship'] }">
                    <option value=""></option>
                    <option v-for="relationship in form.relationships" :key="relationship.value" :value="relationship.value">{{ relationship.label }}</option>
                </select>
            </FilterField>
            <FilterField label="Their phone" for="clientEmergencyPhone" :error="details.errors['emergency.phone']">
                <input id="clientEmergencyPhone" v-model="details.emergency.phone" class="form-control" :class="{ 'is-invalid': details.errors['emergency.phone'] }" inputmode="tel" autocomplete="off" />
            </FilterField>

        </form>
        <template #footer>
            <ActionButton action="cancel" @click="open = false" />
            <ActionButton :action="isNew ? 'add' : 'save'" type="submit" form="clientDetailsForm" :disabled="details.processing">{{ saveLabel }}</ActionButton>
        </template>
    </Modal>
</template>
