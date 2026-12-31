(function () {
    var form = document.querySelector('[data-wb-media-upload]');
    if (!form || !window.fetch || !window.WBActionFeedback) return;

    var sizeError = form.querySelector('[data-wb-upload-size-error]');
    var failure = form.querySelector('[data-wb-upload-failure]');
    var file = form.querySelector('input[type="file"]');

    file.addEventListener('change', function () {
        sizeError.hidden = true;
    });

    form.addEventListener('submit', async function (event) {
        if (event.defaultPrevented) return;
        event.preventDefault();
        var body = new FormData(form);
        var finish = window.WBActionFeedback.begin(form, event.submitter, { native: false });
        if (!finish) return;
        sizeError.hidden = true;
        failure.hidden = true;
        try {
            var response = await fetch(form.action, {
                method: 'POST', credentials: 'same-origin', redirect: 'error',
                headers: { Accept: 'application/json' }, body: body
            });
            // An upstream server may return HTML rather than the CMS JSON receipt.
            if (response.status === 413) {
                sizeError.hidden = false;
                sizeError.focus();
                return;
            }
            if ([401, 419].includes(response.status) && window.WebBlocksCmsAdmin?.redirectToLoginFromAdmin) {
                window.WebBlocksCmsAdmin.redirectToLoginFromAdmin();
                return;
            }
            if (response.status === 403) {
                failure.textContent = failure.dataset.rejected;
            } else {
                var receipt = await response.json();
                if (response.status === 201 && receipt.uploaded === true && receipt.media?.id) {
                    var destination = new URL(form.action);
                    if (body.get('folder_id')) destination.searchParams.set('folder_id', body.get('folder_id'));
                    window.location.assign(destination.href);
                    return;
                }
                if (response.status !== 422) throw new Error();
                failure.textContent = Object.values(receipt.errors || {}).flat().join(' ') || failure.dataset.rejected;
            }
        } catch (error) {
            failure.textContent = failure.dataset.unknown;
        } finally {
            finish();
        }
        failure.hidden = false;
        failure.focus();
    });
}());
