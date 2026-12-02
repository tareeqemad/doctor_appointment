<script setup>
import { useWords } from '@/composables/useWords';
import { focus_first_error } from '@/autofocus';
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import EndCareModal from '@/components/EndCareModal.vue';
import Modal from '@/components/Modal.vue';
import SeenTogether from '@/components/SeenTogether.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import FilterField from '@/components/index/FilterField.vue';
import { money } from '@/helpers';
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const { w, showMrn } = useWords();

const props = defineProps({
    patient: Object,
    phones: Array,
    upcoming: Array,
    past: Array,
    visitCounts: Object,
    glance: Object,
    texts: Array,
    emailConsent: Object,
    privacyLevels: Array,
    tasks: Array,
    consents: Array,
    mergedFrom: Array,
    referralSources: Array,
    endedCareReasons: Array,
    endedCare: Object,
    canEdit: Boolean,
    canBook: Boolean,
    notes: Array,
    groups: Array,
    groupKinds: Array,
    forms: Array,
    formTemplates: Array,
    canReadForms: Boolean,
    payments: Object,
});

// ── Payments: their card on file in the clinic's own Stripe ──
const charging = ref(false);
const chargeForm = useForm({ amount: '', session: '' });
function startCharge() {
    chargeForm.defaults({ amount: '', session: props.payments.sessions.find((s) => !s.is_paid)?.ulid ?? '' }).reset();
    chargeForm.clearErrors();
    charging.value = true;
}
const charge = () =>
    chargeForm.post(`/patients/${props.patient.ulid}/payments`, { preserveScroll: true, onSuccess: () => (charging.value = false), onError: () => focus_first_error() });
const chargeLabel = computed(() => (Number(chargeForm.amount) > 0 ? `Charge ${money(Math.round(Number(chargeForm.amount) * 100))}` : 'Charge'));

// ── Care ending, or coming back ──
const endingCare = ref(false);
const resumeCare = () => confirm(`Resume ${props.patient.name}'s care?`) && router.post(`/patients/${props.patient.ulid}/care`, {}, { preserveScroll: true });

// ── Emails: only to an address the client agreed to, after hearing what they are ──
const recordingEmail = ref(false);
const emailForm = useForm({ email: '', agreed: false, instead_of_texts: false });
function recordEmailConsent(email) {
    emailForm.defaults({ email, agreed: false, instead_of_texts: !props.emailConsent.takes_texts }).reset();
    emailForm.clearErrors();
    recordingEmail.value = true;
}
const saveEmailConsent = () =>
    emailForm.post(`/patients/${props.patient.ulid}/email-consent`, { preserveScroll: true, onSuccess: () => (recordingEmail.value = false), onError: () => focus_first_error() });
const stopEmails = () => confirm(`Stop the clinic's emails to ${props.patient.name}?`) && router.delete(`/patients/${props.patient.ulid}/email-consent`, { preserveScroll: true });

// ── What their messages say: as they asked, else the clinic's way ──
const editingPrivacy = ref(false);
const privacyForm = useForm({ message_privacy: '' });
function editPrivacy() {
    privacyForm.defaults({ message_privacy: props.patient.message_privacy ?? '' }).reset();
    editingPrivacy.value = true;
}
const savePrivacy = () => privacyForm.patch(`/patients/${props.patient.ulid}/message-privacy`, { preserveScroll: true, onSuccess: () => (editingPrivacy.value = false) });

// ── How they found the clinic (Clients → Journey counts it) ──
const editingReferral = ref(false);
const referral = useForm({ referral_source: '', referral_note: '' });
function editReferral() {
    referral.defaults({ referral_source: props.patient.referral_source ?? '', referral_note: props.patient.referral_note ?? '' }).reset();
    referral.clearErrors();
    editingReferral.value = true;
}
const saveReferral = () =>
    referral.patch(`/patients/${props.patient.ulid}/referral`, { preserveScroll: true, onSuccess: () => (editingReferral.value = false), onError: () => focus_first_error() });

