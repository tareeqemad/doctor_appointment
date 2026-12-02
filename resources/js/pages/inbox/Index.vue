<script setup>
import { useWords } from '@/composables/useWords';
import { focus_first_error } from '@/autofocus';
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import EndCareModal from '@/components/EndCareModal.vue';
import FilterField from '@/components/index/FilterField.vue';
import IndexFilters from '@/components/index/IndexFilters.vue';
import { useIndexFilters } from '@/composables/useIndexFilters';
import { get_data } from '@/helpers';
import { InfiniteScroll, Link, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const { w, showMrn } = useWords();

const props = defineProps({
    endedCareReasons: Array,
    tab: String,
    showAutoApproved: Boolean,
    autoApprovedCount: Number,
    items: Object,
    counts: Array,
    crisis: Object,
    ready: Number,
    filters: [Object, Array],
    reasons: Array,
    offerTypes: Array,
    offerProviders: Array,
    assignedOptions: Array,
});

const filters = useIndexFilters(`/inbox/filter?tab=${props.tab}${props.showAutoApproved ? '&show=auto' : ''}`, props.filters, ['search', 'reason', 'assigned']);
const isRequests = computed(() => props.tab === 'approvals');
const total = computed(() => props.counts.find((c) => c.key === props.tab)?.count ?? 0);
const go = (tab, show = null) => router.get('/inbox', show ? { tab, show } : { tab }, { preserveState: false });

// ── The list: grouped by how pressing each item is ───────────────────────
const groupOf = (item) => {
    if (item.is_done) return 'Done today';
    if (item.is_waiting) return 'Waiting'; // for a retry, or for them to pick a texted time (the line says which)
    if (item.due_in_minutes === null) return 'No due time';
    if (item.due_in_minutes < 0) return 'Overdue';
    return item.due_in_minutes <= 60 ? 'Due within the hour' : 'Later';
};
const rows = computed(() => props.items.data.map((item, index, all) => ({ ...item, group: groupOf(item), startsGroup: index === 0 || groupOf(all[index - 1]) !== groupOf(item) })));

/** How long it has waited, coloured as it ages: under 30 min calm, under 2 h amber, then red. */
const waited = (minutes) => (minutes < 60 ? `${minutes}m` : minutes < 1440 ? `${Math.floor(minutes / 60)}h ${minutes % 60}m` : `${Math.floor(minutes / 1440)}d`);
const ageTone = (item) => (item.is_done ? 'is-calm' : item.waiting_minutes < 30 ? 'is-calm' : item.waiting_minutes < 120 ? 'is-warm' : 'is-late');

// ── The detail pane ──────────────────────────────────────────────────────
const selected = ref(null);
const detail = ref(null);
async function open(item) {
    selected.value = item.ulid;
    detail.value = null;
    detail.value = await get_data(`/inbox/tasks/${item.ulid}`, {}, { loading: false });
}
const closePane = () => ((selected.value = null), (detail.value = null));

/** After an action the most urgent line still needing someone opens (the list is sorted that way), so work flows on. */
function openNext() {
    const next = rows.value.find((r) => r.ulid !== selected.value && !r.is_waiting && !r.is_done);
    next ? open(next) : closePane();
}
const reload = (then) => router.reload({ only: ['items', 'counts', 'crisis', 'ready'], onSuccess: then });

// ── "Next": one case at a time, claimed for me; after each outcome the next one comes ──
const focusing = ref(false);
const caughtUp = ref(false);
async function takeNext() {
    const next = await get_data('/inbox/next', {}, { loading: false });
    caughtUp.value = !next.ulid;
    focusing.value = Boolean(next.ulid);
    next.ulid ? open({ ulid: next.ulid }) : closePane();
}
const stopFocus = () => ((focusing.value = false), reload(() => selected.value && open({ ulid: selected.value })));
const afterAction = () => reload(focusing.value ? takeNext : openNext);

const doneForm = useForm({ tasks: [], resolution: '' });
const markDone = (ulids) =>
    doneForm
        .transform((data) => ({ ...data, tasks: ulids }))
        .post('/inbox/tasks/done', {
            preserveScroll: true,
            onSuccess: () => {
                doneForm.reset();
                picked.value = [];
                reload(openNext);
            },
            onError: () => focus_first_error(),
        });
/** One tap on how a callback went; a note is optional. */
const outcomeForm = useForm({ outcome: '', note: '' });
const recordOutcome = (outcome) =>
    outcomeForm
        .transform((data) => ({ ...data, outcome }))
        .post(`/inbox/tasks/${selected.value}/outcome`, {
            preserveScroll: true,
            onSuccess: () => {
                outcomeForm.reset();
                afterAction();
            },
        });
/**
 * "Text times": the patient's usual visit is preselected, the times and the very text are previewed,
 * and exactly those times are sent. A time taken meanwhile comes back as an error and a fresh preview.
 */
const offering = ref(false);
/** "Not continuing": their care ends with why, and this item closes with it. */
const endingCare = ref(false);
const offerForm = useForm({ appointment_type: '', provider: '', visit_mode: '', tried_calling: false });
const offerPreview = ref(null);
const offerModes = computed(() => props.offerTypes.find((t) => t.value === offerForm.appointment_type)?.modes ?? []);
let previewRun = 0;
async function previewTimes() {
    const run = ++previewRun;
    offerPreview.value = null;
    if (!offerForm.appointment_type || !offerForm.visit_mode) return;
    const { appointment_type, provider, visit_mode, tried_calling } = offerForm;
    const preview = await get_data(`/inbox/tasks/${selected.value}/text-times/preview`, { appointment_type, provider, visit_mode, tried_calling }, { loading: false });
    if (run === previewRun) offerPreview.value = preview; // only the answer to the latest choices
}
function openOffer() {
    const usual = detail.value.offer_defaults;
    Object.assign(offerForm, { appointment_type: usual?.appointment_type ?? '', provider: usual?.provider ?? '', visit_mode: usual?.visit_mode ?? '', tried_calling: false });
    offerForm.clearErrors();
    offering.value = true;
    previewTimes();
    nextTick(() => document.querySelector('.inbox-offer')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }));
}
watch(offerModes, (modes) => modes.some((m) => m.value === offerForm.visit_mode) || (offerForm.visit_mode = modes[0]?.value ?? ''));
watch(
    () => [offerForm.appointment_type, offerForm.provider, offerForm.visit_mode, offerForm.tried_calling],
    () => offering.value && previewTimes(),
);
const textTimes = () =>
    offerForm
        .transform((data) => ({ ...data, times: offerPreview.value.times.map(({ starts_at, provider, location }) => ({ starts_at, provider, location })) }))
        .post(`/inbox/tasks/${selected.value}/text-times`, {
            preserveScroll: true,
            onSuccess: () => {
                offering.value = false;
                afterAction();
            },
            onError: (errors) => errors.times && previewTimes(),
        });
