(function () {
  function focusErrorSummary() {
    var summary = document.querySelector('[data-wb-contact-error-summary]');
    if (!summary || !summary.getClientRects().length || summary.closest('[hidden], [inert]')) {
      return;
    }

    // A real validation redirect includes a fragment, which can suppress HTML
    // autofocus. The server marks only the submitted form's error summary.
    // Preserve focus already claimed by another control during page startup.
    var active = document.activeElement;
    if (!active || active === document.body || active === document.documentElement) {
      summary.focus();
    }
  }

  function afterFragmentNavigation() {
    window.requestAnimationFrame(focusErrorSummary);
  }

  // Initial fragment navigation can run after DOMContentLoaded and reset focus.
  if (document.readyState === 'complete') {
    afterFragmentNavigation();
  } else {
    window.addEventListener('load', afterFragmentNavigation, { once: true });
  }
}());
