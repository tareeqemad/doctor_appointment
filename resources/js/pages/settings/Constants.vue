<script setup>
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';

const props = defineProps({
    lists: Array,
    selected: Object,
    values: Array,
});

const url = (path = '') => `/settings/constants/${props.selected.code}/values${path}`;
const options = { preserveScroll: true, preserveState: true };

const addForm = useForm({ name: '' });
const add = () => addForm.post(url(), { ...options, onSuccess: () => addForm.reset() });

// One value at a time can be renamed in place.
const editing = ref(null);
const editForm = useForm({ name: '' });

async function startEdit(value) {
    editing.value = value.code;
    editForm.clearErrors();
    editForm.name = value.name;
    await nextTick();
    document.getElementById('editValue')?.focus();
}

const saveEdit = (value) => editForm.patch(url(`/${value.code}`), { ...options, onSuccess: () => (editing.value = null) });

const toggle = (value) => router.patch(url(`/${value.code}`), { is_active: !value.is_active }, options);
const move = (value, direction) => router.post(url(`/${value.code}/move`), { direction }, options);
</script>

<template>
    <AppPage
        title="Lookup lists"
        subtitle="The choices staff and the AI agent pick from. Each clinic keeps its own values."
        :breadcrumbs="[{ label: 'Settings' }, { label: 'Lookup lists' }]"
    >
        <div class="row">
            <div class="col-lg-4">
                <Card title="Lists" icon="ti ti-list-details" flush>
                    <nav class="constant-lists" aria-label="Lookup lists">
                        <Link
                            v-for="list in lists"
                            :key="list.code"
                            :href="`/settings/constants?list=${list.code}`"
                            class="constant-list"
                            :class="{ active: list.code === selected?.code }"
                            preserve-scroll
                        >
                            <span>{{ list.name }}</span>
                            <span class="constant-list-count">{{ list.active_count }}</span>
                        </Link>
                    </nav>
                </Card>
            </div>

            <div v-if="selected" class="col-lg-8">
                <Card
                    :title="selected.name"
                    :subtitle="selected.description ?? `${values.length} values`"
                    icon="ti ti-adjustments-horizontal"
                >
                    <form class="constant-add" @submit.prevent="add">
                        <div class="flex-grow-1">
                            <input
                                v-model="addForm.name"
                                type="text"
                                class="form-control"
                                :class="{ 'is-invalid': addForm.errors.name }"
                                placeholder="New value, e.g. Car broke down"
                                maxlength="150"
                                aria-label="New value"
                            />
                            <small v-if="addForm.errors.name" class="invalid-feedback d-block">{{ addForm.errors.name }}</small>
                        </div>
                        <button type="submit" class="btn btn-primary" :disabled="addForm.processing || !addForm.name.trim()">
                            <i class="ti ti-plus" aria-hidden="true"></i> Add
                        </button>
                    </form>

                    <div class="index-table-wrap mt-3">
                        <table class="index-table constant-table">
                            <thead>
                                <tr>
                                    <th class="constant-order-col">Order</th>
                                    <th>Name</th>
                                    <th>Code</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(value, index) in values" :key="value.code" :class="{ 'is-retired': !value.is_active }">
                                    <td>
                                        <div class="constant-order">
                                            <button
                                                type="button"
                                                class="btn btn-icon btn-sm btn-light"
                                                :disabled="index === 0"
                                                title="Move up"
                                                @click="move(value, 'up')"
                                            >
                                                <i class="ti ti-chevron-up"></i>
                                            </button>
                                            <button
                                                type="button"
                                                class="btn btn-icon btn-sm btn-light"
                                                :disabled="index === values.length - 1"
                                                title="Move down"
                                                @click="move(value, 'down')"
                                            >
                                                <i class="ti ti-chevron-down"></i>
                                            </button>
                                        </div>
                                    </td>
                                    <td>
                                        <form
                                            v-if="editing === value.code"
                                            class="constant-edit"
                                            @submit.prevent="saveEdit(value)"
                                            @keydown.esc="editing = null"
                                        >
                                            <input
                                                id="editValue"
                                                v-model="editForm.name"
                                                type="text"
                                                class="form-control form-control-sm"
                                                :class="{ 'is-invalid': editForm.errors.name }"
                                                maxlength="150"
                                                aria-label="Name"
                                            />
                                            <button
                                                type="submit"
                                                class="btn btn-sm btn-primary"
                                                :disabled="editForm.processing"
                                                title="Save"
                                            >
                                                <i class="ti ti-check"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-light" title="Cancel" @click="editing = null">
                                                <i class="ti ti-x"></i>
                                            </button>
                                        </form>
                                        <span v-else class="fw-semibold">{{ value.name }}</span>
                                    </td>
                                    <td>
                                        <code class="constant-code">{{ value.code }}</code>
                                    </td>
                                    <td>
                                        <span
                                            :class="`badge badge-status ${value.is_active ? 'bg-success-transparent text-success' : 'bg-secondary-transparent text-secondary'}`"
                                        >
                                            {{ value.is_active ? 'Active' : 'Retired' }}
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <button
                                                type="button"
                                                class="btn btn-icon btn-sm btn-light"
                                                title="Rename"
                                                aria-label="Rename"
                                                @click="startEdit(value)"
                                            >
                                                <i class="ti ti-pencil"></i>
                                            </button>
                                            <button
                                                type="button"
                                                class="btn btn-icon btn-sm btn-light"
                                                :title="value.is_active ? 'Retire' : 'Restore'"
                                                :aria-label="value.is_active ? 'Retire' : 'Restore'"
                                                @click="toggle(value)"
                                            >
                                                <i :class="value.is_active ? 'ti ti-archive' : 'ti ti-arrow-back-up'"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="!values.length" class="index-empty-row">
                                    <td colspan="5">
                                        <div class="index-empty">
                                            <span class="index-empty-icon"><i class="ti ti-list" aria-hidden="true"></i></span>
                                            <p>This list is empty. Add the first value above.</p>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <template #footer>
                        <span class="text-muted fs-13">
                            <i class="ti ti-info-circle"></i>
                            Retired values are no longer offered, but records that already use them keep their name. The code never changes.
                        </span>
                    </template>
                </Card>
            </div>
        </div>
    </AppPage>
</template>
