<script setup>
import { focus_first_error } from '@/autofocus';
import ActionButton from '@/components/ActionButton.vue';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import FilterField from '@/components/index/FilterField.vue';
import IndexTable from '@/components/index/IndexTable.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    members: Object,
    total: Number,
    roles: Array,
});

// ── Invite ────────────────────────────────────────────────────────────────
const inviting = ref(false);
const invite = useForm({ name: '', email: '', role: props.roles.find((r) => r.value === 'front_desk')?.value ?? props.roles[0]?.value });
const sendInvite = () =>
    invite.post('/settings/staff', {
        preserveScroll: true,
        onSuccess: () => ((inviting.value = false), invite.reset('name', 'email')),
        onError: () => focus_first_error(),
    });

// ── A member's role and access ────────────────────────────────────────────
const editing = ref(null);
const isEditing = computed({
    get: () => editing.value !== null,
    set: (open) => open || (editing.value = null),
});
const access = useForm({ role: '', is_active: true });
function open(member) {
    editing.value = member;
    access.defaults({ role: member.role, is_active: member.is_active }).reset();
    access.clearErrors();
}
const saveAccess = () =>
    access.put(`/settings/staff/${editing.value.id}`, { preserveScroll: true, onSuccess: () => (editing.value = null), onError: () => focus_first_error() });
const resend = (member) => router.post(`/settings/staff/${member.id}/resend`, {}, { preserveScroll: true });
</script>

<template>
    <SettingsLayout title="Staff & roles" bare>
        <Card class="index-card" title="Staff & roles" flush>
            <template #actions>
                <ActionButton action="add" @click="inviting = true">Invite someone</ActionButton>
            </template>

            <IndexTable
                data="members"
                :rows="members.data"
                :total="total"
                noun="member"
                :columns="['Member', 'Role', 'Status', 'Last sign-in', '']"
                empty-icon="ti ti-users"
                empty-message="Nobody else yet. Invite your team with Invite someone."
                clickable
                @row-click="open"
            >
                <template #row="{ row }">
                    <td>
                        <span class="cell-main">{{ row.name }}<small v-if="row.is_you" class="text-muted"> · you</small></span>
                        <span class="cell-sub">{{ row.email }}</span>
                    </td>
                    <td>{{ row.role_label }}</td>
                    <td>
                        <span class="status" :class="`tone-${row.status.tone}`">{{ row.status.label }}</span>
                    </td>
                    <td class="text-nowrap">{{ row.last_sign_in }}</td>
                    <td class="text-end" @click.stop>
                        <ActionButton v-if="row.is_pending" action="send" size="sm" @click="resend(row)">Resend</ActionButton>
                    </td>
                </template>
            </IndexTable>
        </Card>

        <Modal v-model="inviting" title="Invite someone">
            <form id="inviteForm" class="form-grid" novalidate @submit.prevent="sendInvite">
                <p class="form-note is-wide">
                    <i class="ti ti-mail" aria-hidden="true"></i> They get an email with a link to choose their password (it works for 7 days). Someone who already uses Vistora at another clinic
                    just signs in.
                </p>
                <FilterField label="Name" for="inviteName" :error="invite.errors.name">
                    <input id="inviteName" v-model="invite.name" v-autofocus class="form-control" :class="{ 'is-invalid': invite.errors.name }" maxlength="255" autocomplete="off" />
                </FilterField>
                <FilterField label="Email" for="inviteEmail" :error="invite.errors.email">
                    <input id="inviteEmail" v-model="invite.email" type="email" class="form-control" :class="{ 'is-invalid': invite.errors.email }" maxlength="255" autocomplete="off" />
                </FilterField>
                <FilterField label="Role" for="inviteRole" :error="invite.errors.role" class="is-wide">
                    <select id="inviteRole" v-model="invite.role" class="form-select" :class="{ 'is-invalid': invite.errors.role }">
                        <option v-for="role in roles" :key="role.value" :value="role.value">{{ role.label }}</option>
                    </select>
                </FilterField>
            </form>
            <template #footer>
                <ActionButton action="cancel" @click="inviting = false" />
                <ActionButton action="send" type="submit" form="inviteForm" :disabled="invite.processing">Send invitation</ActionButton>
            </template>
        </Modal>

        <Modal v-model="isEditing" :title="editing?.name ?? ''">
            <form id="accessForm" class="form-grid" novalidate @submit.prevent="saveAccess">
                <FilterField label="Role" for="accessRole" :error="access.errors.role" class="is-wide">
                    <select id="accessRole" v-model="access.role" class="form-select" :class="{ 'is-invalid': access.errors.role }">
                        <option v-for="role in roles" :key="role.value" :value="role.value">{{ role.label }}</option>
                    </select>
                </FilterField>
                <label class="form-check form-switch is-wide">
                    <input v-model="access.is_active" class="form-check-input" type="checkbox" role="switch" />
                    <span class="form-check-label">Can sign in to this clinic</span>
                </label>
                <p v-if="!access.is_active" class="form-note is-wide">
                    <i class="ti ti-info-circle" aria-hidden="true"></i> Turning someone off keeps their account and their name on what they did; you can turn them back on anytime.
                </p>
            </form>
            <template #footer>
                <ActionButton action="cancel" @click="editing = null" />
                <ActionButton action="save" type="submit" form="accessForm" :disabled="access.processing || !access.isDirty">Save</ActionButton>
            </template>
        </Modal>
    </SettingsLayout>
</template>