// ── Forms: sent from here, filled in and signed from their link ──
const sendingForms = ref(false);
const formsForm = useForm({ forms: [] });
const waiting = computed(() => props.forms.filter((f) => f.is_open));
function openSendForms() {
    formsForm.reset();
    formsForm.clearErrors();
    sendingForms.value = true;
}
const sendForms = () => formsForm.post(`/patients/${props.patient.ulid}/forms`, { preserveScroll: true, onSuccess: () => (sendingForms.value = false) });
const resendForms = () => router.post(`/patients/${props.patient.ulid}/forms/resend`, {}, { preserveScroll: true });
const withdrawForm = (f) => confirm(`Take back ${f.name}? It leaves their link.`) && router.delete(`/patients/${props.patient.ulid}/forms/${f.ulid}`, { preserveScroll: true });

const textAuthor = (text) => ({ patient: 'Patient', staff: 'Staff', clinic: 'Clinic' })[text.from];
</script>

<template>
    <AppPage :title="patient.name" :subtitle="[showMrn() && patient.mrn, `born ${patient.born}`, patient.sex].filter(Boolean).join(' · ')" :breadcrumbs="[{ label: w(':People'), url: '/patients' }]" trail>
        <template #actions>
            <StatusBadge :status="patient.status" />
            <ActionButton v-if="canBook" action="add" size="sm" @click="router.get('/appointments/calendar', { view: 'week', book: patient.ulid })">{{ w('Book :visit') }}</ActionButton>
            <template v-if="canEdit">
                <ActionButton v-if="patient.status.value === 'active'" action="close" size="sm" @click="endingCare = true">End care</ActionButton>
                <ActionButton v-else-if="patient.status.value === 'inactive'" action="add" size="sm" @click="resumeCare">Resume care</ActionButton>
            </template>
        </template>

        <p v-if="endedCare" class="chart-ended">
            <i class="ti ti-door-exit" aria-hidden="true"></i>
            <span><b>Care ended {{ endedCare.on }}.</b> {{ endedCare.why }}</span>
        </p>

        <p v-if="glance.follow_up" class="chart-follow-up">
            <i class="ti ti-calendar-time" aria-hidden="true"></i>
            <span><b>Due a follow-up.</b> {{ glance.follow_up }}</span>
        </p>
        <div class="chart-glance" role="list" aria-label="At a glance">
            <!-- what the lists below don't say on their own (they show the last and next one) -->
            <div role="listitem">
                <b>{{ glance.completed }}</b>
                <small>{{ glance.completed === 1 ? w(':visit held') : w(':visits held') }}</small>
            </div>
            <div role="listitem" :class="{ 'is-flag': glance.no_shows > 0 }">
                <b>{{ glance.no_shows }}</b>
                <small>missed</small>
            </div>
            <div role="listitem" :class="{ 'is-flag': glance.late_cancels > 0 }">
                <b>{{ glance.late_cancels }}</b>
                <small>cancelled late</small>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-xl-5">
                <Card title="Contact">
                    <dl class="chart-facts">
                        <template v-for="phone in phones" :key="phone.number">
                            <dt>{{ phone.type }}{{ phone.is_primary ? ' · main' : '' }}</dt>
                            <dd>
                                <a :href="`tel:${phone.number}`" class="plain-link">{{ phone.number }}</a>
                                <small :class="{ 'chart-texts-no': phone.texts !== 'Takes texts' && phone.texts !== 'No texts' }"> · {{ phone.texts }}</small>
                            </dd>
                        </template>
                        <template v-for="email in patient.emails" :key="email.email">
                            <dt>Email</dt>
                            <dd>
                                {{ email.email }}
                                <small> · {{ email.takes_email ? (patient.prefers_email ? 'Messages come here' : 'Takes emails') : 'No emails' }}</small>
                                <button v-if="emailConsent && !email.takes_email" type="button" class="chart-edit" @click="recordEmailConsent(email.email)">They agreed</button>
                                <button v-else-if="emailConsent" type="button" class="chart-edit" @click="stopEmails">Stop emails</button>
                            </dd>
                        </template>
                        <template v-if="!patient.emails.length && emailConsent">
                            <dt>Email</dt>
                            <dd>
                                <span class="text-muted">None on file</span>
                                <button type="button" class="chart-edit" @click="recordEmailConsent('')">Add, with their agreement</button>
                            </dd>
                        </template>
                        <dt>Messages</dt>
                        <dd>
                            {{ patient.message_privacy_label }}
                            <button v-if="privacyLevels" type="button" class="chart-edit" @click="editPrivacy">Change</button>
                        </dd>
                        <dt>Provider</dt>
                        <dd>{{ patient.provider ?? 'None yet' }}</dd>
                        <dt>Found you via</dt>
                        <dd>
                            <span :class="{ 'text-muted': !patient.referral }">{{ patient.referral ?? 'Not recorded' }}</span>
                            <small v-if="patient.referral_note"> · {{ patient.referral_note }}</small>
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

                <SeenTogether :patient="patient" :groups="groups" :kinds="groupKinds" :can-edit="canEdit" />

                <Card title="Forms" class="mt-3">
                    <template v-if="canEdit && formTemplates.length" #actions>
                        <ActionButton action="send" size="sm" subtle @click="openSendForms">Send forms</ActionButton>
                    </template>
                    <ul v-if="forms.length" class="chart-list">
                        <li v-for="f in forms" :key="f.ulid">
                            <span>
                                <Link v-if="!f.is_open && canReadForms" :href="`/patients/${patient.ulid}/forms/${f.ulid}`" class="plain-link">{{ f.name }}</Link>
                                <template v-else>{{ f.name }}</template>
                                <small> · {{ f.is_open ? 'sent' : 'done' }} {{ f.when }}</small>
                            </span>
                            <span class="chart-visit-status">
                                <StatusBadge :status="f.status" />
                                <ActionButton v-if="f.is_open && canEdit" action="delete" size="sm" icon-only subtle :label="`Take back ${f.name}`" @click="withdrawForm(f)" />
                            </span>
                        </li>
                    </ul>
                    <p v-else class="chart-empty">{{ formTemplates.length || !canEdit ? 'None sent yet.' : 'Add your forms in Settings → Intake forms.' }}</p>
                    <template v-if="waiting.length && canEdit" #footer>
                        <button type="button" class="chart-edit" @click="resendForms">Text the link again</button>
                    </template>
                </Card>

                <Card v-if="tasks.length" title="In the inbox" class="mt-3">
                    <ul class="chart-list">
                        <li v-for="(task, index) in tasks" :key="index">
                            <span>{{ task.title }}</span>
                            <small>{{ task.type }} · {{ task.priority }}{{ task.due ? ` · due ${task.due}` : '' }}</small>
                        </li>
                    </ul>
                    <template #footer><Link href="/inbox?tab=callbacks" class="plain-link">Open the inbox</Link></template>
                </Card>

                <Card title="Consents" class="mt-3">
                    <ul v-if="consents.length" class="chart-list">
                        <li v-for="consent in consents" :key="consent.what">
                            <span><i class="ti" :class="consent.granted ? 'ti-circle-check' : 'ti-circle-x'" aria-hidden="true"></i> {{ consent.what }}: {{ consent.granted ? 'yes' : 'no' }}</span>
                            <small>{{ consent.how }}, {{ consent.when }}</small>
                        </li>
                    </ul>
                    <p v-else class="chart-empty">None recorded.</p>
                </Card>

                <Card title="Messages" class="mt-3">
                    <div v-if="texts.length" class="transcript">
                        <p v-for="(text, index) in texts" :key="index" class="transcript-line" :class="[`is-${text.from}`, { 'is-failed': text.failed }]">
                            <b>{{ textAuthor(text) }}<template v-if="text.is_email"> · by email</template> · {{ text.at }}<template v-if="text.failed"> · not delivered</template></b>
                            {{ text.body }}
                        </p>
                    </div>
                    <p v-else class="chart-empty">No texts or emails yet.</p>
                </Card>

                <Card v-if="payments" title="Payments" class="mt-3">
                    <template v-if="payments.can_charge" #actions>
                        <ActionButton action="charge" size="sm" @click="startCharge" />
                    </template>
                    <p v-if="payments.card" class="chart-card" :class="{ 'is-expired': payments.card_expired }">
                        <i class="ti ti-credit-card" aria-hidden="true"></i> {{ payments.card }}<template v-if="payments.card_expired"> · expired</template>
                    </p>
                    <p v-else class="chart-empty">
                        <template v-if="payments.connected">No card saved for them in your Stripe account.</template>
                        <template v-else>Stripe isn't connected (<Link href="/settings/payments" class="plain-link">Settings → Payments</Link>).</template>
                    </p>
                    <ul v-if="payments.history.length" class="chart-list">
                        <li v-for="payment in payments.history" :key="payment.ulid">
                            <span>
                                <span class="cell-main d-block">{{ money(payment.amount_cents) }}</span>
                                <small class="d-block">{{ [payment.session && `for ${payment.session}`, payment.card, payment.when, payment.by].filter(Boolean).join(' · ') }}</small>
                                <small v-if="payment.reason" class="text-danger d-block">{{ payment.reason }}</small>
                            </span>
                            <StatusBadge :status="payment.status" />
                        </li>
                    </ul>
                </Card>
            </div>

            <div class="col-xl-7">
                <Card :title="w('Upcoming :visits')">
                    <ul v-if="upcoming.length" class="chart-list">
                        <li v-for="visit in upcoming" :key="visit.ulid">
                            <span>
                                <b>{{ visit.when }}</b> · {{ visit.what }}<template v-if="visit.with"> with {{ visit.with }}</template> · {{ visit.where }}
                                <small v-if="visit.together" class="chart-together"><i class="ti ti-users" aria-hidden="true"></i> {{ visit.together }}</small>
                            </span>
                            <StatusBadge :status="visit.status" />
                        </li>
                    </ul>
                    <p v-else class="chart-empty">Nothing booked ahead.</p>
                    <p v-if="visitCounts.upcoming > upcoming.length" class="chart-more">
                        The next {{ upcoming.length }} of {{ visitCounts.upcoming }}. <Link :href="`/patients/${patient.ulid}?visits=all`" preserve-scroll class="plain-link">Show all</Link>
                    </p>
                </Card>

                <Card :title="w('Past :visits')" class="mt-3">
                    <ul v-if="past.length" class="chart-list">
                        <li v-for="visit in past" :key="visit.ulid">
                            <span>
                                {{ visit.when }} · {{ visit.what }}<template v-if="visit.with"> with {{ visit.with }}</template>
                                <small v-if="visit.together" class="chart-together"><i class="ti ti-users" aria-hidden="true"></i> {{ visit.together }}</small>
                            </span>
                            <span class="chart-visit-status">
                                <small v-if="visit.missed" class="chart-late">Didn't come</small>
                                <small v-if="visit.is_late" class="chart-late">Late cancel</small>
                                <StatusBadge :status="visit.status" />
                            </span>
                        </li>
                    </ul>
                    <p v-else class="chart-empty">{{ w('No :visits yet.') }}</p>
                    <p v-if="visitCounts.past > past.length" class="chart-more">
                        The latest {{ past.length }} of {{ visitCounts.past }}. <Link :href="`/patients/${patient.ulid}?visits=all`" preserve-scroll class="plain-link">Show all</Link>
                    </p>
                </Card>

                <Card v-if="notes" title="Progress notes" class="mt-3">
                    <ul v-if="notes.length" class="chart-list">
                        <li v-for="n in notes" :key="n.visit">
                            <Link :href="`/visits/${n.visit}/note`" class="plain-link">{{ n.when }}</Link>
                            <small>{{ n.format }} · {{ n.signed ? 'signed' : 'draft' }}</small>
                        </li>
                    </ul>
                    <p v-else class="chart-empty">{{ groups.length ? w('None of their own :visits yet; those together are under Seen together.') : 'No notes yet.' }}</p>
                </Card>

            </div>
        </div>

        <Modal v-model="sendingForms" :title="`Send forms to ${patient.name}`">
            <form id="sendFormsForm" novalidate @submit.prevent="sendForms">
                <div class="form-checks">
                    <label v-for="t in formTemplates" :key="t.value" class="form-check">
                        <input v-model="formsForm.forms" class="form-check-input" type="checkbox" :value="t.value" />
                        <span class="form-check-label">{{ t.label }}<small v-if="waiting.some((f) => f.name === t.label)" class="text-muted"> · already waiting</small></span>
                    </label>
                </div>
                <div v-if="formsForm.errors.forms" class="invalid-feedback d-block">{{ formsForm.errors.forms }}</div>
                <p class="form-note mt-3">One text goes to them with a private link. It opens after they enter their date of birth.</p>
            </form>
            <template #footer>
                <ActionButton action="cancel" @click="sendingForms = false" />
                <ActionButton action="send" type="submit" form="sendFormsForm" :disabled="formsForm.processing || !formsForm.forms.length">Send</ActionButton>
            </template>
        </Modal>

        <EndCareModal v-model="endingCare" :client="{ ulid: patient.ulid, name: patient.name }" :reasons="endedCareReasons" />

        <Modal v-if="payments?.can_charge" v-model="charging" :title="`Charge ${patient.name}`" size="md">
            <form id="chargeForm" class="form-grid" novalidate @submit.prevent="charge">
                <p class="form-note is-wide"><i class="ti ti-credit-card" aria-hidden="true"></i> {{ payments.card }}, in your Stripe account. It's charged at once: they aren't asked.</p>
                <FilterField label="Amount (USD)" for="chargeAmount" :error="chargeForm.errors.amount">
                    <input id="chargeAmount" v-model="chargeForm.amount" v-autofocus class="form-control" :class="{ 'is-invalid': chargeForm.errors.amount }" inputmode="decimal" placeholder="150.00" />
                </FilterField>
                <FilterField :label="w('For the :visit')" for="chargeSession" :error="chargeForm.errors.session">
                    <select id="chargeSession" v-model="chargeForm.session" class="form-select">
                        <option value="">{{ w('No :visit') }}</option>
                        <option v-for="session in payments.sessions" :key="session.ulid" :value="session.ulid">{{ session.label }}</option>
                    </select>
                </FilterField>
            </form>
            <template #footer>
                <ActionButton action="cancel" @click="charging = false" />
                <ActionButton action="charge" type="submit" form="chargeForm" :disabled="chargeForm.processing || !(Number(chargeForm.amount) > 0)">{{ chargeLabel }}</ActionButton>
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

        <Modal v-model="editingReferral" title="How they found you">
            <form id="referralForm" class="form-grid" novalidate @submit.prevent="saveReferral">
                <FilterField label="Found you via" for="referralSource" :error="referral.errors.referral_source">
                    <select id="referralSource" v-model="referral.referral_source" v-autofocus class="form-select" :class="{ 'is-invalid': referral.errors.referral_source }">
                        <option value="">Not recorded</option>
                        <option v-for="source in referralSources" :key="source.value" :value="source.value">{{ source.label }}</option>
                    </select>
                </FilterField>
                <FilterField label="Who referred them (optional)" for="referralNote" :error="referral.errors.referral_note">
                    <input
                        id="referralNote"
                        v-model="referral.referral_note"
                        class="form-control"
                        :class="{ 'is-invalid': referral.errors.referral_note }"
                        maxlength="200"
                        placeholder="e.g. Dr. Lee, their PCP"
                    />
                </FilterField>
                <p class="form-note is-wide">The list of sources is yours to change in Settings → Lookup lists.</p>
            </form>
            <template #footer>
                <ActionButton action="cancel" @click="editingReferral = false" />
                <ActionButton action="save" type="submit" form="referralForm" :disabled="referral.processing || !referral.isDirty" />
            </template>
        </Modal>
    </AppPage>
</template>
