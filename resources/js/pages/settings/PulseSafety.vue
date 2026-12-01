<script setup>
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import { focus_first_error } from '@/autofocus';
import ActionButton from '@/components/ActionButton.vue';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import FilterField from '@/components/index/FilterField.vue';
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    rules: Array,
    actions: Array,
    isReady: Boolean,
    canApprove: Boolean,
});

const groups = computed(() => [
    { title: 'In a crisis', rules: props.rules.filter((r) => r.rule_type === 'red_flag') },
    { title: 'Pulse never handles', rules: props.rules.filter((r) => r.rule_type !== 'red_flag') },
]);

/** One line per rule; the full rule opens on a click. Rules waiting for approval start open: a clinician reads before approving. */
const opened = ref(new Set(props.rules.filter((r) => r.is_active && !r.approved).map((r) => r.ulid)));
const toggle = (rule) => (opened.value.has(rule.ulid) ? opened.value.delete(rule.ulid) : opened.value.add(rule.ulid), (opened.value = new Set(opened.value)));

const approve = (rule) => router.post(`/settings/pulse-safety/${rule.ulid}/approve`, {}, { preserveScroll: true });

// ── Edit one rule ────────────────────────────────────────────────────────
const editing = ref(null);
const isOpen = computed({ get: () => editing.value !== null, set: (open) => open || (editing.value = null) });
const isCrisis = computed(() => editing.value?.rule_type === 'red_flag');
const form = useForm({ description: '', examples: '', guidance: '', script_text: '', action: '', is_active: true });

function edit(rule) {
    form.defaults({
        description: rule.description,
        examples: rule.examples.join('\n'),
        guidance: rule.guidance.join('\n'),
        script_text: rule.script_text ?? '',
        action: rule.action,
        is_active: rule.is_active,
    });
    form.reset();
    form.clearErrors();
    editing.value = rule;
}

const lines = (text) =>
    text
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean);

const save = () =>
    form
        .transform((data) => ({
            ...data,
            guidance: lines(data.guidance),
            examples: data.examples
                .split('\n')
                .map((line) => line.trim())
                .filter(Boolean),
        }))
        .put(`/settings/pulse-safety/${editing.value.ulid}`, { preserveScroll: true, onSuccess: () => (editing.value = null), onError: () => focus_first_error() });
</script>

<template>
    <SettingsLayout title="Safety rules" description="What Pulse does in a crisis and what it never handles. A clinician of the clinic approves each rule before Pulse follows it.">
        <div class="settings-page safety-page">
            <p class="safety-status" :class="isReady ? 'is-ready' : 'is-blocked'">
                <i class="ti" :class="isReady ? 'ti-shield-check' : 'ti-shield-off'" aria-hidden="true"></i>
                <span v-if="isReady"><b>Pulse can take live calls.</b> A clinician approved every crisis rule below.</span>
                <span v-else><b>Pulse won't take live calls yet.</b> A clinician of the clinic must read and approve every crisis rule first.</span>
            </p>
            <p v-if="!canApprove" class="form-note">Only a clinician can approve (a user linked to an active provider on the Providers page). You can still edit the wording.</p>

            <Card v-for="group in groups" :key="group.title" :title="group.title">
                <article v-for="rule in group.rules" :key="rule.ulid" class="safety-rule" :class="{ 'is-off': !rule.is_active, 'is-open': opened.has(rule.ulid) }">
                    <button type="button" class="safety-rule-line" :aria-expanded="opened.has(rule.ulid)" @click="toggle(rule)">
                        <i class="ti ti-chevron-right" aria-hidden="true"></i>
                        <h3>{{ rule.name }}</h3>
                        <span class="safety-rule-then">{{ rule.action_label }}</span>
                        <span v-if="!rule.is_active" class="status tone-secondary">Off</span>
                        <span v-else-if="rule.approved" class="status tone-success">{{ rule.approved }}</span>
                        <span v-else class="status tone-warning">Needs a clinician's approval</span>
                        <span class="safety-version">v{{ rule.version }}</span>
                    </button>
                    <div v-if="opened.has(rule.ulid)" class="safety-rule-body">
                        <p class="safety-when">{{ rule.description }}</p>
                        <blockquote v-if="rule.script_text" class="safety-script">{{ rule.script_text }}</blockquote>
                        <ul v-if="rule.guidance.length" class="safety-guidance" aria-label="How Pulse behaves">
                            <li v-for="line in rule.guidance" :key="line">{{ line }}</li>
                        </ul>
                        <div class="safety-examples">
                            <span v-for="example in rule.examples" :key="example" class="chip">"{{ example }}"</span>
                        </div>
                        <div class="security-actions">
                            <ActionButton action="edit" size="sm" @click="edit(rule)">Edit wording</ActionButton>
                            <ActionButton v-if="canApprove && !rule.approved && rule.is_active" action="confirm" size="sm" @click="approve(rule)">Approve</ActionButton>
                        </div>
                    </div>
                </article>
            </Card>
        </div>

        <Modal v-model="isOpen" :title="editing?.name ?? ''" size="lg">
            <form id="ruleForm" class="form-grid" novalidate @submit.prevent="save">
                <p class="form-note is-wide">Saving sends the rule back for a clinician's approval. Pulse keeps following nothing new until then.</p>
                <FilterField label="When it applies" for="ruleDescription" :error="form.errors.description" class="is-wide">
                    <textarea id="ruleDescription" v-model="form.description" v-autofocus class="form-control" rows="2" maxlength="500"></textarea>
                </FilterField>
                <FilterField label="How Pulse behaves (one per line, not said aloud)" for="ruleGuidance" :error="form.errors.guidance || form.errors['guidance.0']" class="is-wide">
                    <textarea id="ruleGuidance" v-model="form.guidance" class="form-control" rows="5"></textarea>
                </FilterField>
                <FilterField label="What callers might say (one per line)" for="ruleExamples" :error="form.errors.examples || form.errors['examples.0']" class="is-wide">
                    <textarea id="ruleExamples" v-model="form.examples" class="form-control" rows="4"></textarea>
                </FilterField>
                <FilterField :label="isCrisis ? 'What Pulse says, word for word' : 'What Pulse says (optional)'" for="ruleScript" :error="form.errors.script_text" class="is-wide">
                    <textarea id="ruleScript" v-model="form.script_text" class="form-control" rows="5" maxlength="1500"></textarea>
                </FilterField>
                <FilterField v-if="!isCrisis" label="Then" for="ruleAction" :error="form.errors.action">
                    <select id="ruleAction" v-model="form.action" class="form-select">
                        <option v-for="action in actions.filter((a) => a.value !== 'stop_and_911')" :key="action.value" :value="action.value">{{ action.label }}</option>
                    </select>
                </FilterField>
                <label v-if="!isCrisis" class="form-check form-switch align-self-end">
                    <input v-model="form.is_active" class="form-check-input" type="checkbox" role="switch" />
                    <span class="form-check-label">On</span>
                </label>
            </form>
            <template #footer>
                <ActionButton action="cancel" @click="isOpen = false" />
                <ActionButton action="save" type="submit" form="ruleForm" :disabled="form.processing">Save wording</ActionButton>
            </template>
        </Modal>
    </SettingsLayout>
</template>
