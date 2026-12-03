<script setup>
import { useWords } from '@/composables/useWords';
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import EndCareModal from '@/components/EndCareModal.vue';
import PatientCell from '@/components/PatientCell.vue';
import BarList from '@/components/charts/BarList.vue';
import IndexTable from '@/components/index/IndexTable.vue';
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const { w, peoplePath } = useWords();

const props = defineProps({
    stage: String,
    provider: String,
    providers: Array,
    stages: Array,
    followUpDays: Number,
    clients: Object,
    cameFrom: Array,
    canReachOut: Boolean,
    canEndCare: Boolean,
    endedCareReasons: Array,
    whyTheyLeft: Array,
    funnel: Object,
    notOnFile: Number,
});

const current = computed(() => props.stages.find((s) => s.value === props.stage));

/** The page's address for a stage, keeping the provider filter. */
const stageUrl = (stage) => peoplePath(`/journey?stage=${stage}${props.provider ? `&provider=${props.provider}` : ''}`);
const pickProvider = (provider) => router.get(peoplePath('/journey'), { stage: props.stage, provider: provider || undefined });

/** What matters about a client differs by stage: when they reached out, their first visit, their last session. */
const COLUMNS = {
    inquiry: [['Reached out', 'since'], ['How they found you', 'source']],
    booked: [['First visit', 'next_visit'], ['How they found you', 'source']],
    in_care: [['Last session', 'last_seen'], ['Next session', 'next_visit']],
    follow_up: [['Last session', 'last_seen'], ['How they found you', 'source']],
    ended: [['Ended', 'ended'], ['Why', 'why'], ['Last session', 'last_seen']],
};
const columns = computed(() => COLUMNS[props.stage]);

/** New inquiries and clients due a follow-up can be sent to the inbox, to call or text. */
const canNudge = computed(() => props.canReachOut && ['inquiry', 'follow_up'].includes(props.stage));
const headers = computed(() => ['Client', ...columns.value.map(([label]) => label), ...(canNudge.value ? ['Follow-up'] : [])]);

/** Someone due a follow-up who isn't coming back: end their care, with why. */
const ending = ref(null);
const isEnding = computed({ get: () => ending.value !== null, set: (open) => open || (ending.value = null) });
const sending = ref(null);
const reachOut = (row) => {
    sending.value = row.ulid;
    router.post(peoplePath(`/${row.ulid}/reach-out`), { stage: props.stage }, { preserveScroll: true, onFinish: () => (sending.value = null) });
};

const EMPTY = {
    inquiry: 'No one is waiting to book. New people who reach out by phone, text or online show here.',
    booked: 'No first visits ahead.',
    in_care: 'No clients in care yet.',
    follow_up: 'Everyone seen lately has a session booked.',
    ended: 'No one has ended care.',
};
const emptyMessage = computed(() => (props.stage === 'follow_up' && !props.followUpDays ? 'Follow-ups are off. Turn them on in Settings → Booking & cancellations.' : EMPTY[props.stage]));

/** Each step as a share of everyone who reached out. */
const funnelSteps = computed(() => {
    const first = props.funnel.steps[0].value;
    return props.funnel.steps.map((step) => ({ ...step, display: first ? `${step.value} · ${Math.round((step.value / first) * 100)}%` : '0' }));
});

const sources = computed(() => props.cameFrom.map((s) => ({ ...s, display: `${s.value} · ${s.seen} seen` })));
const newClients = computed(() => props.cameFrom.reduce((sum, s) => sum + s.value, 0));
</script>

