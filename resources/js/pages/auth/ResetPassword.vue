<script setup>
import { focus_first_error } from '@/autofocus';
import GuestShell from '@/components/auth/GuestShell.vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
    token: { type: String, required: true },
    email: { type: String, default: '' },
});

const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });

const submit = () =>
    form.post('/reset-password', {
        onError: () => focus_first_error(),
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
</script>

<template>
    <GuestShell title="Set your password">
        <form novalidate @submit.prevent="submit">
            <h1>Set your password</h1>
            <p class="login-sub">At least 12 characters, with upper and lower case letters and a number.</p>

            <label class="login-field" :class="{ 'has-error': form.errors.email }">
                <span>Email</span>
                <div class="login-input">
                    <i class="ti ti-mail" />
                    <input v-model="form.email" type="email" autocomplete="username" required :aria-invalid="Boolean(form.errors.email)" />
                </div>
                <small v-if="form.errors.email">{{ form.errors.email }}</small>
            </label>

            <label class="login-field" :class="{ 'has-error': form.errors.password }">
                <span>New password</span>
                <div class="login-input">
                    <i class="ti ti-lock" />
                    <input v-model="form.password" v-autofocus type="password" autocomplete="new-password" required :aria-invalid="Boolean(form.errors.password)" />
                </div>
                <small v-if="form.errors.password">{{ form.errors.password }}</small>
            </label>

            <label class="login-field">
                <span>Repeat the password</span>
                <div class="login-input">
                    <i class="ti ti-lock" />
                    <input v-model="form.password_confirmation" type="password" autocomplete="new-password" required />
                </div>
            </label>

            <button type="submit" class="login-submit" :disabled="form.processing">
                <span v-if="form.processing" class="login-spinner" />
                <i v-else class="ti ti-check" />
                Save password
            </button>
        </form>
    </GuestShell>
</template>
