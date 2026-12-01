<script setup>
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { Link } from '@inertiajs/vue3';

defineProps({
    readiness: Object,
    connections: Array,
});
</script>

<template>
    <SettingsLayout title="Pulse" description="Pulse answers the clinic's calls and texts: it books, moves and cancels visits, and hands over what it can't do.">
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

        <SettingsSection title="Connection" description="Pulse connects with a token made for this clinic. Its last use shows whether calls are reaching Vistora.">
            <ul v-if="connections.length" class="settings-connections">
                <li v-for="c in connections" :key="c.ulid">
                    <b>{{ c.name }}</b>
                    <small>Made {{ c.created }} · {{ c.last_used ? `last used ${c.last_used}` : 'never used yet' }}</small>
                    <span class="status" :class="c.is_active ? 'tone-success' : 'tone-secondary'">{{ c.is_active ? 'Active' : 'Turned off' }}</span>
                </li>
            </ul>
            <p v-else class="form-note mb-0">No token yet.</p>
        </SettingsSection>
    </SettingsLayout>
</template>
