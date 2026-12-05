<script setup>
import { focus_first_error } from '@/autofocus';
import AuthSubmit from '@/components/auth/AuthSubmit.vue';
import GuestShell from '@/components/auth/GuestShell.vue';
import PulseBuddy from '@/components/auth/PulseBuddy.vue';
import DateInput from '@/components/DateInput.vue';
import ProgressSteps from '@/components/ProgressSteps.vue';
import { danger_msg, get_data } from '@/helpers';
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    clinic: Object,
    locations: Array,
    types: Array,
    states: Object,
    referralSources: { type: Array, default: () => [] },
    relationships: { type: Array, default: () => [] },
    adultAge: { type: Number, default: 18 },
});

const DAYS_SHOWN = 14;

const form = useForm({
    type: props.types[0]?.value ?? '',
    visit_mode: props.types[0]?.modes[0].value ?? 'in_person',
    location: props.locations[0]?.value ?? '',
    provider: '',
    starts_at: '',
    first_name: '',
    last_name: '',
    date_of_birth: '',
    phone: '',
    email: '',
    state: '',
    patient_note: '',
    sms_consent: true,
    referral_source: '',
    guardian_name: '',
    guardian_relationship: props.relationships.some((r) => r.value === 'parent') ? 'parent' : '',
    website: '',
});

/** Under 18 on the date of birth given: their parent or guardian books, and the phone and email are theirs. */
const forMinor = computed(() => {
    const [y, m, d] = (form.date_of_birth || '').split('-').map(Number);
    if (!y || !m || !d) return false;
    const today = new Date();
    const age = today.getFullYear() - y - (today.getMonth() + 1 < m || (today.getMonth() + 1 === m && today.getDate() < d) ? 1 : 0);
    return age < props.adultAge;
});

const step = ref(1);
const type = computed(() => props.types.find((t) => t.value === form.type));
const location = computed(() => props.locations.find((l) => l.value === form.location));

/** The next two weeks (or the type's booking window), from the location's today; dates are plain YYYY-MM-DD. */
const days = computed(() => {
    if (!location.value) return [];
    const [y, m, d] = location.value.today.split('-').map(Number);
    return Array.from({ length: Math.min(DAYS_SHOWN, type.value?.max_days_ahead ?? DAYS_SHOWN) }, (_, i) => {
        const date = new Date(Date.UTC(y, m - 1, d + i));
        const format = (options) => new Intl.DateTimeFormat('en-US', { timeZone: 'UTC', ...options }).format(date);
        return { value: date.toISOString().slice(0, 10), weekday: format({ weekday: 'short' }), day: format({ day: 'numeric' }), month: format({ month: 'short' }) };
    });
});
const day = ref(null);
const slots = ref(null);
const picked = ref(null);

async function loadSlots() {
    slots.value = null;
    picked.value = null;
    form.starts_at = '';
    if (!day.value) return;
    slots.value = await get_data(`/book/${props.clinic.ulid}/slots`, { type: form.type, location: form.location, date: day.value }, { loading: false });
}
watch(day, loadSlots);
watch(
    () => [form.type, form.location],
    () => {
        if (!type.value.modes.some((m) => m.value === form.visit_mode)) form.visit_mode = type.value.modes[0].value;
        day.value = null;
        slots.value = null;
    },
);

function pick(slot) {
    picked.value = slot;
    form.starts_at = slot.starts_at;
    form.provider = slot.provider;
    step.value = 3;
}

const mood = computed(() => {
    if (form.processing) return 'thinking';
    if (form.hasErrors) return 'sad';
    return step.value === 3 ? 'happy' : 'looking';
});
const message = computed(() => {
    if (form.processing) return 'Booking it for you…';
    if (codeSentTo.value) return `I texted a code to your phone ${codeSentTo.value}. Type it in and I'll book it.`;
    if (form.hasErrors) return "Let's fix that together.";
    if (step.value === 2) return slots.value?.length === 0 ? 'Nothing open that day. Try the next one?' : 'Pick a day, then a time that suits you.';
    if (step.value === 3) return 'Almost done. Just a few details.';
    return `Hi! I can book your visit with ${props.clinic.name}.`;
});

