document.addEventListener('DOMContentLoaded', async function () {
    var checks = 0;
    var status = document.getElementById('accessibility-test-status');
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
        status.textContent = 'PASS: ' + checks + ' checks';
        status.dataset.result = 'passed';
    } catch (error) { status.textContent = 'FAIL after ' + checks + ': ' + error.message; status.dataset.result = 'failed'; }
});
