import { focus_first_error } from '@/autofocus';
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';

/**
 * The form of a Settings page: its values plus the version it was opened with (the server refuses
 * a save over someone else's newer change). After a save the page's new values become the form's
 * starting point, so the save bar goes away.
 *
 *     const { form, save } = useSettingsForm(props, '/settings/booking');
 */
export function useSettingsForm(props, url, extra = {}) {
    const form = useForm({ ...props.values, version: props.version, ...extra });

    watch(
        () => props.version,
        (version) => {
            form.defaults({ ...props.values, version, ...extra });
            form.reset();
        },
    );

    const save = (options = {}) =>
        form.patch(url, {
            preserveScroll: true,
            onError: () => focus_first_error(),
            ...options,
        });

    return { form, save };
}
