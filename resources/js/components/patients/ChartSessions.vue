<!--
    A client's sessions on their chart: ahead (the next one first, with when and where to open it) or
    past (each with its note, for whoever writes notes). One list at a time, chosen above it.
-->
<script setup>
import ActionButton from '@/components/ActionButton.vue';
import Card from '@/components/Card.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { useWords } from '@/composables/useWords';
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const { w } = useWords();

const props = defineProps({
    patientUlid: { type: String, required: true },
    upcoming: { type: Array, required: true },
    past: { type: Array, required: true },
    counts: { type: Object, required: true },
    canBook: Boolean,
});
const emit = defineEmits(['book']);

const shown = ref(props.upcoming.length || !props.past.length ? 'upcoming' : 'past');
const next = computed(() => props.upcoming[0]);
const later = computed(() => props.upcoming.slice(1));
const rows = computed(() => (shown.value === 'upcoming' ? later.value : props.past));
const total = computed(() => props.counts[shown.value]);
const listed = computed(() => (shown.value === 'upcoming' ? props.upcoming : props.past).length);
</script>

<template>
    <Card :title="w(':Visits')">
        <template #actions>
            <div class="segmented" role="group" :aria-label="w(':Visits')">
                <button type="button" :class="{ 'is-current': shown === 'upcoming' }" :aria-pressed="shown === 'upcoming'" @click="shown = 'upcoming'">Upcoming <span>{{ counts.upcoming }}</span></button>
                <button type="button" :class="{ 'is-current': shown === 'past' }" :aria-pressed="shown === 'past'" @click="shown = 'past'">Past <span>{{ counts.past }}</span></button>
            </div>
        </template>

        <template v-if="shown === 'upcoming'">
            <div v-if="next" class="chart-next">
                <div class="chart-next-when">
                    <small>{{ w('Next :visit') }} · {{ next.starts_in }}</small>
                    <b>{{ next.date }} · {{ next.time }}</b>
                    <span>{{ next.what }}<template v-if="next.with"> with {{ next.with }}</template> · {{ next.where }}</span>
                    <small v-if="next.together" class="chart-together"><i class="ti ti-users" aria-hidden="true"></i> {{ next.together }}</small>
                </div>
                <div class="chart-next-aside">
                    <StatusBadge :status="next.status" />
                    <a :href="next.calendar" class="plain-link">Open in calendar</a>
                </div>
            </div>
            <div v-else class="chart-empty">
                <p>Nothing booked ahead.</p>
                <ActionButton v-if="canBook" action="book" size="sm" subtle @click="emit('book')">{{ w('Book :visit') }}</ActionButton>
            </div>
        </template>
        <p v-else-if="!past.length" class="chart-empty">{{ w('No :visits yet.') }}</p>

        <ul v-if="rows.length" class="chart-sessions">
            <li v-for="session in rows" :key="session.ulid">
                <span class="chart-session-what">
                    <a :href="session.calendar" class="chart-session-when">{{ session.date }} · {{ session.time }}</a>
                    <small>{{ session.what }}<template v-if="session.with"> with {{ session.with }}</template> · {{ session.where }}</small>
                    <Link v-if="session.together" :href="`/client-groups/${session.group}`" class="chart-together"><i class="ti ti-users" aria-hidden="true"></i> {{ session.together }}</Link>
                </span>
                <span class="chart-session-marks">
                    <small v-if="session.missed" class="chart-late">Didn't come</small>
                    <small v-if="session.is_late" class="chart-late">Late cancel</small>
                    <Link v-if="session.note" :href="`/visits/${session.ulid}/note`" class="chart-note"><StatusBadge :status="session.note" /></Link>
                    <StatusBadge :status="session.status" />
                </span>
            </li>
        </ul>

        <p v-if="total > listed" class="chart-more">
            {{ shown === 'upcoming' ? `The next ${listed} of ${total}.` : `The latest ${listed} of ${total}.` }}
            <Link :href="`/patients/${patientUlid}?visits=all`" preserve-scroll preserve-state class="plain-link">Show all</Link>
        </p>
    </Card>
</template>
