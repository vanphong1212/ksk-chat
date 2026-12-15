/* KSK Chat inbox. WordPress REST handles authorization and WooCommerce data. */
(() => {
  'use strict';
  const config = window.KSKCA;
  const app = document.getElementById('kskca-app');
  if (!config || !app) return;

  const statusNames = { open: 'Open', pending: 'Pending', closed: 'Closed', all: 'All' };
  const statusActions = { open: 'Reopen', pending: 'Mark as pending', closed: 'Close conversation' };
  const state = {
    filter: 'open', rows: [], loaded: false, listRequest: 0, selection: 0, current: 0,
    inboxVersion: -1, inboxSig: '', version: -1, sig: '', last: 0, next: 0, unread: -1,
    busy: false, drafts: new Map(), context: {}, headerKey: '', detailKey: '', threadRequest: 0
  };
  const baseTitle = document.title;
  const dateFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'short', timeStyle: 'short' });

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text != null) node.textContent = text;
    return node;
  }

  function button(text, className = 'kskca-button', type = 'button') {
    const node = el('button', className, text);
    node.type = type;
    return node;
  }

  function href(url, text, className) {
    const node = el('a', className, text);
    node.href = url;
    node.target = '_blank';
    node.rel = 'noopener';
    return node;
  }

  function fmt(value) {
    const date = new Date(value);
    return value && Number.isFinite(date.getTime()) ? dateFormat.format(date) : '';
  }

  async function api(path, body, params = {}) {
    const url = new URL(config.rest, location.href);
    if (url.searchParams.has('rest_route')) {
      url.searchParams.set('rest_route', url.searchParams.get('rest_route').replace(/\/$/, '') + path);
    } else {
      url.pathname = url.pathname.replace(/\/$/, '') + path;
    }
    Object.entries(params).forEach(([key, value]) => url.searchParams.set(key, value));
    const headers = { 'X-WP-Nonce': config.nonce, Accept: 'application/json' };
    const multipart = body instanceof FormData;
    if (body && !multipart) headers['Content-Type'] = 'application/json';
    const response = await fetch(url, {
      method: body ? 'POST' : 'GET', credentials: 'same-origin', headers,
      body: multipart ? body : body ? JSON.stringify(body) : undefined
    });
    const result = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(result.message || 'Unable to connect. Please try again.');
    return result;
  }

  function report(text = '') { notice.textContent = text; }

  const top = el('div', 'kskca-top');
  const availability = el('span', 'kskca-pill ' + (config.online ? 'is-online' : 'is-away'), config.online ? 'Within support hours' : 'Outside support hours');
  availability.title = config.hours;
  const mode = { on: 'Widget enabled', hidden: 'Widget hidden', off: 'Widget disabled' }[config.mode];
  const unreadLabel = el('span', 'kskca-unread-total');
  unreadLabel.setAttribute('role', 'status');
  top.append(availability, el('span', 'kskca-muted', mode), unreadLabel);
  if (window.Notification && Notification.permission === 'default') {
    const notifications = button('Enable notifications');
    notifications.onclick = async () => {
      try {
        await Notification.requestPermission();
        if (Notification.permission !== 'default') notifications.remove();
      } catch { report('Your browser blocked notifications.'); }
    };
    top.append(notifications);
  }

  const notice = el('p', 'kskca-notice');
  notice.setAttribute('role', 'alert');
  const grid = el('div', 'kskca-grid');
  const left = el('section', 'kskca-pane kskca-left');
  left.setAttribute('aria-label', 'Conversation list');
  const listTitle = el('div', 'kskca-list-title');
  const reload = button('Refresh');
  reload.onclick = () => { report(); loadList(); };
  listTitle.append(el('h2', '', 'Conversations'), reload);
  const search = el('input', 'kskca-search');
  search.type = 'search';
  search.placeholder = 'Filter by name, email, or ID';
  search.setAttribute('aria-label', search.placeholder);
  search.oninput = renderList;
  const filters = el('div', 'kskca-filters');
  filters.setAttribute('aria-label', 'Conversation status');
  const list = el('ul', 'kskca-list');
  for (const [id, label] of Object.entries(statusNames)) {
    const filter = button(label, 'kskca-filter');
    filter.setAttribute('aria-pressed', String(id === state.filter));
    filter.onclick = () => {
      if (id === state.filter) return;
      state.filter = id;
      state.loaded = false;
      state.rows = [];
      for (const child of filters.children) child.setAttribute('aria-pressed', String(child === filter));
      renderList();
      loadList();
    };
    filters.append(filter);
  }
  left.append(listTitle, search, filters, list);

  const middle = el('section', 'kskca-pane kskca-middle');
  middle.setAttribute('aria-label', 'Selected conversation');
  const header = el('header', 'kskca-thread-head');
  const back = button('← Conversations', 'kskca-button kskca-back');
  back.onclick = () => {
    grid.classList.remove('has-selection');
    const current = list.querySelector('[aria-current="true"]');
    (current || search).focus();
  };
  const heading = el('div', 'kskca-thread-title');
  const actions = el('div', 'kskca-actions');
  header.append(back, heading, actions);
  const thread = el('div', 'kskca-thread');
  thread.setAttribute('role', 'log');
  thread.setAttribute('aria-label', 'Messages');
  thread.tabIndex = 0;

  const form = el('form', 'kskca-form');
  form.hidden = true;
  const reply = el('textarea');
  reply.rows = 3;
  reply.maxLength = 2000;
  reply.placeholder = 'Write a reply…';
  reply.setAttribute('aria-label', 'Reply text');
  let selectedPhoto = null;
  const photo = el('input');
  photo.type = 'file';
  photo.accept = 'image/jpeg,image/png,image/webp';
  photo.hidden = true;
  const attach = button('', 'kskca-button kskca-attach');
  const clip = el('span', 'kskca-paperclip');
  clip.setAttribute('aria-hidden', 'true');
  attach.append(clip);
  attach.onclick = () => photo.click();
  photo.onchange = () => {
    const file = photo.files[0];
    photo.value = '';
    if (!file) return;
    if (file.size > 5 * 1024 * 1024) {
      report('Choose an image up to 5 MB.');
      return;
    }
    selectedPhoto = file;
    report();
    updateComposer();
  };
  const photoStatus = el('span', 'kskca-photo-name');
  photoStatus.setAttribute('role', 'status');
  const removePhoto = button('Remove photo');
  removePhoto.onclick = () => { selectedPhoto = null; updateComposer(); };
  const attachment = el('div', 'kskca-photo-selection');
  attachment.hidden = true;
  attachment.append(photoStatus, removePhoto);
  const composer = el('div', 'kskca-composer');
  composer.append(attach, reply);
  const tools = el('div', 'kskca-tools');
  const productSearch = el('input');
  productSearch.type = 'search';
  productSearch.placeholder = 'Find a product';
  productSearch.setAttribute('aria-label', 'Find a product');
  const results = el('div', 'kskca-results');
  const coupon = el('select');
  coupon.setAttribute('aria-label', 'Coupon code');
  coupon.add(new Option('Coupon code', ''));
  const send = button('Send message', 'kskca-button kskca-primary', 'submit');
  tools.append(productSearch, coupon, send);
  form.append(photo, attachment, composer, results, tools);
  middle.append(header, thread, form);

  const right = el('aside', 'kskca-pane kskca-details');
  right.setAttribute('aria-label', 'Visitor details');
  grid.append(left, middle, right);
  app.replaceChildren(top, notice, grid);
  thread.append(el('p', 'kskca-empty', 'Select a conversation to read messages and reply.'));
  right.append(el('h2', '', 'Visitor details'), el('p', 'kskca-muted', 'Select a conversation to see visitor details.'));

  function renderList() {
    const focusedId = list.contains(document.activeElement) ? document.activeElement.dataset.id : '';
    const query = search.value.trim().toLocaleLowerCase();
    const rows = state.rows.filter(row => [row.name, row.email, '#' + row.id].some(value => String(value || '').toLocaleLowerCase().includes(query)));
    list.replaceChildren();
    if (!rows.length) {
      list.append(el('li', 'kskca-empty', !state.loaded ? 'Loading conversations…' : query ? 'No matching conversations.' : 'No conversations in this view.'));
      if (focusedId) search.focus();
      return;
    }
    for (const row of rows) {
      const item = el('li');
      const control = button('', 'kskca-item');
      control.dataset.id = row.id;
      if (row.id === state.current) control.setAttribute('aria-current', 'true');
      const name = el('span', 'kskca-item-name');
      name.append(el('strong', '', row.name || row.email || 'Visitor #' + row.id));
      if (row.unread) {
        const count = el('span', 'kskca-count', String(row.unread));
        count.setAttribute('aria-label', row.unread + ' unread messages');
        name.append(count);
      }
      const preview = (row.last_from === 'agent' ? 'You: ' : '') + (row.last || 'Product or coupon');
      const channel = row.channel === 'offline_form' ? 'Email · ' : '';
      control.append(name, el('span', 'kskca-preview', preview), el('small', 'kskca-muted', channel + fmt(row.last_at)));
      control.onclick = () => openConversation(row.id);
      item.append(control);
      list.append(item);
      if (focusedId === control.dataset.id) control.focus({ preventScroll: true });
    }
  }

  function alertNew(count) {
    try {
      const Audio = window.AudioContext || window.webkitAudioContext;
      const audio = new Audio();
      const tone = audio.createOscillator();
      const volume = audio.createGain();
      tone.frequency.value = 880;
      volume.gain.value = 0.05;
      tone.connect(volume).connect(audio.destination);
      tone.onended = () => audio.close().catch(() => {});
      tone.start();
      tone.stop(audio.currentTime + 0.15);
      if (audio.state === 'suspended') audio.close().catch(() => {});
    } catch { /* Audio may require prior interaction. */ }
    if (document.hidden && window.Notification && Notification.permission === 'granted') {
      try { new Notification('KSK Chat', { body: count + ' new visitor messages' }); } catch { /* Browser restriction. */ }
    }
  }

  async function loadList() {
    const request = ++state.listRequest;
    try {
      const data = await api('/agent/convs', null, { status: state.filter });
      if (request !== state.listRequest) return;
      state.inboxSig = data.sig;
      state.inboxVersion = data.v;
      state.rows = data.convs;
      state.loaded = true;
      renderList();
      if (state.unread >= 0 && data.unread > state.unread) alertNew(data.unread - state.unread);
      state.unread = data.unread;
      unreadLabel.textContent = data.unread ? data.unread + ' unread messages' : '';
      document.title = (data.unread ? '(' + data.unread + ') ' : '') + baseTitle;
    } catch (error) {
      if (request !== state.listRequest) return;
      if (!state.loaded) list.replaceChildren(el('li', 'kskca-empty', 'Could not load conversations.'));
      report(error.message);
    }
  }

  function renderMessages(messages) {
    const nearBottom = thread.scrollHeight - thread.clientHeight - thread.scrollTop < 72;
    for (const msg of messages) {
      if (msg.id <= state.last) continue;
      state.last = msg.id;
      const kind = { visitor: 'visitor', agent: 'agent', bot: 'agent', system: 'event', event: 'event' }[msg.from] || 'event';
      const author = { visitor: 'Visitor', agent: msg.name || 'Agent', bot: 'Quick reply', system: 'System', event: 'Event' }[msg.from];
      const bubble = el('article', 'kskca-message kskca-' + kind);
      bubble.append(el('div', 'kskca-meta', author + ' · ' + fmt(msg.at)));
      if (msg.text) bubble.append(el('div', 'kskca-message-text', msg.text));
      if (msg.image) {
        const url = new URL(msg.image, location.href);
        url.searchParams.set('_wpnonce', config.nonce);
        const preview = href(url.href, '', 'kskca-attachment');
        const image = el('img');
        image.alt = 'Photo attachment';
        image.loading = 'lazy';
        image.src = url.href;
        image.style.maxWidth = 'min(100%, 320px)';
        image.style.maxHeight = '240px';
        preview.append(image);
        bubble.append(preview);
      }
      if (msg.card) bubble.append(href(msg.card.url, msg.card.name + ' · ' + msg.card.price, 'kskca-attachment'));
      if (msg.coupon) bubble.append(el('span', 'kskca-attachment', 'Code ' + msg.coupon.code));
      if (msg.ctx?.page) {
        state.context.page = msg.ctx.page;
        state.context.product = msg.ctx.product || null;
      }
      if (msg.ctx?.cart) {
        state.context.cart = msg.ctx.cart;
      }
      thread.append(bubble);
    }
    if (nearBottom) thread.scrollTop = thread.scrollHeight;
  }

  function addDetail(dl, label, value) {
    const detail = el('dd');
    detail.append(value || '—');
    dl.append(el('dt', '', label), detail);
  }

  function emailReply(row) {
    const email = el('a', 'kskca-button kskca-email', 'Reply by email');
    email.href = 'mailto:' + encodeURIComponent(row.email).replace('%40', '@') + '?subject=' + encodeURIComponent('Re: Support #' + row.id);
    return email;
  }

  function renderDetails(data) {
    const row = data.conv;
    const details = el('dl');
    addDetail(details, 'Name', row.name);
    addDetail(details, 'Email', row.email);
    if (/^\+[1-9][0-9]{6,14}$/.test(row.whatsapp || '')) {
      addDetail(details, 'WhatsApp', href('https://wa.me/' + row.whatsapp.slice(1), row.whatsapp, 'kskca-detail-link'));
    }
    addDetail(details, 'Started', fmt(row.created));
    const page = state.context.page || row.first_url;
    if (page) addDetail(details, 'Last page visited', href(page, page.replace(/^https?:\/\/[^/]+/i, '') || '/', 'kskca-detail-link'));
    const product = state.context.product;
    if (product) addDetail(details, 'Product viewed', href(product.url, product.name, 'kskca-detail-link'));
    const cart = state.context.cart;
    if (cart) addDetail(details, 'Shared cart', cart.items + ' items · ' + cart.total);
    right.replaceChildren(el('h2', '', 'Visitor details'), details);
    if (row.email) right.append(emailReply(row));
    right.append(el('h3', '', 'Recent orders'));
    for (const order of data.orders) {
      const link = href(order.url, '#' + order.number + ' · ' + order.status, 'kskca-order');
      link.append(el('small', 'kskca-muted', order.total + ' · ' + order.date));
      right.append(link);
    }
    if (!data.orders.length) right.append(el('p', 'kskca-muted', 'No orders found.'));
  }

  function renderHeader(data) {
    const row = data.conv;
    heading.replaceChildren(el('h2', '', row.name || row.email || 'Visitor #' + row.id));
    heading.append(el('span', 'kskca-muted', '#' + row.id + ' · ' + statusNames[row.status] + (row.channel === 'offline_form' ? ' · Offline message' : '')));
    actions.replaceChildren();
    if (row.email && row.channel === 'offline_form') actions.append(emailReply(row));
    for (const [id, label] of Object.entries(statusActions)) {
      if (id === row.status) continue;
      const action = button(label);
      action.onclick = () => changeStatus(id);
      actions.append(action);
    }
  }

  async function readConversation(selection, id, initial = false) {
    const request = ++state.threadRequest;
    const data = await api('/agent/conv/' + id, null, initial ? {} : { after: state.next || state.last });
    if (selection !== state.selection || request !== state.threadRequest) return;
    if (initial) thread.replaceChildren();
    state.sig = data.sig;
    state.version = data.v;
    state.next = data.next || 0;
    renderMessages(data.msgs);
    const headerKey = JSON.stringify(data.conv);
    const detailKey = JSON.stringify([data.conv, data.orders, state.context]);
    if (headerKey !== state.headerKey) {
      state.headerKey = headerKey;
      renderHeader(data);
    }
    if (detailKey !== state.detailKey) {
      state.detailKey = detailKey;
      renderDetails(data);
    }
    if (initial) form.hidden = false;
    if (state.next) await readConversation(selection, id);
  }

  function saveDraft() {
    if (!state.current || form.hidden) return;
    state.drafts.set(state.current, { text: reply.value, coupon: coupon.value, product: picked, photo: selectedPhoto });
  }

  function restoreDraft(id) {
    const draft = state.drafts.get(id);
    reply.value = draft?.text || '';
    coupon.value = draft?.coupon || '';
    picked = draft?.product || null;
    selectedPhoto = draft?.photo || null;
    productSearch.value = '';
    showPicked();
    updateComposer();
  }

  async function openConversation(id) {
    if (state.busy) return;
    if (id === state.current && !form.hidden) {
      grid.classList.add('has-selection');
      thread.focus();
      return;
    }
    saveDraft();
    const selection = ++state.selection;
    state.current = id;
    state.sig = '';
    state.last = state.next = 0;
    state.context = {};
    state.headerKey = state.detailKey = '';
    form.hidden = true;
    clearTimeout(productTimer);
    restoreDraft(id);
    grid.classList.add('has-selection');
    renderList();
    heading.replaceChildren();
    actions.replaceChildren();
    right.replaceChildren(el('h2', '', 'Visitor details'));
    thread.replaceChildren(el('p', 'kskca-empty', 'Loading messages…'));
    thread.focus();
    report();
    try {
      await readConversation(selection, id, true);
      if (selection === state.selection) loadList();
    } catch (error) {
      if (selection !== state.selection) return;
      if (form.hidden) {
        const retry = button('Retry');
        retry.onclick = () => openConversation(id);
        thread.replaceChildren(el('p', 'kskca-empty', 'Could not load this conversation.'), retry);
      }
      report(error.message);
    }
  }

  async function changeStatus(status) {
    if (state.busy) return;
    state.busy = true;
    updateComposer();
    report();
    try {
      await api('/agent/conv/' + state.current + '/status', { status });
      await refreshConversation();
      loadList();
    } catch (error) { report(error.message); }
    finally { state.busy = false; updateComposer(); }
  }

  let picked = null;
  let productTimer = 0;
  function showPicked() {
    results.replaceChildren();
    if (!picked) return;
    const remove = button('Remove product');
    remove.onclick = () => { picked = null; showPicked(); updateComposer(); productSearch.focus(); };
    results.append(el('span', '', picked.name), remove);
  }

  productSearch.oninput = () => {
    clearTimeout(productTimer);
    const searchText = productSearch.value.trim();
    const selection = state.selection;
    if (searchText.length < 2) { showPicked(); return; }
    productTimer = setTimeout(async () => {
      try {
        const products = await api('/agent/products', null, { search: searchText });
        if (selection !== state.selection || searchText !== productSearch.value.trim()) return;
        showPicked();
        if (!products.length) results.append(el('span', 'kskca-muted', 'No matching products.'));
        for (const product of products) {
          const choose = button(product.name + ' · ' + product.price);
          choose.onclick = () => {
            picked = product;
            productSearch.value = '';
            showPicked();
            updateComposer();
            productSearch.focus();
          };
          results.append(choose);
        }
      } catch (error) { if (selection === state.selection) report(error.message); }
    }, 250);
  };

  function updateComposer() {
    send.disabled = state.busy || !(reply.value.trim() || picked || coupon.value || selectedPhoto);
    attach.disabled = removePhoto.disabled = state.busy;
    const label = selectedPhoto ? 'Change photo' : 'Attach photo';
    attach.setAttribute('aria-label', label);
    attach.title = label;
    attachment.hidden = !selectedPhoto;
    photoStatus.textContent = selectedPhoto?.name || '';
    send.setAttribute('aria-busy', String(state.busy));
  }
  reply.oninput = coupon.onchange = updateComposer;
  reply.onkeydown = event => {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
      event.preventDefault();
      form.requestSubmit();
    }
  };
  form.onsubmit = async event => {
    event.preventDefault();
    if (!state.current || send.disabled) return;
    const draft = reply.value;
    const product = picked;
    const code = coupon.value;
    state.busy = true;
    updateComposer();
    report();
    try {
      const fields = { text: draft.trim(), product_id: product?.id || 0, coupon: code };
      let body = fields;
      if (selectedPhoto) {
        body = new FormData();
        for (const [key, value] of Object.entries(fields)) body.set(key, value);
        body.set('image', selectedPhoto);
      }
      await api('/agent/conv/' + state.current + '/send', body);
      selectedPhoto = null;
      if (reply.value === draft) reply.value = '';
      if (coupon.value === code) coupon.value = '';
      if (picked === product) { picked = null; showPicked(); }
      saveDraft();
      await refreshConversation();
      loadList();
    } catch (error) { report(error.message); }
    finally { state.busy = false; updateComposer(); }
  };

  async function changed(id, sig, version) {
    const url = new URL(config.poll, location.href);
    url.search = new URLSearchParams({ c: id, s: sig, v: version });
    const response = await fetch(url, { cache: 'no-store', credentials: 'omit' });
    return response.status !== 204;
  }

  async function refreshConversation() {
    await readConversation(state.selection, state.current);
  }

  async function poll() {
    try {
      const selection = state.selection;
      const id = state.current;
      if (id && state.sig && !state.busy &&
          (state.next || await changed(id, state.sig, state.version)) && selection === state.selection && !state.busy) {
        await refreshConversation();
      }
      if (!state.inboxSig || await changed(0, state.inboxSig, state.inboxVersion)) await loadList();
    } catch { /* The next poll retries transient failures. */ }
    finally { setTimeout(poll, document.hidden ? 15000 : 4000); }
  }

  api('/agent/coupons').then(coupons => {
    for (const item of coupons) coupon.add(new Option(item.code + (item.expires ? ' · ' + item.expires : ''), item.code));
  }).catch(error => report(error.message));
  renderList();
  loadList();
  if (Number(config.open)) openConversation(Number(config.open));
  setTimeout(poll, 4000);
})();
