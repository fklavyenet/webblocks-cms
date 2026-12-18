(() => {
  'use strict';
  const root = document.querySelector('[data-wb-appearance]');
  if (!root) return;
  const form = root.querySelector('[data-appearance-form]');
  const error = root.querySelector('[data-appearance-error]');
  const frames = Array.from(root.querySelectorAll('[data-appearance-frame]'));
  // The shared modal manager can move the values dialog out of this workspace.
  const valueRows = new Map(Array.from(document.querySelectorAll('#appearance-values [data-appearance-row]')).map(row => [row.dataset.appearanceRow, row]));
  const contrastRows = Array.from(document.querySelectorAll('#appearance-contrast [data-appearance-contrast], #appearance-contrast [data-appearance-slot-contrast]'));
  const comparisonFields = new Map();
  // Keep the submitted override separate from its effective, inherited display.
  const fields = Array.from(root.querySelectorAll('[data-appearance-field]'));
  fields.forEach(field => {
    const control = field.querySelector('[data-appearance-value]');
    const value = document.createElement('input');
    value.type = 'hidden'; value.name = control.name;
    value.value = control.tagName === 'INPUT' ? control.getAttribute('value') ?? control.value : control.value;
    value.disabled = control.disabled; value.dataset.appearanceValue = '';
    control.removeAttribute('name'); control.removeAttribute('data-appearance-value');
    control.dataset.appearanceControl = '';
    field.dataset.comparisonKey = field.dataset.contextId || control.id;
    comparisonFields.set(field.dataset.comparisonKey, field);
    control.insertAdjacentElement('afterend', value);
    const inherited = document.createElement('span');
    inherited.className = 'wb-text-sm wb-text-muted'; inherited.dataset.appearanceInherited = '';
    inherited.id = control.id + '-inherited'; inherited.hidden = true;
    control.setAttribute('aria-describedby', [control.getAttribute('aria-describedby'), inherited.id].filter(Boolean).join(' '));
    field.append(inherited);
  });
  // CSS can resolve to fractional/out-of-range values. Only explicit overrides
  // are validated by the authoritative FormRequest, not the inherited display.
  form.noValidate = true;
  const designValues = () => {
    const data = new FormData(form);
    data.delete('appearance_section');
    return new URLSearchParams(data).toString();
  };
  const initial = designValues();
  const initialControls = new Map(Array.from(form.elements).filter(control => control.matches('input,select,textarea')).map(control => [control, control.value]));
  const preset = root.querySelector('[data-appearance-preset]');
  let selectedPreset = preset?.value;
  const unsavedModal = document.getElementById('appearance-unsaved');
  const unsavedMessage = unsavedModal.querySelector('[data-appearance-unsaved-message]');
  let generation = 0;
  let controller;
  let timer;
  let pendingNavigation;
  const dirty = () => designValues() !== initial;
  const rows = () => {
    valueRows.forEach((row, key) => {
      const field = comparisonFields.get(key);
      const control = key === 'preset' ? preset : field?.querySelector('[data-appearance-control]');
      const raw = key === 'preset' ? preset?.value : field?.querySelector('[data-appearance-value]').value;
      const selectedLabel = value => control?.tagName === 'SELECT' ? Array.from(control.options).find(option => option.value === value)?.textContent || value : value;
      if (key === 'preset') row.dataset.current = selectedLabel(row.dataset.saved);
      const cell = row.querySelector('[data-side="candidate"]');
      const changed = (raw !== undefined && raw !== row.dataset.saved) || (row.dataset.current !== undefined && row.dataset.candidate !== undefined && row.dataset.current !== row.dataset.candidate);
      const candidate = key === 'preset' ? selectedLabel(raw) : row.dataset.candidate || (raw ? selectedLabel(raw) : root.dataset.unknownLabel);
      row.querySelector('[data-side="current"]').textContent = row.dataset.current || root.dataset.unknownLabel;
      row.querySelector('[data-appearance-change-status]').textContent = changed ? root.dataset.changedLabel : root.dataset.unchangedLabel;
      cell.replaceChildren();
      cell.classList.toggle('wb-appearance-change', changed);
      if (changed) {
        const strong = document.createElement('strong');
        strong.textContent = candidate;
        const label = document.createElement('span');
        label.className = 'wb-sr-only'; label.textContent = root.dataset.changedLabel + ': ';
        cell.append(label, strong);
      } else cell.textContent = candidate;
    });
  };
  const computedValue = (field, side, value) => {
    const row = valueRows.get(field.dataset.comparisonKey);
    if (!row) return;
    if (value) row.dataset[side] = value; else delete row.dataset[side];
  };
  const rgb = value => {
    const m = value.match(/^rgba?\(\s*([\d.]+)[, ]+([\d.]+)[, ]+([\d.]+)(?:\s*[,/]\s*([\d.]+))?\s*\)$/);
    return m ? [Number(m[1]), Number(m[2]), Number(m[3]), m[4] === undefined ? 1 : Number(m[4])] : null;
  };
  const hex = value => {
    if (/^#[0-9a-f]{6}$/i.test(value)) return value;
    const colour = rgb(value);
    return colour && colour[3] === 1 ? '#' + colour.slice(0, 3).map(v => Math.round(v).toString(16).padStart(2, '0')).join('') : null;
  };
  const showEffective = (field, computed, style) => {
    const value = field.querySelector('[data-appearance-value]');
    const control = field.querySelector('[data-appearance-control]');
    const help = field.querySelector('[data-appearance-inherited]');
    help.hidden = value.value !== '' || !computed;
    help.textContent = help.hidden ? '' : root.dataset.inheritedLabel + ' · ' + computed;
    if (value.value !== '' || !computed || document.activeElement === control) return;
    const swatch = field.querySelector('[data-appearance-colour]');
    const colour = hex(computed);
    if (swatch && colour) swatch.value = colour;
    if (control.tagName === 'SELECT') {
      const option = Array.from(control.options).find(option => option.value === computed);
      const inherit = control.querySelector('option[value=""]');
      if (inherit) inherit.textContent = root.dataset.inheritLabel + ' · ' + computed;
      control.value = option ? option.value : '';
    } else if (control.type === 'number') {
      const parts = computed.trim().split(/\s+/);
      let number = parts.every(part => part === parts[0]) ? Number.parseFloat(parts[0]) : NaN;
      if (field.dataset.binding === 'line_height' && computed.endsWith('px')) number /= Number.parseFloat(style.fontSize);
      control.value = Number.isFinite(number) ? String(Math.round(number * 1000) / 1000) : '';
      control.placeholder = computed;
    } else {
      control.value = colour || computed;
    }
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
    if (!frame.srcdoc) return;
    const doc = frame.contentDocument;
    const win = frame.contentWindow;
    if (!doc || !win) return;
    const side = frame.dataset.appearanceFrame;
    root.querySelectorAll('[data-appearance-field][data-context-id]').forEach(field => {
      const target = doc.querySelector(`[data-wb-style-part="${field.dataset.part}"]`);
      const style = target ? win.getComputedStyle(target) : null;
      const computed = style?.getPropertyValue(field.dataset.cssProperty).trim();
      computedValue(field, side, computed);
      if (side === 'candidate') showEffective(field, computed, style);
    });
    root.querySelectorAll('[data-site-token]').forEach(field => {
      const computed = win.getComputedStyle(doc.body).getPropertyValue(field.dataset.siteToken).trim();
      computedValue(field, side, computed);
      if (side === 'candidate') showEffective(field, computed);
    });
    root.querySelectorAll('[data-site-font]').forEach(field => {
      const heading = field.dataset.siteFont === 'brand_font_heading';
      let target = heading ? doc.querySelector('h1,h2,h3,h4,.wb-content-title,.wb-promo-title') : doc.body;
      let probe;
      if (!target) {
        probe = doc.createElement('h2'); probe.hidden = true;
        (doc.querySelector('[data-wb-appearance-scene]') || doc.body).append(probe);
        target = probe;
      }
      const computed = win.getComputedStyle(target).fontFamily;
      computedValue(field, side, computed);
      if (side === 'candidate') showEffective(field, computed);
      probe?.remove();
    });
    root.querySelectorAll('[data-appearance-field][data-slot]').forEach(field => {
      const target = doc.querySelector(`[data-wb-slot="${field.dataset.slot}"]`);
      const style = target ? win.getComputedStyle(target) : null;
      const activeMode = doc.documentElement.dataset.mode;
      const matches = field.dataset.slotMode === 'all' || field.dataset.slotMode === activeMode || (activeMode === 'auto' && field.dataset.slotMode === (win.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'));
      const control = field.querySelector('[data-appearance-control]');
      if (side === 'candidate' && !matches && !field.querySelector('[data-appearance-value]').value) control.value = '';
      let computed = matches ? style?.getPropertyValue(field.dataset.cssProperty).trim() : null;
      if (matches && target && field.dataset.cssProperty === 'background-color') {
        const painted = background(target, win);
        if (painted) computed = `rgb(${painted.slice(0, 3).map(v => Math.round(v)).join(', ')})`;
      }
      computedValue(field, side, computed);
      if (side === 'candidate') showEffective(field, computed, style);
    });
    rows();
    // Both dialogs may be portaled outside the workspace by the shared manager.
    contrastRows.forEach(row => {
      const pair = row.dataset.appearanceContrast;
      const scene = doc.querySelector('[data-wb-appearance-scene]');
      const slot = row.dataset.appearanceSlotContrast;
      const slotRoot = slot ? doc.querySelector(`[data-wb-slot="${slot}"]`) : null;
      const target = slot ? slotRoot?.querySelector('p') || slotRoot : pair === 'button' ? scene?.querySelector('.wb-btn') : pair === 'link' ? scene?.querySelector('a') : scene?.querySelector('[data-wb-style-part="body"],p,[data-wb-style-part="root"]');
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
    if (root.dataset.previewEnabled === '0') return;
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
  const edit = event => {
    const field = event.target.closest('[data-appearance-field]');
    if (field) {
      const value = field.querySelector('[data-appearance-value]');
      const control = field.querySelector('[data-appearance-control]');
      if (event.target.matches('[data-appearance-colour]')) control.value = event.target.value;
      value.value = control.type === 'number' && control.validity.badInput ? 'invalid' : control.value;
      field.querySelector('[data-appearance-inherited]').hidden = value.value !== '';
      const swatch = field.querySelector('[data-appearance-colour]');
      if (swatch && /^#[0-9a-f]{6}$/i.test(control.value)) swatch.value = control.value;
    }
    schedule();
  };
  // The preset belongs to this form through its form attribute, outside the card.
  const formEdit = event => { if (event.target.form === form && event.target !== preset) edit(event); };
  root.addEventListener('input', formEdit);
  root.addEventListener('change', formEdit);
  form.addEventListener('focusout', event => {
    if (event.target.matches('[data-appearance-control]')) {
      try { measure(frames.find(frame => frame.dataset.appearanceFrame === 'candidate')); } catch { /* Preview may be loading. */ }
    }
  });
  root.querySelectorAll('[data-appearance-reset]').forEach(button => button.addEventListener('click', () => {
    const field = button.closest('[data-appearance-field]');
    field.querySelector('[data-appearance-value]').value = '';
    field.querySelector('[data-appearance-control]').value = '';
    schedule();
  }));
  root.querySelector('[data-appearance-reset-all]')?.addEventListener('click', () => {
    form.querySelectorAll('[data-appearance-value], [data-appearance-control]').forEach(input => { input.value = ''; });
    const reset = document.createElement('input');
    reset.type = 'hidden'; reset.name = 'reset_type'; reset.value = '1';
    if (!form.querySelector('[name="reset_type"]')) form.append(reset);
    schedule();
  });
  root.querySelector('[data-appearance-mode]').addEventListener('change', schedule);
  // Scale a real viewport instead of changing its responsive breakpoints to fit the card.
  const workspace = root.querySelector('.wb-appearance-workspace');
  const desktopWorkspace = window.matchMedia('(min-width: 1101px) and (min-height: 700px)');
  const fit = () => frames.forEach(frame => {
    const viewport = frame.parentElement;
    const width = Number.parseFloat(getComputedStyle(frame).width);
    const scale = Math.min(1, viewport.clientWidth / width);
    viewport.style.setProperty('--wb-appearance-scale', scale);
    if (desktopWorkspace.matches && scale > 0) frame.style.setProperty('--wb-appearance-frame-height', `${viewport.clientHeight / scale}px`);
    else frame.style.removeProperty('--wb-appearance-frame-height');
  });
  const sizeWorkspace = () => {
    if (desktopWorkspace.matches) {
      const top = Math.max(80, workspace.getBoundingClientRect().top);
      const minimum = Number.parseFloat(getComputedStyle(workspace).minHeight) || 320;
      workspace.style.setProperty('--wb-appearance-workspace-height', `${Math.max(minimum, window.innerHeight - top - 16)}px`);
    } else workspace.style.removeProperty('--wb-appearance-workspace-height');
    fit();
  };
  let layoutFrame;
  const scheduleLayout = () => { cancelAnimationFrame(layoutFrame); layoutFrame = requestAnimationFrame(sizeWorkspace); };
  window.addEventListener('resize', scheduleLayout);
  document.addEventListener('scroll', scheduleLayout, { capture: true, passive: true });
  desktopWorkspace.addEventListener('change', scheduleLayout);
  document.fonts?.ready.then(scheduleLayout);
  sizeWorkspace();
  const observer = new ResizeObserver(fit);
  frames.forEach(frame => observer.observe(frame.parentElement));
  const contextObserver = new ResizeObserver(scheduleLayout);
  contextObserver.observe(root.querySelector('.wb-appearance-context'));
  root.querySelector('[data-appearance-width]').addEventListener('change', event => {
    root.querySelector('[data-appearance-comparison]')?.classList.toggle('is-narrow', event.target.value === 'narrow');
    fit();
    frames.forEach(measure);
  });
  // UI owns dropdown opening, keyboard movement, focus and selected check styling.
  root.querySelectorAll('[data-appearance-preview-control]').forEach(control => {
    const input = control.querySelector('input');
    const trigger = control.querySelector('[data-appearance-preview-trigger]');
    const icon = trigger.querySelector('[data-appearance-preview-icon]');
    const menu = document.getElementById(trigger.getAttribute('aria-controls'));
    menu.querySelectorAll('[data-appearance-preview-choice]').forEach(choice => choice.addEventListener('click', () => {
      input.value = choice.dataset.appearancePreviewChoice;
      menu.querySelectorAll('[data-appearance-preview-choice]').forEach(item => {
        const selected = item === choice;
        item.classList.toggle('is-active', selected);
        item.setAttribute('aria-checked', String(selected));
      });
      icon.className = 'wb-icon wb-icon-' + choice.dataset.icon;
      const label = control.dataset.label + ': ' + choice.dataset.label;
      trigger.setAttribute('aria-label', label); trigger.dataset.wbTooltip = label;
      window.WBDropdown.close(menu);
      input.dispatchEvent(new Event('change', { bubbles: true }));
    }));
  });
  const guard = (event, navigate, help = 'navigationHelp') => {
    if (!dirty()) return;
    event.preventDefault();
    pendingNavigation = navigate;
    unsavedMessage.textContent = unsavedMessage.dataset[help];
    window.WBModal?.open(unsavedModal, event.submitter || event.currentTarget);
  };
  document.querySelectorAll('[data-appearance-navigation]').forEach(link => link.addEventListener('click', event => guard(event, () => { window.location.href = link.href; })));
  root.querySelectorAll('[data-appearance-context-form]').forEach(contextForm => contextForm.addEventListener('submit', event => guard(event, () => contextForm.submit())));
  root.querySelectorAll('[data-appearance-site]').forEach(select => {
    const selectedSite = select.value;
    select.addEventListener('change', event => {
      const next = select.value;
      select.value = selectedSite;
      if (next === selectedSite) return;
      const navigate = () => { select.value = next; select.form.submit(); };
      if (dirty()) guard(event, navigate); else navigate();
    });
  });
  preset?.addEventListener('change', event => {
    const next = preset.value;
    preset.value = selectedPreset;
    if (next === selectedPreset) return;
    const change = () => {
      // Discard draft overrides only after explicit confirmation, keeping the tab.
      const section = form.querySelector('[name="appearance_section"]').value;
      if (dirty()) {
        initialControls.forEach((value, control) => { control.value = value; });
        form.querySelector('[name="reset_type"]')?.remove();
        form.querySelector('[name="appearance_section"]').value = section;
      }
      preset.value = next; selectedPreset = next; schedule();
    };
    if (dirty()) guard(event, change, 'presetHelp'); else change();
  });
  document.querySelector('[data-appearance-discard]')?.addEventListener('click', () => {
    const navigate = pendingNavigation; pendingNavigation = null;
    window.WBModal.close(unsavedModal); navigate?.();
  });
  unsavedModal.addEventListener('wb:modal:close', () => { pendingNavigation = null; });
  root.addEventListener('wb:tabs:change', event => {
    if (event.target !== root) return;
    scheduleLayout();
    const section = event.detail.tabId.replace(/^appearance-section-/, '');
    const button = root.querySelector(`[data-wb-tab="${event.detail.tabId}"]`);
    if (root.dataset.appearanceHasType === '1' && section !== 'blocks') {
      // Changing scope loads the existing site form; UI still owns tab state.
      const navigate = () => { window.location.href = button.dataset.appearanceUrl; };
      if (dirty()) {
        window.WBTabs.activate(root, 'appearance-section-blocks');
        pendingNavigation = navigate;
        unsavedMessage.textContent = unsavedMessage.dataset.navigationHelp;
        window.WBModal.open(unsavedModal, button);
      } else navigate();
      return;
    }
    root.querySelectorAll('[data-appearance-context-form] [name="section"]').forEach(input => { input.value = section; });
    root.querySelectorAll('[data-appearance-cancel]').forEach(cancel => {
      const url = new URL(cancel.href);
      url.searchParams.set('section', section);
      cancel.href = url.href;
    });
  });
  rows();
  preview();
})();
