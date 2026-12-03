/*
 | Filter form of an index page. Filters are POSTed and remembered in the session,
 | never put in the URL (search terms are often PHI).
 |
 |   const filters = useIndexFilters(peoplePath('/filter'), props.filters, ['search', 'date_of_birth', 'status']);
 |   filters.form.search, filters.submit(), filters.clear(), filters.isEmpty
 */
import { focus_first_error } from '@/autofocus';
import { useForm } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

export function useIndexFilters(action, remembered, fields) {
    const form = useForm(Object.fromEntries(fields.map((field) => [field, remembered?.[field] ?? ''])));

    const submit = () => form.post(action, { preserveScroll: true, onError: () => focus_first_error() });

    const clear = () => {
        fields.forEach((field) => (form[field] = ''));
        submit();
    };

    const isEmpty = computed(() => fields.every((field) => String(form[field] ?? '').trim() === ''));

    // reactive() so templates can read filters.isEmpty without .value
    return reactive({ form, submit, clear, isEmpty });
}
