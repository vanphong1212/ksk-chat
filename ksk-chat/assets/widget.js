/* KSK Chat storefront widget. All visitor and agent content is rendered as text. */
(() => {
  'use strict';
  const config = window.KSKC;
  const launcher = document.getElementById('kskc-btn');
  if (!config || !launcher || window.KSKC_open) return;
  const tablet = window.matchMedia('(min-width: 521px)');
  const desktop = window.matchMedia('(min-width: 1024px)');
  const layouts = config.layout || ['fullscreen', 'compact', 'compact'];

  const state = {
    open: false, openedAt: 0, ready: false, loading: false, sending: false, polling: false,
    conv: 0, version: 0, last: 0, next: 0, timer: 0, quiet: 0, online: true, needsContact: false, cart: null
  };

  function element(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text != null) node.textContent = text;
    return node;
  }

  function button(className, text, type = 'button') {
    const node = element('button', className, text);
    node.type = type;
    return node;
  }

  async function api(path, body, params = {}) {
    const url = new URL(config.rest, location.href);
    if (url.searchParams.has('rest_route')) {
      url.searchParams.set('rest_route', url.searchParams.get('rest_route').replace(/\/$/, '') + path);
    } else {
      url.pathname = url.pathname.replace(/\/$/, '') + path;
    }
    Object.entries(params).forEach(([key, value]) => url.searchParams.set(key, value));
    const headers = { 'X-KSK-Chat': '1', Accept: 'application/json' };
    if (config.nonce) headers['X-WP-Nonce'] = config.nonce;
    const multipart = body instanceof FormData;
    if (body && !multipart) headers['Content-Type'] = 'application/json';
    const response = await fetch(url, {
      method: body ? 'POST' : 'GET', credentials: 'same-origin', headers,
      body: multipart ? body : body ? JSON.stringify(body) : undefined
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
      const error = new Error(data.message || 'Chat is temporarily unavailable. Please try again.');
      error.code = data.code;
      throw error;
    }
    return data;
  }

  function context() {
    const page = new URL(location.href);
    page.hash = '';
    page.searchParams.delete('kskchat');
    return { page: page.href, product_id: config.pid || 0, ...(state.cart && { cart: state.cart }) };
  }

  const root = element('section', 'kskc');
  root.id = 'kskc-panel';
  root.hidden = true;
  root.setAttribute('role', 'dialog');
  root.setAttribute('aria-labelledby', 'kskc-title');
  launcher.setAttribute('aria-controls', root.id);

  const header = element('header', 'kskc-header');
  const mark = element('span', 'kskc-mark', Array.from(config.title || 'K')[0].toUpperCase());
  mark.setAttribute('aria-hidden', 'true');
  const identity = element('div', 'kskc-identity');
  const title = element('h2', 'kskc-title', config.title || 'Support');
  title.id = 'kskc-title';
  const status = element('p', 'kskc-status', 'Connecting…');
  status.setAttribute('role', 'status');
  identity.append(title, status);
  const closeButton = button('kskc-close', '×');
  closeButton.setAttribute('aria-label', 'Close chat');
  header.append(mark, identity, closeButton);

  const scroll = element('div', 'kskc-scroll');
  scroll.tabIndex = 0;
  scroll.setAttribute('role', 'region');
  scroll.setAttribute('aria-label', 'Chat history');
  const intro = element('div', 'kskc-intro');
  const history = element('div', 'kskc-history');
  history.setAttribute('role', 'log');
  history.setAttribute('aria-label', 'Messages');
  const contact = element('div', 'kskc-contact');
  scroll.append(intro, history, contact);

  const quick = element('details', 'kskc-quick');
  quick.hidden = true;
  quick.append(element('summary', '', 'Quick questions'));
  const questions = element('div', 'kskc-questions');
  quick.append(questions);

  const notice = element('div', 'kskc-notice');
  notice.setAttribute('role', 'alert');
  const form = element('form', 'kskc-compose');
  form.hidden = true;
  const message = element('textarea');
  message.rows = 1;
  message.maxLength = 1000;
  message.placeholder = 'Write a message…';
  message.setAttribute('aria-label', 'Message');
  const send = button('kskc-primary', 'Send', 'submit');
  const photo = element('input');
  photo.type = 'file';
  photo.accept = 'image/jpeg,image/png,image/webp';
  photo.hidden = true;
  const attach = button('kskc-attach');
  const clip = element('span', 'kskc-paperclip');
  clip.setAttribute('aria-hidden', 'true');
  attach.append(clip);
  function labelAttachment(label) {
    attach.setAttribute('aria-label', label);
    attach.title = label;
  }
  labelAttachment('Attach photo');
  attach.onclick = () => photo.click();
  photo.onchange = () => {
    if (photo.files[0]?.size > 5 * 1024 * 1024) {
      photo.value = '';
      showNotice('Choose an image up to 5 MB.');
    }
    labelAttachment(photo.files.length ? 'Change photo' : 'Attach photo');
    attachments.hidden = !photo.files.length;
    photoStatus.textContent = photo.files[0]?.name || '';
    removePhoto.hidden = !photo.files.length;
    updateControls();
  };
  const removePhoto = button('kskc-link', 'Remove photo');
  removePhoto.hidden = true;
  removePhoto.onclick = () => { photo.value = ''; photo.onchange(); };
  const photoStatus = element('span', 'kskc-photo-status');
  photoStatus.setAttribute('role', 'status');
  const attachments = element('div', 'kskc-attachments');
  attachments.hidden = true;
  attachments.append(photoStatus, removePhoto);
  form.append(photo, attachments, attach, message, send);

  const honeypot = element('input', 'kskc-hp');
  honeypot.type = 'text';
  honeypot.name = 'website';
  honeypot.autocomplete = 'off';
  honeypot.tabIndex = -1;
  honeypot.setAttribute('aria-hidden', 'true');

  const footer = element('footer', 'kskc-footer');
  const share = button('kskc-link', 'Share my cart');
  share.hidden = true;
  footer.append(share);
  if (config.cart) {
    const trigger = button('kskc-link', 'Track order');
    const panel = element('form', 'kskc-order');
    panel.hidden = true;
    const field = (label, type) => {
      const wrap = element('label', '', label);
      const input = element('input');
      input.type = type;
      input.required = true;
      wrap.append(input);
      panel.append(wrap);
      return input;
    };
    const number = field('Order number', 'text');
    number.maxLength = 128;
    number.autocapitalize = 'none';
    const email = field('Billing email', 'email');
    const code = field('Email verification code', 'text');
    code.autocomplete = 'one-time-code';
    code.pattern = '[0-9]{6}';
    code.inputMode = 'numeric';
    const action = button('kskc-primary', 'Email me a code', 'submit');
    const result = element('p');
    result.setAttribute('role', 'status');
    panel.append(action, result);
    footer.append(trigger);
    scroll.prepend(panel);
    let challenge = '';
    let generation = 0;
    function stage(verify) {
      for (const input of [number, email, code]) {
        input.disabled = input === code ? !verify : verify;
        input.parentElement.hidden = input.disabled;
      }
      action.textContent = verify ? 'Check order' : 'Email me a code';
    }
    trigger.onclick = () => {
      generation++;
      panel.hidden = !panel.hidden;
      trigger.textContent = panel.hidden ? 'Track order' : 'Close lookup';
      trigger.setAttribute('aria-expanded', String(!panel.hidden));
      panel.reset();
      challenge = '';
      result.textContent = '';
      action.disabled = false;
      action.hidden = false;
      stage(false);
      if (!panel.hidden) { scroll.scrollTop = 0; number.focus(); }
    };
    panel.onsubmit = async event => {
      event.preventDefault();
      const current = generation;
      action.disabled = true;
      try {
        if (challenge) {
          const data = await api('/order/verify', { challenge, code: code.value });
          if (current !== generation) return;
          result.textContent = 'Order #' + data.number + ' - ' + data.status;
          code.value = '';
          code.parentElement.hidden = true;
          action.hidden = true;
        } else {
          const data = await api('/order/request', { order: number.value.trim(), email: email.value.trim() });
          if (current !== generation) return;
          challenge = data.challenge;
          stage(true);
          result.textContent = 'If the details match, check your email for a code valid for 10 minutes.';
          code.focus();
        }
      } catch (error) {
        if (current === generation) result.textContent = error.message;
      } finally {
        if (current === generation) action.disabled = false;
      }
    };
  }
  if (config.privacy) {
    const privacy = link(config.privacy, 'Privacy policy', 'kskc-link');
    if (privacy) footer.append(privacy);
  }
  root.append(header, scroll, quick, notice, form, honeypot, footer);
  document.body.append(root);

  function link(href, text, className) {
    if (!href) return null;
    let url;
    try { url = new URL(href, location.href); } catch { return null; }
    if (!['https:', 'http:'].includes(url.protocol)) return null;
    const node = element('a', className, text);
    node.href = url.href;
    node.target = '_blank';
    node.rel = 'nofollow noopener';
    return node;
  }

  function linkify(node, text) {
    const pattern = /https?:\/\/[^\s<>"']+/gi;
    let cursor = 0;
    for (const match of text.matchAll(pattern)) {
      node.append(text.slice(cursor, match.index));
      node.append(link(match[0], match[0], 'kskc-message-link') || match[0]);
      cursor = match.index + match[0].length;
    }
    node.append(text.slice(cursor));
  }

  function showNotice(text = '') {
    notice.textContent = text;
  }

  function bottom() {
    scroll.scrollTop = scroll.scrollHeight;
  }

  function atLatest() {
    return scroll.scrollHeight - scroll.scrollTop - scroll.clientHeight < 64;
  }

  function addMessages(messages, forceScroll = false) {
    const nearBottom = atLatest();
    for (const item of messages || []) {
      if (item.id <= state.last) continue;
      state.last = item.id;
      const kind = item.from === 'visitor' ? 'me' : item.from === 'system' ? 'system' : 'them';
      const row = element('div', 'kskc-message kskc-' + kind);
      const meta = element('div', 'kskc-meta', kind === 'me' ? 'You' : kind === 'them' ? item.name || title.textContent : '');
      const date = new Date(item.at);
      if (item.at && Number.isFinite(date.getTime()) && kind !== 'system') {
        const time = element('time', '', date.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' }));
        time.dateTime = item.at;
        meta.append(time);
      }
      if (meta.childNodes.length) row.append(meta);
      const bubble = element('div', 'kskc-bubble');
      if (item.text) {
        const text = element('div', 'kskc-text');
        linkify(text, item.text);
        bubble.append(text);
      }
      if (item.image) {
        const url = new URL(item.image, location.href);
        if (config.nonce) url.searchParams.set('_wpnonce', config.nonce);
        const img = element('img', 'kskc-message-image');
        img.alt = 'Photo attachment';
        img.loading = 'lazy';
        img.src = url.href;
        const preview = link(url.href, '', 'kskc-image-link');
        if (preview) {
          preview.append(img);
          bubble.append(preview);
        }
      }
      if (item.card) {
        const card = link(item.card.url, '', 'kskc-card');
        if (card) {
          if (item.card.img) {
            const img = element('img');
            img.src = item.card.img;
            img.alt = '';
            img.width = img.height = 48;
            img.loading = 'lazy';
            card.append(img);
          }
          const detail = element('span');
          detail.append(element('strong', '', item.card.name), element('small', '', item.card.price));
          card.append(detail);
          bubble.append(card);
        }
      }
      if (item.coupon?.code) {
        const code = item.coupon.code;
        const copy = button('kskc-coupon', 'Copy code ' + code);
        copy.onclick = async () => {
          try {
            await navigator.clipboard.writeText(code);
            copy.textContent = 'Copied ' + code;
          } catch {
            copy.textContent = 'Code ' + code;
            showNotice('Copy is unavailable. You can enter the code at checkout.');
          }
        };
        bubble.append(copy);
      }
      const source = link(item.src, 'Read the policy ↗', 'kskc-source');
      if (source) bubble.append(source);
      row.append(bubble);
      history.append(row);
    }
    if (forceScroll || nearBottom) bottom();
  }

  function updateControls() {
    attach.disabled = removePhoto.disabled = state.sending;
    send.disabled = state.sending || (!message.value.trim() && !photo.files.length);
    questions.querySelectorAll('button').forEach(node => { node.disabled = state.sending; });
  }

  function adopt(data, forceScroll = false) {
    if (data.conv && data.conv !== state.conv) {
      if (state.conv) history.replaceChildren();
      state.last = 0;
    }
    state.conv = data.conv;
    state.version = data.v;
    state.next = data.next || 0;
    state.quiet = 0;
    addMessages(data.msgs, forceScroll);
  }

  function waitBeforeSending() {
    return new Promise(resolve => setTimeout(resolve, Math.max(0, 2020 - (Date.now() - state.openedAt))));
  }

  async function submit(path, data, control, done) {
    if (state.sending) return;
    const details = state.needsContact ? contactDetails() : {};
    if (!details) return;
    state.sending = true;
    showNotice();
    updateControls();
    control.disabled = true;
    control.setAttribute('aria-busy', 'true');
    clearTimeout(state.timer);
    try {
      await waitBeforeSending();
      const pageContext = context();
      const payload = {
        ...pageContext, ...data, ...details, hp: honeypot.value, t_open: Date.now() - state.openedAt, after: state.next || state.last
      };
      let body = payload;
      if (data.image) {
        body = new FormData();
        for (const [key, value] of Object.entries(payload)) {
          if (key === 'cart') {
            for (const [field, entry] of Object.entries(value)) body.set('cart[' + field + ']', entry);
          } else {
            body.set(key, value);
          }
        }
      }
      const response = await api(path, body);
      adopt(response, true);
      state.needsContact = false;
      contactFields = null;
      contact.replaceChildren();
      if (pageContext.cart && pageContext.cart === state.cart) {
        state.cart = null;
        share.disabled = false;
        share.textContent = 'Share my cart';
      }
      done();
    } catch (error) {
      if (error.code === 'kskchat_contact') {
        state.needsContact = true;
        showContact();
        contactFields.name.focus();
      }
      showNotice(error.message);
    } finally {
      state.sending = false;
      control.disabled = false;
      control.removeAttribute('aria-busy');
      updateControls();
      schedule();
    }
  }

  function field(label, name, type, required) {
    const wrapper = element('label', 'kskc-field', label);
    const input = element(type === 'textarea' ? 'textarea' : 'input');
    input.name = name;
    if (type !== 'textarea') input.type = type;
    input.required = required;
    wrapper.append(input);
    return [wrapper, input];
  }

  let contactFields;
  function showContact() {
    if (contactFields) return;
    const card = element('section', 'kskc-contact-form');
    const [nameLabel, name] = field('Name', 'name', 'text', true);
    const [emailLabel, email] = field('Email address', 'email', 'email', true);
    const [phoneLabel, phone] = field('WhatsApp number', 'whatsapp', 'tel', true);
    name.autocomplete = 'name';
    name.maxLength = 100;
    email.autocomplete = 'email';
    email.maxLength = 190;
    phone.autocomplete = 'tel';
    phone.maxLength = 40;
    phone.placeholder = '+1 202 555 0123';
    const channelLabel = element('label', 'kskc-field', 'Reply via');
    const channel = element('select');
    channel.append(new Option('Email', 'email'), new Option('WhatsApp', 'whatsapp'));
    channelLabel.append(channel);
    const updateChannel = () => {
      const whatsapp = channel.value === 'whatsapp';
      emailLabel.hidden = email.disabled = whatsapp;
      phoneLabel.hidden = phone.disabled = !whatsapp;
    };
    channel.onchange = updateChannel;
    updateChannel();
    card.append(element('h3', '', 'Contact details'), nameLabel, channelLabel, emailLabel, phoneLabel);
    contactFields = { name, email, phone, channel };
    contact.replaceChildren(card);
  }

  function contactDetails() {
    showContact();
    const { name, email, phone, channel } = contactFields;
    const address = channel.value === 'email' ? email : phone;
    name.setCustomValidity(name.value.trim() ? '' : 'Enter your name.');
    phone.setCustomValidity(/^\+[1-9][0-9]{6,14}$/.test(phone.value.trim().replace(/[ ().-]/g, '')) ? '' : 'Include + and your country code.');
    if (!name.reportValidity() || !address.reportValidity()) return null;
    return { name: name.value.trim(), [channel.value]: address.value.trim() };
  }

  function resizeComposer() {
    const nearBottom = atLatest();
    message.style.removeProperty('--kskc-message-height');
    if (message.value) {
      const border = message.offsetHeight - message.clientHeight;
      message.style.setProperty('--kskc-message-height', (message.scrollHeight + border) + 'px');
    }
    if (nearBottom) bottom();
  }

  message.addEventListener('input', () => {
    resizeComposer();
    updateControls();
  });
  quick.querySelector('summary').addEventListener('click', () => {
    if (atLatest()) requestAnimationFrame(bottom);
  });
  window.addEventListener('resize', () => {
    if (state.open && !form.hidden && message.value) resizeComposer();
  });
  form.onsubmit = event => {
    event.preventDefault();
    const draft = message.value;
    const image = photo.files[0];
    if (!draft.trim() && !image) return;
    submit(!state.online && !state.conv ? '/offline' : '/send', { text: draft.trim(), ...(image && { image }) }, send, () => {
      if (image && photo.files[0] === image) removePhoto.onclick();
      if (message.value === draft) {
        message.value = '';
        resizeComposer();
      }
      if (state.open && document.activeElement === document.body) message.focus();
      bottom();
    });
  };
  message.addEventListener('keydown', event => {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
      event.preventDefault();
      form.requestSubmit();
    }
  });

  share.onclick = async () => {
    share.disabled = true;
    showNotice();
    try {
      const response = await fetch(config.cart, { credentials: 'same-origin' });
      if (!response.ok) throw new Error();
      const cart = await response.json();
      if (!cart.totals || typeof cart.items_count !== 'number') throw new Error();
      const places = cart.totals.currency_minor_unit ?? 2;
      state.cart = {
        shared: 1, items: cart.items_count,
        total: (Number(cart.totals.total_price) / 10 ** places).toFixed(places) + ' ' + cart.totals.currency_code
      };
      share.textContent = 'Cart added to next message';
    } catch {
      share.disabled = false;
      showNotice('Could not read your cart. Please try again.');
    }
  };

  function delay() {
    return document.hidden ? 60000 : state.quiet < 40 ? 3000 : state.quiet < 120 ? 10000 : 20000;
  }

  function schedule() {
    clearTimeout(state.timer);
    if (state.open && state.conv && !state.sending) state.timer = setTimeout(poll, state.next ? 150 : delay());
  }

  async function fetchMessages() {
    const id = state.conv;
    const params = { after: state.next || state.last };
    if (!state.next) params.version = state.version;
    const response = await api('/messages', null, params);
    if (state.conv !== id || state.sending) return;
    if (response.conv !== id || response.closed) {
      history.replaceChildren();
      state.last = 0;
      state.conv = 0;
      state.next = 0;
      history.append(element('p', 'kskc-ended', 'This conversation has ended. Send a message to start a new one.'));
      bottom();
      return;
    }
    addMessages(response.msgs);
    state.version = response.v;
    state.next = response.next || 0;
    state.quiet = response.msgs?.length ? 0 : state.quiet + delay() / 1000;
  }

  async function poll() {
    if (!state.open || !state.conv || state.sending || state.polling) return;
    state.polling = true;
    try {
      await fetchMessages();
    } catch {
      state.quiet += delay() / 1000;
    } finally {
      state.polling = false;
      schedule();
    }
  }

  async function loadSession() {
    if (state.loading) return;
    state.loading = true;
    status.textContent = 'Connecting…';
    showNotice();
    intro.replaceChildren(element('p', 'kskc-loading', 'Opening chat…'));
    try {
      const data = await api('/session', context());
      state.ready = true;
      state.online = !!data.online;
      state.needsContact = !!data.needs_contact;
      state.hours = data.hours;
      title.textContent = data.alias || title.textContent;
      status.textContent = state.online ? 'Online · Chat with our team' : 'Away · Leave a message';
      status.classList.toggle('kskc-online', state.online);
      intro.replaceChildren();
      if (!data.msgs?.length && data.greeting) {
        intro.append(element('p', 'kskc-greeting', data.greeting));
      }
      adopt(data, true);
      for (const question of data.quick || []) {
        const choice = button('kskc-choice', question.q);
        choice.onclick = () => submit('/send', { quick: question.i }, choice, () => {
          quick.open = false;
          if (state.open) quick.querySelector('summary').focus();
          bottom();
        });
        questions.append(choice);
      }
      const offline = !state.online && !state.conv;
      quick.hidden = offline || !questions.childNodes.length;
      quick.open = !state.conv;
      form.hidden = false;
      share.hidden = !config.cart;
      if (state.needsContact) showContact();
      bottom();
      if (state.conv) reportPage();
      updateControls();
      schedule();
    } catch {
      status.textContent = 'Connection unavailable';
      const retry = button('kskc-primary', 'Try again');
      retry.onclick = loadSession;
      intro.replaceChildren(element('p', 'kskc-greeting', 'We couldn’t connect to chat.'), retry);
      if (state.open && root.contains(document.activeElement)) retry.focus();
    } finally {
      state.loading = false;
    }
  }

  async function reportPage() {
    const page = context().page;
    try {
      if (sessionStorage.getItem('kskc_pg') === page) return;
      const response = await api('/event', context());
      if (response.ok) sessionStorage.setItem('kskc_pg', page);
    } catch {
      // Page context will also be included with the next message.
    }
  }

  function open(focus = true) {
    if (state.open) return;
    state.open = true;
    state.openedAt = Date.now();
    root.hidden = false;
    launcher.setAttribute('aria-expanded', 'true');
    document.cookie = 'kskchat_open=1;path=/;max-age=1800;samesite=lax' + (location.protocol === 'https:' ? ';secure' : '');
    if (focus) closeButton.focus();
    if (state.ready) {
      if (state.conv) poll();
    } else {
      loadSession();
    }
  }

  function close() {
    state.open = false;
    root.hidden = true;
    clearTimeout(state.timer);
    launcher.setAttribute('aria-expanded', 'false');
    document.cookie = 'kskchat_open=;path=/;max-age=0;samesite=lax';
    launcher.focus();
  }

  closeButton.onclick = close;
  root.addEventListener('keydown', event => {
    if (event.key === 'Escape') {
      event.stopPropagation();
      close();
    }
    if (event.key === 'Tab' && root.dataset.layout === 'fullscreen') {
      const controls = [...root.querySelectorAll('button:not(:disabled), input:not(.kskc-hp), textarea, a[href], summary, [tabindex="0"]')]
        .filter(node => node.getClientRects().length);
      const first = controls[0];
      const last = controls.at(-1);
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    }
  });
  function updateLayout() {
    root.dataset.layout = layouts[desktop.matches ? 2 : tablet.matches ? 1 : 0];
    root.setAttribute('aria-modal', String(root.dataset.layout === 'fullscreen'));
  }
  tablet.addEventListener('change', updateLayout);
  desktop.addEventListener('change', updateLayout);
  updateLayout();
  document.addEventListener('visibilitychange', () => {
    if (!state.open) return;
    clearTimeout(state.timer);
    if (document.hidden) schedule();
    else {
      state.quiet = 0;
      poll();
    }
  });
  window.KSKC_open = open;
  window.KSKC_toggle = () => state.open ? close() : open();
})();
