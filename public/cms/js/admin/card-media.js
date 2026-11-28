(function () {
    'use strict';
    function update(root) {
        var value = function (name, fallback) {
            var field = root.querySelector('[name="' + name + '"]:checked') || root.querySelector('[name="' + name + '"]');
            return field ? field.value : fallback;
        };
        var layout = value('card_media_layout', 'top');
        var fit = value('card_media_fit', 'contain');
        root.querySelector('[data-card-media-thumbnail]').hidden = ['header', 'footer'].indexOf(layout) < 0;
        root.querySelector('[data-card-media-focus]').hidden = fit !== 'cover' || value('card_media_aspect', 'wide') === 'natural';
        root.querySelector('[data-card-media-width]').hidden = ['start', 'end'].indexOf(layout) < 0;
        var preview = root.querySelector('[data-card-media-preview]');
        preview.hidden = layout === 'none';
        var card = preview.querySelector('.wb-card');
        var media = preview.querySelector('figure');
        var content = preview.querySelector('.wb-card-content');
        // Move the existing frame; never duplicate the selected media or content.
        card.className = 'wb-card' + (['start', 'end', 'overlay'].indexOf(layout) >= 0 ? ' wb-card--media-' + layout : '');
        media.className = 'wb-card-media wb-card-media--frame wb-card-media--fit-' + fit + ' wb-card-media--aspect-' + value('card_media_aspect', 'wide') + ' wb-card-media--surface-' + value('card_media_surface', 'default');
        if (['header', 'footer'].indexOf(layout) >= 0) media.classList.add('wb-card-media--size-' + value('card_media_size', 'md'));
        if (content.parentElement !== card) card.append(content);
        if (layout === 'overlay') {
            card.prepend(media);
            media.querySelector('.wb-card-media-viewport').append(content);
        } else if (['header', 'body', 'footer'].indexOf(layout) >= 0) {
            content.querySelector('.wb-card-' + layout).prepend(media);
        } else if (layout === 'bottom') {
            card.append(media);
        } else if (layout === 'header-first') {
            content.querySelector('.wb-card-header').after(media);
        } else {
            card.prepend(media);
        }
        ['x', 'y'].forEach(function (axis) {
            var focus = Math.max(0, Math.min(100, Number(value('card_media_focus_' + axis, '50'))));
            media.style.setProperty('--wb-card-media-focus-' + axis, focus + '%');
            root.querySelector('[data-card-media-focus-value="' + axis + '"]').value = focus + '%';
        });
        var width = Math.max(15, Math.min(85, Number(value('card_media_width', '38'))));
        card.style.setProperty('--wb-card-media-width', width + '%');
        root.querySelector('[data-card-media-width-value]').value = width + '%';
        var selected = root.querySelector('[name="asset_id"][data-wb-picker-selected-input]');
        var source = selected && selected.value ? selected.getAttribute('data-wb-picker-selected-url') : '';
        var image = root.querySelector('[data-card-media-preview-image]');
        if (source) image.src = source;
        else image.removeAttribute('src');
        image.hidden = !image.getAttribute('src');
        image.alt = value('subtitle', '');
        var caption = root.querySelector('[data-card-media-preview-caption]');
        if (caption) { caption.textContent = value('title', ''); caption.hidden = !caption.textContent; }
    }
    function refresh() { document.querySelectorAll('[data-cms-card-media]').forEach(update); }
    document.addEventListener('change', function (event) {
        var root = event.target.closest('[data-cms-card-media]');
        if (root) update(root);
    });
    document.addEventListener('input', function (event) {
        var root = event.target.closest('[data-cms-card-media]');
        if (root && event.target.matches('.wb-range, [name="title"], [name="subtitle"]')) update(root);
    });
    // Asset picker and inline editor render fragments through their existing lifecycle.
    ['DOMContentLoaded', 'wb:asset-picker-selection-added', 'wb:asset-picker-selection-removed', 'wb:asset-picker-selection-reset'].forEach(function (name) { document.addEventListener(name, refresh); });
    new MutationObserver(function (changes) {
        if (changes.some(function (change) { return (change.target.nodeType === 1 && (change.target.matches('[data-wb-picker-selected-input]') || change.target.closest('[data-wb-picker-summary]'))) || Array.from(change.addedNodes).some(function (node) { return node.nodeType === 1 && (node.matches('[data-cms-card-media]') || node.querySelector('[data-cms-card-media]')); }); })) refresh();
    }).observe(document.documentElement, {childList: true, subtree: true, attributes: true, attributeFilter: ['data-wb-picker-selected-url']});
    refresh();
}());
