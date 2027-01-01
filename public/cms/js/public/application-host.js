(function () {
  'use strict';

  // An opaque sandbox has origin "null". Authenticate the registered frame and
  // its entry challenge, then use only the child-transferred port for data.
  document.querySelectorAll('[data-wb-application-host]').forEach(function (element) {
    const frame = element.querySelector('iframe.wb-application__frame');
    const config = JSON.parse(element.dataset.wbApplicationHost);
    const handle = element.dataset.wbApplication;
    const context = JSON.parse(element.dataset.wbApplicationContext);
    const path = '/webblocks-applications/' + handle + '/' + config.version + '/index.html';
    const src = path + '#wbHost=' + config.challenge;
    const namespace = 'wb:guest:v1:' + config.site + ':' + config.application + ':' + handle;
    const route = '#wb-app-' + config.application + '=';
    const supports = feature => config.features.includes(feature + '.v1');
    const valid = () => frame && frame.isConnected && frame.getAttribute('sandbox') === 'allow-scripts'
      && !frame.hasAttribute('srcdoc') && frame.src === location.origin + src;
    if (!valid()) return;

    const routeValue = () => location.hash.startsWith(route) && /^[a-zA-Z0-9_-]{1,128}$/.test(location.hash.slice(route.length))
      ? location.hash.slice(route.length) : null;
    const temporary = new Map();
    let persistent = false;
    let channel;
    if (supports('guest-progress')) {
      try {
        localStorage.setItem(namespace + ':probe', '1');
        localStorage.removeItem(namespace + ':probe');
        persistent = true;
      } catch (_) { /* Session-only progress. */ }
    }

    function progress(request) {
      // The app owns the payload. Separate content revisions survive a package rollback.
      if (typeof request.revision !== 'string' || !/^[a-zA-Z0-9_-]{1,80}$/.test(request.revision)) return;
      const key = namespace + ':record:' + request.revision;
      const save = request.type === 'save';
      if (save && (typeof request.value !== 'string' || request.value.length > 65536)) return;
      if (!temporary.has(key) && temporary.size >= 100) return;
      let value = temporary.get(key) ?? null;
      if (save) value = request.value;
      if (persistent) {
        try {
          if (save) localStorage.setItem(key, value);
          else value = localStorage.getItem(key);
        } catch (_) { persistent = false; }
      }
      temporary.set(key, value);
      channel.postMessage({ type: 'progress', revision: request.revision, value, persistent });
    }

    function receive(event) {
      const request = event.data;
      if (!valid() || !request || event.target !== channel) return;
      if (supports('resize') && request.type === 'resize' && Number.isInteger(request.height)) {
        frame.style.blockSize = Math.min(2000, Math.max(100, request.height)) + 'px';
      }
      if (supports('navigation') && request.type === 'navigate' && typeof request.route === 'string'
          && /^[a-zA-Z0-9_-]{1,128}$/.test(request.route)) {
        location.hash = route + request.route;
      }
      if (supports('guest-progress') && ['load', 'save'].includes(request.type)) progress(request);
    }

    window.addEventListener('hashchange', function () {
      if (channel && valid() && supports('navigation')) channel.postMessage({ type: 'route', route: routeValue() });
    });
    window.addEventListener('message', function (event) {
      if (!valid() || event.source !== frame.contentWindow || event.origin !== 'null'
          || event.data?.type !== 'wb-host.v1' || event.ports.length !== 1
          || event.data.challenge !== config.challenge) return;
      if (channel) channel.close();
      channel = event.ports[0];
      channel.onmessage = receive;
      const hello = { type: 'wb-host.v1', features: config.features };
      if (supports('locale')) hello.locale = context.locale || document.documentElement.lang;
      if (supports('guest-progress')) hello.persistent = persistent;
      if (supports('navigation')) hello.route = routeValue();
      channel.postMessage(hello);
    });
    // The iframe may have completed loading before this deferred script ran.
    const announce = () => {
      if (valid()) frame.contentWindow.postMessage({ type: 'wb-host-ready.v1' }, '*');
    };
    frame.addEventListener('load', announce);
    announce();
  });
}());
