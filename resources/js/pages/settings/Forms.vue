<script setup>
import { useWords } from '@/composables/useWords';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import { focus_first_error } from '@/autofocus';
import ActionButton from '@/components/ActionButton.vue';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import FilterField from '@/components/index/FilterField.vue';
import IndexFigures from '@/components/index/IndexFigures.vue';
import IndexFilters from '@/components/index/IndexFilters.vue';
import IndexTable from '@/components/index/IndexTable.vue';
import { useIndexFilters } from '@/composables/useIndexFilters';
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const { w } = useWords();

const props = defineProps({
    forms: Object,
    total: Number,
    filters: [Object, Array],
    statuses: Array,
    fieldTypes: Array,
    figures: Array,
});

const filters = useIndexFilters('/settings/forms/filter', props.filters, ['search', 'status']);
const hasFilters = computed(() => Object.keys(props.filters).length > 0);
const typeOf = (value) => props.fieldTypes.find((t) => t.value === value);

// ── Add / edit, one modal ────────────────────────────────────────────────
const editing = ref(null); // the form being edited, or {} for a new one
const isOpen = computed({
    get: () => editing.value !== null,
    set: (open) => open || (editing.value = null),
});
const isNew = computed(() => !editing.value?.ulid);

/** A field's key: short, random, the same across saves (answers are kept by it). */
const newKey = () => Math.random().toString(36).slice(2, 10).padEnd(8, '0');
const blankField = (type = 'short') => ({ key: newKey(), type, label: '', help: '', required: type !== 'text', options: typeOf(type)?.has_options ? ['', ''] : [] });

const toForm = (template = {}) => ({
    name: template.name ?? '',
    is_for_new_patients: template.is_for_new_patients ?? true,
    needs_signature: template.needs_signature ?? false,
    is_active: template.is_active ?? true,
    fields: JSON.parse(JSON.stringify(template.fields ?? [blankField()])).map((f) => ({ ...f, help: f.help ?? '' })),
});
const form = useForm(toForm());

function open(template = {}) {
    form.defaults(toForm(template));
    form.reset();
    form.clearErrors();
    editing.value = template;
}

// ── The fields ──
const addField = (type) => form.fields.push(blankField(type));
const removeField = (index) => form.fields.splice(index, 1);
const moveField = (index, by) => form.fields.splice(index + by, 0, ...form.fields.splice(index, 1));
function changeType(field) {
    const type = typeOf(field.type);
    if (type.has_options && field.options.length < 2) field.options = [...field.options, '', ''].slice(0, Math.max(2, field.options.length));
    if (!type.has_options) field.options = [];
    if (!type.is_question) field.required = false;
}

const save = () => {
    const options = { preserveScroll: true, onSuccess: () => (editing.value = null), onError: () => focus_first_error() };
    isNew.value ? form.post('/settings/forms', options) : form.put(`/settings/forms/${editing.value.ulid}`, options);
};
</script>

