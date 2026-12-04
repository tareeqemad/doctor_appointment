<!--
  The link in a portal invitation. step:
    new                  no account yet: choose a password, agree, in
    sign_in              this email has an account (another clinic): sign in first, then back here
    add                  signed in to that account: agree, and the clinic is added
    signed_in_elsewhere  signed in as someone else: sign out first
-->
<script setup>
import { focus_first_error } from '@/autofocus';
import AuthSubmit from '@/components/auth/AuthSubmit.vue';
import NewPasswordFields from '@/components/portal/NewPasswordFields.vue';
import PortalShell from '@/components/portal/PortalShell.vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    token: String,
    clinic: String,
    first_name: String,
    email: String,
    step: String,
    terms: String,
});

const form = useForm({ password: '', password_confirmation: '', agreed: false });
const state = computed(() => (form.processing ? 'loading' : form.hasErrors ? 'error' : 'idle'));

const accept = () => form.post(`/portal/invite/${props.token}`, { preserveScroll: 'errors', onError: () => focus_first_error() });
const signOut = () => router.post('/portal/logout');

</script>

<template>
    <PortalShell title="Your invitation" :clinic="clinic">
        <p class="portal-kicker"><i class="ti ti-mail-opened" aria-hidden="true" /> {{ clinic }} invited you</p>

        <!-- signed in as someone else -->
        <template v-if="step === 'signed_in_elsewhere'">
            <h1>Sign out first</h1>
            <p class="login-sub">
                This invitation is for <b>{{ email }}</b>, and you’re signed in to the portal with another email. Sign out, then open the link in the email again.
            </p>
            <button type="button" class="login-submit" @click="signOut">Sign out</button>
        </template>

        <!-- has an account, not signed in -->
        <template v-else-if="step === 'sign_in'">
            <h1>Welcome back</h1>
            <p class="login-sub">
                <b>{{ email }}</b> already has a portal account. Sign in, and {{ clinic }} is added to it: one account for all your clinics.
            </p>
            <Link href="/portal/login" class="login-submit">Sign in to add {{ clinic }}</Link>
        </template>

        <!-- a new account, or adding the clinic to the signed-in one -->
        <form v-else novalidate @submit.prevent="accept">
            <h1>{{ step === 'new' ? `Welcome, ${first_name}` : `Add ${clinic}` }}</h1>
            <p class="login-sub">
                {{ step === 'new' ? 'Choose a password for your client portal. You’ll fill in your details and forms there, and see your sessions.' : 'Agree below, and you’ll see this clinic in your portal.' }}
            </p>

            <div class="login-field">
                <span>Your email</span>
                <div class="login-input is-fixed">
                    <i class="ti ti-mail" />
                    <input :value="email" type="email" name="email" autocomplete="username" readonly aria-readonly="true" />
                    <i class="ti ti-lock" title="Your clinic invited this email" aria-hidden="true" />
                </div>
            </div>

            <NewPasswordFields v-if="step === 'new'" :form="form" autofocus />

            <label class="login-switch booking-consent" :class="{ 'has-error': form.errors.agreed }">
                <input v-model="form.agreed" type="checkbox" name="agreed" :aria-invalid="Boolean(form.errors.agreed)" @change="form.clearErrors('agreed')" />
                <span class="login-switch-track" />
                <span>{{ terms }}</span>
            </label>
            <p v-if="form.errors.agreed" class="booking-hint is-error">{{ form.errors.agreed }}</p>

            <AuthSubmit :state="state" :labels="{ idle: step === 'new' ? 'Create my account' : `Add ${clinic}`, loading: 'Setting up', error: 'Try again' }" />
        </form>
    </PortalShell>
</template>
