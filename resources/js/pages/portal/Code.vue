<script setup>
import { focus_first_error } from '@/autofocus';
import AuthSubmit from '@/components/auth/AuthSubmit.vue';
import PortalShell from '@/components/portal/PortalShell.vue';
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    email: String,
    minutes: Number,
});

const form = useForm({ code: '' });
const again = useForm({ email: props.email });

const state = computed(() => (form.processing ? 'loading' : form.hasErrors ? 'error' : 'idle'));
const check = () => form.post('/portal/code/check', { onError: () => focus_first_error(), onFinish: () => form.reset('code') });
const sendAgain = () => again.post('/portal/code', { preserveScroll: true });
</script>

<template>
    <PortalShell title="Check your email">
        <form novalidate @submit.prevent="check">
            <h1>Check your email</h1>
            <p class="login-sub">
                If <b>{{ email }}</b> has a portal account, a 6-digit code is on its way. It works for {{ minutes }} minutes.
            </p>

            <label class="login-field" :class="{ 'has-error': form.errors.code }">
                <span>Code</span>
                <div class="login-input">
                    <i class="ti ti-key" />
                    <input v-model="form.code" v-autofocus name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="123456" required :aria-invalid="Boolean(form.errors.code)" @input="form.clearErrors()" />
                </div>
            </label>
            <p v-if="form.errors.code" class="booking-hint is-error">{{ form.errors.code }}</p>

            <AuthSubmit :state="state" :labels="{ idle: 'Sign in', loading: 'Checking', error: 'Try again' }" />

            <div class="login-row portal-code-links">
                <Link href="/portal/login" class="login-link"><i class="ti ti-arrow-left" aria-hidden="true" /> Back</Link>
                <button type="button" class="login-link login-text-button" :disabled="again.processing" @click="sendAgain">Send a new code</button>
            </div>
            <p class="booking-hint">Nothing there? Look in your spam folder, or check the email is the one your clinic has.</p>
        </form>
    </PortalShell>
</template>
