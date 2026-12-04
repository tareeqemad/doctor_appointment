<!-- A client's sign-in: the email (the clinic's to change) and a new password. -->
<script setup>
import { focus_first_error } from '@/autofocus';
import AuthSubmit from '@/components/auth/AuthSubmit.vue';
import NewPasswordFields from '@/components/portal/NewPasswordFields.vue';
import PortalShell from '@/components/portal/PortalShell.vue';
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps({
    clinic: String,
    email: String,
    has_password: Boolean,
});

const form = useForm({ password: '', password_confirmation: '' });
const state = computed(() => (form.processing ? 'loading' : form.hasErrors ? 'error' : 'idle'));
const save = () => form.put('/portal/account/password', { preserveScroll: 'errors', onError: () => focus_first_error(), onSuccess: () => form.reset() });
</script>

<template>
    <PortalShell title="My account" :clinic="clinic" signed-in>
        <Link href="/portal" class="login-link portal-back"><i class="ti ti-arrow-left" aria-hidden="true" /> Back to your portal</Link>
        <h1>My account</h1>
        <p class="login-sub">You sign in with this email. To change it, ask {{ clinic }}.</p>

        <div class="login-field">
            <span>Email</span>
            <div class="login-input is-fixed">
                <i class="ti ti-mail" />
                <input :value="email" type="email" name="email" autocomplete="username" readonly aria-readonly="true" />
            </div>
        </div>

        <form novalidate @submit.prevent="save">
            <h2 class="portal-section-title">{{ has_password ? 'Change your password' : 'Add a password' }}</h2>
            <p v-if="!has_password" class="booking-hint">You signed in with an emailed code. With a password, you won’t need a code each time.</p>
            <NewPasswordFields :form="form" />
            <AuthSubmit :state="state" :labels="{ idle: 'Save the password', loading: 'Saving', error: 'Try again' }" />
        </form>
    </PortalShell>
</template>
