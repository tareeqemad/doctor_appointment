<script setup>
import AuthSubmit from '@/components/auth/AuthSubmit.vue';
import GuestShell from '@/components/auth/GuestShell.vue';
import PulseBuddy from '@/components/auth/PulseBuddy.vue';
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    token: String,
    clinic: String,
    visit: Object,
});

const form = useForm({});
const isCancelling = ref(false);

const isOpen = computed(() => ['confirmed', 'pending'].includes(props.visit.status));
const message = computed(() => {
    if (props.visit.status === 'cancelled') return 'This visit is cancelled. Call the clinic for a new time.';
    if (props.visit.status === 'requested') return isCancelling.value ? 'No problem. Shall I withdraw it?' : 'The clinic is still reviewing your request. I’ll text you their answer.';
    if (!isOpen.value) return 'This visit has already happened.';
    if (isCancelling.value) return 'Sorry you can’t make it. Shall I cancel it?';
    if (props.visit.is_confirmed_by_patient) return 'You’re all set. See you then!';
    return `Hi ${props.visit.first_name}! Can you make it?`;
});

const confirm = () => form.post(`/v/${props.token}/confirm`, { preserveScroll: true });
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
                <dt>With</dt>
                <dd>{{ visit.with }}</dd>
                <dt>Where</dt>
                <dd>
                    {{ visit.where }}
                    <a v-if="visit.video_url && isOpen" :href="visit.video_url" target="_blank" rel="noopener" class="login-link"> · Join video</a>
                </dd>
                <dt>Status</dt>
                <dd>
                    {{
                        visit.status === 'cancelled'
                            ? 'Cancelled'
                            : visit.status === 'requested'
                              ? 'Waiting for the clinic'
                              : visit.is_confirmed_by_patient
                                ? 'Confirmed by you'
                                : 'Booked'
                    }}
                </dd>
            </dl>

            <template v-if="isOpen && !isCancelling">
                <form v-if="!visit.is_confirmed_by_patient" class="w-100" @submit.prevent="confirm">
                    <AuthSubmit :state="form.processing ? 'loading' : 'idle'" :labels="{ idle: 'Yes, I’ll be there', loading: 'Confirming' }" />
                </form>
                <button type="button" class="login-link login-text-button mt-3" @click="isCancelling = true">I can’t make it</button>
            </template>

            <button v-if="visit.status === 'requested' && !isCancelling" type="button" class="login-link login-text-button mt-3" @click="isCancelling = true">I don’t need it any more</button>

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
