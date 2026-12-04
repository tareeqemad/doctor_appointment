<!--
  A client's way into the client portal, on their chart: not invited yet, invited (not opened), in use,
  or turned off; inviting (or sending the link again) and turning it off.

  <ChartPortal :patient="patient" :portal="portal" :can-edit="canEdit" />
-->
<script setup>
import ActionButton from '@/components/ActionButton.vue';
import Card from '@/components/Card.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { useWords } from '@/composables/useWords';
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const { peoplePath } = useWords();

const props = defineProps({
    patient: { type: Object, required: true },
    /** status (badge, or null when never invited), email, invited, since, off, needs_details (PatientChart::portal) */
    portal: { type: Object, required: true },
    canEdit: Boolean,
});

const state = computed(() => props.portal.status?.value ?? 'none');
const busy = ref(false);
const options = { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) };
const url = peoplePath(`/${props.patient.ulid}/portal`);

const invite = () => router.post(url, {}, options);
const turnOff = () => confirm(`Turn off ${props.patient.name}'s portal access? They can't sign in to see this clinic until you invite them again. What they entered stays on the chart.`) && router.delete(url, options);

const line = computed(
    () =>
        ({
            none: props.portal.email ? 'Not invited yet.' : 'Not invited yet. Add their email to invite them.',
            invited: `Invited ${props.portal.invited}, not opened yet.`,
            active: `Using the portal since ${props.portal.since}.`,
            revoked: `Turned off ${props.portal.off}.`,
        })[state.value],
);
</script>

<template>
    <Card title="Client portal">
        <template #actions>
            <StatusBadge v-if="portal.status" :status="portal.status" />
            <template v-if="canEdit">
                <ActionButton v-if="state !== 'active' && portal.email" action="send" size="sm" subtle :disabled="busy" @click="invite">
                    {{ state === 'invited' ? 'Send again' : 'Invite' }}
                </ActionButton>
                <ActionButton v-if="state === 'active' || state === 'invited'" action="disable" size="sm" subtle :disabled="busy" @click="turnOff">Turn off</ActionButton>
            </template>
        </template>

        <p class="mb-2">{{ line }}</p>
        <p v-if="portal.email && state !== 'active'" class="form-note mt-0">
            <i class="ti ti-mail" aria-hidden="true"></i> The invitation goes to {{ portal.email }}.
        </p>
        <p v-if="portal.needs_details" class="notice is-inline tone-warning">
            <i class="ti ti-user-exclamation" aria-hidden="true"></i>
            <span><b>Details missing.</b> {{ state === 'none' || state === 'revoked' ? 'No date of birth or contact details yet.' : 'They haven’t filled in their details in the portal yet.' }}</span>
        </p>
    </Card>
</template>
