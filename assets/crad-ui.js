/* =========================================================
   CRAD module UI helpers
   - Notification bell dropdown
   - Dialogs: <button data-open="dialogId" data-fill='{"field":"value"}'>
   - Confirmation: <form data-confirm="Are you sure?">
   - Repeatable rows: <div data-rows="members"> + <template data-row-template="members">
   - Prevents double submission of forms
========================================================= */
(function () {
    'use strict';

    /* Phones: start with the navigation closed; tapping the page closes it again. */
    const mobile = window.matchMedia('(max-width: 700px)');
    if (mobile.matches) {
        document.body.classList.add('sidebar-hidden');
    }
    document.addEventListener('click', function (event) {
        if (!mobile.matches || document.body.classList.contains('sidebar-hidden')) return;
        if (!event.target.closest('#sidebar') && !event.target.closest('[onclick*="toggleSidebar"]')) {
            document.body.classList.add('sidebar-hidden');
        }
    });

    /* Notification bell */
    document.querySelectorAll('[data-crad-bell]').forEach(function (bell) {
        const button = bell.querySelector('.crad-bell-btn');
        const menu = bell.querySelector('.crad-bell-menu');
        if (!button || !menu) return;
        function close() {
            menu.hidden = true;
            button.setAttribute('aria-expanded', 'false');
        }
        button.addEventListener('click', function (event) {
            event.stopPropagation();
            const open = menu.hidden;
            menu.hidden = !open;
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        document.addEventListener('click', function (event) {
            if (!bell.contains(event.target)) close();
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') close();
        });
    });

    /* Dialogs */
    function fillDialog(dialog, data) {
        Object.keys(data || {}).forEach(function (name) {
            const value = data[name];
            dialog.querySelectorAll('[name="' + name + '"], [name="' + name + '[]"]').forEach(function (field) {
                if (field.type === 'checkbox') {
                    field.checked = Array.isArray(value) ? value.map(String).includes(field.value) : !!value && value !== '0';
                } else if (field.type === 'radio') {
                    field.checked = String(field.value) === String(value);
                } else if (field.tagName === 'SELECT' && field.multiple && Array.isArray(value)) {
                    Array.from(field.options).forEach(function (option) {
                        option.selected = value.map(String).includes(option.value);
                    });
                } else if (field.type !== 'file') {
                    field.value = value === null || value === undefined ? '' : value;
                    if (field.tagName === 'SELECT' && field.selectedIndex === -1 && field.options.length) {
                        field.selectedIndex = 0;
                    }
                }
            });
            dialog.querySelectorAll('[data-text="' + name + '"]').forEach(function (node) {
                node.textContent = value === null || value === undefined ? '' : value;
            });
        });
    }

    document.addEventListener('click', function (event) {
        const opener = event.target.closest('[data-open]');
        if (opener) {
            const dialog = document.getElementById(opener.dataset.open);
            if (dialog && typeof dialog.showModal === 'function') {
                event.preventDefault();
                const form = dialog.querySelector('form');
                if (form && opener.dataset.reset !== 'false') form.reset();
                if (opener.dataset.fill) {
                    try { fillDialog(dialog, JSON.parse(opener.dataset.fill)); } catch (error) { /* ignore bad data */ }
                }
                dialog.showModal();
                const first = dialog.querySelector('input:not([type=hidden]):not([disabled]), select, textarea');
                if (first) first.focus();
            }
            return;
        }
        const closer = event.target.closest('[data-close]');
        if (closer) {
            const dialog = closer.closest('dialog');
            if (dialog) {
                event.preventDefault();
                dialog.close();
            }
        }
    });

    /* Confirmation + double submit protection */
    document.addEventListener('submit', function (event) {
        const form = event.target;
        const submitter = event.submitter;
        const message = (submitter && submitter.dataset.confirm) || form.dataset.confirm;
        if (message && !window.confirm(message)) {
            event.preventDefault();
            return;
        }
        if (form.dataset.submitting === '1') {
            event.preventDefault();
            return;
        }
        if ((form.method || '').toLowerCase() === 'post') {
            form.dataset.submitting = '1';
            setTimeout(function () { form.dataset.submitting = ''; }, 8000);
        }
    });

    /* Repeatable rows */
    function bindRows(container) {
        const name = container.dataset.rows;
        const template = document.querySelector('template[data-row-template="' + name + '"]');
        const addButton = document.querySelector('[data-add-row="' + name + '"]');
        if (!template) return;
        function add(values) {
            const index = Date.now() + Math.floor(Math.random() * 1000);
            const html = template.innerHTML.replace(/__i__/g, index);
            const wrapper = document.createElement('div');
            wrapper.innerHTML = html.trim();
            const row = wrapper.firstElementChild;
            if (values) {
                Object.keys(values).forEach(function (key) {
                    const field = row.querySelector('[data-key="' + key + '"]');
                    if (field) field.value = values[key];
                });
            }
            container.appendChild(row);
            return row;
        }
        if (addButton) {
            addButton.addEventListener('click', function () {
                const row = add();
                const input = row.querySelector('input');
                if (input) input.focus();
            });
        }
        container.addEventListener('click', function (event) {
            const remove = event.target.closest('[data-remove-row]');
            if (!remove) return;
            const rows = container.querySelectorAll('[data-row]');
            if (rows.length > 1) {
                remove.closest('[data-row]').remove();
            } else {
                rows[0].querySelectorAll('input').forEach(function (input) { input.value = ''; });
            }
        });
        if (!container.querySelector('[data-row]')) add();
    }
    document.querySelectorAll('[data-rows]').forEach(bindRows);

    /* Auto-submit filters */
    document.querySelectorAll('[data-autosubmit]').forEach(function (field) {
        field.addEventListener('change', function () {
            if (field.form) field.form.submit();
        });
    });
})();
