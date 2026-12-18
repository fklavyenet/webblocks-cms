/* Real normal/recovery layout, bundled UI and CMS core regression. */
window.addEventListener('pageshow', function runSidebarChecks() {
    var status = document.getElementById('test-status');
    var sidebar = document.getElementById('admin-sidebar');
    var trigger = document.querySelector('[data-wb-sidebar-desktop-toggle]');
    var icon = trigger.querySelector('.wb-icon-panel-left');
    var mobile = matchMedia('(max-width: 768px)').matches;
    var checks = 0;
    var saved = localStorage.getItem('wb-sidebar:webblocks-cms.admin.sidebar');
    var initialOpen = !mobile && !sidebar.classList.contains('is-collapsed');
    function check(condition, message) {
        if (!condition) throw new Error(message);
        checks++;
    }
    function state(open, message) {
        check(trigger.getAttribute('aria-expanded') === String(open), message + ': expanded ARIA');
        check(trigger.getAttribute('aria-label') === (open ? 'Hide sidebar' : 'Show sidebar'), message + ': action name');
        check(trigger.dataset.wbTooltip === trigger.getAttribute('aria-label'), message + ': tooltip');
        check(sidebar.inert === !open && sidebar.getAttribute('aria-hidden') === String(!open), message + ': hidden navigation');
        check(mobile || (sidebar.getBoundingClientRect().width > 0) === open, message + ': desktop geometry');
    }
    try {
        state(initialOpen, 'Initial pageshow');
        WBSidebar.open(sidebar);
        state(true, 'Open');
        var expandedMask = getComputedStyle(icon).maskImage;
        WBSidebar.close(sidebar);
        state(false, 'Close');
        check(getComputedStyle(icon).maskImage === expandedMask, 'The approved arrowless panel outline stays unchanged');
        WBSidebar.open(sidebar);
        // Recreate the browser event after both open and closed states. The real
        // CMS handler must reconcile its transient cleanup with the UI owner.
        window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
        state(!mobile, 'Restored open pageshow');
        check(document.body.style.overflow !== 'hidden', 'Restoration releases mobile scroll ownership');
        WBSidebar.close(sidebar);
        window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
        state(false, 'Restored closed pageshow');
        if (mobile) {
            check(localStorage.getItem('wb-sidebar:webblocks-cms.admin.sidebar') === saved, 'Mobile keeps the desktop preference');
        }
        if (initialOpen) WBSidebar.open(sidebar);
        if (saved === null) localStorage.removeItem('wb-sidebar:webblocks-cms.admin.sidebar');
        else localStorage.setItem('wb-sidebar:webblocks-cms.admin.sidebar', saved);
        status.textContent = 'PASS: ' + checks + ' CMS sidebar state checks';
        status.dataset.result = 'pass';
    } catch (error) {
        status.textContent = 'FAIL: ' + error.message;
        status.dataset.result = 'fail';
    }
}, { once: true });
