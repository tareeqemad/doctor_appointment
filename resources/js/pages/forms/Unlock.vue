<script setup>
import AuthSubmit from '@/components/auth/AuthSubmit.vue';
import GuestShell from '@/components/auth/GuestShell.vue';
import PulseBuddy from '@/components/auth/PulseBuddy.vue';
import DateInput from '@/components/DateInput.vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
    token: String,
    clinic: String,
});

const form = useForm({ date_of_birth: '' });
const unlock = () => form.post(`/f/${props.token}/unlock`, { preserveScroll: true });
const today = new Date().toISOString().slice(0, 10);
</script>

<template>
    <GuestShell :title="`Your forms · ${clinic}`">
        <template #art>
            <div class="booking-art">
                <PulseBuddy :mood="form.errors.date_of_birth ? 'sad' : 'looking'" :message="form.errors.date_of_birth ? 'Hmm, that’s not it.' : 'Your forms are private. Let’s make sure it’s you.'" />
            </div>
        </template>

        <h1>Your forms</h1>
        <p class="login-sub">{{ clinic }} asked you to fill in a few forms. To keep them private, enter your date of birth first.</p>

        <form class="w-100" novalidate @submit.prevent="unlock">
            <label class="login-field">
                <span>Date of birth</span>
                <div class="login-input booking-date"><DateInput v-model="form.date_of_birth" :max-date="today" /></div>
            </label>
            <p v-if="form.errors.date_of_birth" class="booking-hint is-error">{{ form.errors.date_of_birth }}</p>
            <AuthSubmit :state="form.processing ? 'loading' : 'idle'" :labels="{ idle: 'Open my forms', loading: 'Checking' }" />
        </form>
    </GuestShell>
</template>
