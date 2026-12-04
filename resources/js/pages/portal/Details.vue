<!--
  A client's own details, saved straight to their chart: who they are, how to reach them (and which
  numbers take texts, after reading what they are), their home address, someone to call in an emergency,
  and whether the clinic may email them.
-->
<script setup>
import { focus_first_error } from '@/autofocus';
import DateInput from '@/components/DateInput.vue';
import AuthSubmit from '@/components/auth/AuthSubmit.vue';
import PortalShell from '@/components/portal/PortalShell.vue';
import { Link, useForm } from '@inertiajs/vue3';
import { computed, nextTick } from 'vue';

const props = defineProps({
    clinic: String,
    /** no date of birth yet: they were invited with only a name and an email */
    is_first_time: Boolean,
    /** the address the clinic invited (the emails switch is for it) */
    email: String,
    values: Object,
    sexes: Array,
    genderIdentities: Array,
    languages: Array,
    phoneTypes: Array,
    relationships: Array,
    states: Array,
    pronouns: Array,
    textsDisclosure: String,
    emailDisclosure: String,
});

const blankPhone = () => ({ number: '', type: 'mobile', texts: false });
const form = useForm({
    ...props.values,
    // "unknown" is the chart's stand-in until they say: they choose it themselves
    sex_at_birth: props.is_first_time && props.values.sex_at_birth === 'unknown' ? '' : props.values.sex_at_birth,
    phones: props.values.phones.length ? props.values.phones : [blankPhone()],
});

const addPhone = () => form.phones.push(blankPhone());
function removePhone(index) {
    form.phones.splice(index, 1);
    if (form.main >= form.phones.length) form.main = 0;
}
const asksTexts = computed(() => form.phones.some((phone) => phone.texts));
const error = (key) => form.errors[key];

const state = computed(() => (form.processing ? 'loading' : form.hasErrors ? 'error' : 'idle'));
/** A long form, often on a phone: after a refusal it stays where it was, and the first field to fix comes into view. */
function showFirstError() {
    focus_first_error();
    nextTick(() => document.querySelector('.portal-form [aria-invalid="true"]')?.closest('.login-field')?.scrollIntoView({ block: 'center', behavior: 'smooth' }));
}
const save = () => form.put('/portal/details', { preserveScroll: 'errors', onError: showFirstError });
</script>

