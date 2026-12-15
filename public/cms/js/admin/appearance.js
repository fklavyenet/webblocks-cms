(() => {
  'use strict';
  const root = document.querySelector('[data-wb-appearance]');
  if (!root || root.dataset.previewEnabled === '0') return;
  const form = root.querySelector('[data-appearance-form]');
  const error = root.querySelector('[data-appearance-error]');
  const frames = Array.from(root.querySelectorAll('[data-appearance-frame]'));
  const initial = new URLSearchParams(new FormData(form)).toString();
  let generation = 0;
  let controller;
  let timer;
  let pendingNavigation;
  const dirty = () => new URLSearchParams(new FormData(form)).toString() !== initial;
  const rows = () => {
    root.querySelectorAll('[data-appearance-field]').forEach(field => {
      const input = field.querySelector('[data-appearance-value]');
      const row = root.querySelector(`[data-appearance-row="${field.dataset.contextId}"]`);
      const status = row?.querySelector('[data-appearance-status]');
      if (status) status.textContent = input.value !== field.dataset.saved ? root.dataset.changedLabel : root.dataset.unchangedLabel;
    });
  };
  const rgb = value => {
    const m = value.match(/^rgba?\(\s*([\d.]+)[, ]+([\d.]+)[, ]+([\d.]+)(?:\s*[,/]\s*([\d.]+))?\s*\)$/);
    return m ? [Number(m[1]), Number(m[2]), Number(m[3]), m[4] === undefined ? 1 : Number(m[4])] : null;
  };
  const background = (element, win) => {
    let node = element;
    const layers = [];
    let opaque = false;
    while (node?.nodeType === 1) {
      const style = win.getComputedStyle(node);
      // An opaque local background does not cancel opacity/filtering on ancestors.
      if (style.opacity !== '1' || style.filter !== 'none' || style.mixBlendMode !== 'normal' || (style.backdropFilter && style.backdropFilter !== 'none')) return null;
      if (!opaque) {
        if (style.backgroundImage !== 'none') return null;
        const colour = rgb(style.backgroundColor);
        if (!colour) return null;
        layers.push(colour);
        opaque = colour[3] === 1;
      }
      node = node.parentElement;
    }
    if (!layers.length || layers[layers.length - 1][3] !== 1) return null;
    let result = layers.pop();
    while (layers.length) {
      const top = layers.pop();
      result = top.slice(0, 3).map((value, i) => value * top[3] + result[i] * (1 - top[3])).concat(1);
    }
    return result;
  };
  const luminance = colour => colour.slice(0, 3).map(v => v / 255).map(v => v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4).reduce((sum, v, i) => sum + v * [0.2126, 0.7152, 0.0722][i], 0);
  const measure = frame => {
    const doc = frame.contentDocument;
    const win = frame.contentWindow;
    if (!doc || !win) return;
    const side = frame.dataset.appearanceFrame;
    root.querySelectorAll('[data-appearance-field][data-context-id]').forEach(field => {
      const target = doc.querySelector(`[data-wb-style-part="${field.dataset.part}"]`);
      const cell = root.querySelector(`[data-appearance-row="${field.dataset.contextId}"] [data-side="${side}"]`);
      const computed = target ? win.getComputedStyle(target).getPropertyValue(field.dataset.cssProperty) : null;
      if (cell) cell.textContent = computed || root.dataset.unknownLabel;
      const input = field.querySelector('[data-appearance-value]');
      const swatch = field.querySelector('[data-appearance-colour]');
      const colour = computed ? rgb(computed) : null;
      if (side === 'candidate' && input.value === '' && swatch && colour && colour[3] === 1) {
        swatch.value = '#' + colour.slice(0, 3).map(v => Math.round(v).toString(16).padStart(2, '0')).join('');
      }
    });
    if (side === 'candidate') {
      root.querySelectorAll('[data-site-token]').forEach(field => {
        const input = field.querySelector('[data-appearance-value]');
        if (input.value !== '') return;
        const value = win.getComputedStyle(doc.body).getPropertyValue(field.dataset.siteToken).trim();
        const parsed = rgb(value);
        const hex = /^#[0-9a-f]{6}$/i.test(value) ? value : parsed && parsed[3] === 1 ? '#' + parsed.slice(0, 3).map(v => Math.round(v).toString(16).padStart(2, '0')).join('') : null;
        if (hex) field.querySelector('[data-appearance-colour]').value = hex;
      });
    }
    root.querySelectorAll('[data-appearance-contrast]').forEach(row => {
      const pair = row.dataset.appearanceContrast;
      const scene = doc.querySelector('[data-wb-appearance-scene]');
      const target = pair === 'button' ? scene?.querySelector('.wb-btn') : pair === 'link' ? scene?.querySelector('a') : scene?.querySelector('[data-wb-style-part="body"],p,[data-wb-style-part="root"]');
      const cell = row.querySelector(`[data-side="${side}"]`);
      const fg = target ? rgb(win.getComputedStyle(target).color) : null;
      const bg = target ? background(target, win) : null;
      if (!fg || !bg || fg[3] !== 1 || win.getComputedStyle(target).opacity !== '1') {
        cell.textContent = root.dataset.unknownLabel;
        return;
      }
      const a = luminance(fg), b = luminance(bg);
      const ratio = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
      cell.textContent = `${ratio.toFixed(2)}:1 · ${ratio >= 4.5 ? root.dataset.passLabel : root.dataset.lowLabel}`;
    });
  };
  frames.forEach(frame => frame.addEventListener('load', async () => {
    try { await frame.contentDocument?.fonts?.ready; measure(frame); } catch { /* A replacement preview may have navigated. */ }
  }));
  const preview = async () => {
    const currentGeneration = ++generation;
    controller?.abort();
    controller = new AbortController();
    const data = new FormData(form);
    data.delete('_method');
    data.set('mode', root.querySelector('[data-appearance-mode]').value);
    const variant = new URL(form.action).searchParams.get('variant');
    if (variant && variant !== 'all') data.set('variant', variant);
    data.set('sample_state', new URL(form.action).searchParams.get('state') || 'normal');
    root.setAttribute('aria-busy', 'true');
    try {
      const response = await fetch(root.dataset.previewUrl, { method: 'POST', headers: { Accept: 'application/json' }, body: data, signal: controller.signal, credentials: 'same-origin' });
      if (!response.ok) {
        const detail = await response.json().catch(() => null);
        throw new Error(detail?.errors ? Object.values(detail.errors).flat().join(' ') : detail?.message || root.dataset.previewError);
      }
      const result = await response.json();
      if (currentGeneration !== generation) return;
      frames.forEach(frame => { frame.srcdoc = result[frame.dataset.appearanceFrame]; });
      error.hidden = true;
      error.textContent = '';
    } catch (e) {
      if (e.name !== 'AbortError' && currentGeneration === generation) {
        error.hidden = false;
        error.textContent = e.message || root.dataset.previewError;
      }
    } finally {
      if (currentGeneration === generation) root.removeAttribute('aria-busy');
    }
  };
  const schedule = () => { rows(); clearTimeout(timer); timer = setTimeout(preview, 350); };
  form.addEventListener('input', event => {
    const field = event.target.closest('[data-appearance-field]');
    if (event.target.matches('[data-appearance-colour]')) field.querySelector('[data-appearance-value]').value = event.target.value;
    const colour = field?.querySelector('[data-appearance-colour]');
    if (colour && /^#[0-9a-f]{6}$/i.test(event.target.value)) colour.value = event.target.value;
    schedule();
  });
  form.addEventListener('change', schedule);
  root.querySelectorAll('[data-appearance-reset]').forEach(button => button.addEventListener('click', () => {
    button.closest('[data-appearance-field]').querySelector('[data-appearance-value]').value = '';
    schedule();
  }));
  root.querySelector('[data-appearance-reset-all]')?.addEventListener('click', () => {
    form.querySelectorAll('[data-appearance-value]').forEach(input => { input.value = ''; });
    const reset = document.createElement('input');
    reset.type = 'hidden'; reset.name = 'reset_type'; reset.value = '1';
    if (!form.querySelector('[name="reset_type"]')) form.append(reset);
    schedule();
  });
  root.querySelector('[data-appearance-mode]').addEventListener('change', schedule);
  root.querySelector('[data-appearance-width]').addEventListener('change', event => {
    root.querySelector('[data-appearance-comparison]').classList.toggle('is-narrow', event.target.value === 'narrow');
  });
  const guard = (event, navigate) => {
    if (!dirty()) return;
    event.preventDefault();
    pendingNavigation = navigate;
    window.WBModal?.open(document.getElementById('appearance-unsaved'), event.submitter || event.currentTarget);
  };
  document.querySelectorAll('[data-appearance-navigation]').forEach(link => link.addEventListener('click', event => guard(event, () => { window.location.href = link.href; })));
  root.querySelectorAll('[data-appearance-context-form]').forEach(contextForm => contextForm.addEventListener('submit', event => guard(event, () => contextForm.submit())));
  document.querySelector('[data-appearance-discard]')?.addEventListener('click', () => pendingNavigation?.());
  rows();
  preview();
})();