<template>
    <AppPage title="Journey" :breadcrumbs="[{ label: w(':People') }]">
        <nav class="journey-stages" aria-label="Stages">
            <Link
                v-for="s in stages"
                :key="s.value"
                :href="stageUrl(s.value)"
                class="journey-stage"
                :class="[`is-${s.value}`, { 'is-current': s.value === stage }]"
                :aria-current="s.value === stage ? 'page' : undefined"
                preserve-scroll
            >
                <b>{{ s.count }}<small v-if="s.value === 'inquiry' && notOnFile" class="journey-plus"> +{{ notOnFile }} not on file</small></b>
                <span>{{ s.label }}</span>
                <small>{{ s.hint }}</small>
            </Link>
        </nav>

        <div class="row g-3">
            <div class="col-xl-8">
                <p v-if="stage === 'inquiry' && notOnFile" class="journey-note">
                    <i class="ti ti-phone-incoming" aria-hidden="true"></i>
                    <span>
                        <b>{{ notOnFile }} {{ notOnFile === 1 ? 'person' : 'people' }} not on file yet</b> called or texted and wait in the inbox. Booking them makes their chart,
                        and they join this list.
                    </span>
                    <Link href="/inbox?tab=callbacks" class="plain-link">Open the inbox</Link>
                </p>
                <Card class="index-card" :title="current.label" flush>
                    <template v-if="providers.length > 1" #actions>
                        <select class="form-select journey-provider" :aria-label="w('Whose :people')" :value="provider ?? ''" @change="pickProvider($event.target.value)">
                            <option value="">{{ w('Everyone\'s :people') }}</option>
                            <option v-for="p in providers" :key="p.value" :value="p.value">{{ p.label }}</option>
                        </select>
                    </template>
                    <!-- :key restarts the infinite scroll for each stage -->
                    <IndexTable
                        :key="stage"
                        data="clients"
                        :rows="clients.data"
                        :total="current.count"
                        :noun="w(':person')"
                        :columns="headers"
                        empty-icon="ti ti-route"
                        :empty-message="emptyMessage"
                    >
                        <template #row="{ row }">
                            <td><PatientCell :name="row.name" :mrn="row.mrn" :initials="row.initials" :href="peoplePath(`/${row.ulid}`)" /></td>
                            <td v-for="[label, field] in columns" :key="label" :class="{ 'text-muted': !row[field] }">{{ row[field] ?? '—' }}</td>
                            <td v-if="canNudge" class="journey-outreach">
                                <span v-if="row.outreach?.open" class="journey-in-inbox"><i class="ti ti-inbox" aria-hidden="true"></i> {{ row.outreach.text }}</span>
                                <template v-else>
                                    <ActionButton action="send" size="sm" :disabled="sending === row.ulid" @click="reachOut(row)">Add to call list</ActionButton>
                                    <small v-if="row.outreach" class="text-muted">Last: {{ row.outreach.text }}</small>
                                </template>
                                <template v-if="stage === 'follow_up' && canEndCare">
                                    <button type="button" class="journey-end" @click="ending = row">End care</button>
                                </template>
                            </td>
                        </template>
                    </IndexTable>
                </Card>
            </div>

            <div class="col-xl-4">
                <Card title="From first contact to care">
                    <p class="form-note">{{ w('New :people of the last') }} {{ funnel.days }} days, and how far each got.</p>
                    <BarList :items="funnelSteps" keep-order />
                </Card>

                <Card :title="w('Where :people come from')" class="mt-3">
                    <p class="form-note">{{ w('New :people in the last 12 months (') }}{{ newClients }}{{ w('), and how many came to :a_visit.') }}</p>
                    <BarList v-if="sources.length" :items="sources" />
                    <p v-else class="text-muted mb-0">{{ w('No new :people yet.') }}</p>
                    <template #footer>
                        <small class="text-muted">Set on the chart, asked on the online booking page, or read from an imported list.</small>
                    </template>
                </Card>

                <Card :title="w('Why :people leave')" class="mt-3">
                    <p class="form-note">Care ended in the last 12 months, by the reason given.</p>
                    <BarList v-if="whyTheyLeft.length" :items="whyTheyLeft" />
                    <p v-else class="text-muted mb-0">No one's care has ended yet.</p>
                </Card>
            </div>
        </div>

        <EndCareModal v-model="isEnding" :client="ending" :reasons="endedCareReasons" />
    </AppPage>
</template>
