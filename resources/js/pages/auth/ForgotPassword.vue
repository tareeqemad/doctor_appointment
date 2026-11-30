<script setup>
import { focus_first_error } from '@/autofocus';
import GuestShell from '@/components/auth/GuestShell.vue';
import { Link, useForm } from '@inertiajs/vue3';

const form = useForm({ email: '' });

const submit = () => form.post('/forgot-password', { onError: () => focus_first_error() });
</script>

<template>
    <GuestShell title="Forgot password">
        <form novalidate @submit.prevent="submit">
            <h1>Forgot password</h1>
            <p class="login-sub">Enter your work email and we'll send a link to set a new password.</p>

            <label class="login-field" :class="{ 'has-error': form.errors.email }">
                <span>Email</span>
                <div class="login-input">
                    <i class="ti ti-mail" />
                    <input
                        v-model="form.email"
                        v-autofocus
                        type="email"
                        autocomplete="username"
                        placeholder="you@clinic.com"
                        required
                        :aria-invalid="Boolean(form.errors.email)"
                    />
                </div>
                <small v-if="form.errors.email">{{ form.errors.email }}</small>
            </label>

            <button type="submit" class="login-submit" :disabled="form.processing">
                <span v-if="form.processing" class="login-spinner" />
                <i v-else class="ti ti-send" />
                Send link
            </button>

            <div class="login-foot">
                <Link href="/login" class="login-link"><i class="ti ti-arrow-left" /> Back to sign in</Link>
            </div>
        </form>
    </GuestShell>
</template>