watch(selected, () => ((offering.value = false), (offerPreview.value = null)));
const TEXTED = { sent: 'Texted times', opened: 'Opened the times', ended: "Didn't pick a time" };

/** "Check who you're talking to": a code texted to the chart's phone, read back by the person on the line. */
const codeSent = ref(false);
const codeForm = useForm({ code: '' });
const sendCodeForm = useForm({});
const sendCode = () => sendCodeForm.post(`/inbox/tasks/${selected.value}/code`, { preserveScroll: true, onSuccess: () => (codeSent.value = true) });
const checkCode = () =>
    codeForm.post(`/inbox/tasks/${selected.value}/code/check`, {
        preserveScroll: true,
        onSuccess: () => (codeForm.reset(), (codeSent.value = false), open({ ulid: selected.value })),
    });
watch(selected, () => ((codeSent.value = false), codeForm.reset(), codeForm.clearErrors(), sendCodeForm.clearErrors()));

/** Who is calling: confirm one of the charts on their number, or find the chart by name. Never automatic. */
const chartSearch = ref('');
const chartMatches = ref([]);
let chartTimer = null;
watch(chartSearch, (search) => {
    clearTimeout(chartTimer);
    if (search.trim().length < 2) return (chartMatches.value = []);
    chartTimer = setTimeout(async () => (chartMatches.value = await get_data('/patients/lookup', { search }, { loading: false })), 300);
});
const linkPatient = (ulid) =>
    router.post(
        `/inbox/tasks/${selected.value}/patient`,
        { patient: ulid },
        {
            preserveScroll: true,
            onSuccess: () => ((chartSearch.value = ''), reload(() => open({ ulid: selected.value }))),
        },
    );
const unlinkPatient = () =>
    router.delete(`/inbox/tasks/${selected.value}/patient`, { preserveScroll: true, onSuccess: () => reload(() => open({ ulid: selected.value })) });
watch(selected, () => ((chartSearch.value = ''), (chartMatches.value = [])));

/** Text the patient back: the reply joins the task's thread, and their answer comes back here (Pulse steps aside). */
const textForm = useForm({ body: '' });
/** No texts yet: the box opens when someone chooses to text, so the call stays in view. */
const writingText = ref(false);
const sendText = () =>
    textForm.post(`/inbox/tasks/${selected.value}/texts`, {
        preserveScroll: true,
        onSuccess: () => (textForm.reset(), open({ ulid: selected.value })),
    });
watch(selected, () => (textForm.reset(), textForm.clearErrors(), (writingText.value = false)));

const OUTCOME_ICONS = { booked: 'ti-calendar-event', resolved: 'ti-circle-check', no_answer: 'ti-phone-x', left_voicemail: 'ti-message-2' };

const claim = () => router.post(`/inbox/tasks/${selected.value}/claim`, {}, { preserveScroll: true, onSuccess: () => reload(() => open({ ulid: selected.value })) });
/** Each selected patient gets times for their usual visit; the ones that can't are listed in the message. */
const textTimesToMany = () => router.post('/inbox/tasks/text-times', { tasks: picked.value }, { preserveScroll: true, onSuccess: () => ((picked.value = []), reload()) });
/** Visit requests are answered by their visit (the rows and the pane are their tasks). */
const visitOf = (taskUlids) => taskUlids.map((ulid) => rows.value.find((row) => row.ulid === ulid)?.appointment).filter(Boolean);
const approve = (appointments) => router.post('/inbox/requests/approve', { appointments }, { preserveScroll: true, onSuccess: () => ((picked.value = []), reload(openNext)) });
const decline = () => router.post(`/inbox/requests/${detail.value.request.appointment}/decline`, {}, { preserveScroll: true, onSuccess: () => reload(openNext) });
/** Other times for a request: the suggestions and the very text first; the ones kept are sent, the request closes. */
const requestOffer = ref(null); // { times, message, kept }
async function previewRequestTimes() {
    const preview = await get_data(`/inbox/requests/${detail.value.request.appointment}/offer-times/preview`, {}, { loading: false });
    requestOffer.value = { ...preview, kept: preview.times.map((time) => time.starts_at + time.provider) };
}
const offerTimes = () =>
    router.post(
        `/inbox/requests/${detail.value.request.appointment}/offer-times`,
        { times: requestOffer.value.times.filter((time) => requestOffer.value.kept.includes(time.starts_at + time.provider)) },
        { preserveScroll: true, onSuccess: () => ((requestOffer.value = null), reload(openNext)) },
    );
