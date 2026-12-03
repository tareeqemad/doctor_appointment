<script setup>
import { focus_first_error } from '@/autofocus';
import ActionButton from '@/components/ActionButton.vue';
import AppPage from '@/components/AppPage.vue';
import Card from '@/components/Card.vue';
import Modal from '@/components/Modal.vue';
import FilterField from '@/components/index/FilterField.vue';
import { money, num_format } from '@/helpers';
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    plans: Array,
    features: Array,
});

/** Prices are edited in dollars and stored in cents. */
const toForm = (plan) => ({
    code: plan?.code ?? '',
    name: plan?.name ?? '',
    description: plan?.description ?? '',
    price_per_provider: plan ? plan.price_per_provider_cents / 100 : 0,
    included_ai_minutes: plan?.included_ai_minutes ?? 0,
    included_sms_segments: plan?.included_sms_segments ?? 0,
    ai_minute_overage: plan ? plan.ai_minute_overage_cents / 100 : 0,
    sms_segment_overage: plan ? plan.sms_segment_overage_cents / 100 : 0,
    trial_days: plan?.trial_days ?? 14,
    sort_order: plan?.sort_order ?? (props.plans.length + 1) * 10,
    is_active: plan?.is_active ?? true,
    features: [...(plan?.features ?? [])],
});

const isOpen = ref(false);
const editing = ref(null);
const copiedFrom = ref(null);
const form = useForm(toForm(null));
const title = computed(() => {
    if (editing.value) return `Edit ${editing.value.name}`;
    return copiedFrom.value ? `New plan from ${copiedFrom.value.name}` : 'New plan';
});
/** Clinics are on the plan: its price terms are fixed (a new price is a new plan). */
const pricesLocked = computed(() => Boolean(editing.value?.has_prices_locked));

function open(plan = null) {
    editing.value = plan;
    copiedFrom.value = null;
    fill(toForm(plan));
}

/** A new plan that starts from an existing one: the way to change a price clinics already pay. */
function copy(plan) {
    editing.value = null;
    copiedFrom.value = plan;
    fill({ ...toForm(plan), code: `${plan.code}_v2`, is_active: true, sort_order: plan.sort_order + 1 });
}

function fill(values) {
    form.defaults(values);
    form.reset();
    form.clearErrors();
    isOpen.value = true;
}

function save() {
    const options = { preserveScroll: true, onSuccess: () => (isOpen.value = false), onError: () => focus_first_error() };
    editing.value ? form.put(`/platform/plans/${editing.value.code}`, options) : form.post('/platform/plans', options);
}
</script>

