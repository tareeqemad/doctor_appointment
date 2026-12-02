<script setup>
import { useWords } from '@/composables/useWords';
import ActionButton from '@/components/ActionButton.vue';
import Card from '@/components/Card.vue';
import IndexTable from '@/components/index/IndexTable.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const { w } = useWords();

const props = defineProps({
    upload: Object,
    showing: String,
    sessions: Object,
    total: Number,
});

const ready = computed(() => props.upload.counts.pending ?? 0);
const notImported = computed(() => props.upload.counts.failed ?? 0);
const isBooking = computed(() => props.upload.status === 'importing');
/** Working in the background (checking or booking): the page looks again every few seconds. */
const isBusy = computed(() => isBooking.value || !!props.upload.checking);

/** What Book does, said plainly: "Book 8 sessions, cancel 7". */
const doLabel = computed(() => {
    const { book = 0, move = 0, cancel = 0 } = props.upload.summary.actions ?? {};
    const parts = [book && `book ${book} ${book === 1 ? ':visit' : ':visits'}`, move && `move ${move}`, cancel && `cancel ${cancel}`].filter(Boolean);
    const text = parts.join(', ');
    return w(text.charAt(0).toUpperCase() + text.slice(1));
});

/** Which sessions the list shows: a fresh list from the server, a page at a time. */
const show = (key) => router.get(`/settings/import/calendar/${props.upload.id}`, { show: key }, { preserveState: true, preserveScroll: true, only: ['sessions', 'total', 'showing'], reset: ['sessions'] });

/** The old calendar's words, when they say more than the client's name. */
const differs = (session) => session.client && session.entry.trim() !== '' && session.entry.trim().toLowerCase() !== session.client.toLowerCase();

const busy = ref(false);
const post = (step) => router.post(`/settings/import/calendar/${props.upload.id}/${step}`, {}, { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });

let timer = null;
watch(
    isBusy,
    (working) => {
        clearInterval(timer);
        if (working) timer = setInterval(() => router.reload({ only: ['upload', 'sessions', 'total'], reset: ['sessions'] }), 3000);
    },
    { immediate: true },
);
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <SettingsLayout :title="w(':Visits ahead from the old calendar')" bare>
        <Card :title="upload.from">
            <p class="form-note">
                <i class="ti ti-calendar-event" aria-hidden="true"></i>
                {{ upload.provider }}'s calendar · {{ upload.remind ? 'Vistora texts their reminders' : 'no reminders from Vistora' }}
            </p>

            <p v-if="upload.replaced_by" class="form-note">
                <i class="ti ti-history" aria-hidden="true"></i>
                A newer read of this calendar decides now. <Link :href="`/settings/import/calendar/${upload.replaced_by}`" class="plain-link">Open the newest</Link>
            </p>
            <p v-else-if="upload.checking" class="import-progress">
                <i class="ti ti-loader" aria-hidden="true"></i>
                {{ w(`Checking the :visits… ${upload.checking.done.toLocaleString()} of ${upload.checking.of.toLocaleString()}. You can leave this page.`) }}
            </p>
            <p v-else-if="isBooking" class="import-progress">
                <i class="ti ti-loader" aria-hidden="true"></i>
                {{ w(`Booking the :visits… ${upload.booking.done.toLocaleString()} of ${upload.booking.of.toLocaleString()}. You can leave this page.`) }}
            </p>
            <template v-else-if="!upload.checked">
                <p class="form-note is-warning">
                    <i class="ti ti-alert-triangle" aria-hidden="true"></i>
                    {{ upload.check_stopped ? 'The check stopped before the end.' : 'It stopped partway: what was booked stays.' }} Check again, then book what is ready.
                </p>
                <div class="import-actions">
                    <ActionButton action="check" :disabled="busy" @click="post('check')">Check again</ActionButton>
                </div>
            </template>
            <template v-else>
                <p>
                    <b>{{ ready }}</b> {{ w('ready') }}<template v-if="upload.counts.imported">, <b>{{ upload.counts.imported }}</b> {{ w('brought over') }}</template
                    ><template v-if="notImported">, <b>{{ notImported }}</b> not (why is below each)</template>.
                    <template v-if="ready">{{ w('Each new :visit is booked on the same day and time as in the old calendar; one moved or cancelled there since an earlier import is moved or cancelled here.') }}</template>
                </p>
                <p v-if="upload.remind && ready && upload.summary.cannot_text" class="form-note is-warning">
                    <i class="ti ti-message-off" aria-hidden="true"></i>
                    {{ w(`${upload.summary.cannot_text} of these ${upload.summary.clients} :people have no number that takes texts: Vistora can't remind them. Keep the old system's reminders on for them, or ask them to agree to texts.`) }}
                </p>
                <div class="import-actions">
                    <ActionButton v-if="ready" action="import" :disabled="busy" @click="post('run')">{{ doLabel }}</ActionButton>
                    <ActionButton action="check" subtle :disabled="busy" @click="post('check')">Check again</ActionButton>
                </div>
                <p v-if="notImported" class="form-note mt-2">{{ w('Imported a missing :person, resumed care or freed a time? Check again, then book what became ready.') }}</p>
            </template>
        </Card>

        <Card v-if="!upload.checking" :title="w(':Visits')" class="mt-3" flush>
            <template #actions>
                <div class="segmented is-small" role="radiogroup" aria-label="Show">
                    <button v-for="(label, key) in { all: 'All', pending: 'Ready', failed: 'Not imported' }" :key="key" type="button" role="radio" :aria-checked="showing === key" :class="{ 'is-current': showing === key }" @click="show(key)">
                        {{ label }}
                    </button>
                </div>
            </template>
            <IndexTable :key="showing" data="sessions" :rows="sessions.data" :total="total" :noun="w(':visit')" row-key="line" :columns="['When', w(':Person'), w(':Visit'), '']" :empty-message="w('No :visits here.')">
                <template #row="{ row: session }">
                    <td class="text-nowrap">
                        <span class="cell-main">{{ session.when ?? '—' }}</span>
                        <span v-if="session.minutes" class="cell-sub">{{ session.minutes }} min</span>
                    </td>
                    <!-- who it's with and how that was found; the old calendar's words when they say more; why, or what booking does -->
                    <td>
                        <span class="cell-main">{{ session.client ?? session.entry }}</span>
                        <span v-if="session.by || differs(session)" class="cell-sub">
                            <template v-if="session.by">{{ session.by === 'id' ? 'by their ID' : 'by name' }}</template
                            ><template v-if="session.by && differs(session)"> · </template
                            ><template v-if="differs(session)">“{{ session.entry }}”</template>
                        </span>
                        <span v-if="session.why" class="cell-sub">{{ session.why }}</span>
                        <span v-else-if="session.note" class="cell-sub" :class="{ 'is-warning': session.action !== 'book' }">{{ session.note }}</span>
                    </td>
                    <td>{{ session.type }}</td>
                    <td><StatusBadge :status="session.status" /></td>
                </template>
            </IndexTable>
        </Card>

        <p class="mt-3"><Link href="/settings/import" class="plain-link">← All imports</Link></p>
    </SettingsLayout>
</template>
