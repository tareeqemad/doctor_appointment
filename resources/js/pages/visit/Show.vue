<script setup>
import AuthSubmit from '@/components/auth/AuthSubmit.vue';
import GuestShell from '@/components/auth/GuestShell.vue';
import PulseBuddy from '@/components/auth/PulseBuddy.vue';
import DateInput from '@/components/DateInput.vue';
import { useVideoWindow } from '@/composables/useVideoWindow';
import { get_data } from '@/helpers';
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    token: String,
    clinic: String,
    visit: Object,
});

const video = useVideoWindow();   // Join appears when the video opens, minutes before


const form = useForm({});
const isCancelling = ref(false);

const isOpen = computed(() => ['confirmed', 'pending'].includes(props.visit.status));
const message = computed(() => {
    if (props.visit.status === 'cancelled') return 'This visit is cancelled. Call the clinic for a new time.';
    if (props.visit.status === 'requested') return isCancelling.value ? 'No problem. Shall I withdraw it?' : 'The clinic is still reviewing your request. I’ll text you their answer.';
    if (!isOpen.value) return 'This visit has already happened.';
    if (isCancelling.value) return 'Sorry you can’t make it. Shall I cancel it?';
    if (isMoving.value) return 'Pick a day, then a time that suits you better.';
    if (props.visit.is_confirmed_by_patient) return 'You’re all set. See you then!';
    return `Hi ${props.visit.first_name}! Can you make it?`;
});

const confirm = () => form.post(`/v/${props.token}/confirm`, { preserveScroll: true });

// ── A new time: a day, its open times with the same provider, one picked ──
const isMoving = ref(false);
const moveDay = ref('');
const moveSlots = ref(null);
const moveForm = useForm({ starts_at: '' });
watch(moveDay, async (day) => {
    moveSlots.value = null;
    moveForm.starts_at = '';
    if (day) moveSlots.value = await get_data(`/v/${props.token}/slots`, { date: day }, { loading: false });
});
const move = () => moveForm.post(`/v/${props.token}/move`);

// a discreet client's details (who, where, the video) open with their date of birth: someone else may hold the phone
const isUnlocking = ref(false);
const unlockForm = useForm({ date_of_birth: '' });
const unlock = () => unlockForm.post(`/v/${props.token}/unlock`, { preserveScroll: true, onSuccess: () => (isUnlocking.value = false) });
const cancel = () => form.post(`/v/${props.token}/cancel`, { preserveScroll: true, onSuccess: () => (isCancelling.value = false) });
</script>

