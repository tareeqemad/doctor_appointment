/*
 | Date pickers: <input type="text" data-datepicker data-max-date="today">
 |
 |  - Staff see and type US format (MM/DD/YYYY); the form still submits YYYY-MM-DD.
 |  - Month dropdown + year field, so a date of birth decades back is two clicks away.
 |  - Optional limits: data-min-date / data-max-date ("today" or YYYY-MM-DD).
 |  - Styled by .app-datepicker in resources/css/app.css (light + dark).
 */
import flatpickr from 'flatpickr';
import 'flatpickr/dist/flatpickr.css';

export function initDatepickers(root = document) {
    root.querySelectorAll('[data-datepicker]').forEach((input) => {
        if (input._flatpickr) return;

        flatpickr(input, {
            dateFormat: 'Y-m-d', // value sent to the server
            altInput: true,
            altFormat: 'm/d/Y', // value staff read and type
            allowInput: true,
            disableMobile: true, // same calendar on every device
            monthSelectorType: 'dropdown',
            minDate: input.dataset.minDate || null,
            maxDate: input.dataset.maxDate || null,
            prevArrow: '<i class="ti ti-chevron-left"></i>',
            nextArrow: '<i class="ti ti-chevron-right"></i>',
            onReady(_dates, _value, picker) {
                picker.calendarContainer.classList.add('app-datepicker');
                picker.altInput.placeholder = input.placeholder || 'MM/DD/YYYY';
                picker.altInput.classList.add('datepicker-input');
            },
        });
    });
}

initDatepickers();
