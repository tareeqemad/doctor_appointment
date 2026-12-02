<script setup>
import { useWords } from '@/composables/useWords';
import ActionButton from '@/components/ActionButton.vue';
import Card from '@/components/Card.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const { w } = useWords();

const props = defineProps({
    upload: Object,
    sessions: Array,
});

const ready = computed(() => props.upload.counts.pending ?? 0);
const notImported = computed(() => props.upload.counts.failed ?? 0);
const isBooking = computed(() => props.upload.status === 'importing');

/** What Book does, said plainly: "Book 8 sessions, cancel 7". */
const doLabel = computed(() => {
    const { book = 0, move = 0, cancel = 0 } = props.upload.actions ?? {};
    const parts = [
        book && `book ${book} ${book === 1 ? ':visit' : ':visits'}`,
        move && `move ${move}`,
        cancel && `cancel ${cancel}`,
    ].filter(Boolean);
    const text = parts.join(', ');
    return w(text.charAt(0).toUpperCase() + text.slice(1));
});

/** The list starts on what needs a look; all of it is one tap away. */
const showing = ref(notImported.value ? 'failed' : 'all');
const shown = computed(() => (showing.value === 'all' ? props.sessions : props.sessions.filter((s) => s.status.value === showing.value)));

/** The old calendar's words, when they say more than the client's name. */
const differs = (session) => session.client && session.entry.trim() !== '' && session.entry.trim().toLowerCase() !== session.client.toLowerCase();

const busy = ref(false);
const post = (step) => router.post(`/settings/import/calendar/${props.upload.id}/${step}`, {}, { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });

// while it books in the background, the page looks again every few seconds
let timer = null;
watch(
    isBooking,
    (booking) => {
        clearInterval(timer);
        if (booking) timer = setInterval(() => router.reload({ only: ['upload', 'sessions'] }), 3000);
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
            <p v-else-if="isBooking" class="import-progress"><i class="ti ti-loader" aria-hidden="true"></i> {{ w('Booking the :visits… you can leave this page.') }}</p>
            <template v-else>
                <p>
                    <b>{{ ready }}</b> {{ w('ready') }}<template v-if="upload.counts.imported">, <b>{{ upload.counts.imported }}</b> {{ w('brought over') }}</template
                    ><template v-if="notImported">, <b>{{ notImported }}</b> not (why is below each)</template>.
                    <template v-if="ready">{{ w('Each new :visit is booked on the same day and time as in the old calendar; one moved or cancelled there since an earlier import is moved or cancelled here.') }}</template>
                </p>
                <p v-if="upload.remind && upload.cannot_text" class="form-note is-warning">
                    <i class="ti ti-message-off" aria-hidden="true"></i>
                    {{ w(`${upload.cannot_text} of these ${upload.clients} :people have no number that takes texts: Vistora can't remind them. Keep the old system's reminders on for them, or ask them to agree to texts.`) }}
                </p>
                <div class="import-actions">
                    <ActionButton v-if="ready" action="import" :disabled="busy" @click="post('run')">{{ doLabel }}</ActionButton>
                    <ActionButton action="check" subtle :disabled="busy" @click="post('check')">Check again</ActionButton>
                </div>
                <p v-if="notImported" class="form-note mt-2">{{ w('Imported a missing :person, resumed care or freed a time? Check again, then book what became ready.') }}</p>
            </template>
        </Card>

        <Card :title="w(':Visits')" class="mt-3" flush>
            <template #actions>
                <div class="segmented is-small" role="radiogroup" aria-label="Show">
                    <button v-for="(label, key) in { all: 'All', pending: 'Ready', failed: 'Not imported' }" :key="key" type="button" role="radio" :aria-checked="showing === key" :class="{ 'is-current': showing === key }" @click="showing = key">
                        {{ label }}
                    </button>
                </div>
            </template>
            <div class="data-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>{{ w(':Person') }}</th>
                            <th>{{ w(':Visit') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="session in shown" :key="session.line">
                            <td class="text-nowrap" data-label="When">
                                <span class="cell-main">{{ session.when ?? '—' }}</span>
                                <span v-if="session.minutes" class="cell-sub">{{ session.minutes }} min</span>
                            </td>
                            <!-- who it's with and how that was found; the old calendar's words when they say more; why, or what booking does -->
                            <td :data-label="w(':Person')">
                                <span class="cell-main">{{ session.client ?? session.entry }}</span>
                                <span v-if="session.by || differs(session)" class="cell-sub">
                                    <template v-if="session.by">{{ session.by === 'id' ? 'by their ID' : 'by name' }}</template
                                    ><template v-if="session.by && differs(session)"> · </template
                                    ><template v-if="differs(session)">“{{ session.entry }}”</template>
                                </span>
                                <span v-if="session.why" class="cell-sub">{{ session.why }}</span>
                                <span v-else-if="session.note" class="cell-sub" :class="{ 'is-warning': session.action !== 'book' }">{{ session.note }}</span>
                            </td>
                            <td :data-label="w(':Visit')">{{ session.type }}</td>
                            <td><StatusBadge :status="session.status" /></td>
                        </tr>
                        <tr v-if="!shown.length" class="index-empty-row">
                            <td colspan="4">
                                <div class="index-empty">
                                    <p>{{ w('No :visits here.') }}</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>

        <p class="mt-3"><Link href="/settings/import" class="plain-link">← All imports</Link></p>
    </SettingsLayout>
</template>
