<!--
    The lock screen as its own page: a page opened, or reloaded, while the screen is locked
    (EnsureScreenUnlocked). Unlocking opens the page they asked for.
-->
<script setup>
import GuestShell from '@/components/auth/GuestShell.vue';
import PulseBuddy from '@/components/auth/PulseBuddy.vue';
import UnlockForm from '@/components/auth/UnlockForm.vue';
import { onOtherTab, tellOtherTabs } from '@/session';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

defineProps({
    name: { type: String, required: true },
    email: { type: String, required: true },
});

const state = ref('idle');
const form = ref(null);
onMounted(() => form.value?.focus());

// unlocked or signed out in another tab: this one follows
const stopListening = onOtherTab((news) => {
    if (news === 'unlocked') window.location.reload();
    if (news === 'signed-out') window.location.assign('/login');
});
onBeforeUnmount(stopListening);

const mood = computed(() => ({ typing: 'shy', error: 'sad', success: 'happy' })[state.value] ?? 'idle');
const bubble = computed(
    () =>
        ({
            typing: "I'm not looking, promise!",
            error: 'Hmm, not quite. Try once more.',
            success: 'Welcome back!',
        })[state.value] ?? 'I covered your screen while you were away.',
);

function unlocked(to) {
    tellOtherTabs('unlocked');
    window.location.assign(to);
}
</script>

<template>
    <GuestShell title="Locked">
        <template #art>
            <div class="booking-art">
                <PulseBuddy :mood="mood" :message="bubble" />
            </div>
        </template>

        <UnlockForm ref="form" v-model:state="state" :name="name" :email="email" note="Unlock to go back to where you were." @unlocked="unlocked" />
    </GuestShell>
</template>
