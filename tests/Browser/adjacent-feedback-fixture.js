document.addEventListener('DOMContentLoaded', async function () {
    'use strict';
    var checks = [], calls = [], fail = false, release;
    var output = document.getElementById('test-status');
    function check(value, message) { if (!value) throw new Error(message); checks.push(message); }
    function tick() { return new Promise(function (resolve) { setTimeout(resolve, 40); }); }
    // Synthetic Clipboard transport: never touches the operator's clipboard.
    Object.defineProperty(navigator, 'clipboard', { configurable: true, value: {
        writeText: function (text) { calls.push(text); return new Promise(function (resolve, reject) { release = fail ? reject : resolve; }); }
    }});
    try {
        var generate = document.querySelector('[data-wb-password-generate]');
        var password = document.getElementById('password');
        var confirmation = document.getElementById('password_confirmation');
        generate.click(); await tick();
        var passwordSlot = document.querySelector(generate.dataset.wbPasswordStatus);
        check(password.value.length >= 16 && confirmation.value === password.value, 'Real generation hook fills password and confirmation');
        check(passwordSlot.dataset.wbActionState === 'success' && passwordSlot.querySelector('.wb-icon-check') && passwordSlot.textContent === generate.dataset.wbPasswordGenerated, 'Generation uses one visible localized result');
        var savedPassword = password.value, random = crypto.getRandomValues;
        try {
            crypto.getRandomValues = function () { throw new Error('Synthetic secure generation failure'); };
            generate.click(); await tick();
        } finally { crypto.getRandomValues = random; }
        check(password.value === savedPassword && confirmation.value === savedPassword, 'Generation failure preserves the previous password and confirmation');
        check(passwordSlot.dataset.wbActionState === 'error' && passwordSlot.querySelector('.wb-icon-triangle-alert') && passwordSlot.textContent === generate.dataset.wbPasswordGenerateError, 'Secure generation failure uses the localized shared result');
        for (var button of document.querySelectorAll('[data-wb-copy]')) {
            var before = button.getBoundingClientRect(), original = button.innerHTML, name = button.getAttribute('aria-label');
            var slot = document.querySelector(button.dataset.wbCopyStatus);
            var source = document.querySelector(button.dataset.wbTarget);
            var expected = 'value' in source ? source.value : source.textContent;
            var count = calls.length;
            button.click(); button.click();
            check(calls.length === count + 1 && calls[count] === expected, 'Copies original value exactly once: ' + source.id);
            check(WBActionFeedback.isPending(button), 'Copy keeps the shared lock until Clipboard settles');
            release(); await tick();
            check(slot.dataset.wbActionState === 'success' && slot.textContent === button.dataset.wbCopySuccess && slot.querySelector('.wb-icon-check'), 'Confirmed copy has localized text and success icon');
            check(button.innerHTML === original && button.getAttribute('aria-label') === name && Math.abs(button.getBoundingClientRect().width - before.width) < 1, 'Copy preserves control nodes, name and dimensions');
            check(!slot.matches('.wb-alert, .wb-sr-only') && !slot.closest('[aria-busy="true"]') && !slot.querySelector('[aria-live]'), 'One dedicated visible live region outside busy control');
            check(!WBActionFeedback.isPending(button), 'Confirmed copy releases the shared lock');
            fail = true; button.click(); release(new Error('Synthetic denied')); await tick();
            check(slot.dataset.wbActionState === 'error' && slot.textContent === button.dataset.wbCopyError && slot.querySelector('.wb-icon-triangle-alert'), 'Clipboard failure replaces only the action result');
            fail = false;
        }
        var first = document.querySelector('[data-wb-copy]'), result = document.querySelector(first.dataset.wbCopyStatus);
        var message = result.textContent;
        await new Promise(function (resolve) { setTimeout(resolve, 1800); });
        check(result.textContent === message && result.isConnected, 'Result persists without expiry');
        WBActionFeedback.clearResult(first);
        check(result.isConnected && !result.children.length, 'Explicit cleanup retains authored live slot');
        for (var mode of ['light', 'dark', 'auto']) {
            document.documentElement.dataset.mode = mode;
            for (var direction of ['ltr', 'rtl']) {
                document.documentElement.dir = direction;
                generate.click(); await tick();
                check(document.documentElement.scrollWidth <= window.innerWidth, 'No page overflow: ' + mode + '/' + direction);
                check(getComputedStyle(passwordSlot).display !== 'none' && passwordSlot.textContent === generate.dataset.wbPasswordGenerated, 'Result readable: ' + mode + '/' + direction);
            }
        }
        document.documentElement.dir = 'ltr'; document.documentElement.dataset.mode = 'light';
        check(!document.querySelector('[data-wb-copy-status-runtime], [data-wb-password-status-runtime]'), 'No duplicate legacy announcements');
        output.textContent = 'PASS: ' + checks.length + ' checks';
        output.dataset.result = 'pass';
    } catch (error) {
        output.textContent = 'FAIL: ' + error.message + '\n' + checks.join('\n');
        output.dataset.result = 'fail';
    }
});
