/* Real normal/recovery layout, bundled UI and CMS core regression. */
window.addEventListener('pageshow', function runSidebarChecks() {
    var status = document.getElementById('test-status');
    var sidebar = document.getElementById('admin-sidebar');
    var trigger = document.querySelector('[data-wb-sidebar-desktop-toggle]');
    var icon = trigger.querySelector('.wb-icon-panel-left');
    var mobile = matchMedia('(max-width: 768px)').matches;
    var header = document.querySelector('.wb-dashboard-header--split');
    var brand = header.querySelector('.wb-dashboard-header-brand');
    var content = document.querySelector('.wb-dashboard-body');
    var backdrop = document.querySelector('[data-wb-sidebar-backdrop]');
    var query = new URLSearchParams(location.search);
    document.documentElement.dir = query.get('dir') === 'rtl' ? 'rtl' : 'ltr';
    document.documentElement.dataset.mode = query.get('mode') === 'dark' ? 'dark' : 'light';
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
    function rect(element) {
        var box = element.getBoundingClientRect();
        return [box.x, box.y, box.width, box.height];
    }
    function sameRect(element, before, message) {
        check(rect(element).every(function (value, i) { return Math.abs(value - before[i]) < 1; }), message);
    }
    try {
        state(initialOpen, 'Initial pageshow');
        WBSidebar.open(sidebar);
        state(true, 'Open');
        var headerOpen = rect(header);
        var brandOpen = rect(brand);
        var triggerOpen = rect(trigger);
        var contentOpen = content.getBoundingClientRect().width;
        check(getComputedStyle(trigger).cursor === 'pointer', 'Toggle uses pointer cursor');
        check(brand.getBoundingClientRect().width > 0, 'Brand remains visible');
        if (mobile) {
            check(Math.abs(sidebar.getBoundingClientRect().top - header.getBoundingClientRect().bottom) < 1, 'Mobile drawer starts below actual header');
            check(Math.abs(backdrop.getBoundingClientRect().top - header.getBoundingClientRect().bottom) < 1, 'Mobile backdrop starts below actual header');
        } else {
            check(Math.abs(brand.getBoundingClientRect().width - sidebar.getBoundingClientRect().width) < 1, 'Brand and sidebar share width');
        }
        check(document.documentElement.scrollWidth <= innerWidth, 'No horizontal page overflow');
        var expandedMask = getComputedStyle(icon).maskImage;
        WBSidebar.close(sidebar);
        state(false, 'Close');
        sameRect(header, headerOpen, 'Header geometry survives collapse');
        sameRect(brand, brandOpen, 'Brand geometry survives collapse');
        sameRect(trigger, triggerOpen, 'Toggle geometry survives collapse');
        check(mobile || content.getBoundingClientRect().width > contentOpen, 'Desktop content receives released sidebar space');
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