<template>
    <GuestShell :title="`Your visit · ${clinic}`">
        <template #art>
            <div class="booking-art">
                <PulseBuddy :mood="visit.status === 'cancelled' ? 'sad' : visit.is_confirmed_by_patient ? 'happy' : 'looking'" :message="message" />
            </div>
        </template>

        <div class="booking-done">
            <h1>Your visit</h1>
            <p class="login-sub">{{ clinic }}</p>

            <dl class="booking-facts">
                <dt>When</dt>
                <dd>{{ visit.when }}</dd>
                <template v-if="visit.details_locked">
                    <dt>Who and where</dt>
                    <dd><button type="button" class="login-link login-text-button" @click="isUnlocking = true">Show details</button></dd>
                </template>
                <template v-else>
                    <dt>With</dt>
                    <dd>{{ visit.with }}</dd>
                    <dt>Where</dt>
                    <dd>
                        {{ visit.where }}
                        <a v-if="video.isOpen(visit.video)" :href="visit.video.video_url" target="_blank" rel="noopener" class="login-link"> · Join video</a>
                        <template v-else-if="video.isAhead(visit.video)"> · join here from {{ visit.video.video_opens }}</template>
                    </dd>
                </template>
                <dt>Status</dt>
                <dd>
                    {{
                        visit.status === 'cancelled'
                            ? 'Cancelled'
                            : visit.status === 'requested'
                              ? 'Waiting for the clinic'
                              : visit.is_confirmed_by_patient
                                ? 'Confirmed'
                                : 'Booked'
                    }}
                </dd>
            </dl>

            <form v-if="isUnlocking" class="w-100" novalidate @submit.prevent="unlock">
                <p class="booking-hint">Your details are private. Your date of birth, to make sure it's you:</p>
                <div class="login-input booking-date"><DateInput v-model="unlockForm.date_of_birth" max-date="today" /></div>
                <p v-if="unlockForm.errors.date_of_birth" class="booking-hint is-error">{{ unlockForm.errors.date_of_birth }}</p>
                <AuthSubmit :state="unlockForm.processing ? 'loading' : 'idle'" :labels="{ idle: 'Show details', loading: 'Checking' }" />
            </form>

            <section v-if="visit.is_first && isOpen" class="booking-first">
                <h2>Before your first appointment</h2>
                <ul>
                    <li v-if="visit.forms_waiting">{{ visit.forms_waiting === 1 ? 'A form waits' : `${visit.forms_waiting} forms wait` }} for you: its link came in its own message.</li>
                    <li v-if="visit.video?.video_url">It's by video: join from this page a few minutes early, and check your camera and sound first.</li>
                    <li v-else>Plan to arrive a few minutes early.</li>
                    <li>It's fine to bring questions, or not to know yet what you want to talk about.</li>
                </ul>
            </section>

            <template v-if="isOpen && !isCancelling && !isMoving">
                <form v-if="!visit.is_confirmed_by_patient" class="w-100" @submit.prevent="confirm">
                    <AuthSubmit :state="form.processing ? 'loading' : 'idle'" :labels="{ idle: 'Yes, I’ll be there', loading: 'Confirming' }" />
                </form>
                <button v-if="visit.can_move" type="button" class="login-link login-text-button mt-3" @click="isMoving = true">Change the time</button>
                <button v-if="visit.can_cancel" type="button" class="login-link login-text-button mt-3" @click="isCancelling = true">I can’t make it</button>
                <p v-else class="booking-hint">Can’t make it? Call the clinic.</p>
            </template>

            <form v-if="isMoving" class="w-100" novalidate @submit.prevent="move">
                <label class="login-field">
                    <span>Day</span>
                    <div class="login-input booking-date"><DateInput v-model="moveDay" :min-date="visit.location_today" /></div>
                </label>
                <p v-if="moveDay && moveSlots === null" class="booking-hint">Looking for open times…</p>
                <p v-else-if="moveSlots && !moveSlots.length" class="booking-hint">Nothing open with them that day. Try another.</p>
                <div v-else-if="moveSlots" class="booking-times" role="radiogroup" aria-label="Open times">
                    <label v-for="slot in moveSlots" :key="slot.starts_at" class="booking-time" :class="{ 'is-picked': moveForm.starts_at === slot.starts_at }">
                        <input v-model="moveForm.starts_at" type="radio" name="starts_at" :value="slot.starts_at" />
                        {{ slot.time }}
                    </label>
                </div>
                <p v-if="moveForm.errors.starts_at" class="booking-hint is-error">{{ moveForm.errors.starts_at }}</p>
                <AuthSubmit v-if="moveForm.starts_at" :state="moveForm.processing ? 'loading' : 'idle'" :labels="{ idle: 'Move my visit', loading: 'Moving' }" />
                <button type="button" class="login-link login-text-button mt-3" @click="isMoving = false">Keep my time</button>
            </form>

            <button v-if="visit.status === 'requested' && visit.can_cancel && !isCancelling" type="button" class="login-link login-text-button mt-3" @click="isCancelling = true">I don’t need it any more</button>

            <template v-if="isCancelling">
                <p v-if="visit.late_cancel" class="booking-hint">This is close to the visit: {{ visit.late_cancel }}</p>
                <form class="w-100" @submit.prevent="cancel">
                    <AuthSubmit
                        :state="form.processing ? 'loading' : 'idle'"
                        :labels="visit.status === 'requested' ? { idle: 'Withdraw my request', loading: 'Withdrawing' } : { idle: 'Cancel my visit', loading: 'Cancelling' }"
                    />
                </form>
                <button type="button" class="login-link login-text-button mt-3" @click="isCancelling = false">{{ visit.status === 'requested' ? 'Keep my request' : 'Keep my visit' }}</button>
            </template>
        </div>
    </GuestShell>
</template>
