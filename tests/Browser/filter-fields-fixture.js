document.addEventListener('DOMContentLoaded', async function () {
    var status = document.getElementById('test-status');
    var checks = 0;
    function check(condition, message) {
        if (!condition) throw new Error(message);
        checks += 1;
    }
    function field(id) { return document.getElementById(id); }
    function filtered(id) { return field(id).parentElement.classList.contains('is-filtered'); }
    function change(id, value, name) {
        field(id).value = value;
        field(id).dispatchEvent(new Event(name || 'input', { bubbles: true }));
    }
    try {
        check(filtered('query') && filtered('status') && filtered('direction'), 'Initial restrictions are highlighted.');
        check(!filtered('context') && !filtered('sort') && !filtered('zero') && !filtered('false-default'), 'Scoped, sort, zero and false defaults remain neutral.');
        check(filtered('zero-active'), 'Zero is a restriction when the scoped default is empty.');
        change('query', '');
        change('sort', 'title', 'change');
        change('direction', 'desc', 'change');
        change('extra', 'test');
        check(!filtered('query') && filtered('sort') && !filtered('direction') && filtered('extra'), 'Typing and selection follow domain defaults before submission.');
        change('extra', '', 'search');
        check(!filtered('extra'), 'Native search clearing removes emphasis.');
        change('date', '');
        check(!filtered('date'), 'Clearing a date removes emphasis.');
        var form = field('query').form;
        form.reset();
        await new Promise(function (resolve) { setTimeout(resolve, 20); });
        check(field('query').value === 'sample' && filtered('query'), 'Native reset rechecks restored non-default input.');
        check(!filtered('sort') && filtered('direction') && filtered('date'), 'Native reset follows restored selections and dates.');
        change('query', '');
        form.addEventListener('reset', function (event) { event.preventDefault(); }, { once: true });
        form.reset();
        await new Promise(function (resolve) { setTimeout(resolve, 20); });
        check(field('query').value === '' && !filtered('query'), 'Canceled reset retains actual selected state.');
        var statusControl = field('status');
        await new Promise(function (resolve) { setTimeout(resolve, 300); });
        var selectedBorder = getComputedStyle(statusControl).borderColor;
        var neutralStyle = getComputedStyle(field('sort'));
        check(selectedBorder !== neutralStyle.borderColor, 'Shared runtime supplies the selected accent border.');
        check(getComputedStyle(statusControl).backgroundImage !== 'none', 'Native select indicator remains present.');
        statusControl.disabled = true;
        await new Promise(function (resolve) { setTimeout(resolve, 300); });
        check(getComputedStyle(statusControl).borderColor !== selectedBorder, 'Disabled controls retain disabled styles.');
        statusControl.disabled = false;
        statusControl.setAttribute('aria-invalid', 'true');
        await new Promise(function (resolve) { setTimeout(resolve, 300); });
        check(getComputedStyle(statusControl).borderColor !== selectedBorder, 'Invalid controls retain error styles.');
        statusControl.removeAttribute('aria-invalid');
        check(form.querySelector('input[type="hidden"][name="site"]').value === '7', 'Selected state preserves scope.');
        check(form.querySelector('a').getAttribute('href') === '/webadmin/example?site=7', 'Reset URL retains scope.');
        check(form.querySelectorAll('input, select').length === 11, 'No hidden fields or controls are added by highlighting.');
        status.textContent = 'PASS: ' + checks + ' selected filter checks';
        status.dataset.result = 'pass';
    } catch (error) {
        status.textContent = 'FAIL: ' + error.message;
        status.dataset.result = 'fail';
    }
});
