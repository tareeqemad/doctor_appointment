<script setup>
import AppPage from '@/components/AppPage.vue';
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
const addForm = useForm({ name: '' });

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
            (valueState.value === 'all' || value.is_active === (valueState.value === 'active')) &&
            (!term || value.name.toLowerCase().includes(term) || value.code.includes(term)),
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
    <AppPage
        title="Lookup lists"
        subtitle="The choices staff and the AI agent pick from. Each clinic keeps its own values."
        :breadcrumbs="[{ label: 'Settings' }, { label: 'Lookup lists' }]"
    >
        <Card title="Lookup lists" icon="ti ti-list-details">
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

            <hr class="index-rule" />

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
                        <div class="fw-semibold">{{ row.name }}</div>
                        <code class="constant-code">{{ row.code }}</code>
                    </td>
                    <td class="text-nowrap">
                        <span class="badge badge-status bg-success-transparent text-success">{{ activeCount(row) }} active</span>
                        <span
                            v-if="row.values.length > activeCount(row)"
                            class="badge badge-status bg-warning-transparent text-warning ms-1"
                        >
                            {{ row.values.length - activeCount(row) }} off
                        </span>
                    </td>
                    <td>
                        <span v-for="value in row.values.filter((v) => v.is_active).slice(0, 4)" :key="value.code" class="constant-chip">
                            {{ value.name }}
                        </span>
                        <span v-if="activeCount(row) > 4" class="text-muted fs-12">+{{ activeCount(row) - 4 }} more</span>
                    </td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-primary-light" @click.stop="openList(row)">
                            <i class="ti ti-list-check"></i> Manage values
                        </button>
                    </td>
                </template>
            </IndexTable>
        </Card>

        <Modal
            v-model="isOpen"
            :title="list?.name ?? ''"
            :subtitle="list ? `${activeCount(list)} active of ${list.values.length} values · ${list.code}` : ''"
            icon="ti ti-adjustments-horizontal"
            size="xl"
            @opened="onOpened"
            @closed="onClosed"
        >
            <template #toolbar>
                <div class="constant-toolbar-search">
                    <i class="ti ti-search"></i>
                    <input
                        v-model="valueSearch"
                        type="search"
                        class="form-control"
                        placeholder="Search values…"
                        aria-label="Search values"
                    />
                </div>
                <div class="btn-group constant-state-tabs" role="group" aria-label="Show values">
                    <button
                        v-for="tab in stateTabs"
                        :key="tab.value"
                        type="button"
                        class="btn btn-sm"
                        :class="valueState === tab.value ? 'btn-primary' : 'btn-light'"
                        @click="valueState = tab.value"
                    >
                        {{ tab.label }} <span class="constant-tab-count">{{ tab.count }}</span>
                    </button>
                </div>
            </template>

            <table v-if="list" class="table align-middle mb-0 constant-values-table">
                <thead>
                    <tr>
                        <th style="width: 3rem">#</th>
                        <th>Name</th>
                        <th style="width: 14rem">Code</th>
                        <th style="width: 6rem" class="text-center">Active</th>
                        <th style="width: 9rem" class="text-end">Order</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="value in shownValues" :key="value.code" :class="{ 'is-retired': !value.is_active }">
                        <td class="text-muted">{{ list.values.indexOf(value) + 1 }}</td>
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
                                <button v-if="isChanged(value)" type="submit" class="btn btn-icon btn-sm btn-success" title="Save (Enter)">
                                    <i class="ti ti-check"></i>
                                </button>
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
                                <button
                                    type="button"
                                    class="btn btn-icon btn-sm btn-light"
                                    :disabled="isFiltered || list.values.indexOf(value) === 0"
                                    title="Move up"
                                    @click="move(value, 'up')"
                                >
                                    <i class="ti ti-arrow-up"></i>
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-icon btn-sm btn-light"
                                    :disabled="isFiltered || list.values.indexOf(value) === list.values.length - 1"
                                    title="Move down"
                                    @click="move(value, 'down')"
                                >
                                    <i class="ti ti-arrow-down"></i>
                                </button>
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

            <template #footer>
                <form class="constant-add" @submit.prevent="add">
                    <span class="constant-add-icon"><i class="ti ti-plus"></i></span>
                    <div class="flex-grow-1">
                        <input
                            v-model="addForm.name"
                            type="text"
                            class="form-control"
                            :class="{ 'is-invalid': addForm.errors.name }"
                            placeholder="Add a value, e.g. Car broke down"
                            maxlength="150"
                            aria-label="New value"
                            v-autofocus
                        />
                        <small v-if="addForm.errors.name" class="invalid-feedback d-block">{{ addForm.errors.name }}</small>
                    </div>
                    <button type="submit" class="btn btn-primary" :disabled="addForm.processing || !addForm.name.trim()">Add value</button>
                </form>
                <button type="button" class="btn btn-light" @click="isOpen = false">Close</button>
            </template>
        </Modal>
    </AppPage>
</template>
