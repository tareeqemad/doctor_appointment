<script setup>
import AuthSubmit from '@/components/auth/AuthSubmit.vue';
import CrisisLine from '@/components/CrisisLine.vue';
import GuestShell from '@/components/auth/GuestShell.vue';
import PulseBuddy from '@/components/auth/PulseBuddy.vue';
import DateInput from '@/components/DateInput.vue';
import SignaturePad from '@/components/SignaturePad.vue';
import { focus_first_error } from '@/autofocus';
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    token: String,
    clinic: String,
    form: Object,
    today: String,
    /** a client under 18: who signs, they or their guardian for them */
    minor: Object,
    /** where its links and buttons go ({ back, save, submit }): the client portal's; else the forms link's (token) */
    urls: Object,
});

/** Every question starts with what they saved before (a list for "any of several"). */
const answers = Object.fromEntries(props.form.fields.filter((f) => f.type !== 'text').map((f) => [f.key, props.form.answers[f.key] ?? (f.type === 'choices' ? [] : '')]));
const sheet = useForm({ answers, signed_name: '', signature: '', agree: false, ...(props.minor ? { signed_as: '' } : {}) });

const questions = computed(() => props.form.fields.filter((f) => f.type !== 'text'));
const answered = computed(() => questions.value.filter((f) => (Array.isArray(sheet.answers[f.key]) ? sheet.answers[f.key].length : sheet.answers[f.key])).length);
const errorOf = (field) => sheet.errors[`answers.${field.key}`];

const base = `/f/${props.token}/${props.form.ulid}`;
const to = props.urls ?? { back: `/f/${props.token}`, save: `${base}/save`, submit: `${base}/submit` };
const saveForLater = () => sheet.transform((d) => ({ answers: d.answers })).post(to.save, { preserveScroll: true });
const send = () => sheet.transform((d) => d).post(to.submit, { preserveScroll: true, onError: () => focus_first_error() });
</script>

<template>
    <GuestShell :title="`${form.name} · ${clinic}`">
        <template #art>
            <div class="booking-art">
                <PulseBuddy :mood="answered === questions.length ? 'happy' : 'looking'" :message="questions.length ? `${answered} of ${questions.length} answered` : 'Read it, then sign below.'" />
            </div>
        </template>

        <Link :href="to.back" class="login-link booking-back"><i class="ti ti-arrow-left" aria-hidden="true"></i> {{ urls ? 'Back to your portal' : 'Your forms' }}</Link>
        <h1>{{ form.name }}</h1>
        <p class="login-sub">Your answers go only to {{ clinic }}.</p>
        <CrisisLine v-if="form.is_measure" class="forms-crisis" note="Your clinic doesn't read your answers the moment you send them." />

        <form class="forms-fill" novalidate @submit.prevent="send">
            <template v-for="field in form.fields" :key="field.key">
                <div v-if="field.type === 'text'" class="forms-read">{{ field.label }}</div>

                <fieldset v-else class="forms-question" :class="{ 'is-invalid': errorOf(field) }" @input="sheet.clearErrors(`answers.${field.key}`)" @change="sheet.clearErrors(`answers.${field.key}`)">
                    <legend :id="`q-${field.key}`">
                        {{ field.label }}<span v-if="field.required" class="forms-required" aria-label="required"> *</span>
                    </legend>
                    <small v-if="field.help" class="forms-help">{{ field.help }}</small>

                    <div v-if="field.type === 'short'" class="login-input">
                        <input v-model="sheet.answers[field.key]" :aria-labelledby="`q-${field.key}`" maxlength="500" />
                    </div>
                    <textarea v-else-if="field.type === 'long'" v-model="sheet.answers[field.key]" class="forms-long" :aria-labelledby="`q-${field.key}`" rows="4" maxlength="10000"></textarea>
                    <div v-else-if="field.type === 'date'" class="login-input booking-date">
                        <DateInput v-model="sheet.answers[field.key]" :max-date="today" placeholder="MM/DD/YYYY" />
                    </div>
                    <div v-else class="forms-options" :role="field.type === 'choices' ? 'group' : 'radiogroup'" :aria-labelledby="`q-${field.key}`">
                        <label v-for="option in field.type === 'yes_no' ? ['yes', 'no'] : field.options" :key="option" class="forms-option">
                            <input v-if="field.type === 'choices'" v-model="sheet.answers[field.key]" type="checkbox" :value="option" />
                            <input v-else v-model="sheet.answers[field.key]" type="radio" :name="field.key" :value="option" />
                            <span>{{ field.type === 'yes_no' ? (option === 'yes' ? 'Yes' : 'No') : option }}</span>
                        </label>
                    </div>
                    <p v-if="errorOf(field)" class="booking-hint is-error">{{ errorOf(field) }}</p>
                </fieldset>
            </template>

            <fieldset v-if="form.needs_signature" class="forms-question forms-sign" @input="sheet.clearErrors('signed_name')" @change="sheet.clearErrors('agree')">
                <legend>Sign</legend>
                <div v-if="minor" class="forms-options" role="radiogroup" aria-label="Who is signing">
                    <label class="forms-option">
                        <input v-model="sheet.signed_as" type="radio" name="signedAs" value="guardian" @change="sheet.clearErrors('signed_as')" />
                        <span>I'm {{ minor.name }}'s parent or guardian, signing for them</span>
                    </label>
                    <label class="forms-option">
                        <input v-model="sheet.signed_as" type="radio" name="signedAs" value="client" @change="sheet.clearErrors('signed_as')" />
                        <span>I'm {{ minor.name }}</span>
                    </label>
                </div>
                <p v-if="sheet.errors.signed_as" class="booking-hint is-error">{{ sheet.errors.signed_as }}</p>
                <label class="login-field">
                    <span>Your full name</span>
                    <div class="login-input"><input v-model="sheet.signed_name" autocomplete="name" maxlength="200" /></div>
                </label>
                <p v-if="sheet.errors.signed_name" class="booking-hint is-error">{{ sheet.errors.signed_name }}</p>
                <SignaturePad v-model="sheet.signature" :invalid="Boolean(sheet.errors.signature)" @update:model-value="sheet.clearErrors('signature')" />
                <p v-if="sheet.errors.signature" class="booking-hint is-error">{{ sheet.errors.signature }}</p>
                <label class="forms-option forms-agree">
                    <input v-model="sheet.agree" type="checkbox" />
                    <span>I agree to sign electronically. My typed name and signature here are my signature on this form.</span>
                </label>
                <p v-if="sheet.errors.agree" class="booking-hint is-error">{{ sheet.errors.agree }}</p>
            </fieldset>

            <AuthSubmit :state="sheet.processing ? 'loading' : 'idle'" :labels="{ idle: form.needs_signature ? 'Sign and send' : 'Send', loading: 'Sending' }" />
            <button type="button" class="login-link login-text-button mt-3" :disabled="sheet.processing" @click="saveForLater">Save and finish later</button>
        </form>
    </GuestShell>
</template>
