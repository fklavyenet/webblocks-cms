document.addEventListener('DOMContentLoaded', function () {
    'use strict';
    var result = document.getElementById('feedback-status');
    var details = document.getElementById('test-details');
    var checks = [];
    function check(ok, text) {
        if (!ok) throw new Error(text);
        checks.push(text);
    }
    function run() {
        checks = [];
        try {
            var buttons = Array.from(document.querySelectorAll('#buttons .wb-btn'));
            check(buttons.length === 24, 'All 24 saved button combinations render');
            buttons.forEach(function (button) {
                check(!/\bwb-btn-(primary|secondary|danger|success|outline|ghost)\b/.test(button.className), 'One appearance/tone family: ' + button.textContent.trim());
                button.focus();
                check(document.activeElement === button, 'Native keyboard focus: ' + button.textContent.trim());
            });
            document.querySelectorAll('#alerts .wb-alert').forEach(function (alert) {
                var css = getComputedStyle(alert);
                var icon = alert.querySelector(':scope > .wb-alert-icon');
                check(alert.querySelectorAll(':scope > .wb-alert-content').length === 1, 'One structured content wrapper');
                check(parseFloat(css.columnGap) === 12, 'Native logical 12px gap');
                check(parseFloat(css.borderInlineStartWidth) === 1, 'CMS legacy adapter does not replace the soft border');
                if (icon) check(icon.getBoundingClientRect().width === 18, 'Native 18px icon');
                else check(css.gridTemplateColumns.split(' ').length === 1, 'No empty icon column');
                check(alert.scrollWidth <= alert.clientWidth + 1, 'Multiline content stays within the alert');
            });
            var submit = document.querySelector('#fixture-form button[type="submit"]');
            var original = submit.textContent;
            var finish = WBActionFeedback.begin(submit.form, submit, {native: false});
            check(typeof finish === 'function' && WBActionFeedback.isPending(submit.form), 'Shared pending registry locks the real form');
            check(WBActionFeedback.begin(submit.form, submit, {native: false}) === null, 'Repeat activation is refused');
            finish();
            check(!submit.disabled && submit.textContent === original, 'Busy cleanup restores the native control');
            var modal = document.getElementById('fixture-confirm');
            WBModal.open(modal);
            check(modal.open, 'Native confirmation opens through WBModal');
            WBModal.close(modal);
            check(!modal.open, 'Cancellation closes without a request');
            check(document.documentElement.scrollWidth <= innerWidth + 1, 'Page has no horizontal overflow');
            result.textContent = 'PASS: ' + checks.length + ' checks; ' + document.documentElement.dataset.mode + '; ' + document.documentElement.dir;
        } catch (error) {
            result.textContent = 'FAIL: ' + error.message;
        }
        details.textContent = checks.join('\n');
    }
    document.getElementById('mode').addEventListener('change', function (event) { document.documentElement.dataset.mode = event.target.value; requestAnimationFrame(run); });
    document.getElementById('direction').addEventListener('change', function (event) { document.documentElement.dir = event.target.value; requestAnimationFrame(run); });
    document.getElementById('fixture-form').addEventListener('submit', function (event) { event.preventDefault(); });
    window.addEventListener('resize', function () { requestAnimationFrame(run); });
    requestAnimationFrame(run);
});
