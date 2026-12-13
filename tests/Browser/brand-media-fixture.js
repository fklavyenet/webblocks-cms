/* Synthetic transport; native CMS picker and pinned UI feedback run unchanged. */
document.addEventListener('DOMContentLoaded', async function () {
    var output = document.getElementById('test-status');
    var requests = [], checks = [];
    var root = document.querySelector('[data-wb-asset-picker-panel]');
    var selected = root.querySelector('[data-wb-picker-selected-input]');
    var name = document.querySelector('[name="site_name"]');
    var wait = () => new Promise(resolve => setTimeout(resolve, 40));
    function check(value, label) { if (!value) throw new Error(label); checks.push(label); }
    window.fetch = (url, options) => new Promise((resolve, reject) => requests.push({url, options, resolve, reject}));
    function preparation() {
        return {preparation: {purpose: 'favicon', original: {width: 400, height: 200, size: 800000}, small: false, vector: false,
            outputs: [16, 32, 48, 180].map(size => ({name: size === 180 ? 'apple-touch-icon' : 'favicon-' + size, width: size, height: size, size: 500, type: 'image/png', url: '/storage/preview-' + size + '.png'}))}};
    }
    try {
        check(requests.length === 0, 'Initial form render does not prepare media');
        name.value = 'Unsaved name survives';
        root.querySelector('[data-wb-brand-preview]').click();
        root.querySelector('[data-wb-brand-preview]').click();
        check(requests.length === 1, 'Preparation locks repeated clicks');
        requests.shift().resolve({ok: true, json: async () => preparation()});
        await wait();
        check(root.querySelectorAll('[data-wb-brand-result] img').length === 8, 'Four actual output sizes preview on light and dark surfaces');
        check(name.value === 'Unsaved name survives', 'Preview preserves unrelated form values');
        root.querySelector('[data-wb-picker-open]').click(); await wait();
        var panel = document.querySelector('[data-wb-picker-panel][data-wb-overlay-runtime="true"]') || document.querySelector('[data-wb-picker-panel]');
        var input = panel.querySelector('[data-wb-picker-upload-input]');
        var title = panel.querySelector('[data-wb-picker-upload-title]');
        var button = panel.querySelector('[data-wb-picker-upload-submit]');
        var transfer = new DataTransfer(); transfer.items.add(new File(['synthetic'], 'new-logo.png', {type: 'image/png'}));
        input.files = transfer.files; title.value = 'New logo';
        button.click(); button.click();
        check(requests.length === 1, 'Upload uses a single native pending action');
        var request = requests.shift();
        check(request.options.body.get('picker_kind') === 'image', 'Image picker sends server-side image restriction');
        var asset = {id: 44, title: 'New logo', filename: 'new-logo.png', original_name: 'new-logo.png', kind: 'image', previewable: true, url: '/storage/new-logo.png', meta_label: '400 × 200 px · 800 KB'};
        request.resolve({status: 201, json: async () => ({uploaded: true, media: asset})}); await wait();
        check(requests.length === 1 && selected.value !== '44', 'Upload receipt prepares image before replacing selection');
        requests.shift().resolve({ok: false}); await wait();
        check(selected.value !== '44' && !root.querySelector('[data-wb-brand-feedback]').hidden, 'Failed preparation preserves previous selection and reports stored upload');
        check(panel.querySelectorAll('[data-wb-asset-card]').length === 2, 'Stored upload is inserted into existing library without reload');
        panel.querySelector('[data-wb-asset-select][data-wb-asset*="44"]').click();
        requests.shift().resolve({ok: true, json: async () => preparation()}); await wait();
        check(selected.value === '44' && name.value === 'Unsaved name survives', 'Successful preparation selects new asset without losing edits');
        check(input.files.length === 0 && title.value === '', 'Confirmed upload clears only upload fields');
        check(!WBActionFeedback.isPending(panel), 'Pending feedback releases after completion');
        output.textContent = 'PASS ' + checks.length + ' checks: ' + checks.join(' | ');
    } catch (error) { output.textContent = 'FAIL: ' + error.message + ' | ' + checks.join(' | '); }
});
