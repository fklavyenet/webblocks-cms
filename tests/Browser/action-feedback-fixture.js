/* Tests real CMS media orchestration and the vendored shared registry. Synthetic transport only. */
document.addEventListener('DOMContentLoaded', function () {
    var run = document.getElementById('run-tests');
    var output = document.getElementById('test-status');
    var modal = document.getElementById('upload-modal');
    var button = modal.querySelector('[data-wb-picker-upload-submit]');
    var file = modal.querySelector('input[type="file"]');
    var title = modal.querySelector('[data-wb-picker-upload-title]');
    var failure = modal.querySelector('[data-wb-picker-upload-error]');
    var requests = [], checks = [];
    var nativeForm = document.getElementById('native-payload');
    var nativeFiles = new DataTransfer();
    nativeFiles.items.add(new File(['synthetic native'], 'native.txt', {type: 'text/plain'}));
    nativeForm.elements.artifact.files = nativeFiles.files;
    window.addEventListener('pageshow', function (event) {
        document.getElementById('back-state').textContent = 'Back restoration: persisted=' + event.persisted
            + '; pending=' + WBActionFeedback.isPending(nativeForm);
    });
    window.fetch = function (url, options) {
        return new Promise(function (resolve, reject) { requests.push({url: url, options: options, resolve: resolve, reject: reject}); });
    };
    function wait() { return new Promise(function (resolve) { setTimeout(resolve, 30); }); }
    function check(value, text) { if (!value) throw new Error(text); checks.push(text); }
    run.addEventListener('click', async function () {
        run.disabled = true;
        try {
            WBModal.open(modal, run);
            button.click();
            check(requests.length === 0 && !WBActionFeedback.isPending(modal), 'Missing file acquires no lock and sends nothing');
            var transfer = new DataTransfer();
            transfer.items.add(new File(['synthetic'], 'synthetic.txt', {type: 'text/plain'}));
            file.files = transfer.files;
            for (var code of [403, 413, 422, 500]) {
                title.disabled = code === 413;
                var disabled = title.disabled;
                button.click(); button.click();
                check(requests.length === 1 && WBActionFeedback.isPending(modal), 'Repeated upload sends once: ' + code);
                var request = requests.shift();
                check(request.options.body.get('file').name === 'synthetic.txt' && request.options.body.get('title') === 'Synthetic file', 'File and title payload retained: ' + code);
                check(button.textContent === modal.dataset.wbUploadLabel && modal.querySelectorAll('progress').length === 0, 'Localized button feedback without a generic bar: ' + code);
                var status = modal.querySelector('[data-wb-action-status]');
                check(status && !status.closest('[aria-busy="true"]'), 'Announcement remains outside busy subtree: ' + code);
                modal.querySelector('[data-wb-dismiss="modal"]').click();
                modal.querySelector('[data-wb-action-dismiss]').click();
                modal.querySelector('[data-wb-dismiss="modal"]').dispatchEvent(new KeyboardEvent('keydown', {key: 'Escape', bubbles: true}));
                check(modal.open, 'Close, Apply and Escape cannot dismiss pending upload: ' + code);
                request.resolve({status: code, json: async function () { return {}; }});
                await wait();
                check(!WBActionFeedback.isPending(modal) && button.textContent === 'Upload', 'Request failure releases transient feedback: ' + code);
                check(title.disabled === disabled && !file.disabled && file.files[0].name === 'synthetic.txt', 'Prior disabled state and file selection survive: ' + code);
                check(!failure.hidden && failure.textContent === (code === 500 ? failure.dataset.unknown : code === 413 ? failure.dataset.tooLarge : failure.dataset.rejected), 'Persistent rejected/unknown outcome: ' + code);
            }
            title.disabled = false;
            button.click();
            requests.shift().resolve({status: 422, json: async function () {
                return {errors: {file: ['File exceeds 8 MiB.']}};
            }});
            await wait();
            check(!failure.hidden && failure.textContent === 'File exceeds 8 MiB.', 'Picker displays the configured file limit');
            button.click();
            requests.shift().reject(new TypeError('Synthetic offline'));
            await wait();
            check(!WBActionFeedback.isPending(modal) && !failure.hidden && failure.textContent === failure.dataset.unknown, 'Connection loss retains unknown-outcome guidance without retry');
            check(requests.length === 0, 'No mutation retry is scheduled');
            modal.querySelector('[data-wb-dismiss="modal"]').click();
            check(!modal.open, 'Overlay closes normally after request ends');
            await wait();
            var library = document.querySelector('[data-wb-media-upload]');
            var notice = library.querySelector('[data-wb-upload-size-error]');
            var submit = library.querySelector('button');
            library.elements.file.files = transfer.files;
            submit.click(); submit.click();
            check(requests.length === 1 && requests[0].options.body.get('title') === 'Keep this title', 'Library sends the complete form once');
            requests.shift().resolve(new Response('<h1>413</h1>', {status: 413}));
            await wait();
            check(!notice.hidden && document.activeElement === notice && !WBActionFeedback.isPending(library), 'Upstream HTML 413 focuses the size notice and releases the form');
            check(library.elements.title.value === 'Keep this title' && library.elements.file.files.length === 1, 'Library metadata and file survive rejection');
            library.elements.file.dispatchEvent(new Event('change'));
            check(notice.hidden, 'Selecting a replacement clears the size notice');
            var validation = library.querySelector('[data-wb-upload-failure]');
            submit.click();
            var oversized = requests.shift();
            check(oversized.options.headers.Accept === 'application/json', 'Library requests JSON validation feedback');
            oversized.resolve(Response.json({errors: {file: ['File exceeds 8 MiB.']}}, {status: 422}));
            await wait();
            check(!validation.hidden && validation.textContent === 'File exceeds 8 MiB.' && document.activeElement === validation, 'Library shows and focuses the file limit without a reload');
            check(notice.hidden && !WBActionFeedback.isPending(library) && !requests.length && library.elements.title.value === 'Keep this title' && library.elements.file.files[0].name === 'synthetic.txt', 'Validation retains the selected file and title without retrying');
            submit.click();
            requests.shift().resolve({status: 422, json: async function () { return {errors: {title: ['Shorten your title']}}; }});
            await wait();
            check(library.querySelector('[data-wb-upload-failure]').textContent === 'Shorten your title', 'Field validation remains distinct from upload size errors');
            var list = document.querySelector('[data-admin-sortable-list]');
            var move = list.querySelector('button');
            move.click(); move.click();
            check(requests.length === 1 && WBActionFeedback.isPending(list), 'Repeated reorder dispatches one mutation');
            var reorder = requests.shift();
            check(JSON.parse(reorder.options.body).blocks.join(',') === '2,1', 'Reorder serializes actual requested order');
            reorder.reject(new TypeError('Synthetic unknown reorder'));
            await wait();
            var orderStatus = document.querySelector('[data-wb-reorder-status]');
            check(!WBActionFeedback.isPending(list) && !orderStatus.hidden && orderStatus.textContent === list.dataset.wbReorderUnknown, 'Unknown reorder remains visible without claiming success');
            check(list.firstElementChild.dataset.blockId === '1' && requests.length === 0, 'Failed reorder restores visible order without retry or reload');
            move.click();
            requests.shift().resolve({ok: true, json: async function () { return {}; }});
            await wait();
            check(!WBActionFeedback.isPending(list) && orderStatus.textContent === list.dataset.wbReorderSaved && !orderStatus.hidden, 'Confirmed reorder keeps a persistent result and releases the guard');
            var switchHost = document.getElementById('status-switch-fixture');
            var toggle = switchHost.querySelector('input');
            var switchForm = switchHost.querySelector('form');
            toggle.click(); toggle.click();
            await wait();
            check(toggle.disabled && requests.length === 1 && WBActionFeedback.isPending(switchForm), 'Pending status switch rejects repeated activation');
            var switchPending = switchHost.querySelector('[data-wb-block-pending]');
            check(switchPending.querySelector('.wb-spinner') && switchPending.textContent === 'Saving…' && !switchHost.querySelector('progress'), 'Status switch has adjacent compact saving feedback without a bar');
            requests.shift().resolve({ok: true, json: async function () { return {success: true, message: 'Published saved'}; }});
            await wait();
            check(!toggle.disabled && !switchPending.children.length && switchHost.querySelector('[data-wb-block-status-message]').textContent === 'Published saved', 'Status success clears transient feedback and retains its saved result');
            toggle.click();
            requests.shift().reject(new TypeError('Synthetic failed status write'));
            await wait();
            check(toggle.checked && !toggle.disabled && !switchPending.children.length, 'Failed status write restores confirmed state and releases only transient feedback');
            output.textContent = 'PASS: ' + checks.length + ' checks\n' + checks.join('\n');
        } catch (error) { output.textContent = 'FAIL: ' + error.message + '\n' + checks.join('\n'); }
    });
});
