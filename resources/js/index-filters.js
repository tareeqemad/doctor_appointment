/*
 | Index-page filter forms ([data-index-filters]).
 |  - "Clear filters" ([data-filter-reset]) stays disabled while every field is empty.
 |  - Clicking it empties the fields and submits, so the remembered filters are cleared too.
 |  - A [data-filter-reset] button outside the form (e.g. in the empty-state row) resets the page's form.
 */

const FORM_SELECTOR = '[data-index-filters]';

// Date pickers hide the real field (type="hidden") but it still counts as a filter.
function filterFields(form) {
    return [...form.elements].filter(
        (field) =>
            field.name &&
            field.name !== '_token' &&
            !field.disabled &&
            (field.type !== 'hidden' || field._flatpickr),
    );
}

function hasValues(form) {
    return filterFields(form).some((field) =>
        field.type === 'checkbox' || field.type === 'radio' ? field.checked : String(field.value).trim() !== '',
    );
}

function syncResetButtons(form) {
    const empty = !hasValues(form);
    form.querySelectorAll('[data-filter-reset]').forEach((button) => {
        button.disabled = empty;
    });
}

function reset(form) {
    filterFields(form).forEach((field) => {
        if (field._flatpickr) field._flatpickr.clear();
        else if (field.type === 'checkbox' || field.type === 'radio') field.checked = false;
        else field.value = '';
    });
    form.requestSubmit();
}

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-filter-reset]');
    if (!button || button.disabled) return;

    const form = button.closest(FORM_SELECTOR) ?? document.querySelector(FORM_SELECTOR);
    if (form) reset(form);
});

for (const type of ['input', 'change']) {
    document.addEventListener(type, (event) => {
        const form = event.target.closest?.(FORM_SELECTOR);
        if (form) syncResetButtons(form);
    });
}

document.querySelectorAll(FORM_SELECTOR).forEach(syncResetButtons);
