(() => {
  'use strict';
  // Fixed real-renderer scene; only transient response simulation lives here.
  const scene = JSON.parse(document.getElementById('appearance-fixture-scene').textContent);
  const realFetch = window.fetch;
  const encode = css => 'data:text/css;base64,' + btoa(unescape(encodeURIComponent(css)));
  const render = css => scene.replace('</head>', '<link rel="stylesheet" href="' + encode('.wb-content-title{font-size:33.6px;}' + css) + '"></head>');
  window.fetch = (url, options) => {
    if (!String(url).includes('/appearance/')) return realFetch(url, options);
    const data = options.body;
    let css = '';
    document.querySelectorAll('[data-context-id]').forEach(field => {
      const value = data.get('values[' + field.dataset.contextId + ']');
      if (!value) return;
      css += '.wb-public-body [data-wb-style="content_header.' + field.dataset.part + '"]{' + field.dataset.cssProperty + ':' + value + field.dataset.unit + ';}';
    });
    return Promise.resolve({ok: true, json: () => Promise.resolve({current: render(''), candidate: render(css)})});
  };
})();
