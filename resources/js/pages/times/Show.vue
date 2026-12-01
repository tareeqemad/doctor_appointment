<script setup>
import AuthSubmit from '@/components/auth/AuthSubmit.vue';
import GuestShell from '@/components/auth/GuestShell.vue';
import PulseBuddy from '@/components/auth/PulseBuddy.vue';
import { danger_msg } from '@/helpers';
import { router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    token: String,
    clinic: String,
    first_name: String,
    picked: Object,
    times: Array,
});

const form = useForm({ time: props.times.find((t) => t.is_free)?.ulid ?? '' });
const anyFree = computed(() => props.times.some((t) => t.is_free));

const message = computed(() => {
    if (props.picked) return 'You’re booked. See you then!';
    if (!anyFree.value) return 'Those times have filled up. Please call the clinic and we’ll find another.';
    return `Hi ${props.first_name}! Which time works for you?`;
});

/** A time taken since the text was sent: say so and show what's still free. */
const pick = () =>
    form.post(`/t/${props.token}/pick`, {
        preserveScroll: true,
        onError: (errors) => {
            danger_msg(Object.values(errors)[0]);
            router.reload({ only: ['times', 'picked'], onSuccess: () => (form.time = props.times.find((t) => t.is_free)?.ulid ?? '') });
        },
    });
</script>

<template>
    <GuestShell :title="`Pick a time · ${clinic}`">
        <template #art>
            <div class="booking-art">
                <PulseBuddy :mood="picked ? 'happy' : anyFree ? 'looking' : 'sad'" :message="message" />
            </div>
        </template>

        <div class="booking-done">
            <h1>{{ picked ? 'You’re booked' : 'Pick a time' }}</h1>
            <p class="login-sub">{{ clinic }}</p>

            <dl v-if="picked" class="booking-facts">
                <dt>When</dt>
                <dd>{{ picked.when }}</dd>
                <dt>With</dt>
                <dd>{{ picked.with }}</dd>
                <dt>Where</dt>
                <dd>{{ picked.where }}</dd>
            </dl>

            <form v-else-if="anyFree" class="w-100" novalidate @submit.prevent="pick">
                <div class="booking-choices" role="radiogroup" aria-label="Times">
                    <label v-for="t in times" :key="t.ulid" class="booking-choice" :class="{ 'is-picked': form.time === t.ulid, 'is-taken': !t.is_free }">
                        <input v-model="form.time" type="radio" name="time" :value="t.ulid" :disabled="!t.is_free" />
                        <b>{{ t.when }}</b>
                        <small>{{ t.is_free ? `${t.with} · ${t.where}` : 'Just taken' }}</small>
                    </label>
                </div>
                <AuthSubmit :state="form.processing ? 'loading' : 'idle'" :labels="{ idle: 'Book this time', loading: 'Booking' }" />
            </form>

            <p v-else class="booking-hint">Please call {{ clinic }} and we’ll find a time that suits you.</p>
        </div>
    </GuestShell>
</template>
