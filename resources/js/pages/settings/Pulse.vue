<script setup>
import { useWords } from '@/composables/useWords';
import ActionButton from '@/components/ActionButton.vue';
import FilterField from '@/components/index/FilterField.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { success_msg } from '@/helpers';
import { Link, router, useForm } from '@inertiajs/vue3';

const { w } = useWords();

const props = defineProps({
    readiness: Object,
    connections: Array,
    hasTwoFactor: Boolean,
    newToken: String,
});

/** A token opens every Pulse tool for the clinic: making one asks for your two-step code. */
const tokenForm = useForm({ name: 'Pulse', code: '' });
const makeToken = () => tokenForm.post('/settings/pulse/connections', { preserveScroll: true, onSuccess: () => tokenForm.reset('code') });
const copyToken = async () => {
    await navigator.clipboard.writeText(props.newToken);
    success_msg('Token copied.');
};
const turnOff = (connection) =>
    window.confirm(`Turn off ${connection.name}? Pulse calls with this token stop at once, and it can't be turned back on.`) &&
    router.patch(`/settings/pulse/connections/${connection.ulid}/deactivate`, {}, { preserveScroll: true });
</script>

<template>
    <SettingsLayout title="Pulse" :description="w('Pulse answers the clinic\'s calls and texts: it books, moves and cancels :visits, and hands over what it can\'t do.')">
        <SettingsSection title="Readiness" description="Pulse answers live calls only when all of this is done.">
            <p v-if="readiness.ready" class="settings-ready"><i class="ti ti-circle-check" aria-hidden="true"></i> Pulse is ready to take calls.</p>
            <template v-else>
                <p class="settings-warning mb-2"><i class="ti ti-alert-triangle" aria-hidden="true"></i> Pulse won't take live calls yet.</p>
                <ol class="settings-todo">
                    <li v-for="step in readiness.missing" :key="step.label">
                        <Link :href="step.route" class="plain-link">{{ step.label }}</Link>
                    </li>
                </ol>
            </template>
        </SettingsSection>

        <SettingsSection
            title="Connection"
            description="Pulse connects with a token made for this clinic; put it in the Pulse service's secrets. Its last use shows whether calls are reaching Vistora."
            effect="A token is shown once. Lost it? Make a new one and turn the old one off."
        >
            <div v-if="newToken" class="settings-token" role="status">
                <p class="mb-1"><b>Your new token</b>: copy it now, it won't be shown again.</p>
                <div class="settings-link-row">
                    <span class="settings-copy-field">{{ newToken }}</span>
                    <ActionButton action="copy" size="sm" @click="copyToken">Copy</ActionButton>
                </div>
            </div>

            <ul v-if="connections.length" class="settings-connections">
                <li v-for="c in connections" :key="c.ulid">
                    <b>{{ c.name }}</b>
                    <small>Made {{ c.created }} · {{ c.last_used ? `last used ${c.last_used}` : 'never used yet' }}</small>
                    <span class="status" :class="c.is_active ? 'tone-success' : 'tone-secondary'">{{ c.is_active ? 'Active' : 'Turned off' }}</span>
                    <ActionButton v-if="c.is_active" action="disable" size="sm" @click="turnOff(c)">Turn off</ActionButton>
                </li>
            </ul>
            <p v-else class="settings-hint">No token yet.</p>

            <form v-if="hasTwoFactor" class="form-grid" novalidate @submit.prevent="makeToken">
                <FilterField label="Name it (where it's used)" for="tokenName" :error="tokenForm.errors.name">
                    <input id="tokenName" v-model="tokenForm.name" class="form-control" :class="{ 'is-invalid': tokenForm.errors.name }" maxlength="100" />
                </FilterField>
                <FilterField label="Your two-step code" for="tokenCode" :error="tokenForm.errors.code">
                    <input
                        id="tokenCode"
                        v-model="tokenForm.code"
                        class="form-control"
                        :class="{ 'is-invalid': tokenForm.errors.code }"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        maxlength="8"
                    />
                </FilterField>
                <div class="align-self-end">
                    <ActionButton action="add" type="submit" :disabled="tokenForm.processing">Make a token</ActionButton>
                </div>
            </form>
            <p v-else class="settings-warning">
                <i class="ti ti-lock" aria-hidden="true"></i> Making a token needs two-step verification on your account.
                <Link href="/account/security" class="plain-link">Turn it on</Link>
            </p>
        </SettingsSection>
    </SettingsLayout>
</template>
