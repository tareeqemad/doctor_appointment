<script setup>
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import EndCareModal from '@/components/EndCareModal.vue';
import SeenTogether from '@/components/SeenTogether.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import ChartContact from '@/components/patients/ChartContact.vue';
import ChartDiagnoses from '@/components/patients/ChartDiagnoses.vue';
import ChartForms from '@/components/patients/ChartForms.vue';
import ChartNotes from '@/components/patients/ChartNotes.vue';
import ChartPayments from '@/components/patients/ChartPayments.vue';
import ChartPortal from '@/components/patients/ChartPortal.vue';
import ChartSuperbills from '@/components/patients/ChartSuperbills.vue';
import ChartSessions from '@/components/patients/ChartSessions.vue';
import ClientDetailsModal from '@/components/patients/ClientDetailsModal.vue';
import { useWords } from '@/composables/useWords';
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const { w, showMrn, peoplePath } = useWords();

const props = defineProps({
    patient: Object,
    glance: Object,
    upcoming: Array,
    past: Array,
    visitCounts: Object,
    notes: Object, // where their care stands, for whoever reads notes (null for the front desk)
    diagnoses: Object, // ICD-10-CM, for their clinicians (null for anyone else)
    phones: Array,
    consents: Array,
    tasks: Array,
    forms: Array,
    portal: Object, // their way into the client portal (null where the clinic hasn't it)
    groups: Array,
    texts: Array,
    payments: Object,
    superbills: Object, // their superbills, for whoever sees billing
    stripeHistory: Object, // their whole history in the clinic's Stripe (deferred: read after the chart shows)
    mergedFrom: Array,
    endedCare: Object,
    canEdit: Boolean,
    canBook: Boolean,
    canReadForms: Boolean,
    privacyLevels: Array,
    emailConsent: Object,
    referralSources: Array,
    endedCareReasons: Array,
    groupKinds: Array,
    formTemplates: Array,
    clientForm: Object,
});

/** Who they are, in one line under their name; their provider here, so nowhere else on the chart. */
const identity = computed(() =>
    [
        props.patient.preferred_name && `Goes by ${props.patient.preferred_name}`,
        props.patient.pronouns,
        props.patient.born ? `Age ${props.patient.age} · born ${props.patient.born}` : 'Date of birth not given yet',
        props.patient.gender ?? (props.patient.born ? props.patient.sex : null), // "Unknown" until a client invited with a name and an email says
        props.patient.provider ? `with ${props.patient.provider}` : 'No provider yet',
        showMrn() && props.patient.mrn,
    ]
        .filter(Boolean)
        .join(' · '),
);

/** The details form: its lists and their values come when it opens. */
const editing = ref(false);
const opening = ref(false);
const editDetails = () => router.reload({ only: ['clientForm'], onStart: () => (opening.value = true), onFinish: () => (opening.value = false), onSuccess: () => (editing.value = true) });

const book = () => router.get('/appointments/calendar', { view: 'week', book: props.patient.ulid });
const endingCare = ref(false);
const resumeCare = () => confirm(`Resume ${props.patient.name}'s care?`) && router.post(peoplePath(`/${props.patient.ulid}/care`), {}, { preserveScroll: true });
</script>