/** Enter or the button: step 1 moves on to the times, step 3 confirms the number (once) and books. */
const submit = () => (step.value === 1 ? (step.value = 2) : step.value === 3 && (provenPhone.value === form.phone ? book() : codeSentTo.value ? checkCode() : sendCode()));

// ── The number: a code texted to it, typed back, before anything is booked ──
const code = ref('');
const codeSentTo = ref(null); // "ending in 0142" once a code is on its way
const provenPhone = ref(null); // the number confirmed in this visit to the page
const codeError = ref('');
const codeBusy = ref(false);
async function sendCode() {
    codeBusy.value = true;
    codeError.value = '';
    try {
        codeSentTo.value = (await get_data(`/book/${props.clinic.ulid}/code`, { phone: form.phone }, { loading: false })).sent_to;
        code.value = '';
    } catch (error) {
        form.setError('phone', error.errors?.phone?.[0] ?? error.message);
        codeError.value = error.errors?.code?.[0] ?? '';
    } finally {
        codeBusy.value = false;
    }
}
async function checkCode() {
    codeBusy.value = true;
    codeError.value = '';
    try {
        await get_data(`/book/${props.clinic.ulid}/code/check`, { phone: form.phone, code: code.value }, { loading: false });
        provenPhone.value = form.phone;
        codeSentTo.value = null;
        book();
    } catch (error) {
        codeError.value = error.errors?.code?.[0] ?? error.message;
    } finally {
        codeBusy.value = false;
    }
}
// a different number needs its own code
watch(
    () => form.phone,
    () => ((codeSentTo.value = null), (codeError.value = '')),
);

const book = () =>
    form.post(`/book/${props.clinic.ulid}`, {
        onError: (errors) => {
            danger_msg(Object.values(errors)[0]);
            if (errors.starts_at) {
                step.value = 2;
                loadSlots();
            } else focus_first_error();
        },
    });
</script>

