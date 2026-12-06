document.addEventListener('DOMContentLoaded', function () {
    'use strict';
    var output = document.getElementById('test-status');
    var copyFails = false;
    // Synthetic transport: never writes to the operator's clipboard.
    Object.defineProperty(navigator, 'clipboard', { configurable: true, value: {
        writeText: function () { return copyFails ? Promise.reject(new Error('Synthetic failure')) : Promise.resolve(); }
    }});
    document.getElementById('display-mode').addEventListener('change', function (event) {
        document.documentElement.dataset.mode = event.target.value;
    });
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
            function rgba(value) { return value.match(/[\d.]+/g).map(Number); }
            function blend(top, bottom) {
                var alpha = top.length > 3 ? top[3] : 1;
                return top.slice(0, 3).map(function (value, index) { return value * alpha + bottom[index] * (1 - alpha); });
            }
            function background(element) {
                var chain = [];
                while (element) { chain.unshift(element); element = element.parentElement; }
                return chain.reduce(function (color, node) { return blend(rgba(getComputedStyle(node).backgroundColor), color); }, [255, 255, 255]);
            }
            function luminance(color) {
                return color.reduce(function (total, value, index) {
                    value /= 255;
                    return total + (value <= 0.04045 ? value / 12.92 : Math.pow((value + 0.055) / 1.055, 2.4)) * [0.2126, 0.7152, 0.0722][index];
                }, 0);
            }
            var minimum = 100;
            var alerts = Array.from(document.querySelectorAll('#messages .wb-alert'));
            for (var scope of ['wb-cms-guest-page', 'wb-admin-dashboard-page']) {
                document.body.className = scope;
                for (var preset of ['default', 'editorial', 'playful']) {
                    document.documentElement.dataset.preset = preset;
                    for (var mode of ['light', 'dark', 'auto']) {
                        document.documentElement.dataset.mode = mode;
                        for (var message of document.querySelectorAll('#other-messages [data-contrast]')) {
                            var messageStyle = getComputedStyle(message);
                            var messageBg = background(message);
                            var textLuminance = luminance(blend(rgba(messageStyle.color), messageBg));
                            var bgLuminance = luminance(messageBg);
                            var messageRatio = (Math.max(textLuminance, bgLuminance) + 0.05) / (Math.min(textLuminance, bgLuminance) + 0.05);
                            minimum = Math.min(minimum, messageRatio);
                            check(messageRatio >= 4.5, scope + '/' + preset + '/' + mode + ': ' + message.textContent + ' contrast ' + messageRatio.toFixed(2));
                        }
                        for (var alert of alerts) {
                            var style = getComputedStyle(alert);
                            var bg = background(alert);
                            var a = luminance(blend(rgba(style.color), bg));
                            var b = luminance(bg);
                            var ratio = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
                            minimum = Math.min(minimum, ratio);
                            check(ratio >= 4.5, scope + '/' + preset + '/' + mode + '/' + alert.getAttribute('role') + ': text contrast ' + ratio.toFixed(2));
                            check(parseFloat(style.borderInlineStartWidth) === 4 && alert.getBoundingClientRect().height > 0, 'Persistent alert has its visible status border');
                        }
                    }
                }
            }
            document.documentElement.dir = 'rtl';
            check(getComputedStyle(alerts[0]).borderRightWidth === '4px', 'RTL puts the status border at inline start');
            document.documentElement.dir = 'ltr';
            document.documentElement.dataset.mode = 'light';
            document.documentElement.dataset.preset = 'default';
            document.body.className = 'wb-cms-guest-page';
            check(document.documentElement.scrollWidth <= window.innerWidth, 'Messages fit the current viewport without page overflow');
            check(alerts.every(function (alert) { return alert.isConnected && !alert.hidden; }), 'Terminal messages remain visible after interactions');
            checks.push('Minimum text contrast: ' + minimum.toFixed(2) + ':1; auto system: ' + (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'));
            check(document.getElementById('empty-result').getBoundingClientRect().height === 0, 'Empty action results reserve no visible alert box');
            WBModal.open(document.getElementById('copy-modal'));
            var copyButton = document.getElementById('copy-button');
            var copyResult = document.getElementById('copy-result');
            copyButton.click();
            await settle();
            check(copyResult.textContent === 'Synthetic URL copied.' && copyResult.closest('#copy-modal') && copyResult.getBoundingClientRect().height > 0, 'Media copy result is visible inside the active file details modal');
            await new Promise(function (resolve) { setTimeout(resolve, 1800); });
            check(copyResult.textContent === 'Synthetic URL copied.', 'Copy success persists beyond the old auto-hide timeout');
            copyFails = true;
            copyButton.click();
            await settle();
            check(copyResult.textContent === 'Synthetic copy failed.', 'A failed copy replaces only its own result');
            copyFails = false;
            WBModal.close(document.getElementById('copy-modal'));
            output.textContent = 'PASS: ' + checks.length + ' checks; minimum contrast ' + minimum.toFixed(2) + ':1';
            document.getElementById('test-details').textContent = checks.join('\n');
        } catch (error) {
            output.textContent = 'FAIL: ' + error.message + '\n' + checks.join('\n');
        }
    });
});
