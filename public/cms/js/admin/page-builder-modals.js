(function () {
    if (!document.querySelector('#slot-block-picker-modal, #slot-block-editor-modal, [data-wb-slot-block-tabs]')) {
        return;
    }

    function modalApi() {
        return window.WBModal || null;
    }

    function openAutoloadModal() {
        var modal = document.querySelector('[data-wb-slot-block-modal-autoload]:not([data-wb-admin-autoload-bound="true"])');
        var runtime = modalApi();

        if (!modal || !runtime) {
            return;
        }

        if (modal.getAttribute('data-wb-overlay-runtime') === 'true' || modal.classList.contains('is-open')) {
            return;
        }

        runtime.open(modal, null);
    }

    function modalFragmentUrl(link) {
        return link.getAttribute('href') || '';
    }

    function replaceEditorModal(markup, url) {
        var template = document.createElement('template');
        var overlayRoot = document.getElementById('wb-overlay-root');
        var existingModal = document.getElementById('slot-block-editor-modal');
        var fragmentOverlays;
        var modal;

        template.innerHTML = String(markup || '').trim();
        modal = template.content.querySelector('#slot-block-editor-modal');
        fragmentOverlays = template.content.querySelector('[data-wb-slot-block-fragment-overlays]');

        if (!overlayRoot || !modal) {
            throw new Error('The block editor modal fragment is unavailable.');
        }

        if (existingModal) {
            existingModal.remove();
        }

        if (fragmentOverlays && fragmentOverlays.content) {
            Array.prototype.slice.call(fragmentOverlays.content.children).forEach(function (overlay) {
                if (overlay.id && document.getElementById(overlay.id)) {
                    return;
                }

                overlayRoot.appendChild(overlay);
            });
        }

        overlayRoot.appendChild(modal);

        if (window.history && window.history.replaceState) {
            window.history.replaceState({}, '', url);
        }

        if (window.WebBlocksCmsAdmin && typeof window.WebBlocksCmsAdmin.initializeDynamicContent === 'function') {
            window.WebBlocksCmsAdmin.initializeDynamicContent(modal);
        } else if (modalApi()) {
            modalApi().open(modal, null);
        }
    }

    function loadEditorModal(link) {
        var url = modalFragmentUrl(link);

        if (!url || typeof window.fetch !== 'function') {
            return;
        }

        var finish = window.WBActionFeedback?.begin(link.closest('.wb-modal') || link, link, { native: false });
        if (!finish) return;

        window.fetch(url, {
            headers: {
                Accept: 'text/html',
                'X-WebBlocks-Modal-Fragment': 'slot-block-editor'
            },
            credentials: 'same-origin'
        }).then(function (response) {
            if (!response.ok) {
                throw new Error('The block editor modal could not be loaded.');
            }

            return response.text();
        }).then(function (markup) {
            replaceEditorModal(markup, url);
        }).catch(function () {
            window.location.assign(url);
        }).finally(function () {
            finish();
        });
    }

    function pickerStateUrl(value, query, tab) {
        var url = new URL(value, window.location.href);

        if (query) {
            url.searchParams.set('block_type_search', query);
        } else {
            url.searchParams.delete('block_type_search');
        }

        if (tab && tab !== 'common') {
            url.searchParams.set('block_type_tab', tab);
        } else {
            url.searchParams.delete('block_type_tab');
        }

        return url.href;
    }

    function syncPickerState(picker) {
        var query = picker.querySelector('[data-wb-slot-block-picker-search]').value.trim();
        var tab = picker.querySelector('[data-wb-slot-block-picker-tab-input]').value;

        picker.querySelectorAll('[data-wb-slot-block-link]').forEach(function (link) {
            var panel = link.closest('[data-wb-slot-block-picker-tabs] .wb-tabs-panel');
            var linkTab = panel ? panel.id.replace('slot-block-picker-panel-', '') : tab;

            link.href = pickerStateUrl(link.getAttribute('href'), query, linkTab);
            link.setAttribute('data-base-url', pickerStateUrl(link.getAttribute('data-base-url'), query, linkTab));
        });

        if (window.history && window.history.replaceState) {
            window.history.replaceState(window.history.state, '', pickerStateUrl(window.location.href, query, tab));
        }
    }

    function searchPicker(picker) {
        var query = picker.querySelector('[data-wb-slot-block-picker-search]').value.trim().toLowerCase();
        var results = picker.querySelector('[data-wb-slot-block-picker-results]');
        var count = picker.querySelector('[data-slot-block-picker-count]');
        var total = count.getAttribute('data-total');
        var matches = 0;

        results.querySelectorAll('[data-wb-slot-block-picker-search-text]').forEach(function (card) {
            var visible = !query || card.getAttribute('data-wb-slot-block-picker-search-text').indexOf(query) !== -1;

            card.hidden = !visible;
            if (visible) matches += 1;
        });

        results.hidden = query === '';
        picker.querySelector('[data-wb-slot-block-picker-tabs]').hidden = query !== '';
        results.querySelector('[data-wb-slot-block-picker-empty]').hidden = matches !== 0;
        count.querySelector('[data-wb-slot-block-picker-count-value]').textContent = query ? matches + '/' + total : total;
        count.querySelector('[data-wb-slot-block-picker-count-label]').textContent = count.getAttribute(query ? 'data-filtered-label' : 'data-total-label')
            .replace(':count', String(matches)).replace(':total', total);
    }

    var picker = document.getElementById('slot-block-picker-modal');
    if (picker) searchPicker(picker);

    openAutoloadModal();

    document.addEventListener('input', function (event) {
        if (event.target.matches('[data-wb-slot-block-picker-search]')) {
            var picker = event.target.closest('#slot-block-picker-modal');
            searchPicker(picker);
            syncPickerState(picker);
        }
    });

    document.addEventListener('submit', function (event) {
        if (event.target.matches('[data-wb-slot-block-picker-search-form]')) {
            event.preventDefault();
        }
    });

    document.addEventListener('click', function (event) {
        var link = event.target.closest('[data-wb-slot-block-link]');
        var url;

        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        url = modalFragmentUrl(link);

        if (!url || (url.indexOf('edit=') === -1 && url.indexOf('block_type_id=') === -1)) {
            return;
        }

        event.preventDefault();
        loadEditorModal(link);
    });

    document.addEventListener('wb:tabs:change', function (event) {
        var container = event.target;

        if (container && container.matches('[data-wb-slot-block-picker-tabs]')) {
            var picker = container.closest('#slot-block-picker-modal');
            var pickerTabInput = picker.querySelector('[data-wb-slot-block-picker-tab-input]');
            if (pickerTabInput && event.detail && event.detail.tabId) {
                pickerTabInput.value = event.detail.tabId.replace('slot-block-picker-panel-', '');
                syncPickerState(picker);
            }

            return;
        }

        if (!container || !container.matches('[data-wb-slot-block-tabs]')) {
            return;
        }

        var hiddenInput = container.querySelector('[data-wb-slot-block-tab-input]');

        if (hiddenInput && event.detail && event.detail.tabId) {
            hiddenInput.value = ({'slot-block-info-panel': 'block-info', 'slot-block-fields-panel': 'block-fields', 'slot-block-settings-panel': 'settings', 'slot-block-dynamic-content-panel': 'dynamic-content'})[event.detail.tabId] || 'block-fields';
        }
    });
}());
