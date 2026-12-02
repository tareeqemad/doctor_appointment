<script setup>
import GuestShell from '@/components/auth/GuestShell.vue';
import PulseBuddy from '@/components/auth/PulseBuddy.vue';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    token: String,
    clinic: String,
    first_name: String,
    forms: Array,
});

const toDo = computed(() => props.forms.filter((f) => f.is_open).length);
</script>

<template>
    <GuestShell :title="`Your forms · ${clinic}`">
        <template #art>
            <div class="booking-art">
                <PulseBuddy :mood="toDo ? 'looking' : 'happy'" :message="toDo ? `Hi ${first_name}! ${toDo === 1 ? 'One form' : `${toDo} forms`} to go.` : `All done, ${first_name}. Thank you!`" />
            </div>
        </template>

        <h1>Your forms</h1>
        <p class="login-sub">{{ clinic }}</p>

        <ul class="forms-list">
            <li v-for="f in forms" :key="f.ulid">
                <Link v-if="f.is_open" :href="`/f/${token}/${f.ulid}`" class="forms-list-item">
                    <span>{{ f.name }}</span>
                    <span class="forms-list-go">{{ f.status.value === 'started' ? 'Continue' : 'Start' }} <i class="ti ti-arrow-right" aria-hidden="true"></i></span>
                </Link>
                <span v-else class="forms-list-item is-done">
                    <span>{{ f.name }}</span>
                    <span class="forms-list-go"><i class="ti ti-circle-check" aria-hidden="true"></i> Done</span>
                </span>
            </li>
        </ul>
        <p v-if="!forms.length" class="booking-hint">Nothing to fill in right now.</p>
    </GuestShell>
</template>
