/* EliteCare front-end behaviour: progressive enhancement only.
   Everything here is optional — every form still works without JavaScript. */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        /* Mobile navigation toggle */
        var toggle = document.querySelector('[data-nav-toggle]');
        if (toggle) {
            toggle.addEventListener('click', function () {
                var open = document.body.classList.toggle('nav-open');
                toggle.setAttribute('aria-expanded', String(open));
            });
        }

        /* Confirm before destructive actions */
        document.querySelectorAll('[data-confirm]').forEach(function (element) {
            element.addEventListener('click', function (event) {
                if (!window.confirm(element.getAttribute('data-confirm'))) {
                    event.preventDefault();
                }
            });
        });

        /* Client-side validation, mirrored by the server. */
        var rules = {
            'person-name': function (value) { return value.length >= 3 && value.length <= 120; },
            'email': function (value) { return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value); },
            'phone': function (value) { return /^\+?[0-9][0-9\s()\-]{6,30}$/.test(value); },
            'password': function (value) { return value.length >= 12 && value.length <= 72; },
            'money': function (value) { var n = Number(value); return value !== '' && isFinite(n) && n >= 0 && n <= 999999999; },
            'date': function (value) {
                if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) { return false; }
                var today = new Date();
                var iso = today.getFullYear() + '-' +
                    String(today.getMonth() + 1).padStart(2, '0') + '-' +
                    String(today.getDate()).padStart(2, '0');
                return value >= iso;
            },
            'time': function (value) {
                if (!/^([01]\d|2[0-3]):[0-5]\d$/.test(value)) { return false; }
                return value >= '09:00' && value <= '17:00';
            }
        };

        document.querySelectorAll('form[data-validate]').forEach(function (form) {
            var fields = form.querySelectorAll('[data-rule]');

            function validateField(field) {
                var ruleName = field.getAttribute('data-rule');
                var rule = rules[ruleName];
                if (!rule) { return true; }

                var valid = rule(field.value.trim());
                var target = field.closest('.form-group');
                var message = target ? target.querySelector('.error-text') : null;

                field.classList.toggle('input-error', !valid);
                field.setAttribute('aria-invalid', String(!valid));
                if (target) { target.classList.toggle('field-has-error', !valid); }
                if (message) { message.classList.toggle('is-visible', !valid); }

                return valid;
            }

            fields.forEach(function (field) {
                field.addEventListener('blur', function () { validateField(field); });
                field.addEventListener('input', function () {
                    if (field.classList.contains('input-error')) { validateField(field); }
                });
            });

            form.addEventListener('submit', function (event) {
                var valid = true;
                var firstInvalid = null;

                fields.forEach(function (field) {
                    if (!validateField(field)) {
                        valid = false;
                        if (!firstInvalid) { firstInvalid = field; }
                    }
                });

                var password = form.querySelector('[data-rule="password"][data-confirm-with]');
                if (password) {
                    var other = form.querySelector('#' + password.getAttribute('data-confirm-with'));
                    if (other && other.value !== password.value) {
                        valid = false;
                        if (!firstInvalid) { firstInvalid = password; }
                    }
                }

                if (!valid) {
                    event.preventDefault();
                    if (firstInvalid) { firstInvalid.focus(); }
                }
            });
        });

        /* Prevent double submission on slow connections. */
        document.querySelectorAll('form[data-validate]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (event.defaultPrevented) { return; }
                var button = form.querySelector('button[type="submit"]');
                if (button) {
                    button.disabled = true;
                    button.textContent = 'Please wait…';
                }
            });
        });

        /* Print buttons for the report pages. */
        document.querySelectorAll('[data-print]').forEach(function (button) {
            button.addEventListener('click', function () { window.print(); });
        });
    });
})();
