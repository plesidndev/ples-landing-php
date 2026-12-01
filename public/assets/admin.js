// /configuration editor. Builds the form from the block schema the server embeds,
// autosaves the draft, and reloads the preview iframe after each save.
//
// All DOM is built with createElement/textContent — never innerHTML — so nothing an
// artist types can become markup here. The server re-validates everything anyway.
(() => {
  'use strict';

  const config = JSON.parse(document.getElementById('admin-config').textContent);
  let csrf = config.csrf;

  const state = { site: null, revision: null, errors: {}, warnings: {}, unpublished: false, history: [], publishedAt: null };
  const openBlocks = new Set();
  let saveTimer = null;
  let saving = null;
  let saveQueued = false;
  let blocked = false; // conflict or expired session: stop saving until reload
  let uploads = 0;

  // ---- Small helpers ------------------------------------------------------------

  const $ = (selector, root = document) => root.querySelector(selector);

  function h(tag, attrs = {}, ...children) {
    const el = document.createElement(tag);
    for (const [key, value] of Object.entries(attrs)) {
      if (value === null || value === undefined || value === false) continue;
      if (key === 'class') el.className = value;
      else if (key === 'text') el.textContent = value;
      else if (key.startsWith('on')) el.addEventListener(key.slice(2), value);
      else if (key === 'value') el.value = value;
      else if (key === 'checked') el.checked = value;
      else el.setAttribute(key, value === true ? '' : value);
    }
    for (const child of children.flat()) {
      if (child !== null && child !== undefined && child !== false) {
        el.append(child instanceof Node ? child : document.createTextNode(String(child)));
      }
    }
    return el;
  }

  const getPath = (path) => path.split('.').reduce((obj, key) => (obj == null ? undefined : obj[key]), state.site);

  function setPath(path, value) {
    const keys = path.split('.');
    const last = keys.pop();
    let obj = state.site;
    for (const key of keys) {
      if (obj[key] === undefined || obj[key] === null || typeof obj[key] !== 'object') obj[key] = {};
      obj = obj[key];
    }
    obj[last] = value;
  }

  const randomId = () => Array.from(crypto.getRandomValues(new Uint8Array(4)), (b) => b.toString(16).padStart(2, '0')).join('');
  const fieldId = (path) => 'f-' + path.replace(/[^a-z0-9]+/gi, '-');

  async function api(method, url, body, isForm = false) {
    const response = await fetch(url, {
      method,
      credentials: 'same-origin',
      headers: { 'X-CSRF-Token': csrf, ...(body && !isForm ? { 'Content-Type': 'application/json' } : {}) },
      body: body ? (isForm ? body : JSON.stringify(body)) : undefined,
    });
    let data = {};
    try { data = await response.json(); } catch { /* non-JSON error page */ }
    if (!response.ok) {
      const error = new Error(data.error || 'Terjadi kesalahan, coba lagi.');
      error.status = response.status;
      error.data = data;
      throw error;
    }
    return data;
  }

  function banner(message, { tone = 'error', action = null } = {}) {
    const el = $('[data-banner]');
    el.replaceChildren();
    if (!message) { el.hidden = true; return; }
    el.dataset.tone = tone;
    el.append(message);
    if (action) el.append(' ', h('button', { type: 'button', class: 'btn btn-small', text: action.label, onclick: action.run }));
    el.hidden = false;
  }

  function handleFatal(error) {
    if (error.status === 401 || error.status === 403 || error.status === 409) {
      blocked = true;
      banner(error.message, { action: { label: 'Muat ulang', run: () => location.reload() } });
      return true;
    }
    return false;
  }

  // ---- Saving ---------------------------------------------------------------------

  function scheduleSave(delay = 700) {
    if (blocked) return;
    clearTimeout(saveTimer);
    saveTimer = setTimeout(save, delay);
    updateStatus('pending');
  }

  async function save() {
    clearTimeout(saveTimer);
    saveTimer = null;
    if (blocked) return;
    if (saving) { saveQueued = true; return saving; }

    updateStatus('saving');
    saving = (async () => {
      try {
        const result = await api('POST', '/configuration/api/draft', { site: state.site, revision: state.revision });
        state.revision = result.revision;
        state.errors = result.errors;
        state.warnings = result.warnings;
        state.unpublished = result.unpublished;
        renderMessages();
        updateStatus();
        reloadPreview();
      } catch (error) {
        if (!handleFatal(error)) {
          updateStatus('failed');
          saveTimer = setTimeout(save, 5000);
        }
      } finally {
        saving = null;
      }
    })();
    await saving;
    if (saveQueued) { saveQueued = false; await save(); }
  }

  async function flush() {
    if (saveTimer) await save();
    if (saving) await saving;
  }

  function updateStatus(phase) {
    const errorCount = Object.keys(state.errors).length;
    const el = $('[data-save-status]');
    const text = {
      pending: 'Ada perubahan…',
      saving: 'Menyimpan…',
      failed: 'Gagal menyimpan, mencoba lagi…',
    }[phase] ?? (errorCount
      ? `Tersimpan · ${errorCount} isian perlu diperbaiki`
      : state.unpublished ? 'Tersimpan · belum dipublish' : (state.publishedAt ? 'Semua perubahan sudah live' : 'Tersimpan · belum pernah dipublish'));
    el.textContent = text;
    el.dataset.tone = phase === 'failed' || (!phase && errorCount) ? 'error' : '';

    const publish = $('[data-publish]');
    publish.disabled = Boolean(phase) || uploads > 0 || blocked || !state.unpublished;
    publish.title = errorCount ? 'Perbaiki isian yang ditandai dulu' : '';
  }

  window.addEventListener('beforeunload', (event) => {
    if (saveTimer || saving || uploads) event.preventDefault();
  });

  // ---- Preview --------------------------------------------------------------------

  const iframe = $('[data-preview]');
  const stage = $('[data-preview-stage]');

  let previewStale = false;

  // A hidden preview (the Edit tab on a phone) is only marked stale and reloaded when
  // shown, so typing on mobile does not re-render the page after every save.
  function reloadPreview() {
    if (stage.clientWidth === 0) { previewStale = true; return; }
    previewStale = false;
    let scrollY = 0;
    try { scrollY = iframe.contentWindow.scrollY; } catch { /* not loaded yet */ }
    iframe.addEventListener('load', () => { try { iframe.contentWindow.scrollTo(0, scrollY); } catch { /* ignore */ } }, { once: true });
    iframe.src = '/configuration/preview?t=' + Date.now();
  }

  function fitPreview() {
    if (stage.clientWidth === 0) return; // hidden behind the Edit tab on mobile
    const desktop = stage.dataset.device === 'desktop';
    const width = desktop ? 1440 : 402;
    const scale = Math.min(1, stage.clientWidth / width);
    iframe.style.width = width + 'px';
    iframe.style.height = (desktop ? 900 : Math.max(stage.clientHeight / scale, 600)) + 'px';
    iframe.style.transform = `scale(${scale})`;
    stage.style.setProperty('--preview-height', (desktop ? 900 * scale : stage.clientHeight) + 'px');
  }

  document.querySelectorAll('[data-device]').forEach((button) => button.addEventListener('click', () => {
    stage.dataset.device = button.dataset.device;
    document.querySelectorAll('[data-device]').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
    fitPreview();
  }));
  stage.dataset.device = 'mobile';
  new ResizeObserver(fitPreview).observe(stage);

  document.querySelectorAll('[data-view-tab]').forEach((button) => button.addEventListener('click', () => {
    document.body.dataset.view = button.dataset.viewTab;
    document.querySelectorAll('[data-view-tab]').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
    fitPreview();
    if (previewStale) reloadPreview();
  }));

  // ---- Fields ---------------------------------------------------------------------

  function wrap(def, path, control, { counter = null } = {}) {
    const id = fieldId(path);
    return h('div', { class: 'field', 'data-field': path },
      h('label', { for: id, class: 'field-label' }, def.label, def.required ? h('span', { class: 'required', 'aria-hidden': 'true', text: ' *' }) : null),
      control,
      counter,
      def.help ? h('p', { class: 'field-help', id: id + '-help', text: def.help }) : null,
      h('p', { class: 'field-error', 'data-error-for': path, id: id + '-error' }),
    );
  }

  function textField(def, path) {
    const multiline = def.type === 'textarea';
    const value = getPath(path) ?? '';
    const max = def.max ?? 200;
    const counter = h('span', { class: 'counter', text: `${value.length}/${max}` });
    const input = h(multiline ? 'textarea' : 'input', {
      id: fieldId(path), value, maxlength: max, rows: multiline ? (max > 200 ? 6 : 3) : null, type: multiline ? null : 'text',
      'aria-describedby': `${fieldId(path)}-error${def.help ? ' ' + fieldId(path) + '-help' : ''}`,
      oninput: (event) => {
        setPath(path, event.target.value);
        counter.textContent = `${event.target.value.length}/${max}`;
        refreshSummaries();
        scheduleSave();
      },
    });
    return wrap(def, path, input, { counter });
  }

  function urlField(def, path) {
    let value = getPath(path) ?? '';
    // Stored YouTube values are bare ids; show them as links the artist recognises.
    if (def.type === 'youtube' && /^[A-Za-z0-9_-]{11}$/.test(value)) value = 'https://youtu.be/' + value;
    const input = h('input', {
      id: fieldId(path), type: 'url', inputmode: 'url', value, autocomplete: 'off', spellcheck: 'false',
      placeholder: def.type === 'youtube' ? 'https://youtu.be/…' : 'https://…',
      'aria-describedby': fieldId(path) + '-error',
      oninput: (event) => { setPath(path, event.target.value.trim()); scheduleSave(); },
    });
    return wrap(def, path, input);
  }

  function selectField(def, path) {
    const options = def.options === 'themes'
      ? Object.fromEntries(Object.entries(config.themes).map(([key, theme]) => [key, theme.label]))
      : def.options;
    const select = h('select', {
      id: fieldId(path),
      onchange: (event) => {
        setPath(path, event.target.value);
        if (def.options === 'themes') renderSections(); // colour default follows the preset
        scheduleSave(200);
      },
    }, Object.entries(options).map(([key, label]) => h('option', { value: key, text: label })));
    select.value = getPath(path) ?? def.default;
    return wrap(def, path, select);
  }

  function colorField(def, path) {
    const value = getPath(path) ?? '';
    const fallback = config.themes[state.site.theme.preset]?.background ?? '#000000';
    const text = h('input', { id: fieldId(path), type: 'text', value, placeholder: fallback, maxlength: 7, spellcheck: 'false', 'aria-describedby': fieldId(path) + '-error' });
    const picker = h('input', { type: 'color', value: value || fallback, 'aria-label': def.label + ' (pemilih warna)' });
    const commit = (next) => { setPath(path, next); scheduleSave(); };
    text.addEventListener('input', () => {
      commit(text.value.trim());
      if (/^#[0-9a-f]{6}$/i.test(text.value.trim())) picker.value = text.value.trim();
    });
    picker.addEventListener('input', () => { text.value = picker.value; commit(picker.value); });
    const reset = h('button', { type: 'button', class: 'btn btn-small', text: 'Bawaan', onclick: () => { text.value = ''; picker.value = fallback; commit(''); } });
    return wrap(def, path, h('div', { class: 'color-row' }, picker, text, reset));
  }

  function dateField(def, path) {
    const input = h('input', {
      id: fieldId(path), type: 'date', value: getPath(path) ?? '', 'aria-describedby': fieldId(path) + '-error',
      onchange: (event) => { setPath(path, event.target.value); scheduleSave(200); },
    });
    return wrap(def, path, input);
  }

  async function uploadFile(file) {
    if (file.size > config.maxUpload) {
      throw new Error(`File terlalu besar. Maksimal ${Math.floor(config.maxUpload / 1048576)} MB.`);
    }
    const form = new FormData();
    form.append('file', file);
    uploads++;
    updateStatus();
    try {
      return await api('POST', '/configuration/api/upload', form, true);
    } finally {
      uploads--;
      updateStatus();
    }
  }

  function imageField(def, path) {
    const value = getPath(path) ?? '';
    const id = fieldId(path);
    const error = () => document.querySelector(`[data-error-for="${CSS.escape(path)}"]`);
    const input = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', class: 'visually-hidden', id, tabindex: '-1' });
    const button = h('button', { type: 'button', class: 'btn', text: value ? 'Ganti gambar' : 'Upload gambar', onclick: () => input.click(), 'aria-describedby': id + '-error' });
    input.addEventListener('change', async () => {
      const file = input.files[0];
      if (!file) return;
      button.disabled = true;
      button.textContent = 'Mengupload…';
      error().textContent = '';
      try {
        const result = await uploadFile(file);
        setPath(path, result.src);
        rerenderField(path, def);
        scheduleSave(0);
      } catch (e) {
        if (!handleFatal(e)) error().textContent = e.message;
        button.disabled = false;
        button.textContent = value ? 'Ganti gambar' : 'Upload gambar';
      }
    });
    const remove = value ? h('button', { type: 'button', class: 'btn btn-small btn-ghost', text: 'Hapus', onclick: () => { setPath(path, ''); rerenderField(path, def); scheduleSave(0); } }) : null;
    const thumb = value ? h('img', { src: value, alt: '', class: 'thumb', loading: 'lazy' }) : h('div', { class: 'thumb thumb-empty', 'aria-hidden': 'true' });
    return wrap(def, path, h('div', { class: 'image-row' }, thumb, h('div', { class: 'image-actions' }, button, remove, input)));
  }

  function platformsField(def, path) {
    const value = getPath(path) ?? {};
    const rows = Object.entries(config.brands).map(([id, brand]) => {
      const link = value[id] ?? { href: '', active: false };
      const rowPath = `${path}.${id}`;
      const urlId = fieldId(rowPath + '.href');
      return h('div', { class: 'platform', 'data-field': rowPath + '.href' },
        h('label', { class: 'platform-toggle' },
          h('input', { type: 'checkbox', checked: Boolean(link.active), onchange: (e) => { setPath(rowPath + '.active', e.target.checked); scheduleSave(200); } }),
          h('span', { text: brand.name })),
        h('input', {
          id: urlId, type: 'url', inputmode: 'url', value: link.href ?? '', placeholder: `Link ${brand.name}`, autocomplete: 'off', spellcheck: 'false',
          'aria-label': `Link ${brand.name}`, 'aria-describedby': urlId + '-error',
          oninput: (e) => {
            setPath(rowPath + '.href', e.target.value.trim());
            // Pasting a link is the clearest sign the artist wants the button shown.
            const box = e.target.parentElement.querySelector('input[type=checkbox]');
            if (e.target.value.trim() && !box.checked) { box.checked = true; setPath(rowPath + '.active', true); }
            scheduleSave();
          },
        }),
        h('p', { class: 'field-error', 'data-error-for': rowPath + '.href', id: urlId + '-error' }));
    });
    return h('fieldset', { class: 'field', 'data-field': path },
      h('legend', { class: 'field-label', text: def.label }),
      h('p', { class: 'field-help', text: 'Centang platform yang mau ditampilkan, lalu tempel link-nya.' }),
      rows,
      h('p', { class: 'field-error', 'data-error-for': path }));
  }

  function listField(def, path) {
    const items = getPath(path) ?? [];
    const max = def.max ?? 10;
    const error = h('p', { class: 'field-error', 'data-error-for': path });
    const picker = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', multiple: true, class: 'visually-hidden', tabindex: '-1' });
    const add = h('button', { type: 'button', class: 'btn', text: `Tambah foto (${items.length}/${max})`, disabled: items.length >= max, onclick: () => picker.click() });

    picker.addEventListener('change', async () => {
      const files = Array.from(picker.files).slice(0, max - items.length);
      add.disabled = true;
      for (const [i, file] of files.entries()) {
        add.textContent = `Mengupload ${i + 1}/${files.length}…`;
        try {
          const result = await uploadFile(file);
          const fresh = getPath(path) ?? [];
          fresh.push({ image: result.src, alt: '' });
          setPath(path, fresh);
        } catch (e) {
          if (handleFatal(e)) return;
          error.textContent = `${file.name}: ${e.message}`;
        }
      }
      rerenderField(path, def);
      scheduleSave(0);
    });

    const move = (from, to) => {
      const list = getPath(path);
      list.splice(to, 0, list.splice(from, 1)[0]);
      rerenderField(path, def);
      scheduleSave(200);
    };

    const rows = items.map((item, index) => {
      const itemPath = `${path}.${index}`;
      return h('li', { class: 'list-item' },
        item.image ? h('img', { src: item.image, alt: '', class: 'thumb', loading: 'lazy' }) : h('div', { class: 'thumb thumb-empty' }),
        h('div', { class: 'list-item-fields' },
          Object.entries(def.fields).filter(([, f]) => f.type !== 'image').map(([name, f]) => fieldFor(f, `${itemPath}.${name}`)),
          h('p', { class: 'field-error', 'data-error-for': `${itemPath}.image` })),
        h('div', { class: 'list-item-actions' },
          h('button', { type: 'button', class: 'icon-btn', 'aria-label': 'Geser ke atas', text: '↑', disabled: index === 0, onclick: () => move(index, index - 1) }),
          h('button', { type: 'button', class: 'icon-btn', 'aria-label': 'Geser ke bawah', text: '↓', disabled: index === items.length - 1, onclick: () => move(index, index + 1) }),
          h('button', { type: 'button', class: 'icon-btn', 'aria-label': 'Hapus foto', text: '✕', onclick: () => { getPath(path).splice(index, 1); rerenderField(path, def); scheduleSave(0); } })));
    });

    return h('div', { class: 'field', 'data-field': path },
      h('p', { class: 'field-label', text: def.label }),
      h('ol', { class: 'list' }, rows),
      h('div', { class: 'image-actions' }, add, picker),
      error);
  }

  // Mixed, ordered elements (the "Kartu bebas" block). Each element is a small form of
  // its own type; the order here is the order on the page.
  function elementsField(def, path) {
    const items = getPath(path) ?? [];
    const max = def.max ?? 10;
    const change = (mutate) => {
      const list = getPath(path) ?? [];
      mutate(list);
      setPath(path, list);
      rerenderField(path, def);
      scheduleSave(0);
    };

    const rows = items.map((item, index) => {
      const element = def.elements[item.type];
      if (!element) return null;
      const props = `${path}.${index}.props`;
      return h('li', { class: 'element' },
        h('div', { class: 'element-head' },
          h('span', { class: 'element-type', text: element.label }),
          h('div', { class: 'list-item-actions' },
            h('button', { type: 'button', class: 'icon-btn', 'aria-label': `Geser ${element.label} ke atas`, text: '↑', disabled: index === 0, onclick: () => change((l) => l.splice(index - 1, 0, l.splice(index, 1)[0])) }),
            h('button', { type: 'button', class: 'icon-btn', 'aria-label': `Geser ${element.label} ke bawah`, text: '↓', disabled: index === items.length - 1, onclick: () => change((l) => l.splice(index + 1, 0, l.splice(index, 1)[0])) }),
            h('button', { type: 'button', class: 'icon-btn', 'aria-label': `Hapus ${element.label}`, text: '✕', onclick: () => change((l) => l.splice(index, 1)) }))),
        h('div', { class: 'element-fields' }, Object.entries(element.fields).map(([name, field]) => fieldFor(field, `${props}.${name}`))));
    });

    const type = h('select', { 'aria-label': 'Jenis elemen' }, Object.entries(def.elements).map(([key, element]) => h('option', { value: key, text: element.label })));
    const add = h('button', {
      type: 'button', class: 'btn', text: `Tambah (${items.length}/${max})`, disabled: items.length >= max,
      onclick: () => change((l) => l.push({ id: randomId(), type: type.value, props: defaults(def.elements[type.value].fields) })),
    });

    return h('div', { class: 'field', 'data-field': path },
      h('p', { class: 'field-label', text: def.label }),
      items.length ? h('ol', { class: 'elements' }, rows) : h('p', { class: 'field-help', text: 'Belum ada isi. Pilih jenis elemen lalu Tambah.' }),
      h('div', { class: 'add-block-row' }, type, add),
      h('p', { class: 'field-error', 'data-error-for': path }));
  }

  function fieldFor(def, path) {
    switch (def.type) {
      case 'text':
      case 'textarea': return textField(def, path);
      case 'url':
      case 'youtube': return urlField(def, path);
      case 'select': return selectField(def, path);
      case 'color': return colorField(def, path);
      case 'date': return dateField(def, path);
      case 'image': return imageField(def, path);
      case 'platforms': return platformsField(def, path);
      case 'list': return listField(def, path);
      case 'elements': return elementsField(def, path);
      default: return h('p', { text: `Unknown field type ${def.type}` });
    }
  }

  function rerenderField(path, def) {
    const old = document.querySelector(`[data-field="${CSS.escape(path)}"]`);
    if (old) old.replaceWith(fieldFor(def, path));
    renderMessages();
    refreshSummaries();
  }

  // ---- Sections and blocks --------------------------------------------------------

  function renderSections() {
    const root = $('[data-sections]');
    const open = new Set(Array.from(root.querySelectorAll('details[open]'), (d) => d.dataset.section));
    root.replaceChildren(...Object.entries(config.sections).map(([key, section]) =>
      h('details', { class: 'card', 'data-section': key, open: open.size ? open.has(key) : key === 'profile' },
        h('summary', { class: 'card-summary' }, h('span', { class: 'card-title', text: section.label }), h('span', { class: 'card-badge', 'data-badge': key })),
        h('div', { class: 'card-body' }, Object.entries(section.fields).map(([name, def]) => fieldFor(def, `${key}.${name}`))))));
    renderMessages();
  }

  function blockSummary(block) {
    const p = block.props;
    switch (block.type) {
      case 'release': return p.title;
      case 'video': return p.title;
      case 'links': return p.heading || Object.entries(p.platforms ?? {}).filter(([, l]) => l.active).map(([id]) => config.brands[id]?.name).join(', ');
      case 'gallery': return `${(p.photos ?? []).length} foto`;
      case 'text': return p.heading || (p.body ?? '').slice(0, 40);
      case 'card': {
        const elements = p.elements ?? [];
        const heading = elements.find((e) => e.type === 'heading')?.props.text;
        return heading || `${elements.length} elemen`;
      }
      default: return '';
    }
  }

  function refreshSummaries() {
    document.querySelectorAll('[data-block-summary]').forEach((el) => {
      const block = state.site.blocks.find((b) => b.id === el.dataset.blockSummary);
      if (block) el.textContent = blockSummary(block) || '';
    });
  }

  function moveBlock(from, to) {
    const blocks = state.site.blocks;
    if (to < 0 || to >= blocks.length) return;
    blocks.splice(to, 0, blocks.splice(from, 1)[0]);
    renderBlocks();
    scheduleSave(200);
  }

  function renderBlocks() {
    const root = $('[data-blocks]');
    root.replaceChildren(...state.site.blocks.map((block, index) => {
      const def = config.blocks[block.type];
      const details = h('details', { class: 'card', open: openBlocks.has(block.id) },
        h('summary', { class: 'card-summary' },
          h('span', { class: 'drag', 'aria-hidden': 'true', title: 'Tarik untuk mengubah urutan', text: '⠿' }),
          h('span', { class: 'card-title', text: def.label }),
          h('span', { class: 'card-sub', 'data-block-summary': block.id, text: blockSummary(block) }),
          h('span', { class: 'card-badge', 'data-badge': `blocks.${index}` })),
        h('div', { class: 'card-body' },
          Object.entries(def.fields).map(([name, field]) => fieldFor(field, `blocks.${index}.props.${name}`)),
          h('div', { class: 'block-actions' },
            h('button', { type: 'button', class: 'btn btn-small', text: '↑ Naik', disabled: index === 0, onclick: () => moveBlock(index, index - 1) }),
            h('button', { type: 'button', class: 'btn btn-small', text: '↓ Turun', disabled: index === state.site.blocks.length - 1, onclick: () => moveBlock(index, index + 1) }),
            h('button', {
              type: 'button', class: 'btn btn-small btn-danger', text: 'Hapus blok',
              onclick: () => {
                if (!confirm(`Hapus blok "${def.label}"?`)) return;
                state.site.blocks.splice(index, 1);
                renderBlocks();
                scheduleSave(0);
              },
            }))));
      details.addEventListener('toggle', () => (details.open ? openBlocks.add(block.id) : openBlocks.delete(block.id)));
      return h('li', { class: 'block', 'data-id': block.id }, details);
    }));

    const full = state.site.blocks.length >= config.maxBlocks;
    $('[data-add-block]').disabled = full;
    $('[data-add-type]').disabled = full;
    renderMessages();
  }

  function defaults(fields) {
    return Object.fromEntries(Object.entries(fields).map(([name, def]) => [name,
      def.type === 'list' || def.type === 'elements' ? [] : def.type === 'platforms' ? {} : def.default ?? '']));
  }

  $('[data-add-type]').append(...Object.entries(config.blocks).map(([type, def]) => h('option', { value: type, text: def.label })));
  $('[data-add-block]').addEventListener('click', () => {
    const type = $('[data-add-type]').value;
    const block = { id: randomId(), type, props: defaults(config.blocks[type].fields) };
    state.site.blocks.push(block);
    openBlocks.add(block.id);
    renderBlocks();
    $(`[data-id="${block.id}"]`).scrollIntoView({ behavior: 'smooth', block: 'center' });
    scheduleSave(0);
  });

  if (window.Sortable) {
    window.Sortable.create($('[data-blocks]'), {
      handle: '.drag',
      animation: 150,
      onEnd: ({ oldIndex, newIndex }) => { if (oldIndex !== newIndex) moveBlock(oldIndex, newIndex); },
    });
  }

  // ---- Errors and warnings --------------------------------------------------------

  function renderMessages() {
    document.querySelectorAll('[data-error-for]').forEach((el) => {
      const path = el.dataset.errorFor;
      el.textContent = state.errors[path] ?? state.warnings[path] ?? '';
      el.dataset.tone = state.errors[path] ? 'error' : 'warning';
      const field = document.getElementById(fieldId(path));
      if (field) field.toggleAttribute('aria-invalid', Boolean(state.errors[path]));
    });

    // Count errors per section/block so a collapsed card still shows it needs attention.
    document.querySelectorAll('[data-badge]').forEach((el) => {
      const prefix = el.dataset.badge + '.';
      const count = Object.keys(state.errors).filter((p) => p.startsWith(prefix) || p === el.dataset.badge).length;
      el.textContent = count ? `${count} perlu diperbaiki` : '';
    });
  }

  function revealFirstError() {
    const path = Object.keys(state.errors)[0];
    if (!path) return;
    const el = document.querySelector(`[data-error-for="${CSS.escape(path)}"]`);
    if (!el) return;
    el.closest('details')?.setAttribute('open', '');
    document.body.dataset.view = 'edit';
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  // ---- Publish, history, password -------------------------------------------------

  function applyState(next) {
    Object.assign(state, {
      site: next.site, revision: next.revision, errors: next.errors, warnings: next.warnings,
      unpublished: next.unpublished, history: next.history, publishedAt: next.published_at,
    });
    renderSections();
    renderBlocks();
    renderHistory();
    updateStatus();
  }

  $('[data-publish]').addEventListener('click', async () => {
    await flush();
    if (Object.keys(state.errors).length) {
      banner(`Masih ada ${Object.keys(state.errors).length} isian yang perlu diperbaiki sebelum publish.`);
      revealFirstError();
      return;
    }
    const button = $('[data-publish]');
    button.disabled = true;
    button.textContent = 'Mempublish…';
    try {
      applyState(await api('POST', '/configuration/api/publish'));
      banner('Halaman sudah live.', { tone: 'success', action: { label: 'Lihat', run: () => window.open('/', '_blank', 'noopener') } });
    } catch (error) {
      if (!handleFatal(error)) {
        if (error.data?.errors) { state.errors = error.data.errors; renderMessages(); revealFirstError(); }
        banner(error.message);
      }
    } finally {
      button.textContent = 'Publish';
      updateStatus();
    }
  });

  const dateFormat = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' });

  function renderHistory() {
    $('[data-history]').replaceChildren(...state.history.map((entry, index) =>
      h('li', {},
        h('span', { text: dateFormat.format(new Date(entry.saved_at)) }),
        index === 0
          ? h('span', { class: 'card-sub', text: 'Sedang live' })
          : h('button', {
            type: 'button', class: 'btn btn-small', text: 'Kembalikan',
            onclick: async () => {
              if (!confirm('Kembalikan halaman ke versi ini? Halaman live langsung berubah.')) return;
              try {
                await flush();
                applyState(await api('POST', '/configuration/api/rollback', { id: entry.id }));
                reloadPreview();
                $('[data-dialog="history"]').close();
                banner('Halaman dikembalikan ke versi sebelumnya.', { tone: 'success' });
              } catch (error) {
                if (!handleFatal(error)) banner(error.message);
              }
            },
          }))));
    if (!state.history.length) $('[data-history]').append(h('li', { text: 'Belum pernah dipublish.' }));
  }

  document.querySelectorAll('[data-open]').forEach((button) => button.addEventListener('click', () => {
    button.closest('details')?.removeAttribute('open');
    $(`[data-dialog="${button.dataset.open}"]`).showModal();
  }));
  document.querySelectorAll('dialog [data-close]').forEach((button) => button.addEventListener('click', () => button.closest('dialog').close()));

  $('[data-password-form]').addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = event.target;
    const error = $('[data-password-error]');
    error.textContent = '';
    if (form.new.value !== form.confirm.value) { error.textContent = 'Password baru tidak sama.'; return; }
    try {
      const result = await api('POST', '/configuration/api/password', { current: form.current.value, new: form.new.value });
      csrf = result.csrf;
      form.reset();
      form.closest('dialog').close();
      banner('Password sudah diganti. Perangkat lain yang sedang login otomatis keluar.', { tone: 'success' });
    } catch (e) {
      if (!handleFatal(e)) error.textContent = e.message;
    }
  });

  // ---- Start ----------------------------------------------------------------------

  api('GET', '/configuration/api/draft')
    .then(applyState)
    .catch((error) => { if (!handleFatal(error)) banner(error.message, { action: { label: 'Muat ulang', run: () => location.reload() } }); });
})();
