(() => {
  'use strict';
  const root = document.getElementById('ksks');
  if (!root) return;

  const form = root.querySelector('#ksks-form');
  const navigation = [...root.querySelectorAll('.ksks-nav a')];
  const panels = [...root.querySelectorAll('.ksks-panel')];
  const footer = root.querySelector('.ksks-save');
  const save = footer.querySelector('button');
  const status = footer.querySelector('[role="status"]');
  const alert = root.querySelector('#ksks-error');
  const labels = { on: 'Public', hidden: 'Test mode', off: 'Off' };
  let active = '';
  let dirty = false;
  let saving = false;
  let baseline;
  let invalidField;

  function snapshot() {
    return JSON.stringify([...new FormData(form)]);
  }

  function setStatus(message) {
    if (status.textContent !== message) status.textContent = message;
    save.dataset.dirty = String(dirty);
    footer.hidden = active === 'integrations' && !dirty && !saving && !message;
  }

  function changed() {
    dirty = snapshot() !== baseline;
    if (!saving) setStatus(dirty ? 'You have unsaved changes.' : '');
  }

  function activate(id, updateUrl = false) {
    const panel = panels.find(node => node.id === id) || panels[0];
    active = panel.id.replace('ksks-', '');
    panels.forEach(node => { node.hidden = node !== panel; });
    navigation.forEach(link => {
      if (link.dataset.panel === active) link.setAttribute('aria-current', 'true');
      else link.removeAttribute('aria-current');
    });
    if (updateUrl && location.hash !== '#' + panel.id) history.pushState(null, '', '#' + panel.id);
    footer.hidden = active === 'integrations' && !dirty && !saving;
    return panel;
  }

  for (const link of navigation) {
    link.addEventListener('click', event => {
      if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || event.button !== 0) return;
      event.preventDefault();
      const panel = activate('ksks-' + link.dataset.panel, true);
      window.scrollTo(0, 0);
      if (event.detail === 0) {
        const heading = panel.querySelector('h2');
        heading.tabIndex = -1;
        heading.focus({ preventScroll: true });
      }
    });
  }
  window.addEventListener('hashchange', () => activate(location.hash.slice(1)));

  const alias = root.querySelector('#ksks-alias');
  const greeting = root.querySelector('#ksks-greeting');
  function updatePreview() {
    const name = alias.value.trim() || 'Support';
    root.querySelector('#ksks-preview-alias').textContent = name;
    root.querySelector('#ksks-preview-avatar').textContent = Array.from(name)[0].toUpperCase();
    root.querySelector('#ksks-preview-greeting').textContent = greeting.value.trim();
    root.querySelector('.ksks-demo-chat strong').textContent = name;
    root.querySelector('.ksks-demo-mark').textContent = Array.from(name)[0].toUpperCase();
    root.querySelector('[data-demo-greeting]').textContent = greeting.value.trim();
  }
  alias.addEventListener('input', updatePreview);
  greeting.addEventListener('input', updatePreview);
  updatePreview();

  const appearance = root.querySelector('#ksks-appearance');
  const deviceSwitch = appearance.querySelector('.ksks-appearance-switch');
  const deviceFields = [...appearance.querySelectorAll('[data-profile]')];
  const screen = appearance.querySelector('.ksks-demo-screen');
  const demoChat = screen.querySelector('.ksks-demo-chat');
  const demoTrigger = screen.querySelector('.ksks-demo-trigger');
  const demoClose = demoChat.querySelector('button');

  function appearanceValue(key) {
    return form.elements.namedItem('appearance[' + key + ']').value;
  }

  function demoForeground(hex) {
    const [r, g, b] = hex.slice(1).match(/../g).map(pair => {
      const value = parseInt(pair, 16) / 255;
      return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b >= 0.179 ? '#000' : '#fff';
  }

  function updateAppearance() {
    const device = screen.dataset.previewDevice;
    const value = key => appearanceValue(device + '][' + key);
    const label = appearanceValue('label').trim() || 'Chat with us';
    const brand = appearanceValue('brand');
    const accent = appearanceValue('accent');
    screen.dataset.side = value('side');
    screen.dataset.launcher = value('launcher');
    screen.dataset.layout = value('layout');
    screen.style.setProperty('--demo-bottom', Math.max(5, Math.min(43, Number(value('bottom')) * 0.45)) + 'px');
    screen.style.setProperty('--demo-brand', brand);
    screen.style.setProperty('--demo-brand-text', demoForeground(brand));
    screen.style.setProperty('--demo-accent', accent);
    screen.style.setProperty('--demo-accent-text', demoForeground(accent));
    screen.style.setProperty('--demo-icon', brand === '#1e1c17' && accent === '#f4c452' ? accent : demoForeground(brand));
    demoTrigger.setAttribute('aria-label', label);
    demoTrigger.querySelector('[data-demo-label]').textContent = label;
  }

  function setAppearanceDevice(device) {
    screen.dataset.previewDevice = device;
    deviceFields.forEach(field => { field.hidden = field.dataset.profile !== device; });
    for (const control of deviceSwitch.querySelectorAll('button')) {
      control.setAttribute('aria-pressed', String(control.dataset.device === device));
    }
    updateAppearance();
  }

  deviceSwitch.addEventListener('click', event => {
    const control = event.target.closest('[data-device]');
    if (control) setAppearanceDevice(control.dataset.device);
  });
  demoTrigger.onclick = () => {
    demoChat.hidden = false;
    demoTrigger.setAttribute('aria-expanded', 'true');
    demoClose.focus();
  };
  demoClose.onclick = () => {
    demoChat.hidden = true;
    demoTrigger.setAttribute('aria-expanded', 'false');
    demoTrigger.focus();
  };
  appearance.addEventListener('input', updateAppearance);
  deviceSwitch.hidden = false;
  screen.parentElement.hidden = false;
  setAppearanceDevice('mobile');

  const days = [...root.querySelectorAll('[data-day]')];
  for (const day of days) {
    const toggle = day.querySelector('[data-day-toggle]');
    const times = day.querySelector('.ksks-times');
    const rest = day.querySelector('.ksks-day-off');
    const [start, end] = times.querySelectorAll('input');
    let previous = [start.value || '08:30', end.value || '17:30'];

    function updateDay() {
      const working = toggle.checked;
      times.hidden = !working;
      rest.hidden = working;
      start.required = end.required = working;
    }

    toggle.hidden = false;
    updateDay();
    toggle.addEventListener('change', () => {
      if (toggle.checked) {
        [start.value, end.value] = previous;
      } else {
        previous = [start.value, end.value];
        start.value = end.value = '';
      }
      updateDay();
    });
  }

  const copy = root.querySelector('#ksks-copy-hours');
  const hcm = root.querySelector('#ksks-hcm-timezone');
  hcm.hidden = false;
  hcm.addEventListener('click', () => {
    const timezone = form.elements.namedItem('timezone');
    timezone.value = 'Asia/Ho_Chi_Minh';
    timezone.dispatchEvent(new Event('input', { bubbles: true }));
    timezone.focus();
  });
  copy.hidden = false;
  copy.addEventListener('click', () => {
    const [monday, ...rest] = days;
    const working = monday.querySelector('[data-day-toggle]').checked;
    const mondayTimes = [...monday.querySelectorAll('[type="time"]')];
    for (const day of rest.slice(0, 4)) {
      const toggle = day.querySelector('[data-day-toggle]');
      if (toggle.checked !== working) {
        toggle.checked = working;
        toggle.dispatchEvent(new Event('change'));
      }
      day.querySelectorAll('[type="time"]').forEach((input, i) => { input.value = mondayTimes[i].value; });
    }
    changed();
    setStatus('Monday’s hours were copied to Tuesday through Friday.');
  });

  const quick = root.querySelector('#ksks-quick-list');
  const template = root.querySelector('#ksks-quick-template');
  const add = root.querySelector('#ksks-add-quick');
  const empty = root.querySelector('#ksks-quick-empty');
  let nextId = quick.children.length;
  const undo = document.createElement('button');
  undo.className = 'ksks-button';
  undo.type = 'button';
  undo.textContent = 'Undo removal';
  undo.hidden = true;
  add.after(undo);
  let removed;

  function updateQuickList() {
    empty.hidden = !!quick.children.length;
    for (const item of quick.children) {
      item.querySelector('.ksks-quick-tools').hidden = false;
      item.querySelector('[data-quick-action="up"]').disabled = !item.previousElementSibling;
      item.querySelector('[data-quick-action="down"]').disabled = !item.nextElementSibling;
    }
  }

  add.hidden = false;
  add.addEventListener('click', () => {
    const item = template.content.firstElementChild.cloneNode(true);
    for (const field of item.querySelectorAll('[data-quick-field]')) {
      field.name = 'quick_items[' + nextId + '][' + field.dataset.quickField + ']';
    }
    nextId++;
    item.open = true;
    quick.append(item);
    updateQuickList();
    changed();
    item.querySelector('[data-quick-field="q"]').focus();
  });

  quick.addEventListener('input', event => {
    if (event.target.dataset.quickField === 'q') {
      event.target.closest('details').querySelector('[data-quick-title]').textContent = event.target.value.trim() || 'New question';
    }
  });

  quick.addEventListener('click', event => {
    const control = event.target.closest('[data-quick-action]');
    if (!control) return;
    const item = control.closest('.ksks-quick-item');
    const action = control.dataset.quickAction;
    const next = item.nextElementSibling;
    if (action === 'remove') {
      removed = { item, next };
      item.remove();
      undo.hidden = false;
      undo.focus();
    } else {
      const previous = item.previousElementSibling;
      if (action === 'up' && previous) previous.before(item);
      if (action === 'down' && next) next.after(item);
    }
    updateQuickList();
    changed();
    if (action !== 'remove') {
      (control.disabled ? item.querySelector('summary') : control).focus();
    }
  });

  undo.addEventListener('click', () => {
    const { item, next } = removed;
    if (next?.parentElement === quick) next.before(item);
    else quick.append(item);
    removed = null;
    undo.hidden = true;
    updateQuickList();
    changed();
    item.querySelector('summary').focus();
  });

  function showError(message, field) {
    alert.hidden = false;
    alert.textContent = message;
    alert.classList.add('is-error');
    setStatus('Settings were not saved. Check the highlighted field.');
    if (!field || field.type === 'hidden') {
      if (field?.closest('.ksks-panel')) activate(field.closest('.ksks-panel').id, true);
      alert.focus();
      return;
    }
    activate(field.closest('.ksks-panel').id, true);
    const profile = field.closest('[data-profile]');
    if (profile) setAppearanceDevice(profile.dataset.profile);
    const details = field.closest('details');
    if (details) details.open = true;
    invalidField?.removeAttribute('aria-invalid');
    invalidField = field;
    field.setAttribute('aria-invalid', 'true');
    field.focus();
  }

  form.addEventListener('input', event => {
    if (event.target === invalidField) {
      invalidField.removeAttribute('aria-invalid');
      invalidField = null;
      alert.hidden = true;
    }
    changed();
  });
  form.addEventListener('change', changed);

  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (saving) return;
    alert.hidden = true;
    invalidField?.removeAttribute('aria-invalid');
    invalidField = null;
    const invalid = [...form.elements].find(field => field.willValidate && !field.validity.valid);
    if (invalid) {
      showError(invalid.validationMessage, invalid);
      return;
    }
    const data = new FormData(form);
    const submitted = JSON.stringify([...data]);
    data.set('ksk_async', '1');
    saving = true;
    save.disabled = true;
    save.textContent = 'Saving…';
    setStatus('');
    try {
      const response = await fetch(form.getAttribute('action'), { method: 'POST', credentials: 'same-origin', body: data });
      const result = await response.json().catch(() => null);
      if (!result?.success) {
        const message = result?.data?.message || 'Could not save settings. Check your connection or sign in again.';
        const controls = result?.data?.field ? form.elements.namedItem(result.data.field) : null;
        showError(message, controls instanceof HTMLElement ? controls : controls?.[0]);
        return;
      }
      baseline = submitted;
      dirty = snapshot() !== baseline;
      const info = result.data;
      const mode = root.querySelector('#ksks-mode-saved');
      mode.dataset.mode = info.mode;
      mode.textContent = 'Current · ' + labels[info.mode];
      root.querySelector('#ksks-test-link').hidden = info.mode === 'off';
      const hours = root.querySelector('#ksks-hours-saved');
      hours.classList.toggle('is-online', info.online);
      hours.textContent = info.online ? 'Within support hours' : 'Outside support hours';
      if (!dirty) {
        removed = null;
        undo.hidden = true;
      }
      setStatus(info.message + (dirty ? ' You have additional unsaved changes.' : ''));
    } catch {
      showError('Connection lost. Your changes are still on this page.');
    } finally {
      saving = false;
      save.disabled = false;
      save.textContent = 'Save settings';
    }
  });

  window.addEventListener('beforeunload', event => {
    if (!dirty) return;
    event.preventDefault();
    event.returnValue = '';
  });

  form.noValidate = true;
  root.classList.add('is-enhanced');
  baseline = snapshot();
  updateQuickList();
  activate(location.hash.slice(1));
})();