<template>
    <AppPage title="Plans">
        <Card title="Plans" flush>
            <template #actions>
                <ActionButton action="add" size="sm" @click="open()">New plan</ActionButton>
            </template>
            <p class="card-intro">What clinics pay: a price per provider per month, with AI minutes and texts included.</p>
            <div v-if="plans.length" class="data-table-wrap">
                <table class="data-table plan-table">
                    <thead>
                        <tr>
                            <th></th>
                            <th v-for="plan in plans" :key="plan.code" class="num">
                                <div class="plan-head">
                                    <span class="cell-main">{{ plan.name }}</span>
                                    <span v-if="!plan.is_active" class="status tone-secondary">Retired</span>
                                    <ActionButton action="edit" size="sm" icon-only :label="`Edit ${plan.name}`" @click="open(plan)" />
                                    <ActionButton action="copy" size="sm" icon-only :label="`New plan from ${plan.name}`" @click="copy(plan)" />
                                </div>
                                <span class="cell-sub plan-description">{{ plan.description }}</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Price per provider / month</td>
                            <td v-for="plan in plans" :key="plan.code" class="num cell-main">{{ money(plan.price_per_provider_cents) }}</td>
                        </tr>
                        <tr>
                            <td>AI call minutes included</td>
                            <td v-for="plan in plans" :key="plan.code" class="num">{{ num_format(plan.included_ai_minutes, 0) }}</td>
                        </tr>
                        <tr>
                            <td>Texts included</td>
                            <td v-for="plan in plans" :key="plan.code" class="num">{{ num_format(plan.included_sms_segments, 0) }}</td>
                        </tr>
                        <tr>
                            <td>Each extra minute / text</td>
                            <td v-for="plan in plans" :key="plan.code" class="num">{{ money(plan.ai_minute_overage_cents) }} / {{ money(plan.sms_segment_overage_cents) }}</td>
                        </tr>
                        <tr>
                            <td>Free trial</td>
                            <td v-for="plan in plans" :key="plan.code" class="num">{{ plan.trial_days }} days</td>
                        </tr>
                        <tr v-for="feature in features" :key="feature.value">
                            <td>{{ feature.label }}</td>
                            <td v-for="plan in plans" :key="plan.code" class="num">
                                <i v-if="plan.features.includes(feature.value)" class="ti ti-check text-success" :aria-label="`Included in ${plan.name}`"></i>
                                <span v-else class="text-muted" :aria-label="`Not in ${plan.name}`">—</span>
                            </td>
                        </tr>
                        <tr>
                            <td>Clinics on this plan</td>
                            <td v-for="plan in plans" :key="plan.code" class="num cell-main">{{ plan.clinics_count }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="card-intro">No plans yet. Add the first one with New plan.</p>
        </Card>

        <Modal v-model="isOpen" :title="title" size="lg">
            <form id="planForm" class="form-grid" novalidate @submit.prevent="save">
                <FilterField label="Name" for="planName" :error="form.errors.name">
                    <input id="planName" v-model="form.name" v-autofocus class="form-control" :class="{ 'is-invalid': form.errors.name }" maxlength="100" />
                </FilterField>
                <FilterField label="Code" for="planCode" :error="form.errors.code">
                    <input id="planCode" v-model="form.code" class="form-control" :class="{ 'is-invalid': form.errors.code }" maxlength="50" placeholder="starter" />
                </FilterField>
                <FilterField label="Description" for="planDescription" :error="form.errors.description" class="is-wide">
                    <input id="planDescription" v-model="form.description" class="form-control" :class="{ 'is-invalid': form.errors.description }" maxlength="300" />
                </FilterField>

                <h3 class="form-section-title">Price (US dollars)</h3>
                <p v-if="pricesLocked" class="form-note is-wide">
                    Clinics are on this plan, so its price and what it includes stay as they are. To change them, copy the plan and retire this one.
                </p>
                <FilterField label="Per provider per month" for="planPrice" :error="form.errors.price_per_provider">
                    <input id="planPrice" :disabled="pricesLocked" v-model="form.price_per_provider" type="number" min="0" step="0.01" class="form-control" :class="{ 'is-invalid': form.errors.price_per_provider }" />
                </FilterField>
                <FilterField label="Free trial (days)" for="planTrial" :error="form.errors.trial_days">
                    <input id="planTrial" v-model.number="form.trial_days" type="number" min="0" max="90" class="form-control" :class="{ 'is-invalid': form.errors.trial_days }" />
                </FilterField>

                <h3 class="form-section-title">Included, per provider per month</h3>
                <FilterField label="AI call minutes" for="planMinutes" :error="form.errors.included_ai_minutes">
                    <input id="planMinutes" :disabled="pricesLocked" v-model.number="form.included_ai_minutes" type="number" min="0" class="form-control" :class="{ 'is-invalid': form.errors.included_ai_minutes }" />
                </FilterField>
                <FilterField label="Texts (SMS)" for="planSms" :error="form.errors.included_sms_segments">
                    <input id="planSms" :disabled="pricesLocked" v-model.number="form.included_sms_segments" type="number" min="0" class="form-control" :class="{ 'is-invalid': form.errors.included_sms_segments }" />
                </FilterField>
                <FilterField label="Each extra minute" for="planMinuteOverage" :error="form.errors.ai_minute_overage">
                    <input id="planMinuteOverage" :disabled="pricesLocked" v-model="form.ai_minute_overage" type="number" min="0" step="0.01" class="form-control" :class="{ 'is-invalid': form.errors.ai_minute_overage }" />
                </FilterField>
                <FilterField label="Each extra text" for="planSmsOverage" :error="form.errors.sms_segment_overage">
                    <input id="planSmsOverage" :disabled="pricesLocked" v-model="form.sms_segment_overage" type="number" min="0" step="0.01" class="form-control" :class="{ 'is-invalid': form.errors.sms_segment_overage }" />
                </FilterField>

                <h3 class="form-section-title">Features</h3>
                <div class="is-wide form-checks">
                    <label v-for="feature in features" :key="feature.value" class="form-check">
                        <input v-model="form.features" class="form-check-input" type="checkbox" :value="feature.value" />
                        <span class="form-check-label">{{ feature.label }}</span>
                    </label>
                </div>

                <FilterField label="Order on the list" for="planOrder" :error="form.errors.sort_order">
                    <input id="planOrder" v-model.number="form.sort_order" type="number" min="0" class="form-control" :class="{ 'is-invalid': form.errors.sort_order }" />
                </FilterField>
                <label class="form-check form-switch align-self-end">
                    <input v-model="form.is_active" class="form-check-input" type="checkbox" role="switch" />
                    <span class="form-check-label">Offered to new clinics</span>
                </label>
            </form>

            <template #footer>
                <ActionButton action="cancel" @click="isOpen = false" />
                <ActionButton action="save" type="submit" form="planForm" :disabled="form.processing">Save plan</ActionButton>
            </template>
        </Modal>
    </AppPage>
</template>
