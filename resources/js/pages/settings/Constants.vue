<script setup>
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import { router, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';

const props = defineProps({
    lists: Array,
});

// Parent: the lists table. Child: the values of one list, in a modal.
const openCode = ref(null);
const isOpen = computed({
    get: () => openCode.value !== null,
    set: (value) => !value && (openCode.value = null),
});
const list = computed(() => props.lists.find((item) => item.code === openCode.value));

const activeCount = (item) => item.values.filter((value) => value.is_active).length;

// Names being edited in the modal, keyed by value code. Refilled whenever the server sends new values.
const names = reactive({});
watch(list, (current) => current?.values.forEach((value) => (names[value.code] = value.name)), { immediate: true });
const isChanged = (value) => names[value.code]?.trim() !== value.name && names[value.code]?.trim() !== '';

const url = (path = '') => `/settings/constants/${openCode.value}/values${path}`;
const options = { preserveScroll: true, preserveState: true };

const errors = ref({});
const rename = (value) =>
    router.patch(
        url(`/${value.code}`),
        { name: names[value.code] },
        {
            ...options,
            onError: (bag) => (errors.value = { [value.code]: bag.name }),
            onSuccess: () => (errors.value = {}),
        },
    );
const toggle = (value) => router.patch(url(`/${value.code}`), { is_active: !value.is_active }, options);
const move = (value, direction) => router.post(url(`/${value.code}/move`), { direction }, options);

const addForm = useForm({ name: '' });
const add = () => addForm.post(url(), { ...options, onSuccess: () => addForm.reset() });

function openList(item) {
    addForm.reset();
    addForm.clearErrors();
    errors.value = {};
    openCode.value = item.code;
}
</script>

<template>
    <AppPage
        title="Lookup lists"
        subtitle="The choices staff and the AI agent pick from. Each clinic keeps its own values."
        :breadcrumbs="[{ label: 'Settings' }, { label: 'Lookup lists' }]"
    >
        <Card title="Lists" :subtitle="`${lists.length} lists`" icon="ti ti-list-details" flush>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 constant-lists-table">
                    <thead>
                        <tr>
                            <th class="ps-4">#</th>
                            <th>List</th>
                            <th>Values</th>
                            <th class="d-none d-xl-table-cell">Preview</th>
                            <th class="text-end pe-4"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(item, index) in lists" :key="item.code" class="constant-lists-row" @click="openList(item)">
                            <td class="ps-4 text-muted">{{ index + 1 }}</td>
                            <td>
                                <div class="fw-semibold">{{ item.name }}</div>
                                <code class="constant-code">{{ item.code }}</code>
                            </td>
                            <td class="text-nowrap">
                                <span class="badge badge-status bg-success-transparent text-success">{{ activeCount(item) }} active</span>
                                <span
                                    v-if="item.values.length > activeCount(item)"
                                    class="badge badge-status bg-secondary-transparent text-secondary ms-1"
                                >
                                    {{ item.values.length - activeCount(item) }} off
                                </span>
                            </td>
                            <td class="d-none d-xl-table-cell">
                                <span
                                    v-for="value in item.values.filter((v) => v.is_active).slice(0, 4)"
                                    :key="value.code"
                                    class="constant-chip"
                                >
                                    {{ value.name }}
                                </span>
                                <span v-if="activeCount(item) > 4" class="text-muted fs-12">+{{ activeCount(item) - 4 }} more</span>
                            </td>
                            <td class="text-end pe-4 text-nowrap">
                                <button type="button" class="btn btn-sm btn-primary-light" @click.stop="openList(item)">
                                    <i class="ti ti-list-check"></i> Manage values
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>

        <Modal
            v-model="isOpen"
            :title="list?.name ?? ''"
            :subtitle="list ? `${activeCount(list)} active values · ${list.code}` : ''"
            icon="ti ti-adjustments-horizontal"
            size="lg"
        >
            <table v-if="list" class="table align-middle mb-0 constant-values-table">
                <thead>
                    <tr>
                        <th style="width: 2.5rem">#</th>
                        <th>Name</th>
                        <th style="width: 11rem">Code</th>
                        <th style="width: 5rem" class="text-center">Active</th>
                        <th style="width: 8.5rem"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(value, index) in list.values" :key="value.code" :class="{ 'is-retired': !value.is_active }">
                        <td class="text-muted">{{ index + 1 }}</td>
                        <td>
                            <form @submit.prevent="isChanged(value) && rename(value)">
                                <input
                                    v-model="names[value.code]"
                                    type="text"
                                    class="form-control form-control-sm"
                                    :class="{ 'is-invalid': errors[value.code] }"
                                    maxlength="150"
                                    :aria-label="`Name of ${value.code}`"
                                />
                                <small v-if="errors[value.code]" class="invalid-feedback d-block">{{ errors[value.code] }}</small>
                            </form>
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
                                    v-if="isChanged(value)"
                                    type="button"
                                    class="btn btn-icon btn-sm btn-success"
                                    title="Save"
                                    @click="rename(value)"
                                >
                                    <i class="ti ti-check"></i>
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-icon btn-sm btn-light"
                                    :disabled="index === 0"
                                    title="Move up"
                                    @click="move(value, 'up')"
                                >
                                    <i class="ti ti-arrow-up"></i>
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-icon btn-sm btn-light"
                                    :disabled="index === list.values.length - 1"
                                    title="Move down"
                                    @click="move(value, 'down')"
                                >
                                    <i class="ti ti-arrow-down"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="constant-new-row">
                        <td><i class="ti ti-plus text-primary"></i></td>
                        <td colspan="3">
                            <form @submit.prevent="add">
                                <input
                                    v-model="addForm.name"
                                    type="text"
                                    class="form-control form-control-sm"
                                    :class="{ 'is-invalid': addForm.errors.name }"
                                    placeholder="New value, e.g. Car broke down"
                                    maxlength="150"
                                    aria-label="New value"
                                    data-autofocus
                                />
                                <small v-if="addForm.errors.name" class="invalid-feedback d-block">{{ addForm.errors.name }}</small>
                            </form>
                        </td>
                        <td class="text-end">
                            <button
                                type="button"
                                class="btn btn-sm btn-primary"
                                :disabled="addForm.processing || !addForm.name.trim()"
                                @click="add"
                            >
                                <i class="ti ti-plus"></i> Add
                            </button>
                        </td>
                    </tr>
                </tfoot>
            </table>

            <template #footer>
                <span class="text-muted fs-12 me-auto">
                    <i class="ti ti-info-circle"></i> Values turned off are no longer offered; old records keep their name. Codes never
                    change.
                </span>
                <button type="button" class="btn btn-light" @click="isOpen = false">Close</button>
            </template>
        </Modal>
    </AppPage>
</template>
