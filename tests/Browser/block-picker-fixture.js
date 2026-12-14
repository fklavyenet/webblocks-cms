document.addEventListener('DOMContentLoaded', function () {
    var status = document.getElementById('test-status');
    var checks = 0;
    function check(condition, message) {
        if (!condition) throw new Error(message);
        checks += 1;
    }
    try {
        var picker = document.getElementById('slot-block-picker-modal');
        var input = picker.querySelector('[data-wb-slot-block-picker-search]');
        var form = input.form;
        var tabs = picker.querySelector('[data-wb-slot-block-picker-tabs]');
        var results = picker.querySelector('[data-wb-slot-block-picker-results]');
        var count = picker.querySelector('[data-slot-block-picker-count]');
        var total = count.getAttribute('data-total');
        var requests = 0;
        var fetch = window.fetch;
        window.fetch = function () { requests += 1; return fetch.apply(window, arguments); };
        function search(value) {
            input.value = value;
            input.dispatchEvent(new Event('input', { bubbles: true }));
        }
        function visible() {
            return Array.from(results.querySelectorAll('[data-block-type-slug]:not([hidden])'));
        }
        function number() {
            return count.querySelector('[data-wb-slot-block-picker-count-value]').textContent;
        }

        check(number() === total, 'Initial count is the eligible total.');
        check(results.hidden && !tabs.hidden, 'Initial categories are available.');
        tabs.querySelector('[data-wb-slot-block-picker-tab="layout"]').click();
        search('HEADER');
        var expected = Array.from(results.querySelectorAll('[data-wb-slot-block-picker-search-text]')).filter(function (card) {
            return card.getAttribute('data-wb-slot-block-picker-search-text').includes('header');
        }).length;
        check(expected > 0 && visible().length === expected, 'Search covers the full eligible catalog, beyond Layout.');
        check(number() === expected + '/' + total, 'Filtered count uses matching/total.');
        check(tabs.hidden && !results.hidden, 'Search results replace categories without a results heading.');
        check(new Set(visible().map(function (card) { return card.dataset.blockTypeSlug; })).size === expected, 'Search results contain unique types.');
        check(count.querySelector('[data-wb-slot-block-picker-count-label]').textContent.includes('of ' + total), 'The badge has an explicit accessible meaning.');
        var url = new URL(visible()[0].href);
        check(url.searchParams.get('block_type_search') === 'HEADER' && url.searchParams.get('block_type_tab') === 'layout', 'Editor links retain the query and preceding category.');
        check(form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })) === false, 'Enter does not navigate.');
        search('ÜBERBLICK');
        check(visible().length === 1 && visible()[0].dataset.blockTypeSlug === 'synthetic-system', 'Localized authored descriptions match without case sensitivity.');
        search('İÇERİK');
        check(visible().length === 1, 'Unicode casing preserves Turkish dotted I.');
        search('no-such-block-xyz');
        check(number() === '0/' + total && visible().length === 0, 'Zero results retain the total.');
        check(!results.querySelector('[data-wb-slot-block-picker-empty]').hidden, 'Zero results display an inline empty state.');
        search('');
        check(number() === total && results.hidden && !tabs.hidden, 'Clearing restores the total and categories.');
        check(tabs.querySelector('#slot-block-picker-panel-layout').getAttribute('aria-hidden') === 'false', 'Clearing retains the prior category.');
        check(!new URL(window.location.href).searchParams.has('block_type_search'), 'Clearing removes the query from the current URL.');
        check(!new URL(results.querySelector('a').href).searchParams.has('block_type_search'), 'Clearing removes stale query state from editor links.');
        check(requests === 0, 'Search does not request server fragments.');
        window.fetch = fetch;
        search('header');
        window.WBModal.open(picker, null);
        status.textContent = 'PASS: ' + checks + ' live block picker checks';
        status.dataset.result = 'pass';
    } catch (error) {
        status.textContent = 'FAIL: ' + error.message;
        status.dataset.result = 'fail';
    }
});