watch(selected, () => (requestOffer.value = null));
/** Turn down a visit the clinic's rules approved: cancelled, the patient texted to call. */
const withdraw = () =>
    router.post(`/inbox/requests/${detail.value.request.appointment}/withdraw`, {}, { preserveScroll: true, onSuccess: () => reload(() => open({ ulid: selected.value })) });
/** A request still waiting for an answer. */
const isWaitingRequest = computed(() => Boolean(detail.value?.request?.can_answer));

// ── Many at once ─────────────────────────────────────────────────────────
const picked = ref([]);
const canPick = computed(() => props.tab !== 'done' && props.tab !== 'urgent' && !props.showAutoApproved);
const allPicked = computed({
    get: () => rows.value.length > 0 && picked.value.length === rows.value.length,
    set: (all) => (picked.value = all ? rows.value.map((r) => r.ulid) : []),
});

// ── Keyboard: j/k to move, e to mark done (resolution box), a to approve ─
function onKey(event) {
    if (event.target.closest('input, textarea, select') || event.metaKey || event.ctrlKey) return;
    const index = rows.value.findIndex((r) => r.ulid === selected.value);
    if (event.key === 'j' && rows.value[index + 1]) open(rows.value[index + 1]);
    else if (event.key === 'k' && index > 0) open(rows.value[index - 1]);
    else if (['1', '2', '3', '4'].includes(event.key) && detail.value?.is_callback) recordOutcome(detail.value.outcomes[Number(event.key) - 1].value);
    else if (event.key === '5' && detail.value?.can_text_times && !offering.value) openOffer();
    else if (event.key === 'a' && isWaitingRequest.value) approve([detail.value.request.appointment]);
    else if (event.key === 'n' && !focusing.value && props.ready > 0) takeNext();
    else if (event.key === 'Escape' && focusing.value) stopFocus();
    else return;
    event.preventDefault();
}
onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
watch(
    () => props.tab,
    () => ((focusing.value = false), closePane()),
);
</script>