<template>
    <AppPage :title="patient.name" :breadcrumbs="[{ label: w(':People') }, { label: w('All :people'), url: peoplePath() }]">
        <Card :title="patient.name" class="chart-summary">
            <template #actions>
                <StatusBadge v-if="patient.minor" :status="patient.minor" />
                <StatusBadge :status="patient.status" />
                <template v-if="canEdit">
                    <ActionButton action="edit" size="sm" subtle :disabled="opening" @click="editDetails">Edit details</ActionButton>
                    <ActionButton v-if="patient.status.value === 'active'" action="close" size="sm" subtle @click="endingCare = true">End care</ActionButton>
                    <ActionButton v-else-if="patient.status.value === 'inactive'" action="restore" size="sm" subtle @click="resumeCare">Resume care</ActionButton>
                </template>
                <ActionButton v-if="canBook" action="book" size="sm" @click="book">{{ w('Book :visit') }}</ActionButton>
            </template>

            <p class="form-note mt-0">{{ identity }}</p>
            <!-- what they've been through with the clinic, and what needs someone now -->
            <ul class="chart-glance" :aria-label="w('Their :visits')">
                <li>
                    <b>{{ glance.completed }}</b> {{ glance.completed === 1 ? w(':visit held') : w(':visits held') }}
                </li>
                <li v-if="glance.no_shows" class="is-flag"><b>{{ glance.no_shows }}</b> missed</li>
                <li v-if="glance.late_cancels" class="is-flag"><b>{{ glance.late_cancels }}</b> cancelled late</li>
            </ul>
            <div v-if="endedCare || glance.follow_up || tasks.length" class="chart-attention">
                <p v-if="endedCare" class="notice is-inline tone-secondary">
                    <i class="ti ti-door-exit" aria-hidden="true"></i>
                    <span><b>Care ended {{ endedCare.on }}.</b> {{ endedCare.why }}</span>
                </p>
                <p v-if="glance.follow_up" class="notice is-inline tone-warning">
                    <i class="ti ti-calendar-time" aria-hidden="true"></i>
                    <span><b>Due a follow-up.</b> {{ glance.follow_up }}</span>
                </p>
                <p v-if="tasks.length" class="notice is-inline tone-info">
                    <i class="ti ti-inbox" aria-hidden="true"></i>
                    <span>
                        <b>{{ tasks.length === 1 ? 'Open in the inbox:' : `${tasks.length} open in the inbox:` }}</b>
                        {{ tasks.map((task) => `${task.title}${task.due ? ` (due ${task.due})` : ''}`).join(' · ') }}
                    </span>
                    <Link href="/inbox" class="plain-link">Open the inbox</Link>
                </p>
            </div>
        </Card>

        <div class="chart-layout">
            <div class="chart-main">
                <ChartSessions :patient-ulid="patient.ulid" :upcoming="upcoming" :past="past" :counts="visitCounts" />
                <!-- what they are treated for, read before their last note -->
                <ChartDiagnoses v-if="diagnoses" :patient-ulid="patient.ulid" :diagnoses="diagnoses" />
                <ChartNotes v-if="notes" :notes="notes" />

                <Card title="Messages">
                    <div v-if="texts.length" class="transcript">
                        <p v-for="(text, index) in texts" :key="index" class="transcript-line" :class="[`is-${text.from}`, { 'is-failed': text.failed }]">
                            <b>{{ text.by }}<template v-if="text.to"> to {{ text.to }}</template><template v-if="text.is_email"> · by email</template> · {{ text.at }}<template v-if="text.failed"> · not delivered</template></b>
                            {{ text.body }}
                        </p>
                    </div>
                    <p v-else class="chart-empty">No texts or emails yet.</p>
                </Card>
            </div>

            <aside class="chart-side">
                <ChartContact
                    :patient="patient"
                    :phones="phones"
                    :consents="consents"
                    :merged-from="mergedFrom"
                    :can-edit="canEdit"
                    :email-consent="emailConsent"
                    :privacy-levels="privacyLevels"
                    :referral-sources="referralSources"
                />
                <SeenTogether v-if="groups" :patient="patient" :groups="groups" :kinds="groupKinds" :can-edit="canEdit" />
                <ChartPortal v-if="portal" :patient="patient" :portal="portal" :can-edit="canEdit" />
                <ChartForms :patient="patient" :forms="forms" :templates="formTemplates" :can-edit="canEdit" :can-read="canReadForms" />
                <ChartPayments v-if="payments" :patient="patient" :payments="payments" :stripe-history="stripeHistory" />
                <ChartSuperbills v-if="superbills" :patient="patient" :superbills="superbills" />
            </aside>
        </div>

        <ClientDetailsModal v-if="clientForm && editing" v-model="editing" :form="clientForm" :client-ulid="patient.ulid" />
        <EndCareModal v-model="endingCare" :client="{ ulid: patient.ulid, name: patient.name }" :reasons="endedCareReasons" />
    </AppPage>
</template>
