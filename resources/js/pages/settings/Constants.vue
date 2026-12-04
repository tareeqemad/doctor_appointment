<script setup>
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import ActionButton from '@/components/ActionButton.vue';
import { focus_first_error } from '@/autofocus';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import FilterField from '@/components/index/FilterField.vue';
import IndexFigures from '@/components/index/IndexFigures.vue';
import IndexFilters from '@/components/index/IndexFilters.vue';
import IndexTable from '@/components/index/IndexTable.vue';
import { useIndexFilters } from '@/composables/useIndexFilters';
import { router, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

const props = defineProps({
    lists: Object,
    total: Number,
    filters: [Object, Array],
    states: Array,
    figures: Array,
});

// ── Parent: the lists, with the usual filters ─────────────────────────────
const filters = useIndexFilters('/settings/constants/filter', props.filters, ['search', 'state']);
const hasFilters = computed(() => Object.keys(props.filters).length > 0);

const activeCount = (list) => list.values.filter((value) => value.is_active).length;

// ── Child: the values of one list, in a modal ─────────────────────────────
const openCode = ref(null);
const isOpen = computed({
    get: () => openCode.value !== null,
    set: (value) => !value && (openCode.value = null),
});
const list = computed(() => props.lists.data.find((item) => item.code === openCode.value));

// Modal-only state. Cleared on close, so the next open never shows old edits.
const names = reactive({});
const errors = ref({});
const valueSearch = ref('');
const valueState = ref('all');
// a list of standard codes (CPT) takes the code as typed; any other list makes it from the name
const addForm = useForm({ name: '', code: '' });

function openList(item) {
    openCode.value = item.code;
}

/** Fresh values from the server every time the modal opens (no stale data). */
function onOpened() {
    fillNames();
    router.reload({ only: ['lists'], onSuccess: fillNames });
}

function onClosed() {
    Object.keys(names).forEach((code) => delete names[code]);
    errors.value = {};
    valueSearch.value = '';
    valueState.value = 'all';
    addForm.reset();
    addForm.clearErrors();
}

function fillNames() {
    list.value?.values.forEach((value) => (names[value.code] = value.name));
}

const shownValues = computed(() => {
    const term = valueSearch.value.trim().toLowerCase();

    return (list.value?.values ?? []).filter(
        (value) =>
            (valueState.value === 'all' || value.is_active === (valueState.value === 'active')) && (!term || value.name.toLowerCase().includes(term) || value.code.includes(term)),
    );
});
const isFiltered = computed(() => valueSearch.value.trim() !== '' || valueState.value !== 'all');

const stateTabs = computed(() => [
    { value: 'all', label: 'All', count: list.value?.values.length ?? 0 },
    { value: 'active', label: 'Active', count: list.value ? activeCount(list.value) : 0 },
    { value: 'off', label: 'Turned off', count: list.value ? list.value.values.length - activeCount(list.value) : 0 },
]);

const isChanged = (value) => {
    const name = (names[value.code] ?? value.name).trim();
    return name !== '' && name !== value.name;
};

const url = (path = '') => `/settings/constants/${openCode.value}/values${path}`;
const options = { preserveScroll: true, preserveState: true, onSuccess: fillNames };

const rename = (value) =>
    router.patch(
        url(`/${value.code}`),
        { name: names[value.code] },
        {
            ...options,
            onError: (bag) => (errors.value = { [value.code]: bag.name }),
            onSuccess: () => {
                errors.value = {};
                fillNames();
            },
        },
    );
const toggle = (value) => router.patch(url(`/${value.code}`), { is_active: !value.is_active }, options);
const move = (value, direction) => router.post(url(`/${value.code}/move`), { direction }, options);
const add = () =>
    addForm.post(url(), {
        ...options,
        onSuccess: () => {
            addForm.reset();
            fillNames();
        },
        onError: () => focus_first_error(),
    });
</script>

<template>
    <SettingsLayout title="Lookup lists" bare>
        <Card class="index-card" title="Lookup lists" flush>
            <IndexFilters :filters="filters">
                <FilterField label="Search" for="filterSearch" :error="filters.form.errors.search">
                    <input
                        id="filterSearch"
                        v-autofocus
                        v-model="filters.form.search"
                        type="search"
                        class="form-control"
                        :class="{ 'is-invalid': filters.form.errors.search }"
                        placeholder="List or value name"
                        autocomplete="off"
                    />
                </FilterField>

                <FilterField label="Values" for="filterState" :error="filters.form.errors.state">
                    <select id="filterState" v-model="filters.form.state" class="form-select">
                        <option value="">All lists</option>
                        <option v-for="state in states" :key="state.value" :value="state.value">{{ state.label }}</option>
                    </select>
                </FilterField>
            </IndexFilters>

            <IndexFigures :items="figures" />

            <IndexTable
                :key="JSON.stringify($props.filters)"
                data="lists"
                :rows="lists.data"
                row-key="code"
                :total="total"
                noun="list"
                :columns="['List', 'Values', 'Preview', '']"
                :filtered="hasFilters"
                empty-icon="ti ti-list-details"
                empty-message="No lookup lists yet."
                clickable
                @clear="filters.clear"
                @row-click="openList"
            >
                <template #row="{ row }">
                    <td>
                        <span class="cell-main">{{ row.name }}</span>
                        <span class="cell-sub"
                            ><code class="constant-code">{{ row.code }}</code></span
                        >
                    </td>
                    <td class="text-nowrap">
                        <span class="status tone-success">{{ activeCount(row) }} active</span>
                        <span v-if="row.values.length > activeCount(row)" class="status tone-warning ms-1">{{ row.values.length - activeCount(row) }} off</span>
                    </td>
                    <td>
                        <span v-for="value in row.values.filter((v) => v.is_active).slice(0, 4)" :key="value.code" class="chip">
                            {{ value.name }}
                        </span>
                        <span v-if="activeCount(row) > 4" class="text-muted fs-12">+{{ activeCount(row) - 4 }} more</span>
                    </td>
                    <td class="text-end text-nowrap">
                        <ActionButton action="open" size="sm" @click.stop="openList(row)">Manage values</ActionButton>
                    </td>
                </template>
            </IndexTable>
        </Card>

        <Modal v-model="isOpen" :title="list?.name ?? ''" size="xl" @opened="onOpened" @closed="onClosed">
            <template #toolbar>
                <div class="toolbar-search">
                    <i class="ti ti-search" aria-hidden="true"></i>
                    <input v-model="valueSearch" type="search" class="form-control" placeholder="Search values…" aria-label="Search values" />
                </div>
                <div class="segmented ms-auto" role="group" aria-label="Show values">
                    <button
                        v-for="tab in stateTabs"
                        :key="tab.value"
                        type="button"
                        :class="{ 'is-active': valueState === tab.value }"
                        :aria-pressed="valueState === tab.value"
                        @click="valueState = tab.value"
                    >
                        {{ tab.label }} <span class="segmented-count">{{ tab.count }}</span>
                    </button>
                </div>
            </template>

            <div v-if="list" class="table-box">
                <table class="data-table constant-values-table">
                    <thead>
                        <tr>
                            <th class="num">#</th>
                            <th>Name</th>
                            <th>Code</th>
                            <th class="text-center">Active</th>
                            <th class="text-end">Order</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="value in shownValues" :key="value.code" :class="{ 'is-retired': !value.is_active }">
                            <td class="num text-muted">{{ list.values.indexOf(value) + 1 }}</td>
                            <td>
                                <form class="d-flex gap-2" @submit.prevent="isChanged(value) && rename(value)">
                                    <input
                                        v-model="names[value.code]"
                                        type="text"
                                        class="form-control form-control-sm"
                                        :class="{ 'is-invalid': errors[value.code] }"
                                        maxlength="150"
                                        :aria-label="`Name of ${value.code}`"
                                    />
                                    <ActionButton v-if="isChanged(value)" action="save" type="submit" size="sm" icon-only label="Save (Enter)" />
                                </form>
                                <small v-if="errors[value.code]" class="invalid-feedback d-block">{{ errors[value.code] }}</small>
                            </td>
                            <td>
                                <code class="constant-code">{{ value.code }}</code>
                            </td>
                            <td class="text-center">
                                <div class="form-check form-switch d-inline-block m-0">
                                    <input
                                        class="form-check-input"
                                        type="checkbox"
                                        role="switch"
                                        :checked="value.is_active"
                                        :aria-label="value.is_active ? 'Turn off' : 'Turn on'"
                                        @change="toggle(value)"
                                    />
                                </div>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <ActionButton action="move-up" size="sm" icon-only :disabled="isFiltered || list.values.indexOf(value) === 0" @click="move(value, 'up')" />
                                    <ActionButton
                                        action="move-down"
                                        size="sm"
                                        icon-only
                                        :disabled="isFiltered || list.values.indexOf(value) === list.values.length - 1"
                                        @click="move(value, 'down')"
                                    />
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!shownValues.length">
                            <td colspan="5">
                                <div class="index-empty py-4">
                                    <span class="index-empty-icon"><i class="ti ti-search-off" aria-hidden="true"></i></span>
                                    <p>No values match.</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <template #footer>
                <form class="constant-add" @submit.prevent="add">
                    <div v-if="list?.entered_code" class="constant-add-code">
                        <input
                            v-model="addForm.code"
                            type="text"
                            class="form-control"
                            :class="{ 'is-invalid': addForm.errors.code }"
                            :placeholder="list.entered_code.example"
                            maxlength="10"
                            :aria-label="list.entered_code.label"
                            autocomplete="off"
                            v-autofocus
                        />
                        <small v-if="addForm.errors.code" class="invalid-feedback d-block">{{ addForm.errors.code }}</small>
                    </div>
                    <div class="flex-grow-1">
                        <input
                            v-model="addForm.name"
                            type="text"
                            class="form-control"
                            :class="{ 'is-invalid': addForm.errors.name }"
                            :placeholder="list?.entered_code ? 'What it is, in your words' : 'Add a value, e.g. Car broke down'"
                            maxlength="150"
                            aria-label="New value"
                            v-autofocus="!list?.entered_code"
                        />
                        <small v-if="addForm.errors.name" class="invalid-feedback d-block">{{ addForm.errors.name }}</small>
                    </div>
                    <ActionButton action="add" type="submit" :disabled="addForm.processing || !addForm.name.trim() || (list?.entered_code && !addForm.code.trim())">Add value</ActionButton>
                </form>
                <ActionButton action="close" @click="isOpen = false" />
            </template>
        </Modal>
    </SettingsLayout>
</template>