<template>
    <SettingsLayout title="Intake forms" bare>
        <Card class="index-card" title="Intake forms" flush>
            <template #actions>
                <ActionButton action="add" @click="open()">New form</ActionButton>
            </template>

            <IndexFilters :filters="filters">
                <FilterField label="Search" for="filterSearch" :error="filters.form.errors.search">
                    <input id="filterSearch" v-model="filters.form.search" v-autofocus type="search" class="form-control" placeholder="Name" autocomplete="off" />
                </FilterField>
                <FilterField label="Status" for="filterStatus">
                    <select id="filterStatus" v-model="filters.form.status" class="form-select">
                        <option value="">In use and retired</option>
                        <option v-for="status in statuses" :key="status.value" :value="status.value">{{ status.label }}</option>
                    </select>
                </FilterField>
            </IndexFilters>

            <IndexFigures :items="figures" />

            <IndexTable
                :key="JSON.stringify($props.filters)"
                data="forms"
                :rows="forms.data"
                :total="total"
                noun="form"
                :columns="['Form', { label: 'Questions', numeric: true }, 'Sent', { label: 'Waiting', numeric: true }, { label: 'Done', numeric: true }, 'Status']"
                :filtered="hasFilters"
                empty-icon="ti ti-forms"
                :empty-message="w('No forms yet. Add your intake questionnaire and the consents :people sign with New form.')"
                clickable
                @clear="filters.clear"
                @row-click="open"
            >
                <template #row="{ row }">
                    <td>
                        <span class="cell-main">{{ row.name }}</span>
                        <span v-if="row.needs_signature || row.version > 1" class="cell-sub">
                            <template v-if="row.needs_signature"><i class="ti ti-signature" aria-hidden="true"></i> Signed</template>
                            <template v-if="row.needs_signature && row.version > 1"> · </template>
                            <template v-if="row.version > 1">version {{ row.version }}</template>
                        </span>
                    </td>
                    <td class="num">{{ row.questions }}</td>
                    <td>{{ row.is_for_new_patients ? w('To each new :person') : 'When you send it' }}</td>
                    <td class="num">{{ row.waiting }}</td>
                    <td class="num">{{ row.done }}</td>
                    <td>
                        <span class="status" :class="row.is_active ? 'tone-success' : 'tone-secondary'">{{ row.is_active ? 'In use' : 'Retired' }}</span>
                    </td>
                </template>
            </IndexTable>
        </Card>

        <Modal v-model="isOpen" :title="isNew ? 'New form' : (editing?.name ?? '')" size="xl">
            <form id="formForm" class="form-grid" novalidate @submit.prevent="save">
                <FilterField label="Name" for="formName" :error="form.errors.name" class="is-wide">
                    <input id="formName" v-model="form.name" v-autofocus class="form-control" :class="{ 'is-invalid': form.errors.name }" maxlength="100" placeholder="e.g. Informed consent for therapy" />
                </FilterField>
                <div class="is-wide form-checks">
                    <label class="form-check form-switch">
                        <input v-model="form.is_for_new_patients" class="form-check-input" type="checkbox" role="switch" />
                        <span class="form-check-label">{{ w('Send it to each new :person once their first :visit is booked') }}</span>
                    </label>
                    <label class="form-check form-switch">
                        <input v-model="form.needs_signature" class="form-check-input" type="checkbox" role="switch" />
                        <span class="form-check-label">They sign it (typed name and drawn signature)</span>
                    </label>
                    <label class="form-check form-switch">
                        <input v-model="form.is_active" class="form-check-input" type="checkbox" role="switch" />
                        <span class="form-check-label">In use</span>
                    </label>
                </div>

                <ol class="form-builder is-wide">
                    <li v-for="(field, index) in form.fields" :key="field.key" class="form-builder-field">
                        <div class="form-builder-head">
                            <span class="form-builder-number">{{ index + 1 }}</span>
                            <select v-model="field.type" class="form-select form-select-sm" :aria-label="`Kind of field ${index + 1}`" @change="changeType(field)">
                                <option v-for="type in fieldTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                            </select>
                            <label v-if="typeOf(field.type)?.is_question" class="form-check">
                                <input v-model="field.required" class="form-check-input" type="checkbox" />
                                <span class="form-check-label">Required</span>
                            </label>
                            <span class="form-builder-tools">
                                <ActionButton action="move-up" size="sm" icon-only :disabled="index === 0" @click="moveField(index, -1)" />
                                <ActionButton action="move-down" size="sm" icon-only :disabled="index === form.fields.length - 1" @click="moveField(index, 1)" />
                                <ActionButton action="delete" size="sm" icon-only label="Remove" :disabled="form.fields.length === 1" @click="removeField(index)" />
                            </span>
                        </div>

                        <textarea
                            v-if="field.type === 'text'"
                            v-model="field.label"
                            class="form-control"
                            :class="{ 'is-invalid': form.errors[`fields.${index}.label`] }"
                            rows="5"
                            :aria-label="`Text ${index + 1}`"
                            placeholder="The text they read: your policy, consent or a note before the questions."
                        ></textarea>
                        <input
                            v-else
                            v-model="field.label"
                            class="form-control"
                            :class="{ 'is-invalid': form.errors[`fields.${index}.label`] }"
                            :aria-label="`Question ${index + 1}`"
                            placeholder="The question"
                        />
                        <div v-if="form.errors[`fields.${index}.label`]" class="invalid-feedback d-block">{{ form.errors[`fields.${index}.label`] }}</div>
                        <input v-if="field.type !== 'text'" v-model="field.help" class="form-control form-control-sm mt-2" :aria-label="`Hint for question ${index + 1}`" placeholder="A hint under the question (optional)" maxlength="500" />

                        <div v-if="typeOf(field.type)?.has_options" class="form-builder-options">
                            <div v-for="(option, o) in field.options" :key="o" class="form-builder-option">
                                <input v-model="field.options[o]" class="form-control form-control-sm" :class="{ 'is-invalid': form.errors[`fields.${index}.options.${o}`] }" :aria-label="`Choice ${o + 1}`" :placeholder="`Choice ${o + 1}`" maxlength="200" />
                                <ActionButton action="delete" size="sm" icon-only label="Remove choice" :disabled="field.options.length <= 2" @click="field.options.splice(o, 1)" />
                            </div>
                            <div v-if="form.errors[`fields.${index}.options`]" class="invalid-feedback d-block">{{ form.errors[`fields.${index}.options`] }}</div>
                            <ActionButton action="add" size="sm" subtle @click="field.options.push('')">Add a choice</ActionButton>
                        </div>
                    </li>
                </ol>
                <div class="is-wide form-builder-add">
                    <ActionButton action="add" size="sm" @click="addField('short')">Add a question</ActionButton>
                    <ActionButton action="add" size="sm" subtle @click="addField('text')">Add text to read</ActionButton>
                </div>
                <p v-if="!isNew && editing?.waiting + editing?.done > 0" class="form-note is-wide">Forms already sent keep the questions they were sent with; a change goes out from now on.</p>
                <div v-if="form.errors.fields" class="invalid-feedback d-block is-wide">{{ form.errors.fields }}</div>
            </form>

            <template #footer>
                <ActionButton action="cancel" @click="isOpen = false" />
                <ActionButton :action="isNew ? 'add' : 'save'" type="submit" form="formForm" :disabled="form.processing">{{ isNew ? 'Add form' : 'Save form' }}</ActionButton>
            </template>
        </Modal>
    </SettingsLayout>
</template>