<template>
    <GuestShell :title="`Book a visit · ${clinic.name}`">
        <template #art>
            <div class="booking-art">
                <PulseBuddy :mood="mood" :message="message" />
                <aside class="booking-crisis" role="note">
                    <i class="ti ti-heart-handshake" aria-hidden="true" />
                    <p>
                        <b>In crisis or thinking about suicide?</b> Call or text <a href="tel:988">988</a> any time, or call <a href="tel:911">911</a>. This page is not for
                        emergencies.
                    </p>
                </aside>
            </div>
        </template>

        <form novalidate @submit.prevent="submit">
            <h1>Book a visit</h1>
            <p class="login-sub">{{ clinic.name }}</p>

            <ProgressSteps :steps="['Visit', 'Time', 'Your details']" :current="step - 1" label="Booking steps" class="booking-progress" />

            <p v-if="!types.length" class="booking-empty">Online booking isn't open yet. Please call the clinic.</p>

            <!-- 1. Which visit -->
            <section v-else-if="step === 1" class="booking-section">
                <div class="booking-choices" role="radiogroup" aria-label="Visit">
                    <label v-for="t in types" :key="t.value" class="booking-choice" :class="{ 'is-picked': form.type === t.value }">
                        <input v-model="form.type" type="radio" name="type" :value="t.value" />
                        <b>{{ t.label }}</b>
                        <small>{{ t.minutes }} minutes</small>
                    </label>
                </div>
                <label v-if="type?.modes.length > 1" class="login-field">
                    <span>How would you like to meet?</span>
                    <div class="login-input">
                        <i class="ti ti-video" />
                        <select v-model="form.visit_mode" name="visit_mode">
                            <option v-for="mode in type.modes" :key="mode.value" :value="mode.value">{{ mode.label }}</option>
                        </select>
                    </div>
                </label>
                <label v-if="locations.length > 1 && form.visit_mode === 'in_person'" class="login-field">
                    <span>Where</span>
                    <div class="login-input">
                        <i class="ti ti-map-pin" />
                        <select v-model="form.location" name="location">
                            <option v-for="l in locations" :key="l.value" :value="l.value">{{ l.label }}{{ l.address ? ` · ${l.address}` : '' }}</option>
                        </select>
                    </div>
                </label>
                <AuthSubmit state="idle" :labels="{ idle: 'Choose a time' }" />
            </section>

            <!-- 2. When -->
            <section v-else-if="step === 2" class="booking-section">
                <div class="booking-days" role="radiogroup" aria-label="Day">
                    <label v-for="d in days" :key="d.value" class="booking-day" :class="{ 'is-picked': day === d.value }">
                        <input v-model="day" type="radio" name="day" :value="d.value" />
                        <small>{{ d.weekday }}</small>
                        <b>{{ d.day }}</b>
                        <small>{{ d.month }}</small>
                    </label>
                </div>
                <p v-if="!day" class="booking-hint">Choose a day to see open times.</p>
                <p v-else-if="slots === null" class="booking-hint">Looking for open times…</p>
                <p v-else-if="!slots.length" class="booking-hint">No open time that day.</p>
                <div v-else class="booking-times" role="radiogroup" aria-label="Time">
                    <label v-for="slot in slots" :key="`${slot.provider}${slot.starts_at}`" class="booking-time" :class="{ 'is-picked': picked === slot }">
                        <input type="radio" name="time" :checked="picked === slot" @change="pick(slot)" />
                        <b>{{ slot.time }}</b>
                        <small>{{ slot.provider_name }}</small>
                    </label>
                </div>
                <button type="button" class="login-link login-text-button booking-back" @click="step = 1"><i class="ti ti-arrow-left" /> Back</button>
            </section>

            <!-- 3. Who -->
            <section v-else class="booking-section">
                <p class="booking-summary">
                    <i class="ti ti-calendar-event" aria-hidden="true" />
                    <span>
                        <b>{{ type.label }}</b> · {{ days.find((d) => d.value === day)?.weekday }} {{ days.find((d) => d.value === day)?.month }}
                        {{ days.find((d) => d.value === day)?.day }}, {{ picked?.time }} with {{ picked?.provider_name }}
                    </span>
                    <button type="button" class="login-link login-text-button" @click="step = 2">Change</button>
                </p>

                <div class="booking-pair">
                    <label class="login-field" :class="{ 'has-error': form.errors.first_name }">
                        <span>First name</span>
                        <div class="login-input"><input v-model="form.first_name" v-autofocus name="first_name" autocomplete="given-name" required /></div>
                    </label>
                    <label class="login-field" :class="{ 'has-error': form.errors.last_name }">
                        <span>Last name</span>
                        <div class="login-input"><input v-model="form.last_name" name="last_name" autocomplete="family-name" required /></div>
                    </label>
                </div>
                <label class="login-field" :class="{ 'has-error': form.errors.date_of_birth }">
                    <span>Date of birth</span>
                    <div class="login-input booking-date"><DateInput v-model="form.date_of_birth" max-date="today" /></div>
                </label>
                <template v-if="forMinor">
                    <p class="booking-hint">They're under {{ adultAge }}, so a parent or guardian books for them. The phone and email below are yours.</p>
                    <div class="booking-pair">
                        <label class="login-field" :class="{ 'has-error': form.errors.guardian_name }">
                            <span>Your name</span>
                            <div class="login-input"><input v-model="form.guardian_name" name="guardian_name" autocomplete="name" required /></div>
                        </label>
                        <label class="login-field" :class="{ 'has-error': form.errors.guardian_relationship }">
                            <span>You are their</span>
                            <div class="login-input">
                                <select v-model="form.guardian_relationship" name="guardian_relationship" required>
                                    <option value="">Choose…</option>
                                    <option v-for="relationship in relationships" :key="relationship.value" :value="relationship.value">{{ relationship.label }}</option>
                                </select>
                            </div>
                        </label>
                    </div>
                </template>
                <label class="login-field" :class="{ 'has-error': form.errors.phone }">
                    <span>{{ forMinor ? 'Your mobile phone' : 'Mobile phone' }}</span>
                    <div class="login-input">
                        <i class="ti ti-device-mobile" />
                        <input v-model="form.phone" name="phone" type="tel" autocomplete="tel-national" placeholder="(555) 010-1234" required />
                    </div>
                </label>
                <label class="login-field" :class="{ 'has-error': form.errors.email }">
                    <span>{{ forMinor ? 'Your email (optional)' : 'Email (optional)' }}</span>
                    <div class="login-input">
                        <i class="ti ti-mail" />
                        <input v-model="form.email" name="email" type="email" autocomplete="email" />
                    </div>
                </label>
                <label class="login-field" :class="{ 'has-error': form.errors.state }">
                    <span>{{ forMinor ? 'State they live in' : 'State you live in' }}{{ form.visit_mode === 'telehealth' ? '' : ' (optional)' }}</span>
                    <div class="login-input">
                        <i class="ti ti-map" />
                        <select v-model="form.state" name="state">
                            <option value="">Choose…</option>
                            <option v-for="(name, code) in states" :key="code" :value="code">{{ name }}</option>
                        </select>
                    </div>
                </label>
                <label v-if="referralSources.length" class="login-field">
                    <span>How did you hear about us? (optional)</span>
                    <div class="login-input">
                        <i class="ti ti-compass" />
                        <select v-model="form.referral_source" name="referral_source">
                            <option value="">Choose…</option>
                            <option v-for="source in referralSources" :key="source.value" :value="source.value">{{ source.label }}</option>
                        </select>
                    </div>
                </label>
                <label class="login-field">
                    <span>Anything you'd like us to know? (optional)</span>
                    <div class="login-input"><textarea v-model="form.patient_note" name="patient_note" rows="2" maxlength="500" /></div>
                </label>
                <input v-model="form.website" class="booking-trap" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" />

                <label class="login-switch booking-consent">
                    <input v-model="form.sms_consent" type="checkbox" />
                    <span class="login-switch-track" />
                    <span>Text me about {{ forMinor ? 'their' : 'this' }} visit (confirmation and reminders). Message and data rates may apply; reply STOP to opt out.</span>
                </label>

                <div v-if="codeSentTo" class="booking-code" role="group" aria-label="Confirm your number">
                    <label class="login-field" :class="{ 'has-error': codeError }">
                        <span>Code we texted to your phone {{ codeSentTo }}</span>
                        <div class="login-input">
                            <i class="ti ti-message-2" />
                            <input v-model="code" v-autofocus name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required />
                        </div>
                    </label>
                    <p v-if="codeError" class="booking-hint is-error">{{ codeError }}</p>
                    <button type="button" class="login-link login-text-button" :disabled="codeBusy" @click="sendCode">Send a new code</button>
                </div>
                <p v-else-if="provenPhone !== form.phone" class="booking-hint">We'll text a code to this number to confirm it's yours, then book.</p>

                <AuthSubmit
                    :state="form.processing || codeBusy ? 'loading' : form.hasErrors || codeError ? 'error' : 'idle'"
                    :labels="{ idle: codeSentTo ? 'Confirm and book' : provenPhone === form.phone ? 'Book my visit' : 'Text me a code', loading: codeBusy ? 'Checking' : 'Booking' }"
                />
            </section>
        </form>
    </GuestShell>
</template>
