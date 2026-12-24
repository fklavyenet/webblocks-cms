/* CMS adapter: both explicit actions use the existing single progress tracker. */
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('wb-system-update');
    if (!form) { return; }
    var originalAction = form.action;
    document.addEventListener('submit', function (event) {
        if (event.target !== form) { return; }
        var button = event.submitter;
        // Native formaction also preserves the two actions when JS is unavailable.
        form.action = button && button.hasAttribute('formaction') ? button.formAction : originalAction;
        var title = document.querySelector('[data-pc-update-title]');
        var text = button && button.getAttribute('data-update-title');
        if (title && text) {
            title.textContent = text;
            title.setAttribute('data-pc-update-title', text);
        }
        // The shared tracker disables descendant submit buttons. The second
        // action is associated through form= and needs the same duplicate guard.
        document.querySelectorAll('button[form="wb-system-update"]').forEach(function (item) { item.disabled = true; });
    }, true);
});
