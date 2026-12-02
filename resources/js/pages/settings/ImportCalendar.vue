<script setup>
import { useWords } from '@/composables/useWords';
import ActionButton from '@/components/ActionButton.vue';
import Card from '@/components/Card.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const { w } = useWords();

const props = defineProps({
    upload: Object,
    sessions: Array,
});

const ready = computed(() => props.upload.counts.pending ?? 0);
const notBooked = computed(() => props.upload.counts.failed ?? 0);

/** The list starts on what needs a look; all of it is one tap away. */
const showing = ref(notBooked.value && props.upload.status === 'done' ? 'failed' : 'all');
const shown = computed(() => (showing.value === 'all' ? props.sessions : props.sessions.filter((s) => s.status.value === showing.value)));

const booking = ref(false);
const book = () => router.post(`/settings/import/calendar/${props.upload.id}/run`, {}, { preserveScroll: true, onStart: () => (booking.value = true), onFinish: () => (booking.value = false) });
</script>

<template>
    <SettingsLayout :title="w(':Visits ahead from the old calendar')" bare>
        <Card :title="upload.from">
            <p class="form-note">
                <i class="ti ti-calendar-event" aria-hidden="true"></i>
                {{ upload.provider }}'s calendar · {{ upload.remind ? 'Vistora texts their reminders' : 'no reminders from Vistora' }}
            </p>

            <template v-if="upload.status === 'mapping'">
                <p>
                    <b>{{ ready }}</b> {{ w(ready === 1 ? ':visit ready to book' : ':visits ready to book') }}<template v-if="notBooked">, <b>{{ notBooked }}</b> not (see why below)</template>. Each is booked on
                    the same day and time, as in the old calendar.
                </p>
                <ActionButton v-if="ready" action="import" :disabled="booking" @click="book">{{ w(`Book ${ready} :visits`) }}</ActionButton>
            </template>
            <p v-else-if="upload.status === 'done'">
                <b>{{ upload.counts.imported ?? 0 }}</b> {{ w(':visits booked') }}<template v-if="notBooked">; <b>{{ notBooked }}</b> to book by hand (below)</template>.
            </p>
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
                                <span class="cell-main">{{ session.when }}</span>
                                <span class="cell-sub">{{ session.minutes }} min</span>
                            </td>
                            <!-- who it's with, as found; else the old calendar's words, and why it isn't booked -->
                            <td :data-label="w(':Person')">
                                <span class="cell-main">{{ session.client ?? session.entry }}</span>
                                <span v-if="session.why" class="cell-sub">{{ session.why }}</span>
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
