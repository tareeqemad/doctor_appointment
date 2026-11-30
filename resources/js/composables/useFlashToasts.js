/*
 | Shows the server's flash messages (redirect()->with('success', '…')) as toasts.
 | Called once per page: by <AppPage>, and by the sign-in pages that have no AppPage.
 */
import { show_msg } from '@/helpers';
import { usePage } from '@inertiajs/vue3';
import { watch } from 'vue';

export function useFlashToasts() {
    const page = usePage();

    watch(
        () => page.props.flash,
        (flash) => {
            if (flash?.success) show_msg('success', flash.success);
            if (flash?.warning) show_msg('warning', flash.warning);
            if (flash?.error) show_msg('danger', flash.error);
        },
        { immediate: true },
    );
}
