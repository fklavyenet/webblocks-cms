(function () {
    'use strict';

    // UI owns labels, password state and tooltip rendering. This adapter only
    // mirrors changing labels and refreshes the tooltip that is already open.
    var selector = '[data-wb-tooltip]:is([data-wb-mode-cycle], [data-wb-password-toggle], [data-wb-update-indicator])';
    var activeControl = null;

    function sync(control) {
        var label = control.getAttribute('aria-label');
        if (!label) return;
        var changed = control.getAttribute('data-wb-tooltip') !== label;
        if (changed) control.setAttribute('data-wb-tooltip', label);
        if (control.hasAttribute('title')) control.removeAttribute('title');
        if (changed && activeControl === control && window.WBTooltip
            && document.querySelector('.wb-tooltip:not([hidden])')) {
            window.WBTooltip.show(control);
        }
    }

    function syncWithin(root) {
        if (root.nodeType !== 1) return;
        if (root.matches(selector)) sync(root);
        root.querySelectorAll(selector).forEach(sync);
    }

    document.addEventListener('wb:tooltip:show', function (event) {
        activeControl = event.target;
    });
    document.addEventListener('wb:tooltip:hide', function (event) {
        if (activeControl === event.target) activeControl = null;
    });

    new MutationObserver(function (changes) {
        changes.forEach(function (change) {
            if (change.type === 'childList') {
                change.addedNodes.forEach(syncWithin);
            } else if (change.target.matches(selector)) {
                sync(change.target);
            }
        });
    }).observe(document.documentElement, {
        subtree: true, childList: true, attributes: true,
        attributeFilter: ['aria-label', 'title']
    });

    syncWithin(document.documentElement);
}());
