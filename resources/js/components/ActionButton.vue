<!--
    Every action button in the app. The action decides the colour and the icon, so the same action
    looks the same on every screen (FrontendConventionsTest fails on a hand-made .btn in a page).

    <ActionButton action="search" type="submit" />                 → blue, magnifier, "Search"
    <ActionButton action="add" @click="open()">New clinic</ActionButton>   → green, plus, your label
    <ActionButton action="edit" size="sm" icon-only :label="`Edit ${plan.name}`" />

    Colours by role:   blue   search · save · restore · enable · confirm · check-in · complete   (do / confirm)
                       green  add                                     (create something new)
                       grey   clear · cancel · close · edit · open · copy · download · renew · move-up · move-down
                              previous · next · today
                       red    delete · suspend · disable · no-show · cancel-visit   (remove or switch off)
-->
<script>
/** Each action's label, icon and colour role (module scope: the props validator reads it). */
const ACTIONS = {
    search: { label: 'Search', icon: 'ti-search', tone: 'primary' },
    save: { label: 'Save', icon: 'ti-check', tone: 'primary' },
    restore: { label: 'Reactivate', icon: 'ti-player-play', tone: 'primary' },
    enable: { label: 'Turn on', icon: 'ti-shield-check', tone: 'primary' },
    confirm: { label: 'Confirm', icon: 'ti-circle-check', tone: 'primary' },
    'check-in': { label: 'Check in', icon: 'ti-door-enter', tone: 'primary' },
    complete: { label: 'Complete', icon: 'ti-checks', tone: 'primary' },
    add: { label: 'Add', icon: 'ti-plus', tone: 'add' },
    clear: { label: 'Clear', icon: 'ti-eraser', tone: 'neutral' },
    cancel: { label: 'Cancel', icon: null, tone: 'neutral' },
    close: { label: 'Close', icon: null, tone: 'neutral' },
    edit: { label: 'Edit', icon: 'ti-pencil', tone: 'neutral' },
    open: { label: 'Open', icon: 'ti-list-check', tone: 'neutral' },
    copy: { label: 'Copy', icon: 'ti-copy', tone: 'neutral' },
    download: { label: 'Download', icon: 'ti-download', tone: 'neutral' },
    retry: { label: 'Retry', icon: 'ti-refresh', tone: 'neutral' },
    renew: { label: 'New recovery codes', icon: 'ti-refresh', tone: 'neutral' },
    'move-up': { label: 'Move up', icon: 'ti-arrow-up', tone: 'neutral' },
    'move-down': { label: 'Move down', icon: 'ti-arrow-down', tone: 'neutral' },
    previous: { label: 'Previous', icon: 'ti-chevron-left', tone: 'neutral' },
    next: { label: 'Next', icon: 'ti-chevron-right', tone: 'neutral' },
    'next-call': { label: 'Next call', icon: 'ti-phone-outgoing', tone: 'primary' },
    'text-times': { label: 'Text times', icon: 'ti-message-dots', tone: 'primary' },
    text: { label: 'Text', icon: 'ti-send', tone: 'primary' },
    send: { label: 'Send', icon: 'ti-mail', tone: 'primary' },
    upload: { label: 'Upload', icon: 'ti-upload', tone: 'primary' },
    check: { label: 'Check', icon: 'ti-list-check', tone: 'neutral' },
    import: { label: 'Import', icon: 'ti-file-import', tone: 'primary' },
    sign: { label: 'Sign', icon: 'ti-signature', tone: 'primary' },
    write: { label: 'Write', icon: 'ti-writing', tone: 'primary' },
    history: { label: 'History', icon: 'ti-history', tone: 'neutral' },
    reset: { label: 'Use the suggestion', icon: 'ti-arrow-back-up', tone: 'neutral' },
    charge: { label: 'Charge', icon: 'ti-credit-card', tone: 'primary' },
    google: { label: 'Sign in with Google', icon: 'ti-brand-google', tone: 'primary' },
    microsoft: { label: 'Sign in with Microsoft', icon: 'ti-brand-windows', tone: 'primary' },
    keep: { label: 'Keep mine', icon: 'ti-check', tone: 'neutral' },
    'send-code': { label: 'Text a code to the phone on the chart', icon: 'ti-shield-lock', tone: 'neutral' },
    today: { label: 'Today', icon: null, tone: 'neutral' },
    delete: { label: 'Delete', icon: 'ti-trash', tone: 'danger' },
    suspend: { label: 'Suspend', icon: 'ti-player-pause', tone: 'danger' },
    disable: { label: 'Turn off', icon: 'ti-shield-off', tone: 'danger' },
    'no-show': { label: 'No-show', icon: 'ti-user-x', tone: 'danger' },
    book: { label: 'Book', icon: 'ti-calendar-plus', tone: 'primary' },
    end: { label: 'End', icon: 'ti-door-exit', tone: 'danger' },
    'cancel-visit': { label: 'Cancel :visit', icon: 'ti-calendar-minus', tone: 'danger' },
    video: { label: 'Start video', icon: 'ti-video', tone: 'primary' },
};
</script>

<script setup>
import { useWords } from '@/composables/useWords';
import { computed } from 'vue';

const { w } = useWords();

const props = defineProps({
    action: { type: String, required: true, validator: (value) => value in ACTIONS },
    type: { type: String, default: 'button' },
    size: { type: String, default: '' },
    iconOnly: Boolean,
    label: String,
    subtle: Boolean, // neutral face, the tone only in the text: a secondary action beside the main ones
});

const config = computed(() => ACTIONS[props.action]);
const text = computed(() => props.label ?? w(config.value.label));   // a default label in the clinic's own words
</script>

<template>
    <button
        :type="type"
        class="btn"
        :class="[`btn-${config.tone}`, size && `btn-${size}`, { 'btn-icon': iconOnly, 'btn-subtle': subtle }]"
        :aria-label="iconOnly ? text : null"
        :title="iconOnly ? text : null"
    >
        <i v-if="config.icon" class="ti" :class="config.icon" aria-hidden="true"></i>
        <template v-if="!iconOnly"
            ><slot>{{ text }}</slot></template
        >
    </button>
</template>