<template>
    <PortalShell title="Your details" :clinic="clinic" signed-in>
        <Link href="/portal" class="login-link portal-back"><i class="ti ti-arrow-left" aria-hidden="true" /> Back to your portal</Link>
        <h1>Your details</h1>
        <p class="login-sub">{{ is_first_time ? `${clinic} needs these before your first session.` : 'Saved straight to your file at the clinic.' }} Fields marked optional can wait.</p>

        <form class="portal-form" novalidate @submit.prevent="save">
            <!-- who they are -->
            <fieldset class="portal-fieldset">
                <legend class="portal-section-title">About you</legend>
                <div class="booking-pair">
                    <label class="login-field" :class="{ 'has-error': error('first_name') }">
                        <span>Legal first name</span>
                        <div class="login-input"><input :aria-invalid="Boolean(error('first_name'))" v-model="form.first_name" name="first_name" autocomplete="given-name" maxlength="100" required /></div>
                        <small v-if="error('first_name')" class="booking-hint is-error portal-field-error">{{ error('first_name') }}</small>
                    </label>
                    <label class="login-field" :class="{ 'has-error': error('last_name') }">
                        <span>Legal last name</span>
                        <div class="login-input"><input :aria-invalid="Boolean(error('last_name'))" v-model="form.last_name" name="last_name" autocomplete="family-name" maxlength="100" required /></div>
                        <small v-if="error('last_name')" class="booking-hint is-error portal-field-error">{{ error('last_name') }}</small>
                    </label>
                </div>

                <div class="booking-pair">
                    <label class="login-field">
                        <span>Middle name <small>(optional)</small></span>
                        <div class="login-input"><input v-model="form.middle_name" name="middle_name" autocomplete="additional-name" maxlength="100" /></div>
                    </label>
                    <label class="login-field">
                        <span>Name you go by <small>(optional)</small></span>
                        <div class="login-input"><input v-model="form.preferred_name" name="preferred_name" autocomplete="nickname" maxlength="100" /></div>
                    </label>
                </div>

                <div class="booking-pair">
                    <label class="login-field" :class="{ 'has-error': error('date_of_birth') }">
                        <span>Date of birth</span>
                        <div class="login-input booking-date"><DateInput :aria-invalid="Boolean(error('date_of_birth'))" v-model="form.date_of_birth" name="date_of_birth" max-date="today" /></div>
                        <small v-if="error('date_of_birth')" class="booking-hint is-error portal-field-error">{{ error('date_of_birth') }}</small>
                    </label>
                    <label class="login-field">
                        <span>Pronouns <small>(optional)</small></span>
                        <div class="login-input">
                            <input v-model="form.pronouns" name="pronouns" list="portalPronouns" maxlength="40" />
                            <datalist id="portalPronouns"><option v-for="pronoun in pronouns" :key="pronoun" :value="pronoun" /></datalist>
                        </div>
                    </label>
                </div>

                <div class="booking-pair">
                    <label class="login-field" :class="{ 'has-error': error('sex_at_birth') }">
                        <span>Sex assigned at birth</span>
                        <div class="login-input">
                            <select :aria-invalid="Boolean(error('sex_at_birth'))" v-model="form.sex_at_birth" name="sex_at_birth" required>
                                <option value="" disabled>Choose…</option>
                                <option v-for="sex in sexes" :key="sex.value" :value="sex.value">{{ sex.value === 'unknown' ? 'Prefer not to say' : sex.label }}</option>
                            </select>
                        </div>
                        <small v-if="error('sex_at_birth')" class="booking-hint is-error portal-field-error">{{ error('sex_at_birth') }}</small>
                    </label>
                    <label class="login-field">
                        <span>Gender identity <small>(optional)</small></span>
                        <div class="login-input">
                            <select v-model="form.gender_identity" name="gender_identity">
                                <option value="">Prefer not to say</option>
                                <option v-for="gender in genderIdentities" :key="gender.value" :value="gender.value">{{ gender.label }}</option>
                            </select>
                        </div>
                    </label>
                </div>

                <label class="login-field" :class="{ 'has-error': error('preferred_language') }">
                    <span>Language you’d like to use</span>
                    <div class="login-input">
                        <i class="ti ti-language" />
                        <select :aria-invalid="Boolean(error('preferred_language'))" v-model="form.preferred_language" name="preferred_language" required>
                            <option v-for="language in languages" :key="language.value" :value="language.value">{{ language.label }}</option>
                        </select>
                    </div>
                </label>
            </fieldset>

            <!-- how to reach them -->
            <fieldset class="portal-fieldset">
                <legend class="portal-section-title">How to reach you</legend>
                <div v-for="(phone, index) in form.phones" :key="index" class="portal-phone">
                    <div class="portal-phone-row">
                        <label class="login-field" :class="{ 'has-error': error(`phones.${index}.number`) }">
                            <span>{{ form.phones.length > 1 ? `Phone ${index + 1}` : 'Phone' }}</span>
                            <div class="login-input">
                                <i class="ti ti-phone" />
                                <input :aria-invalid="Boolean(error(`phones.${index}.number`))" v-model="phone.number" :name="`phones[${index}][number]`" type="tel" inputmode="tel" autocomplete="tel-national" placeholder="(555) 010-1234" required />
                            </div>
                            <small v-if="error(`phones.${index}.number`)" class="booking-hint is-error portal-field-error">{{ error(`phones.${index}.number`) }}</small>
                        </label>
                        <label class="login-field portal-phone-type">
                            <span>Type</span>
                            <div class="login-input">
                                <select v-model="phone.type" :name="`phones[${index}][type]`" :aria-label="`Phone ${index + 1} type`">
                                    <option v-for="type in phoneTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                                </select>
                            </div>
                        </label>
                        <button v-if="form.phones.length > 1" type="button" class="portal-remove" :aria-label="`Remove phone ${index + 1}`" :title="`Remove phone ${index + 1}`" @click="removePhone(index)">
                            <i class="ti ti-x" aria-hidden="true" />
                        </button>
                    </div>
                    <div class="portal-phone-options">
                        <label class="login-switch">
                            <input v-model="phone.texts" type="checkbox" />
                            <span class="login-switch-track" />
                            <span>Texts OK</span>
                        </label>
                        <label v-if="form.phones.length > 1" class="portal-main">
                            <input v-model="form.main" type="radio" name="main" :value="index" />
                            <span>Main number</span>
                        </label>
                    </div>
                    <p v-if="error(`phones.${index}.texts`)" class="booking-hint is-error">{{ error(`phones.${index}.texts`) }}</p>
                </div>
                <p v-if="error('phones')" class="booking-hint is-error">{{ error('phones') }}</p>
                <button v-if="form.phones.length < 4" type="button" class="login-link login-text-button portal-add" @click="addPhone"><i class="ti ti-plus" aria-hidden="true" /> Another number</button>
                <p v-if="asksTexts" class="portal-note"><i class="ti ti-info-circle" aria-hidden="true" /> {{ textsDisclosure }}</p>

                <label v-if="email" class="login-switch booking-consent">
                    <input v-model="form.emails" type="checkbox" name="emails" />
                    <span class="login-switch-track" />
                    <span>
                        Emails to <b>{{ email }}</b> are OK
                        <small class="portal-switch-note">{{ emailDisclosure }}</small>
                    </span>
                </label>
            </fieldset>

            <!-- home address -->
            <fieldset class="portal-fieldset">
                <legend class="portal-section-title">Home address</legend>
                <label class="login-field" :class="{ 'has-error': error('address.line1') }">
                    <span>Street address</span>
                    <div class="login-input"><i class="ti ti-home" /><input :aria-invalid="Boolean(error('address.line1'))" v-model="form.address.line1" name="address_line1" autocomplete="address-line1" maxlength="200" required /></div>
                </label>
                <p v-if="error('address.line1')" class="booking-hint is-error">{{ error('address.line1') }}</p>
                <label class="login-field">
                    <span>Apartment, suite <small>(optional)</small></span>
                    <div class="login-input"><input v-model="form.address.line2" name="address_line2" autocomplete="address-line2" maxlength="200" /></div>
                </label>
                <label class="login-field" :class="{ 'has-error': error('address.city') }">
                    <span>City</span>
                    <div class="login-input"><input :aria-invalid="Boolean(error('address.city'))" v-model="form.address.city" name="address_city" autocomplete="address-level2" maxlength="100" required /></div>
                    <small v-if="error('address.city')" class="booking-hint is-error portal-field-error">{{ error('address.city') }}</small>
                </label>
                <div class="booking-pair">
                    <label class="login-field" :class="{ 'has-error': error('address.state') }">
                        <span>State</span>
                        <div class="login-input">
                            <select :aria-invalid="Boolean(error('address.state'))" v-model="form.address.state" name="address_state" autocomplete="address-level1" required>
                                <option value="" disabled>Choose…</option>
                                <option v-for="usState in states" :key="usState.value" :value="usState.value">{{ usState.label }}</option>
                            </select>
                        </div>
                        <small v-if="error('address.state')" class="booking-hint is-error portal-field-error">{{ error('address.state') }}</small>
                    </label>
                    <label class="login-field" :class="{ 'has-error': error('address.postal_code') }">
                        <span>ZIP code</span>
                        <div class="login-input"><input :aria-invalid="Boolean(error('address.postal_code'))" v-model="form.address.postal_code" name="address_postal_code" inputmode="numeric" autocomplete="postal-code" maxlength="10" required /></div>
                        <small v-if="error('address.postal_code')" class="booking-hint is-error portal-field-error">{{ error('address.postal_code') }}</small>
                    </label>
                </div>
            </fieldset>

            <!-- emergency contact -->
            <fieldset class="portal-fieldset">
                <legend class="portal-section-title">Emergency contact <small>(optional)</small></legend>
                <p class="booking-hint">Someone the clinic may call if it can’t reach you in an emergency.</p>
                <div class="booking-pair">
                    <label class="login-field" :class="{ 'has-error': error('emergency.name') }">
                        <span>Their name</span>
                        <div class="login-input"><input :aria-invalid="Boolean(error('emergency.name'))" v-model="form.emergency.name" name="emergency_name" autocomplete="off" maxlength="150" /></div>
                        <small v-if="error('emergency.name')" class="booking-hint is-error portal-field-error">{{ error('emergency.name') }}</small>
                    </label>
                    <label class="login-field" :class="{ 'has-error': error('emergency.relationship') }">
                        <span>Relationship</span>
                        <div class="login-input">
                            <select :aria-invalid="Boolean(error('emergency.relationship'))" v-model="form.emergency.relationship" name="emergency_relationship">
                                <option value="">Choose…</option>
                                <option v-for="relationship in relationships" :key="relationship.value" :value="relationship.value">{{ relationship.label }}</option>
                            </select>
                        </div>
                        <small v-if="error('emergency.relationship')" class="booking-hint is-error portal-field-error">{{ error('emergency.relationship') }}</small>
                    </label>
                </div>
                <label class="login-field" :class="{ 'has-error': error('emergency.phone') }">
                    <span>Their phone</span>
                    <div class="login-input"><i class="ti ti-phone" /><input :aria-invalid="Boolean(error('emergency.phone'))" v-model="form.emergency.phone" name="emergency_phone" type="tel" inputmode="tel" autocomplete="off" placeholder="(555) 010-1234" /></div>
                    <small v-if="error('emergency.phone')" class="booking-hint is-error portal-field-error">{{ error('emergency.phone') }}</small>
                </label>
            </fieldset>

            <AuthSubmit :state="state" :labels="{ idle: 'Save my details', loading: 'Saving', error: 'Fix and save' }" />
        </form>
    </PortalShell>
</template>
