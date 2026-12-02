import { focus_first_error } from '@/autofocus';
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

/**
 * The wording pages (Settings → Message wording, the platform's): which message is open in the
 * editor, its form, and saving it. `props.messages` rows carry kind, subject, body and seen.
 *
 *   const { message, isOpen, form, open, save, close } = useWordingEditor(props, '/settings/messages');
 */
export function useWordingEditor(props, baseUrl) {
    const editing = ref(null);
    const isOpen = computed({ get: () => editing.value !== null, set: (open) => !open && (editing.value = null) });
    /** Always the row as the page has it now (after a save, the server's). */
    const message = computed(() => props.messages.find((m) => m.kind === editing.value));
    const form = useForm({ subject: '', body: '', seen: '' });
    const inGroup = (key) => props.messages.filter((m) => m.group === key);

    function open(row) {
        editing.value = row.kind;
        form.defaults({ subject: row.subject, body: row.body, seen: row.seen });
        form.reset();
        form.clearErrors();
    }

    const close = () => (editing.value = null);
    const save = () => form.put(`${baseUrl}/${editing.value}`, { preserveScroll: true, onSuccess: close, onError: () => focus_first_error() });

    return { editing, isOpen, message, form, inGroup, open, save, close };
}
