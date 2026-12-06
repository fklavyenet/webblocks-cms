document.addEventListener('DOMContentLoaded', function () {
    'use strict';
    var output = document.getElementById('test-status');
    document.getElementById('run-tests').addEventListener('click', async function () {
        var checks = [];
        function check(condition, message) {
            if (!condition) throw new Error(message);
            checks.push(message);
        }
        function settle() { return new Promise(function (resolve) { setTimeout(resolve, 40); }); }
        function tooltip() { return document.querySelector('.wb-tooltip:not([hidden]) .wb-tooltip-body'); }
        try {
            var button = document.getElementById('toggle');
            var input = document.getElementById('password');
            input.type = 'password';
            WBPasswordToggle.sync(button);
            button.focus();
            await settle();
            check(tooltip() && tooltip().textContent === 'Parolayı göster', 'Focus shows the localized action');
            button.click();
            await settle();
            check(input.type === 'text' && button.getAttribute('aria-pressed') === 'true', 'UI owns password visibility and pressed state');
            check(tooltip().textContent === 'Parolayı gizle' && button.getAttribute('aria-label') === 'Parolayı gizle', 'Open tooltip and accessible name change together');
            check(button.querySelector('.wb-icon-eye-off') && !button.hasAttribute('title'), 'Visible password has the hide icon without a native tooltip');
            WBPasswordToggle.toggle(button);
            await settle();
            check(tooltip().textContent === 'Parolayı göster', 'Programmatic toggle refreshes the open tooltip');
            WBTooltip.hide(button);
            WBPasswordToggle.toggle(button);
            await settle();
            check(!tooltip() && button.dataset.wbTooltip === 'Parolayı gizle', 'Hidden tooltip stays hidden while its next label updates');
            var other = document.getElementById('other');
            WBTooltip.show(other);
            WBPasswordToggle.toggle(button);
            await settle();
            check(tooltip().textContent === 'Unrelated help', 'Updating a password never replaces another control tooltip');
            var dynamic = button.cloneNode(true);
            dynamic.id = 'dynamic-toggle';
            document.getElementById('dynamic').replaceChildren(dynamic);
            WBPasswordToggle.sync(dynamic);
            dynamic.focus();
            await settle();
            dynamic.click();
            await settle();
            check(dynamic.dataset.wbTooltip === dynamic.getAttribute('aria-label') && tooltip().textContent === 'Parolayı gizle', 'Dynamically inserted controls keep live tooltips');
            WBTooltip.hide(dynamic);
            dynamic.remove();
            input.type = 'password';
            WBPasswordToggle.sync(button);
            output.textContent = 'PASS: ' + checks.length + ' checks\n' + checks.join('\n');
        } catch (error) {
            output.textContent = 'FAIL: ' + error.message + '\n' + checks.join('\n');
        }
    });
});
