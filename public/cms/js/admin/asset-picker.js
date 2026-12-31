(function () {
    var translations = document.currentScript;
    function i18n(key) { return translations?.getAttribute('data-wb-i18n-' + key) || ''; }
    var admin = window.WebBlocksCmsAdmin || {};
    var escapeHtml = admin.escapeHtml || function (value) {
        return String(value || '');
    };

    function brandText(root, key) {
        return parseAssetPayload(root.dataset.wbBrandText)[key] || '';
    }

    function brandPurpose(root) {
        var field = root.dataset.wbBrandPurposeField;
        if (field) return root.closest('form')?.elements.namedItem(field)?.value === 'logo' ? 'logo-large' : '';
        return root.dataset.wbBrandPurpose || '';
    }

    function brandFeedback(root, key, danger) {
        [root.querySelector('[data-wb-brand-feedback]'), pickerContext(root)?.querySelector('[data-wb-brand-panel-feedback]')].forEach(function (node) {
            if (!node) return;
            node.textContent = key ? brandText(root, key) : '';
            node.hidden = !key;
            node.classList.toggle('wb-alert-danger', !!danger);
            node.classList.toggle('wb-alert-info', !danger);
        });
    }

    function updateBrandRole(root) {
        var purpose = brandPurpose(root);
        var help = root.querySelector('[data-wb-brand-help]');
        var button = root.querySelector('[data-wb-brand-preview]');
        if (help) {
            help.hidden = !purpose;
            help.textContent = brandText(root, purpose === 'favicon' ? 'help_favicon' : 'help_logo');
        }
        if (button) button.hidden = !purpose || !readSingleSelection(root.querySelector('[data-wb-picker-selected-input]'));
        var result = root.querySelector('[data-wb-brand-result]');
        if (result) { result.replaceChildren(); result.hidden = true; }
    }

    function renderBrandResult(root, result) {
        var region = root.querySelector('[data-wb-brand-result]');
        if (!region) return;
        region.replaceChildren();
        var table = document.createElement('table');
        table.className = 'wb-table';
        var body = document.createElement('tbody');
        function row(label, item) {
            var tr = document.createElement('tr');
            var th = document.createElement('th');
            th.scope = 'row'; th.textContent = label;
            var td = document.createElement('td');
            td.textContent = [item.width && item.height ? item.width + ' × ' + item.height + ' px' : '', item.type || '', Number.isFinite(Number(item.size)) ? Math.ceil(Number(item.size) / 1024) + ' KB' : ''].filter(Boolean).join(' · ');
            tr.append(th, td); body.append(tr);
        }
        row(brandText(root, 'original'), result.original);
        result.outputs.forEach(function (item) { row(item.name, item); });
        table.append(body); region.append(table);
        var previews = document.createElement('div');
        previews.className = 'wb-cluster wb-cluster-3';
        ['light', 'dark'].forEach(function (mode) {
            var card = document.createElement('div');
            card.className = 'wb-card'; card.setAttribute('data-mode', mode);
            var content = document.createElement('div');
            content.className = 'wb-card-body wb-stack wb-gap-2';
            var label = document.createElement('strong');
            label.textContent = brandText(root, 'preview_' + mode); content.append(label);
            var items = result.purpose === 'favicon' ? result.outputs : [result.outputs[result.outputs.length - 1]];
            items.forEach(function (item) {
                var img = document.createElement('img');
                img.src = item.url; img.alt = brandText(root, 'preview');
                var ratio = Math.min(1, 180 / (item.width || 180), 96 / (item.height || 96));
                img.width = Math.max(1, Math.round((item.width || 96) * ratio));
                img.height = Math.max(1, Math.round((item.height || 96) * ratio));
                if (result.purpose === 'favicon') { img.width = item.width || 32; img.height = item.height || 32; }
                content.append(img);
            });
            card.append(content); previews.append(card);
        });
        region.append(previews);
        if (result.small || result.vector) {
            var note = document.createElement('p'); note.className = 'wb-alert wb-alert--soft wb-alert-info';
            note.textContent = brandText(root, result.vector ? 'vector' : 'small'); region.append(note);
        }
        region.hidden = false;
    }

    async function selectPreparedAsset(root, asset, button, uploaded, previewOnly) {
        if (!root || !asset?.id) return;
        var purpose = brandPurpose(root);
        var sequence = (root._brandSequence || 0) + 1;
        root._brandSequence = sequence;
        if (!purpose) {
            if (root.dataset.wbPickerMode === 'multiple') appendMultiSelection(root, asset);
            else setSinglePickerSelection(root, asset);
            updateBrandRole(root);
            brandFeedback(root, uploaded ? 'uploaded' : 'selected');
            closePickerPanel(root); return;
        }
        var finish = window.WBActionFeedback?.begin(pickerContext(root) || root, button, { label: brandText(root, 'preparing'), progress: false, native: false });
        if (!finish) return;
        brandFeedback(root, 'preparing');
        try {
            var token = document.querySelector('meta[name="csrf-token"]');
            var response = await fetch(root.dataset.wbBrandMediaBase + '/' + encodeURIComponent(asset.id) + '/prepare-branding', {
                method: 'POST', credentials: 'same-origin', redirect: 'error',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token?.content || '' },
                body: JSON.stringify({ purpose: purpose })
            });
            if (!response.ok) throw new Error();
            var payload = await response.json();
            if (!payload.preparation?.outputs?.length) throw new Error();
            if (!root.isConnected || root._brandSequence !== sequence || brandPurpose(root) !== purpose) return;
            if (!previewOnly) setSinglePickerSelection(root, asset);
            updateBrandRole(root);
            renderBrandResult(root, payload.preparation);
            brandFeedback(root, uploaded ? 'uploaded' : 'prepared');
            closePickerPanel(root);
        } catch (error) {
            if (root.isConnected && root._brandSequence === sequence) brandFeedback(root, uploaded ? 'upload_prepare_failed' : 'failed', true);
        } finally { finish(); }
    }

    function addUploadedAsset(root, asset) {
        var context = pickerContext(root);
        var template = context?.querySelector('[data-wb-picker-assets-template]');
        if (template) template.replaceWith(template.content.cloneNode(true));
        var grid = context?.querySelector('[data-wb-picker-grid]');
        if (!grid) return;
        var card = document.createElement('div'); card.className = 'wb-card wb-card-muted';
        card.setAttribute('data-wb-asset-card', '');
        card.dataset.wbAssetKind = asset.kind || ''; card.dataset.wbAssetMimeType = asset.mime_type || '';
        card.dataset.wbAssetFolderId = asset.folder_id || '';
        card.dataset.wbAssetSearch = [asset.title, asset.filename, asset.original_name].join(' ').toLowerCase();
        var content = document.createElement('div'); content.className = 'wb-card-body wb-stack wb-gap-2';
        if (asset.previewable) {
            var img = document.createElement('img'); img.src = asset.thumbnail_url || asset.url;
            img.alt = asset.title || asset.filename; img.width = 160; img.height = 112; content.append(img);
        }
        var title = document.createElement('strong'); title.textContent = asset.title || asset.filename; content.append(title);
        var meta = document.createElement('span'); meta.className = 'wb-text-sm wb-text-muted';
        meta.textContent = [asset.original_name, asset.meta_label].filter(Boolean).join(' · '); content.append(meta);
        var button = document.createElement('button'); button.type = 'button'; button.className = 'wb-btn wb-btn--solid wb-btn--primary';
        button.setAttribute(root.dataset.wbPickerMode === 'multiple' ? 'data-wb-asset-toggle' : 'data-wb-asset-select', '');
        button.setAttribute('data-wb-asset', JSON.stringify(asset)); button.textContent = i18n('select'); content.append(button);
        card.append(content); grid.prepend(card); filterPickerAssets(root); syncPickerSelection(root);
    }

    function parseAssetPayload(value) {
        try {
            return JSON.parse(value || '{}');
        } catch (error) {
            return {};
        }
    }

    function setSelectionButtonState(button, isSelected) {
        if (!button) {
            return;
        }

        button.textContent = isSelected ? i18n('selected') : i18n('select');
        button.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
        button.classList.toggle('wb-btn--solid', isSelected);
        button.classList.toggle('wb-btn--primary', isSelected);
        button.classList.toggle('wb-btn--outline', !isSelected);
        button.classList.toggle('wb-btn--neutral', !isSelected);
    }

    function setAssetCardSelectionState(card, isSelected) {
        if (!card) {
            return;
        }

        card.classList.toggle('is-selected', isSelected);
        card.setAttribute('data-wb-asset-selected', isSelected ? 'true' : 'false');
    }

    function readSingleSelection(input) {
        if (!input || !input.value) {
            return null;
        }

        return {
            id: input.value,
            title: input.getAttribute('data-wb-picker-selected-title') || '',
            filename: input.getAttribute('data-wb-picker-selected-filename') || '',
            original_name: input.getAttribute('data-wb-picker-selected-original-name') || '',
            kind: input.getAttribute('data-wb-picker-selected-kind') || '',
            meta_label: input.getAttribute('data-wb-picker-selected-meta') || '',
            url: input.getAttribute('data-wb-picker-selected-url') || '',
            alt: input.getAttribute('data-wb-picker-selected-alt') || '',
            previewable: input.getAttribute('data-wb-picker-selected-previewable') === 'true'
        };
    }

    function writeSingleSelection(input, asset) {
        if (!input) {
            return;
        }

        input.value = asset && asset.id ? String(asset.id) : '';
        input.setAttribute('data-wb-picker-selected-meta', asset?.meta_label || '');
        input.setAttribute('data-wb-picker-selected-title', asset && asset.title ? String(asset.title) : '');
        input.setAttribute('data-wb-picker-selected-filename', asset && asset.filename ? String(asset.filename) : '');
        input.setAttribute('data-wb-picker-selected-original-name', asset && asset.original_name ? String(asset.original_name) : '');
        input.setAttribute('data-wb-picker-selected-kind', asset && asset.kind ? String(asset.kind) : '');
        input.setAttribute('data-wb-picker-selected-url', asset ? String(asset.thumbnail_url || asset.url || '') : '');
        input.setAttribute('data-wb-picker-selected-alt', asset && (asset.alt || asset.title || asset.filename)
            ? String(asset.alt || asset.title || asset.filename)
            : '');
        input.setAttribute('data-wb-picker-selected-previewable', asset && asset.previewable ? 'true' : 'false');
    }

    function pickerContext(root) {
        if (!root) {
            return null;
        }

        return pickerActiveRuntimePanel(root) || root;
    }

    function setPickerError(root, message) {
        var context = pickerContext(root);

        if (!context) {
            return;
        }

        var grid = context.querySelector('[data-wb-picker-grid]');
        var emptyState = context.querySelector('[data-wb-picker-empty]');
        var errorState = context.querySelector('[data-wb-picker-error]');
        var errorText = context.querySelector('[data-wb-picker-error-text]');

        if (errorText && message) {
            errorText.textContent = message;
        }

        if (errorState) {
            errorState.hidden = !message;
        }

        if (grid) {
            grid.hidden = !!message;
        }

        if (emptyState && message) {
            emptyState.hidden = true;
        }
    }

    function updatePickerSummary(root) {
        if (!root) {
            return;
        }

        var summary = root.querySelector('[data-wb-picker-summary]');
        var openButton = root.querySelector('[data-wb-picker-open]');
        var clearButton = root.querySelector('[data-wb-picker-clear]');
        var mode = root.getAttribute('data-wb-picker-mode');
        var buttonLabel = root.getAttribute('data-wb-picker-button-label') || 'Choose from Media';
        var replaceLabel = root.getAttribute('data-wb-picker-replace-label') || 'Replace';
        var inputs = Array.prototype.slice.call(root.querySelectorAll('[data-wb-picker-selected-input]'));

        if (mode === 'multiple') {
            var previews = Array.prototype.slice.call(root.querySelectorAll('[data-wb-picker-preview]'));
            var labels = previews.map(function (preview) {
                var title = preview.querySelector('strong');
                return title ? title.textContent.trim() : '';
            }).filter(Boolean);

            if (summary) {
                if (inputs.length === 0) {
                    summary.innerHTML = '<strong>No assets selected</strong><div class="wb-text-sm wb-text-muted">Choose internal assets from the shared media library.</div>';
                } else {
                    summary.innerHTML = '<strong>' + inputs.length + ' assets selected</strong><div class="wb-text-sm wb-text-muted">' + escapeHtml(labels.join(', ')) + '</div>';
                }
            }

            if (openButton) {
                openButton.textContent = inputs.length === 0 ? buttonLabel : replaceLabel;
            }

            if (clearButton) {
                clearButton.disabled = inputs.length === 0;
            }

            return;
        }

        var input = root.querySelector('[data-wb-picker-selected-input]');
        var previewGrid = root.querySelector('[data-wb-picker-preview-grid]');
        var selectedAsset = readSingleSelection(input);

        if (!selectedAsset) {
            if (summary) {
                summary.innerHTML = '<strong>No asset selected</strong><div class="wb-text-sm wb-text-muted">Choose an internal asset from the shared media library.</div>';
            }

            if (openButton) {
                openButton.textContent = buttonLabel;
            }

            if (clearButton) {
                clearButton.disabled = true;
            }

            if (previewGrid && mode !== 'multiple') {
                previewGrid.hidden = true;
            }

            return;
        }
        var html = '';

        if (selectedAsset.previewable && selectedAsset.url) {
            html += '<img src="' + escapeHtml(selectedAsset.url) + '" alt="' + escapeHtml(selectedAsset.alt || selectedAsset.title || selectedAsset.filename || i18n('selected-asset')) + '" width="96" height="64">';
        }

        html += '<strong>' + escapeHtml(selectedAsset.title || selectedAsset.filename || i18n('selected-asset')) + '</strong>';
        html += '<div class="wb-text-sm wb-text-muted">' + escapeHtml([selectedAsset.kind, selectedAsset.original_name, selectedAsset.meta_label].filter(Boolean).join(' | ')) + '</div>';

        if (summary) {
            summary.innerHTML = html;
        }

        if (previewGrid && mode !== 'multiple') {
            previewGrid.hidden = previewGrid.childElementCount === 0;
        }

        if (openButton) {
            openButton.textContent = replaceLabel;
        }

        if (clearButton) {
            clearButton.disabled = false;
        }
    }

    function buildMultiPreview(asset) {
        var preview = document.createElement('div');
        preview.className = 'wb-card';
        preview.setAttribute('data-wb-picker-preview', '');
        preview.setAttribute('data-wb-picker-preview-id', String(asset.id || ''));

        var html = '<div class="wb-card-body wb-stack wb-gap-2">';

        if (asset.previewable && asset.url) {
            html += '<img src="' + escapeHtml(asset.url) + '" alt="' + escapeHtml(asset.title || asset.filename || i18n('selected-asset')) + '" width="120" height="84">';
        }

        html += '<strong>' + escapeHtml(asset.title || asset.filename || i18n('selected-asset')) + '</strong>';
        html += '<button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-picker-remove-preview data-asset-id="' + escapeHtml(asset.id) + '">Remove</button>';
        html += '</div>';
        preview.innerHTML = html;

        return preview;
    }

    function setSinglePickerSelection(root, asset) {
        if (!root) {
            return;
        }

        var input = root.querySelector('[data-wb-picker-selected-input]');
        var previewGrid = root.querySelector('[data-wb-picker-preview-grid]');

        if (!input) {
            return;
        }

        writeSingleSelection(input, asset);

        updatePickerSummary(root);
    }

    function clearSinglePickerSelection(root) {
        if (!root) {
            return;
        }

        var input = root.querySelector('[data-wb-picker-selected-input]');
        var previewGrid = root.querySelector('[data-wb-picker-preview-grid]');

        if (input) {
            writeSingleSelection(input, null);
        }

        if (previewGrid) {
            previewGrid.innerHTML = '';
            previewGrid.hidden = true;
        }

        updatePickerSummary(root);
    }

    function appendMultiSelection(root, asset) {
        if (!root) {
            return;
        }

        var selectedList = root.querySelector('[data-wb-picker-selected-list]');
        var previewGrid = root.querySelector('[data-wb-picker-preview-grid]');
        var existing = selectedList ? selectedList.querySelector('[value="' + String(asset.id) + '"]') : null;
        var fieldName = root.getAttribute('data-wb-picker-field-name') || 'gallery_asset_ids';

        if (!selectedList || existing) {
            return;
        }

        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = fieldName + '[]';
        input.value = String(asset.id);
        input.setAttribute('data-wb-picker-selected-input', '');
        selectedList.appendChild(input);
        if (previewGrid) {
            previewGrid.appendChild(buildMultiPreview(asset));
        }
        updatePickerSummary(root);
        document.dispatchEvent(new CustomEvent('wb:asset-picker-selection-added', {
            detail: { root: root, asset: asset }
        }));
    }

    function removeMultiSelection(root, assetId) {
        if (!root) {
            return;
        }

        root.querySelectorAll('[data-wb-picker-selected-input]').forEach(function (input) {
            if (input.value === String(assetId)) {
                input.remove();
            }
        });

        root.querySelectorAll('[data-wb-picker-preview]').forEach(function (preview) {
            if (preview.getAttribute('data-wb-picker-preview-id') === String(assetId)) {
                preview.remove();
            }
        });

        (pickerContext(root) || root).querySelectorAll('[data-wb-asset-toggle]').forEach(function (button) {
            var asset = parseAssetPayload(button.getAttribute('data-wb-asset'));

            if (String(asset.id) === String(assetId)) {
                setSelectionButtonState(button, false);
                setAssetCardSelectionState(button.closest('[data-wb-asset-card]'), false);
            }
        });

        updatePickerSummary(root);
        document.dispatchEvent(new CustomEvent('wb:asset-picker-selection-removed', {
            detail: { root: root, assetId: assetId }
        }));
    }

    function filterPickerAssets(root) {
        var context = pickerContext(root);

        if (!root || !context) {
            return;
        }

        setPickerError(root, '');

        var searchValue = String((context.querySelector('[data-wb-picker-search]') || {}).value || '').toLowerCase().trim();
        var folderValue = String((context.querySelector('[data-wb-picker-folder]') || {}).value || '');
        var kindValue = String((context.querySelector('[data-wb-picker-kind]') || {}).value || '');
        var visibleCount = 0;

        context.querySelectorAll('[data-wb-asset-card]').forEach(function (card) {
            var text = String(card.getAttribute('data-wb-asset-search') || '');
            var folderId = String(card.getAttribute('data-wb-asset-folder-id') || '');
            var kind = String(card.getAttribute('data-wb-asset-kind') || '');
            var mimeType = String(card.getAttribute('data-wb-asset-mime-type') || '').toLowerCase();
            var matchesSearch = searchValue === '' || text.indexOf(searchValue) !== -1;
            var matchesFolder = folderValue === '' || folderId === folderValue;
            var matchesKind = kindValue === ''
                || kind === kindValue
                || (kindValue === 'audio' && kind === 'other' && mimeType.indexOf('audio/') === 0)
                || (kindValue === 'file' && (kind === 'document' || kind === 'other'));
            var visible = matchesSearch && matchesFolder && matchesKind;

            card.hidden = !visible;

            if (visible) {
                visibleCount += 1;
            }
        });

        var emptyState = context.querySelector('[data-wb-picker-empty]');
        var grid = context.querySelector('[data-wb-picker-grid]');

        if (emptyState) {
            emptyState.hidden = visibleCount !== 0;
        }

        if (grid) {
            grid.hidden = false;
        }
    }

    function pickerPanelMode(root) {
        return root ? (root.getAttribute('data-wb-picker-panel-mode') || 'inline') : 'inline';
    }

    function pickerOwnerId(root) {
        return root ? String(root.getAttribute('data-wb-picker-owner-id') || '') : '';
    }

    function pickerPanelElement(root) {
        if (!root) {
            return null;
        }

        var ownerId = pickerOwnerId(root);

        if (pickerPanelMode(root) === 'overlay' && ownerId !== '') {
            return document.querySelector('[data-wb-picker-panel][data-wb-picker-owner-id="' + ownerId + '"]');
        }

        return root.querySelector('[data-wb-picker-panel]');
    }

    function pickerActiveRuntimePanel(root) {
        var panel = pickerPanelElement(root);

        if (!panel) {
            return null;
        }

        if (panel.getAttribute('data-wb-overlay-runtime') === 'true') {
            return panel;
        }

        var ownerId = pickerOwnerId(root);

        if (ownerId === '') {
            return panel;
        }

        return document.querySelector('[data-wb-picker-panel][data-wb-picker-owner-id="' + ownerId + '"][data-wb-overlay-runtime="true"]') || panel;
    }

    function pickerModalElement(root) {
        var panel = pickerActiveRuntimePanel(root);

        return panel && panel.matches('.wb-modal') ? panel : (panel ? panel.querySelector('.wb-modal') : null);
    }

    function pickerRootFromChild(element) {
        var pickerRoot = element ? element.closest('[data-wb-asset-picker-panel]') : null;

        if (pickerRoot) {
            return pickerRoot;
        }

        var ownerId = element ? String(element.getAttribute('data-wb-picker-owner-id') || '') : '';

        if (ownerId === '' && element) {
            var panel = element.closest('[data-wb-picker-panel]');
            ownerId = panel ? String(panel.getAttribute('data-wb-picker-owner-id') || '') : '';
        }

        return ownerId === '' ? null : document.getElementById(ownerId);
    }

    function modalApi() {
        return window.WBModal || null;
    }

    function setPickerPanelOpen(root, isOpen) {
        if (!root) {
            return;
        }

        var panel = pickerPanelElement(root);
        var openButton = root.querySelector('[data-wb-picker-open]');
        var modal = pickerModalElement(root);
        var modalRuntime = modalApi();

        if (!panel) {
            return;
        }

        if (pickerPanelMode(root) === 'overlay' && modal && modalRuntime) {
            if (isOpen) {
                modalRuntime.open(modal, openButton || null);
            } else {
                modalRuntime.close(modal);
            }
        } else {
            panel.hidden = !isOpen;

            if (modal) {
                modal.classList.toggle('is-open', isOpen);
            }
        }

        if (openButton) {
            openButton.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        }

        if (!isOpen) {
            if (openButton) {
                window.setTimeout(function () {
                    if (openButton.isConnected) {
                        openButton.focus({ preventScroll: true });
                    }
                }, 0);
            }

            return;
        }

        window.setTimeout(function () {
            var focusTarget = panel.querySelector('[data-wb-picker-search], button, input:not([type="hidden"]), select, textarea, a[href]');

            if (focusTarget) {
                focusTarget.focus();
            }
        }, 0);
    }

    function closePickerPanel(root) {
        setPickerPanelOpen(root, false);
    }

    function openPickerPanel(root) {
        setPickerPanelOpen(root, true);
        var context = pickerContext(root);
        var template = context ? context.querySelector('[data-wb-picker-assets-template]') : null;

        if (template) {
            template.replaceWith(template.content.cloneNode(true));
            syncPickerSelection(root);
        }

        filterPickerAssets(root);
    }

    function resetPickerSelection(root) {
        if (!root) {
            return;
        }

        var mode = root.getAttribute('data-wb-picker-mode');

        if (mode === 'multiple') {
            root.querySelectorAll('[data-wb-picker-selected-input]').forEach(function (input) {
                input.remove();
            });

            var previewGrid = root.querySelector('[data-wb-picker-preview-grid]');

            if (previewGrid) {
                previewGrid.innerHTML = '';
            }

            (pickerContext(root) || root).querySelectorAll('[data-wb-asset-toggle]').forEach(function (button) {
                setSelectionButtonState(button, false);
                setAssetCardSelectionState(button.closest('[data-wb-asset-card]'), false);
            });
            updatePickerSummary(root);
            document.dispatchEvent(new CustomEvent('wb:asset-picker-selection-reset', {
                detail: { root: root }
            }));
            return;
        }

        root._brandSequence = (root._brandSequence || 0) + 1;
        clearSinglePickerSelection(root);
        updateBrandRole(root);
        brandFeedback(root, '');
    }

    function initializePicker(root) {
        updatePickerSummary(root);
        updateBrandRole(root);
        // Initializing a hidden picker must not close a runtime modal or move
        // focus to its trigger, which scrolls the enclosing block editor.
        var panel = pickerPanelElement(root);
        var openButton = root.querySelector('[data-wb-picker-open]');

        if (panel) {
            panel.hidden = true;
            panel.classList.remove('is-open');
        }

        if (openButton) {
            openButton.setAttribute('aria-expanded', 'false');
        }

        syncPickerSelection(root);
    }

    function syncPickerSelection(root) {
        if (!root) {
            return;
        }

        if (root.getAttribute('data-wb-picker-mode') === 'multiple') {
            var selectedIds = Array.prototype.slice.call(root.querySelectorAll('[data-wb-picker-selected-input]')).map(function (input) {
                return input.value;
            });

            (pickerContext(root) || root).querySelectorAll('[data-wb-asset-toggle]').forEach(function (button) {
                var asset = parseAssetPayload(button.getAttribute('data-wb-asset'));
                var isSelected = selectedIds.indexOf(String(asset.id)) !== -1;

                setSelectionButtonState(button, isSelected);
                setAssetCardSelectionState(button.closest('[data-wb-asset-card]'), isSelected);
            });
        }
    }

    function initializePickers(context) {
        var scope = context || document;
        var pickers = scope.matches && scope.matches('[data-wb-asset-picker-panel]') ? [scope] : [];

        if (scope.querySelectorAll) {
            pickers = pickers.concat(Array.prototype.slice.call(scope.querySelectorAll('[data-wb-asset-picker-panel]')));
        }

        pickers.forEach(initializePicker);
    }

    initializePickers(document);

    window.WebBlocksCmsAdminAssetPicker = { init: initializePickers };

    document.addEventListener('click', function (event) {
        var previewButton = event.target.closest('[data-wb-brand-preview]');
        if (previewButton) {
            var previewRoot = pickerRootFromChild(previewButton);
            selectPreparedAsset(previewRoot, readSingleSelection(previewRoot.querySelector('[data-wb-picker-selected-input]')), previewButton, false, true);
            return;
        }
        var openButton = event.target.closest('[data-wb-picker-open]');
        var closeButton = event.target.closest('[data-wb-picker-close]');
        var clearButton = event.target.closest('[data-wb-picker-clear]');
        var selectButton = event.target.closest('[data-wb-asset-select]');
        var toggleButton = event.target.closest('[data-wb-asset-toggle]');
        var removePreviewButton = event.target.closest('[data-wb-picker-remove-preview]');
        var applyButton = event.target.closest('[data-wb-picker-apply]');
        var uploadButton = event.target.closest('[data-wb-picker-upload-submit]');

        if (openButton) {
            openPickerPanel(pickerRootFromChild(openButton));
            return;
        }

        if (closeButton) {
            closePickerPanel(pickerRootFromChild(closeButton));
            return;
        }

        if (clearButton) {
            resetPickerSelection(pickerRootFromChild(clearButton));
            return;
        }

        if (selectButton) {
            var pickerRoot = pickerRootFromChild(selectButton);
            var asset = parseAssetPayload(selectButton.getAttribute('data-wb-asset'));

            selectPreparedAsset(pickerRoot, asset, selectButton, false, false);
            return;
        }

        if (toggleButton) {
            var multiRoot = pickerRootFromChild(toggleButton);
            var multiAsset = parseAssetPayload(toggleButton.getAttribute('data-wb-asset'));
            var isSelected = toggleButton.textContent.trim() === i18n('selected');

            if (isSelected) {
                removeMultiSelection(multiRoot, multiAsset.id);
                setSelectionButtonState(toggleButton, false);
                setAssetCardSelectionState(toggleButton.closest('[data-wb-asset-card]'), false);
            } else {
                appendMultiSelection(multiRoot, multiAsset);
                setSelectionButtonState(toggleButton, true);
                setAssetCardSelectionState(toggleButton.closest('[data-wb-asset-card]'), true);
            }

            return;
        }

        if (removePreviewButton) {
            removeMultiSelection(pickerRootFromChild(removePreviewButton), removePreviewButton.getAttribute('data-asset-id'));
            return;
        }

        if (applyButton) {
            closePickerPanel(pickerRootFromChild(applyButton));
            return;
        }

        if (!uploadButton) {
            return;
        }

        var uploadPanel = uploadButton.closest('[data-wb-picker-panel]');
        if (!uploadPanel || uploadButton.getAttribute('aria-disabled') === 'true') return;
        var fileInput = uploadPanel.querySelector('[data-wb-picker-upload-input]');
        var titleInput = uploadPanel.querySelector('[data-wb-picker-upload-title]');
        var status = uploadPanel.querySelector('[data-wb-picker-upload-status]');
        var failure = uploadPanel.querySelector('[data-wb-picker-upload-error]');

        if (!fileInput?.files?.[0]) {
            if (status) {
                status.textContent = i18n('choose-file-before-upload');
            }
            return;
        }

        var formData = new FormData();
        formData.append('file', fileInput.files[0]);
        var uploadRoot = pickerRootFromChild(uploadButton);
        if (uploadRoot?.dataset.wbPickerAccept === 'image') formData.append('picker_kind', 'image');

        if (titleInput && titleInput.value.trim() !== '') {
            formData.append('title', titleInput.value.trim());
        }

        var token = document.querySelector('meta[name="csrf-token"]');

        var finish = admin.beginMediaUploadFeedback?.(uploadPanel, uploadButton);
        if (!finish) return;
        failure.hidden = true;
        status.hidden = true;
        var fileDisabled = fileInput.disabled;
        var titleDisabled = titleInput?.disabled;
        fileInput.disabled = true;
        if (titleInput) titleInput.disabled = true;
        function releaseUpload() {
            finish();
            fileInput.disabled = fileDisabled;
            if (titleInput) titleInput.disabled = titleDisabled;
        }
        function showFailure(message) {
            releaseUpload();
            status.hidden = false;
            failure.hidden = false;
            failure.textContent = message;
        }

        fetch(uploadButton.dataset.wbPickerUploadSubmit, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token?.content || '' },
            body: formData,
            credentials: 'same-origin',
            redirect: 'error',
        })
            .then(async function (response) {
                if ([401, 419].includes(response.status) && admin.redirectToLoginFromAdmin) {
                    releaseUpload();
                    admin.redirectToLoginFromAdmin();
                    return;
                }
                if ([403, 413, 422].includes(response.status)) {
                    var message = response.status === 413 ? failure.dataset.tooLarge : failure.dataset.rejected;
                    if (response.status === 422) {
                        var validation = await response.json().catch(function () { return null; });
                        var detail = validation?.errors?.file?.[0];
                        if (typeof detail === 'string' && detail) message = detail;
                    }
                    showFailure(message);
                    return;
                }
                var receipt = await response.json();
                if (response.status !== 201 || receipt?.uploaded !== true || !receipt.media?.id) throw new Error();
                releaseUpload();
                fileInput.value = '';
                if (titleInput) titleInput.value = '';
                addUploadedAsset(uploadRoot, receipt.media);
                await selectPreparedAsset(uploadRoot, receipt.media, uploadButton, true, false);
            })
            .catch(function () {
                showFailure(failure.dataset.unknown);
            });
    });

    document.addEventListener('input', function (event) {
        var pickerSearch = event.target.closest('[data-wb-picker-search]');

        if (pickerSearch) {
            filterPickerAssets(pickerRootFromChild(pickerSearch));
        }
    });

    document.addEventListener('change', function (event) {
        event.target.closest('form')?.querySelectorAll('[data-wb-brand-purpose-field]').forEach(function (root) {
            if (event.target.name !== root.dataset.wbBrandPurposeField) return;
            root._brandSequence = (root._brandSequence || 0) + 1;
            updateBrandRole(root); brandFeedback(root, '');
        });
        var pickerFolder = event.target.closest('[data-wb-picker-folder]');
        var pickerKind = event.target.closest('[data-wb-picker-kind]');

        if (pickerFolder || pickerKind) {
            filterPickerAssets(pickerRootFromChild(event.target));
            return;
        }

        var uploadInput = event.target.closest('[data-wb-picker-upload-input]');

        if (!uploadInput) {
            return;
        }

        var status = uploadInput.closest('[data-wb-picker-panel]')?.querySelector('[data-wb-picker-upload-status]');

        if (status) {
            status.textContent = uploadInput.files && uploadInput.files[0]
                ? uploadInput.files[0].name
                : i18n('select-file-to-upload');
        }
    });

    document.addEventListener('wb:modal:close', function (event) {
        var modal = event.target.closest('.wb-modal');
        var panel = modal && modal.matches('[data-wb-picker-panel][data-wb-picker-panel-mode="overlay"]')
            ? modal
            : (modal ? modal.closest('[data-wb-picker-panel][data-wb-picker-panel-mode="overlay"]') : null);
        var root = pickerRootFromChild(panel);
        var openButton = root ? root.querySelector('[data-wb-picker-open]') : null;

        if (!panel || !root) {
            return;
        }

        panel.hidden = true;

        if (openButton) {
            openButton.setAttribute('aria-expanded', 'false');
        }
    });

    window.addEventListener('error', function (event) {
        var target = event.target;

        if (!target || target.tagName !== 'IMG') {
            return;
        }

        var card = target.closest('[data-wb-asset-card]');
        var root = pickerRootFromChild(card);
        var context = pickerContext(root);

        if (!card || !root || !context || card.hidden) {
            return;
        }

        var otherVisibleImages = Array.prototype.slice.call(context.querySelectorAll('[data-wb-asset-card] img')).filter(function (image) {
            return image !== target && !image.closest('[data-wb-asset-card]').hidden;
        });

        if (otherVisibleImages.length === 0) {
            setPickerError(root, 'Media rows could not be rendered. Refresh the page and try again.');
        }
    }, true);
}());