<template>
    <AppPage title="Inbox" trail>
        <div class="inbox">
            <button v-if="crisis && tab !== 'urgent'" type="button" class="inbox-crisis" @click="go('urgent')">
                <i class="ti ti-alert-triangle" aria-hidden="true"></i>
                <span
                    ><b>{{ crisis.count }} crisis {{ crisis.count === 1 ? 'call' : 'calls' }} waiting</b> · the oldest {{ crisis.oldest }}</span
                >
                <span class="inbox-crisis-go">Open now <i class="ti ti-arrow-right" aria-hidden="true"></i></span>
            </button>

            <Card class="index-card inbox-card" flush>
                <nav class="inbox-tabs" aria-label="Inbox">
                    <button
                        v-for="c in counts"
                        :key="c.key"
                        type="button"
                        :class="{ 'is-current': c.key === tab, 'is-urgent': c.key === 'urgent' && c.count > 0 }"
                        :aria-current="c.key === tab ? 'page' : null"
                        @click="go(c.key)"
                    >
                        {{ c.label }} <span>{{ c.count }}</span>
                    </button>
                    <ActionButton
                        v-if="!focusing"
                        action="next-call"
                        size="sm"
                        class="inbox-next"
                        :disabled="!ready"
                        :title="ready ? 'Take the most urgent call and claim it (n)' : 'Nothing to call right now'"
                        @click="takeNext"
                    >
                        Next call <span v-if="ready" class="inbox-next-count">{{ ready }}</span>
                    </ActionButton>
                </nav>

                <IndexFilters :filters="filters">
                    <FilterField label="Search" for="inboxSearch" :error="filters.form.errors.search">
                        <input id="inboxSearch" v-model="filters.form.search" type="search" class="form-control" placeholder="Name or phone" autocomplete="off" />
                    </FilterField>
                    <FilterField v-if="!isRequests" label="Reason" for="inboxReason">
                        <select id="inboxReason" v-model="filters.form.reason" class="form-select">
                            <option value="">Any reason</option>
                            <option v-for="r in reasons" :key="r.value" :value="r.value">{{ r.label }}</option>
                        </select>
                    </FilterField>
                    <FilterField v-if="!isRequests" label="Claimed" for="inboxAssigned">
                        <select id="inboxAssigned" v-model="filters.form.assigned" class="form-select">
                            <option value="">Anyone</option>
                            <option v-for="a in assignedOptions" :key="a.value" :value="a.value">{{ a.label }}</option>
                        </select>
                    </FilterField>
                </IndexFilters>

                <div class="inbox-split" :class="{ 'has-detail': selected, 'is-focus': focusing }">
                    <!-- the list -->
                    <section class="inbox-list" aria-label="Items">
                        <!-- Approvals: what waits for a person, or what the clinic's rules approved (to look over) -->
                        <div v-if="isRequests" class="segmented" role="group" aria-label="Show">
                            <button type="button" :class="{ 'is-current': !showAutoApproved }" :aria-pressed="!showAutoApproved" @click="go('approvals')">
                                Waiting <span>{{ total }}</span>
                            </button>
                            <button
                                type="button"
                                :class="{ 'is-current': showAutoApproved }"
                                :aria-pressed="showAutoApproved"
                                :title="w(':Visits the clinic\'s rules approved in the last 7 days')"
                                @click="go('approvals', 'auto')"
                            >
                                Approved by rules <span>{{ autoApprovedCount }}</span>
                            </button>
                        </div>
                        <div v-if="canPick && rows.length" class="inbox-bulk">
                            <label class="form-check mb-0">
                                <input v-model="allPicked" class="form-check-input" type="checkbox" />
                                <span class="form-check-label">{{ picked.length ? `${picked.length} selected` : `${total} in ${counts.find((c) => c.key === tab)?.label}` }}</span>
                            </label>
                            <template v-if="picked.length">
                                <ActionButton v-if="isRequests" action="confirm" size="sm" @click="approve(visitOf(picked))">Approve {{ picked.length }}</ActionButton>
                                <form v-else class="inbox-bulk-done" @submit.prevent="markDone(picked)">
                                    <input
                                        v-model="doneForm.resolution"
                                        class="form-control form-control-sm"
                                        maxlength="255"
                                        placeholder="What was done"
                                        aria-label="What was done for the selected"
                                    />
                                    <ActionButton action="complete" size="sm" type="submit" :disabled="doneForm.processing">Mark {{ picked.length }} done</ActionButton>
                                </form>
                                <ActionButton v-if="!isRequests" action="text-times" size="sm" :title="w('Each :person gets times for their usual :visit')" @click="textTimesToMany"
                                    >Text times to {{ picked.length }}</ActionButton
                                >
                            </template>
                        </div>

                        <p v-if="!rows.length" class="inbox-empty">
                            <i class="ti ti-mood-smile" aria-hidden="true"></i>
                            {{
                                showAutoApproved
                                    ? "The clinic's rules approved nothing in the last 7 days."
                                    : tab === 'done'
                                      ? 'Nothing done yet today.'
                                      : "Nothing here. Calls Pulse can't finish and visits waiting for approval land in this inbox."
                            }}
                        </p>

                        <InfiniteScroll v-else :key="tab + JSON.stringify($props.filters)" data="items" items-element="#inboxRows" :buffer="300" preserve-url>
                            <ul id="inboxRows" class="inbox-rows">
                                <template v-for="row in rows" :key="row.ulid">
                                    <li v-if="row.startsGroup" class="inbox-group" :class="{ 'is-late': row.group === 'Overdue' }">{{ row.group }}</li>
                                    <li class="inbox-row" :class="[`is-${row.priority}`, { 'is-selected': row.ulid === selected, 'is-done': row.is_done }]">
                                        <input v-if="canPick" v-model="picked" class="form-check-input" type="checkbox" :value="row.ulid" :aria-label="`Select ${row.who}`" />
                                        <button type="button" class="inbox-row-open" @click="open(row)">
                                            <span class="inbox-dot" aria-hidden="true"></span>
                                            <span class="inbox-row-text">
                                                <b
                                                    :class="{ 'is-unverified': row.who_is_unverified }"
                                                    :title="row.who_is_unverified ? 'The name the caller gave (not verified)' : null"
                                                    >{{ row.who }}</b
                                                >
                                                <small>{{ row.what }}</small>
                                                <span v-if="row.context.length" class="inbox-row-context">
                                                    <span v-for="fact in row.context" :key="fact.text" :class="{ 'is-warning': fact.tone === 'warning' }"
                                                        ><i v-if="fact.tone === 'warning'" class="ti ti-alert-triangle" aria-hidden="true"></i>{{ fact.text }}</span
                                                    >
                                                </span>
                                            </span>
                                            <span v-if="row.status_label" class="inbox-claimed">{{ row.status_label }}</span>
                                            <span v-if="row.contacts > 1" class="inbox-count" :title="`${row.contacts} calls from this person`">×{{ row.contacts }}</span>
                                            <span
                                                v-if="row.texted && row.texted !== 'picked'"
                                                class="inbox-texted-chip"
                                                :class="`is-${row.texted}`"
                                                :title="row.is_waiting ? `Back in the list ${row.retry_at} if nothing is picked` : null"
                                                >{{ TEXTED[row.texted] }}</span
                                            >
                                            <span v-if="row.is_waiting && !['sent', 'opened'].includes(row.texted)" class="inbox-retry" :title="`${row.tries} of 3 tries`">{{
                                                row.retry_at
                                            }}</span>
                                            <span
                                                v-if="row.claimed_by"
                                                class="inbox-claimed"
                                                :class="{ 'is-mine': row.is_mine }"
                                                :title="row.is_mine ? 'Claimed by you' : 'Claimed'"
                                                >{{ row.claimed_by }}</span
                                            >
                                            <span class="inbox-age" :class="ageTone(row)">{{ waited(row.waiting_minutes) }}</span>
                                        </button>
                                    </li>
                                </template>
                            </ul>
                        </InfiniteScroll>
                    </section>

                    <!-- the detail pane -->
                    <section class="inbox-detail" aria-label="Details" aria-live="polite">
                        <div v-if="focusing" class="inbox-focus-bar">
                            <span><i class="ti ti-phone-outgoing" aria-hidden="true"></i> Calling one at a time · {{ Math.max(ready - 1, 0) }} more after this</span>
                            <ActionButton action="close" size="sm" @click="stopFocus">Back to the list</ActionButton>
                        </div>
                        <p v-if="caughtUp && !selected" class="inbox-hint"><i class="ti ti-mood-smile" aria-hidden="true"></i> All caught up. Nothing else to call right now.</p>
                        <p v-else-if="!selected" class="inbox-hint">
                            <i class="ti ti-hand-click" aria-hidden="true"></i> Pick a line to see it here.
                            <span class="inbox-keys"
                                ><kbd>j</kbd>/<kbd>k</kbd> move · <kbd>1</kbd>–<kbd>4</kbd> how the call went · <kbd>a</kbd> approve · <kbd>n</kbd> next call</span
                            >
                        </p>
                        <p v-else-if="!detail" class="inbox-hint">Loading…</p>
                        <template v-else>
                            <header class="inbox-detail-head">
                                <ActionButton action="previous" size="sm" icon-only label="Back to the list" class="inbox-back" @click="closePane" />
                                <div>
                                    <p class="inbox-meta">
                                        <span
                                            v-if="detail.priority_label"
                                            class="status"
                                            :class="detail.priority === 'stat' ? 'tone-danger' : detail.priority === 'high' ? 'tone-warning' : 'tone-secondary'"
                                            >{{ detail.priority_label }}</span
                                        >
                                        <span>{{ detail.request ? `Requested by ${detail.request.booked_by}` : (detail.reason ?? detail.type) }}</span>
                                        <span v-if="detail.rule">· {{ detail.rule }}</span>
                                    </p>
                                    <h2>{{ detail.request?.title ?? detail.title }}</h2>
                                    <p class="inbox-from">{{ detail.request ? `${detail.request.when} · ${detail.request.where}` : detail.created }}</p>
                                </div>
                            </header>

                            <!-- someone in crisis: the call comes first, one tap on a phone -->
                            <a v-if="detail.priority === 'stat' && !detail.done && (detail.callback_tel || detail.patient?.phone)" :href="`tel:${detail.callback_tel ?? detail.patient.phone}`" class="inbox-crisis-call">
                                <i class="ti ti-phone-call" aria-hidden="true"></i>
                                <span>Call {{ detail.patient?.name ?? 'them' }} now<small>{{ detail.callback_phone ?? detail.patient.phone }}</small></span>
                            </a>

                            <dl v-if="detail.patient || detail.callback_phone" class="visit-facts inbox-facts">
                                <template v-if="detail.patient">
                                    <dt>{{ w(':Person') }}</dt>
                                    <dd>
                                        <Link :href="`/patients/${detail.patient.ulid}`" class="plain-link">{{ detail.patient.name }}</Link>
                                        <button v-if="!detail.done" type="button" class="plain-link inbox-unlink" @click="unlinkPatient">Not them?</button>
                                        <Link v-if="detail.can_book" :href="`/appointments/calendar?view=week&book=${detail.patient.ulid}`" class="plain-link inbox-book">
                                            <i class="ti ti-calendar-plus" aria-hidden="true"></i> {{ w('Book :visit') }}
                                        </Link>
                                    </dd>
                                    <dt>Chart</dt>
                                    <dd>{{ detail.patient.detail }}</dd>
                                </template>
                                <template v-if="detail.patient?.phone && detail.patient.phone !== detail.callback_phone">
                                    <dt>Phone</dt>
                                    <dd>
                                        <a :href="`tel:${detail.patient.phone}`">{{ detail.patient.phone }}</a>
                                    </dd>
                                </template>
                                <template v-if="detail.callback_phone">
                                    <dt>Call back</dt>
                                    <dd>
                                        <a :href="`tel:${detail.callback_tel}`">{{ detail.callback_phone }}</a>
                                        <small v-if="detail.callback_not_on_chart" class="inbox-hint-inline">not on their chart</small>
                                    </dd>
                                </template>
                                <template v-if="detail.claimed_by">
                                    <dt>Claimed by</dt>
                                    <dd>{{ detail.is_mine ? 'You' : detail.claimed_by }}</dd>
                                </template>
                            </dl>
                            <p v-if="detail.request?.note" class="inbox-note">"{{ detail.request.note }}"</p>
                            <p v-if="detail.request?.moves_from" class="inbox-risk is-confirmed">
                                <i class="ti ti-switch-horizontal" aria-hidden="true"></i> {{ w('A move: their :visit') }} {{ detail.request.moves_from }} stays until you answer. Approve cancels it; decline keeps it.
                            </p>
                            <p v-if="detail.request?.cant_keep" class="inbox-risk">
                                <i class="ti ti-calendar-off" aria-hidden="true"></i> {{ detail.request.cant_keep }}: it can't be approved. Offer other times or decline.
                            </p>
                            <section v-if="detail.request?.checks.length" class="inbox-checks" aria-label="What the clinic's rules checked">
                                <h3>{{ detail.request.auto_approved ? "Approved by the clinic's rules" : 'Why it waits for you' }}</h3>
                                <ul>
                                    <li v-for="check in detail.request.checks" :key="check.key" :class="check.passed ? 'is-passed' : 'is-failed'">
                                        <i class="ti" :class="check.passed ? 'ti-circle-check' : 'ti-circle-x'" aria-hidden="true"></i> {{ check.label }}
                                    </li>
                                </ul>
                            </section>
                            <p v-if="detail.request?.answer_by" class="form-note">Answer {{ detail.request.answer_by }}, or the clinic's rule for unanswered requests applies.</p>

                            <p v-if="detail.identity_confirmed" class="inbox-risk is-confirmed">
                                <i class="ti ti-shield-check" aria-hidden="true"></i> Confirmed with a code texted to the phone on the chart · {{ detail.identity_confirmed.by }}
                                {{ detail.identity_confirmed.at }}
                            </p>
                            <section v-else-if="detail.risk?.length" class="inbox-risk" aria-label="Check who you're talking to">
                                <p class="mb-1"><i class="ti ti-alert-triangle" aria-hidden="true"></i> <b>Check who you're talking to before discussing anything</b></p>
                                <ul>
                                    <li v-for="reason in detail.risk" :key="reason">{{ reason }}</li>
                                </ul>
                                <ActionButton v-if="detail.can_send_code && !codeSent" action="send-code" size="sm" :disabled="sendCodeForm.processing" @click="sendCode" />
                                <form v-if="codeSent" class="inbox-risk-code" novalidate @submit.prevent="checkCode">
                                    <input
                                        v-model="codeForm.code"
                                        class="form-control form-control-sm"
                                        :class="{ 'is-invalid': codeForm.errors.code }"
                                        inputmode="numeric"
                                        autocomplete="one-time-code"
                                        maxlength="8"
                                        placeholder="Code they read to you"
                                        aria-label="Code they read to you"
                                    />
                                    <ActionButton action="confirm" size="sm" type="submit" :disabled="codeForm.processing">Check</ActionButton>
                                    <button type="button" class="plain-link" @click="sendCode">Send another</button>
                                </form>
                                <p v-if="codeForm.errors.code || sendCodeForm.errors.code" class="inbox-offer-error">{{ codeForm.errors.code ?? sendCodeForm.errors.code }}</p>
                                <p v-else-if="!detail.can_send_code && detail.patient" class="form-note mb-0">
                                    No phone on the chart takes texts: ask questions only they would know, or call the number on the chart.
                                </p>
                            </section>

                            <section v-if="!detail.patient && !detail.request && !detail.done" class="inbox-who" aria-label="Who is calling">
                                <p v-if="detail.charts_on_number !== null" class="inbox-who-said">
                                    {{ detail.charts_on_number ? `${detail.charts_on_number} chart(s) on file with this number.` : 'No chart on file with this number.' }} Find
                                    theirs by name.
                                </p>
                                <p v-else class="inbox-who-said">
                                    <template v-if="detail.caller_name"
                                        >Says they're <b>{{ detail.caller_name }}</b> · not verified</template
                                    >
                                    <template v-else>Didn't give a name.</template>
                                </p>
                                <template v-if="detail.candidates.length">
                                    <p class="form-note mb-1">On file with this number. Is it one of them?</p>
                                    <ul class="patient-matches is-inline">
                                        <li v-for="c in detail.candidates" :key="c.ulid">
                                            <button type="button" @click="linkPatient(c.ulid)">
                                                <span
                                                    ><b>{{ c.name }}</b> <small>{{ c.detail }}</small></span
                                                >
                                                <span class="inbox-who-tags">
                                                    <em v-if="c.name_matches" class="status tone-success">Name matches</em>
                                                    <small>{{ c.on === 'callback' ? 'callback number' : 'called from' }}</small>
                                                </span>
                                            </button>
                                        </li>
                                    </ul>
                                </template>
                                <label class="form-note mb-1 mt-2 d-block" for="chartSearch">{{ detail.candidates.length ? 'Someone else?' : 'Find their chart' }}</label>
                                <input
                                    id="chartSearch"
                                    v-model="chartSearch"
                                    type="search"
                                    class="form-control form-control-sm"
                                    :placeholder="showMrn() ? 'Name, MRN or phone' : 'Name or phone'"
                                    autocomplete="off"
                                />
                                <ul v-if="chartMatches.length" class="patient-matches is-inline">
                                    <li v-for="m in chartMatches" :key="m.ulid">
                                        <button type="button" @click="linkPatient(m.ulid)">
                                            <span
                                                ><b>{{ m.name }}</b> <small>{{ m.detail }}</small></span
                                            >
                                            <small>Link</small>
                                        </button>
                                    </li>
                                </ul>
                            </section>

                            <ol v-if="detail.tries?.length" class="inbox-tries" aria-label="Tries so far">
                                <li v-for="(attempt, index) in detail.tries" :key="index">
                                    <b>{{ attempt.outcome }}</b> · {{ attempt.by }} {{ attempt.at }}<span v-if="attempt.note">: {{ attempt.note }}</span>
                                </li>
                                <li v-if="detail.retry_at" class="is-next">Next try {{ detail.retry_at }} ({{ detail.tries.length }} of {{ detail.max_tries }})</li>
                            </ol>

                            <div v-if="detail.texted_times" class="inbox-texted">
                                <p class="form-note mb-1">
                                    <i class="ti ti-message-dots" aria-hidden="true"></i> Times texted {{ detail.texted_times.sent
                                    }}<template v-if="detail.texted_times.is_expired"> · the link has expired</template>
                                </p>
                                <ul>
                                    <li v-for="(t, index) in detail.texted_times.times" :key="index" :class="{ 'is-picked': t.is_picked }">
                                        {{ t.when }}<b v-if="t.is_picked"> · picked</b>
                                    </li>
                                </ul>
                            </div>

                            <ul v-if="detail.notes?.length" class="inbox-notes" aria-label="Notes">
                                <li v-for="(note, n) in detail.notes" :key="n">
                                    <i class="ti ti-note" aria-hidden="true"></i> {{ note.body }} <small>· {{ note.by }}, {{ note.at }}</small>
                                </li>
                            </ul>

                            <p v-if="!detail.texts?.length && detail.can_text && !detail.done && !detail.text_blocked && !writingText" class="inbox-text-start">
                                <ActionButton action="text" size="sm" @click="writingText = true">Text them</ActionButton>
                            </p>
                            <section v-else-if="detail.texts?.length || writingText" class="inbox-conversation" aria-label="Texts">
                                <p class="form-note mb-2"><i class="ti ti-message" aria-hidden="true"></i> Texts with {{ detail.callback_phone }}</p>
                                <div v-if="detail.texts.length" class="transcript">
                                    <p v-for="(text, t) in detail.texts" :key="t" class="transcript-line" :class="[`is-${text.from}`, { 'is-failed': text.failed }]">
                                        <b>{{ text.from === 'patient' ? w(':Person') : text.by }} · {{ text.at }}<template v-if="text.failed"> · not delivered</template></b>
                                        {{ text.body }}
                                    </p>
                                </div>
                                <p v-if="detail.text_blocked" class="form-note mt-2">{{ detail.text_blocked }}</p>
                                <form v-else-if="detail.can_text" class="inbox-reply" novalidate @submit.prevent="sendText">
                                    <textarea
                                        v-model="textForm.body"
                                        v-autofocus
                                        class="form-control form-control-sm"
                                        :class="{ 'is-invalid': textForm.errors.body }"
                                        rows="2"
                                        :maxlength="detail.text_max"
                                        placeholder="Text them back…"
                                        :aria-label="w('Text to the :person')"
                                        @keydown.ctrl.enter="sendText"
                                        @keydown.meta.enter="sendText"
                                    ></textarea>
                                    <div class="inbox-reply-foot">
                                        <small class="inbox-reply-count">{{ textForm.body.length }} / {{ detail.text_max }} · signed with the clinic's name</small>
                                        <ActionButton action="text" size="sm" :disabled="!textForm.body.trim() || textForm.processing" @click="sendText">Text</ActionButton>
                                    </div>
                                    <p v-if="textForm.errors.body" class="invalid-feedback d-block">{{ textForm.errors.body }}</p>
                                </form>
                            </section>

                            <div v-for="(conversation, index) in detail.conversations" :key="index" class="inbox-conversation">
                                <p class="form-note mb-2">
                                    {{ conversation.channel === 'voice' ? 'Call' : 'Text' }} with Pulse · {{ conversation.started }}
                                    <template v-if="detail.conversations.length > 1"> · {{ index + 1 }} of {{ detail.conversations.length }}</template>
                                </p>
                                <p v-if="conversation.summary" class="inbox-summary">{{ conversation.summary }}</p>
                                <div class="transcript">
                                    <p v-for="(message, m) in conversation.messages" :key="m" class="transcript-line" :class="`is-${message.speaker}`">
                                        <b>{{ message.speaker === 'agent' ? 'Pulse' : conversation.channel === 'voice' ? 'Caller' : w(':Person') }}</b>
                                        {{ message.content }}
                                    </p>
                                </div>
                            </div>

                            <p v-if="detail.done" class="form-note">Done by {{ detail.done.by }} {{ detail.done.at }}: {{ detail.done.resolution }}</p>

                            <p v-if="detail.request?.status_label" class="form-note">{{ w('This :visit is') }} {{ detail.request.status_label.toLowerCase() }}.</p>
                            <section v-if="isWaitingRequest && requestOffer" class="inbox-offer-preview" aria-label="Times to offer">
                                <p v-if="!requestOffer.times.length" class="form-note">{{ w('No open times for this :visit in the next weeks: decline, and they\'re asked to call.') }}</p>
                                <template v-else>
                                    <h3>Texted to pick from</h3>
                                    <label v-for="time in requestOffer.times" :key="time.starts_at + time.provider" class="form-check">
                                        <input v-model="requestOffer.kept" class="form-check-input" type="checkbox" :value="time.starts_at + time.provider" />
                                        <span class="form-check-label">{{ time.when }} · {{ time.with }}</span>
                                    </label>
                                    <blockquote class="inbox-offer-text">{{ requestOffer.message }}</blockquote>
                                </template>
                            </section>
                            <footer v-if="isWaitingRequest" class="inbox-detail-actions">
                                <ActionButton action="cancel-visit" size="sm" title="Cancel it and text them to call" @click="decline">Decline</ActionButton>
                                <ActionButton v-if="!requestOffer" action="text-times" size="sm" title="See a few open times to text them instead" @click="previewRequestTimes">Offer other times</ActionButton>
                                <ActionButton v-else action="text-times" size="sm" :disabled="!requestOffer.kept.length" @click="offerTimes">Text {{ requestOffer.kept.length }} times</ActionButton>
                                <ActionButton action="confirm" size="sm" :disabled="Boolean(detail.request.cant_keep)" @click="approve([detail.request.appointment])">Approve</ActionButton>
                            </footer>
                            <footer v-else-if="detail.request?.can_withdraw" class="inbox-detail-actions">
                                <ActionButton action="cancel-visit" size="sm" :title="w('Cancel the :visit and text the :person to call')" @click="withdraw">{{ w('Cancel :visit') }}</ActionButton>
                            </footer>
                            <footer v-else-if="detail.is_callback" class="inbox-outcome">
                                <p class="inbox-outcome-ask">How did it go?</p>
                                <div class="inbox-outcome-chips" role="group" aria-label="How did it go">
                                    <button
                                        v-for="(outcome, index) in detail.outcomes"
                                        :key="outcome.value"
                                        type="button"
                                        class="outcome-chip"
                                        :class="`is-${outcome.value}`"
                                        :disabled="outcomeForm.processing"
                                        @click="recordOutcome(outcome.value)"
                                    >
                                        <i class="ti" :class="OUTCOME_ICONS[outcome.value]" aria-hidden="true"></i> {{ outcome.label }} <kbd>{{ index + 1 }}</kbd>
                                    </button>
                                    <button
                                        v-if="detail.can_text_times"
                                        type="button"
                                        class="outcome-chip is-text_times"
                                        :class="{ 'is-on': offering }"
                                        @click="offering ? (offering = false) : openOffer()"
                                    >
                                        <i class="ti ti-message-dots" aria-hidden="true"></i> Text times <kbd>5</kbd>
                                    </button>
                                </div>
                                <input
                                    v-model="outcomeForm.note"
                                    class="form-control form-control-sm"
                                    maxlength="255"
                                    placeholder="Note (optional), e.g. booked Thursday at 10"
                                    aria-label="Note"
                                />
                                <button v-if="detail.can_end_care" type="button" class="inbox-end-care" @click="endingCare = true">
                                    <i class="ti ti-door-exit" aria-hidden="true"></i> Not continuing? End their care
                                </button>

                                <form v-if="offering" class="inbox-offer" novalidate @submit.prevent="textTimes">
                                    <div class="inbox-offer-choices">
                                        <select v-model="offerForm.appointment_type" class="form-select form-select-sm" :aria-label="w(':Visit')">
                                            <option value="" disabled>{{ w(':Visit…') }}</option>
                                            <option v-for="t in offerTypes" :key="t.value" :value="t.value">{{ t.label }}</option>
                                        </select>
                                        <select v-model="offerForm.provider" class="form-select form-select-sm" aria-label="With">
                                            <option value="">Anyone</option>
                                            <option v-for="p in offerProviders" :key="p.value" :value="p.value">{{ p.label }}</option>
                                        </select>
                                        <select v-if="offerModes.length > 1" v-model="offerForm.visit_mode" class="form-select form-select-sm" aria-label="How">
                                            <option v-for="m in offerModes" :key="m.value" :value="m.value">{{ m.label }}</option>
                                        </select>
                                    </div>
                                    <p v-if="!detail.offer_defaults" class="form-note mb-0">{{ w('No earlier :visit to go by: pick the :visit.') }}</p>
                                    <p v-if="!offerPreview && offerForm.appointment_type" class="form-note mb-0">Finding times…</p>
                                    <template v-else-if="offerPreview">
                                        <ul v-if="offerPreview.times.length" class="inbox-offer-times">
                                            <li v-for="t in offerPreview.times" :key="t.starts_at + t.provider">
                                                <b>{{ t.when }}</b> · {{ t.with }}
                                            </li>
                                        </ul>
                                        <p v-else class="inbox-offer-error">{{ w('No open times in the next two weeks for this :visit.') }}</p>
                                        <p v-if="offerPreview.message" class="inbox-offer-message">{{ offerPreview.message }}</p>
                                    </template>
                                    <label class="form-check mb-0">
                                        <input v-model="offerForm.tried_calling" class="form-check-input" type="checkbox" />
                                        <span class="form-check-label">I tried calling first (counts as no answer)</span>
                                    </label>
                                    <p v-if="offerForm.errors.times || offerForm.errors.appointment_type" class="inbox-offer-error">
                                        {{ offerForm.errors.times ?? offerForm.errors.appointment_type }}
                                    </p>
                                    <div class="inbox-offer-actions">
                                        <ActionButton action="text-times" size="sm" type="submit" :disabled="offerForm.processing || !offerPreview?.times.length"
                                            >Send this text</ActionButton
                                        >
                                        <ActionButton action="cancel" size="sm" @click="offering = false" />
                                    </div>
                                </form>
                                <ActionButton v-if="!detail.claimed_by || detail.is_mine" action="edit" size="sm" @click="claim">{{
                                    detail.is_mine ? 'Give back' : 'Claim'
                                }}</ActionButton>
                            </footer>
                        </template>
                    </section>
                </div>
            </Card>
        </div>

        <EndCareModal
            v-if="detail?.patient"
            v-model="endingCare"
            :client="{ ulid: detail.patient.ulid, name: detail.patient.name }"
            :task="detail.ulid"
            :reasons="endedCareReasons ?? []"
            @ended="afterAction"
        />
    </AppPage>
</template>
