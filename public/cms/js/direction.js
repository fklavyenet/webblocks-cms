(function () {
    // v2.42.3 overlay placements are physical. Supply the supported placement
    // attribute for RTL default menus; WebBlocks still owns every interaction.
    function prepare(root) {
        root.querySelectorAll('.wb-dropdown').forEach(function (wrapper) {
            var menu = wrapper.querySelector(':scope > .wb-dropdown-menu');
            var trigger = wrapper.querySelector(':scope > [data-wb-toggle="dropdown"]');
            if (!menu || !trigger || menu.hasAttribute('data-wb-placement')
                || trigger.hasAttribute('data-wb-placement') || wrapper.hasAttribute('data-wb-placement')
                || getComputedStyle(wrapper).direction !== 'rtl') return;

            menu.setAttribute('data-wb-placement', wrapper.classList.contains('wb-dropdown-end')
                || menu.classList.contains('wb-dropdown-menu-end') ? 'bottom-start' : 'bottom-end');
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (document.documentElement.hasAttribute('data-wb-cms-direction')) prepare(document);
    });
})();
