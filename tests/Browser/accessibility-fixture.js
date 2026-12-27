document.addEventListener('DOMContentLoaded', async function () {
    var checks = 0;
    var status = document.getElementById('accessibility-test-status');
    function frame() { return new Promise(function (resolve) { requestAnimationFrame(resolve); }); }
    function check(value, message) { if (!value) throw new Error(message); checks += 1; }
    try {
        await new Promise(function (resolve) { setTimeout(resolve, 120); });
        check(document.activeElement.id.startsWith('contact-errors-'), 'Server error summary receives focus.');
        var link = document.querySelector('[id^="contact-errors-"] a');
        link.click();
        check(document.activeElement.id === link.hash.slice(1), 'Error link focuses the invalid field.');
        var bypass = document.querySelector('[data-fixture-bypass]');
        check(bypass.getBoundingClientRect().bottom <= 0, 'Bypass is outside the viewport before focus.');
        bypass.focus();
        check(bypass.getBoundingClientRect().top >= 0, 'Focused bypass is visible.');
        bypass.click();
        check(document.activeElement.id === 'fixture-main', 'Bypass activation focuses main.');
        var editors = Array.from(document.querySelectorAll('[data-wb-gallery-items-editor]'));
        editors.forEach(function (editor, number) {
            function rows() { return Array.from(editor.querySelectorAll('[data-wb-gallery-item-row]')); }
            var original = rows().map(function (row) { return row.dataset.mediaId; });
            var first = rows()[0];
            var up = first.querySelector('[data-wb-gallery-item-move="up"]');
            var down = first.querySelector('[data-wb-gallery-item-move="down"]');
            check(up.getAttribute('aria-disabled') === 'true', 'First up unavailable.');
            up.click();
            check(rows()[0] === first, 'Boundary activation does not reorder.');
            down.focus(); down.click();
            check(rows()[1] === first && document.activeElement === down, 'Move retains focus and updates order.');
            check(rows()[0].querySelector('[data-wb-gallery-item-index]').textContent === '1', 'Visible order follows DOM.');
            rows().forEach(function (row, index) {
                var order = row.querySelector('[data-wb-gallery-field="sort_order"]');
                check(order.value === String(index), 'Submitted order is sequential.');
                check(order.name === (number ? 'blocks[9][gallery_items][' : 'gallery_items[') + index + '][sort_order]', 'Nested field prefix retained.');
            });
            check(editor.querySelector('[role="status"]').textContent.includes('position 2 of 3'), 'Moved position announced.');
            up.click();
            check(rows().map(function (row) { return row.dataset.mediaId; }).join() === original.join(), 'Reverse movement restores order.');
            // Picker events execute the production dynamic row/template path.
            var picker = editor.querySelector('[data-wb-asset-picker]') || editor.querySelector('[data-asset-picker]');
            var root = picker || editor;
            document.dispatchEvent(new CustomEvent('wb:asset-picker-selection-added', {detail: {root: root, asset: {id: 900 + number, title: 'Added image', filename: 'added.svg', url: '/storage/added.svg', mime_type: 'image/svg+xml'}}}));
            check(rows().length === 4, 'New picker selection creates a row.');
            var added = rows()[3];
            check(added.querySelector('[data-wb-gallery-item-move="up"]').getAttribute('aria-label').includes('Added image'), 'Dynamic move control has an item name.');
            added.querySelector('[data-wb-gallery-item-move="up"]').click();
            check(rows()[2] === added, 'Dynamic row can move.');
            document.dispatchEvent(new CustomEvent('wb:asset-picker-selection-removed', {detail: {root: root, assetId: 900 + number}}));
            check(rows().length === 3, 'Removal restores row count.');
        });
        var modal = document.querySelector('[data-wb-public-search-modal]');
        var opener = document.getElementById('fixture-search-open');
        var second = document.getElementById('fixture-search-second');
        var query = modal.querySelector('[data-wb-public-search-input]');
        var close = modal.querySelector('[data-wb-dismiss="modal"]');
        var submit = modal.querySelector('[data-wb-public-search-submit]');
        opener.focus(); opener.click(); await frame();
        check(document.activeElement === query && WBModal.getActive() === modal, 'Shared search modal opens with query focus.');
        close.focus(); close.dispatchEvent(new KeyboardEvent('keydown', {key: 'Tab', shiftKey: true, bubbles: true, cancelable: true}));
        check(document.activeElement === submit, 'Shift+Tab wraps inside search modal.');
        submit.dispatchEvent(new KeyboardEvent('keydown', {key: 'Tab', bubbles: true, cancelable: true}));
        check(document.activeElement === close, 'Tab wraps inside search modal.');
        document.dispatchEvent(new KeyboardEvent('keydown', {key: 'Escape', bubbles: true, cancelable: true}));
        check(WBModal.getActive() !== modal && document.activeElement === opener, 'Escape restores search opener.');
        second.focus(); second.click(); await frame(); close.click();
        check(document.activeElement === second, 'Close button restores the current opener after reopening.');
        opener.focus(); opener.click(); await frame();
        modal.click();
        check(WBModal.getActive() !== modal && document.activeElement === opener, 'Backdrop uses shared close and focus return.');
        var inlineSubmit = document.getElementById('fixture-inline-submit');
        inlineSubmit.focus(); inlineSubmit.click(); await frame();
        check(WBModal.getActive() === modal && document.activeElement === query, 'Inline search uses the same modal.');
        close.click();
        check(document.activeElement === inlineSubmit, 'Inline search restores its submitter.');
        var inlineQuery = inlineSubmit.form.querySelector('[name="q"]');
        inlineQuery.focus(); inlineSubmit.form.requestSubmit(inlineSubmit); await frame(); close.click();
        check(document.activeElement === inlineQuery, 'Inline keyboard submission restores its focused query.');
        check(!document.body.classList.contains('wb-overlay-lock'), 'Closing releases shared body lock.');
        opener.focus(); opener.click(); close.click(); await frame();
        check(document.activeElement === opener && WBModal.getActive() !== modal, 'Early close cancels pending query focus.');
        var claimed = document.querySelector('[id^="contact-name-"]');
        claimed.focus();
        await new Promise(function (resolve, reject) {
            var script = document.createElement('script');
            script.src = '/cms/js/public/contact-form.js'; script.onload = resolve; script.onerror = reject;
            document.body.appendChild(script);
        });
        await frame();
        check(document.activeElement === claimed, 'Late contact initialization preserves user-claimed focus.');
        status.textContent = 'PASS: ' + checks + ' checks';
        status.dataset.result = 'passed';
    } catch (error) { status.textContent = 'FAIL after ' + checks + ': ' + error.message; status.dataset.result = 'failed'; }
});
