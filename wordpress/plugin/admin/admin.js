(function () {
  'use strict';
  var config = window.RGPAdmin;
  var status = document.querySelector('[data-rgp-status]');
  function message(text) { if (status) status.textContent = text; }
  async function request(action, values) {
    var data = new FormData(); data.set('action', action); data.set('nonce', config.nonce);
    Object.entries(values || {}).forEach(function (pair) { data.set(pair[0], pair[1]); });
    var response = await fetch(config.ajax, { method: 'POST', body: data, credentials: 'same-origin' });
    var result;
    try { result = await response.json(); } catch (_) { throw new Error('Ответ сервера не распознан. Обновите страницу или повторите импорт.'); }
    if (!response.ok || !result.success) throw new Error(result.data && result.data.message || 'Ошибка сохранения. Обновите страницу и повторите.');
    message(result.data.message); return result.data;
  }
  function choose(type, callback, multiple) {
    var picker = wp.media({ title: 'Выберите файл', library: type ? { type: type } : {}, multiple: !!multiple });
    picker.on('select', function () { callback(picker.state().get('selection').toJSON()); }); picker.open();
  }
  var importer = document.querySelector('[data-rgp-import]');
  if (importer) importer.onclick = async function () {
    importer.disabled = true;
    try { var result; do { result = await request('rgp_import'); } while (!result.done); }
    catch (error) { message(error.message); }
    finally { importer.disabled = false; }
  };
  var galleryData = document.getElementById('rgp-photos-data');
  if (galleryData) {
    var photos = JSON.parse(galleryData.textContent);
    var list = document.querySelector('[data-rgp-photos]');
    function renderPhotos() {
      list.replaceChildren();
      photos.forEach(function (photo, index) {
        var card = document.createElement('div'); var img = document.createElement('img'); img.src = photo.thumb; img.alt = 'Фото ' + (index + 1); card.appendChild(img);
        [['←', -1], ['→', 1], ['Удалить', 0]].forEach(function (op) {
          var button = document.createElement('button'); button.type = 'button'; button.className = 'button'; button.textContent = op[0];
          button.onclick = function () {
            if (!op[1]) photos.splice(index, 1);
            else { var next = index + op[1]; if (next < 0 || next >= photos.length) return; [photos[index], photos[next]] = [photos[next], photos[index]]; }
            renderPhotos();
          }; card.appendChild(button);
        }); list.appendChild(card);
      });
    }
    renderPhotos();
    document.querySelector('[data-rgp-add-photos]').onclick = function () { choose('image', function (items) {
      items.forEach(function (item) { if (!photos.some(function (p) { return p.id === item.id; })) photos.push({ id: item.id, full: item.url, thumb: item.sizes && item.sizes.thumbnail ? item.sizes.thumbnail.url : item.url }); }); renderPhotos();
    }, true); };
    document.querySelector('[data-rgp-save-photos]').onclick = function () { request('rgp_save_photos', { ids: JSON.stringify(photos.map(function (p) { return p.id; })) }).catch(function (e) { message(e.message); }); };
  }
  var editorData = document.getElementById('rgp-editor-data');
  if (!editorData) return;
  var item = JSON.parse(editorData.textContent);
  var frame = document.querySelector('[data-rgp-frame]');
  var source = document.querySelector('[data-rgp-source]');
  var selected;
  var dirty = false;
  function escape(value) { return value.replace(/[&<>\"]/g, function (c) { return ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;' })[c]; }); }
  function markDirty() { dirty = true; }
  function sourceHTML() {
    if (!source.hidden) return source.value;
    var clone = frame.contentDocument.body.cloneNode(true);
    clone.querySelectorAll('[contenteditable]').forEach(function (el) { el.removeAttribute('contenteditable'); });
    clone.querySelectorAll('[data-rgp-selected]').forEach(function (el) { el.removeAttribute('data-rgp-selected'); });
    clone.querySelectorAll('[data-rgp-temporary-visible]').forEach(function (el) { el.hidden = true; el.removeAttribute('data-rgp-temporary-visible'); });
    clone.querySelectorAll('[data-rgp-temporary-open]').forEach(function (el) { el.open = false; el.removeAttribute('data-rgp-temporary-open'); });
    clone.querySelectorAll('[data-rgp-placeholder]').forEach(function (el) { el.replaceWith(document.createTextNode('[' + el.dataset.rgpPlaceholder + ']')); });
    return clone.innerHTML.split(item.theme).join('');
  }
  function load(html) {
    selected = null;
    frame.onload = function () {
      var doc = frame.contentDocument;
      doc.addEventListener('click', function (event) {
        event.preventDefault();
        if (selected) selected.removeAttribute('data-rgp-selected');
        selected = event.target;
        selected.setAttribute('data-rgp-selected', '');
      });
      doc.addEventListener('dblclick', function (event) {
        if (event.target.closest('form,svg,[data-rgp-placeholder]')) return;
        var el = event.target.closest('h1,h2,h3,h4,p,span,small,li,a,strong,b,label,legend');
        if (el) { el.contentEditable = 'true'; el.focus(); }
      });
      doc.addEventListener('input', markDirty);
      doc.addEventListener('submit', function (e) { e.preventDefault(); });
      doc.querySelectorAll('details').forEach(function (el) { if (!el.open) { el.open = true; el.dataset.rgpTemporaryOpen = '1'; } });
    };
    var htmlBody = html.replace(/\[(rgp_header|rgp_footer|rgp_gallery)\]/g, '<div data-rgp-placeholder="$1" class="rgp-slot">$1 — общий блок, редактируется отдельно</div>');
    frame.srcdoc = '<!doctype html><html lang="ru"><head><meta charset="utf-8"><base href="' + escape(item.theme) + '">' + item.styles.map(function (file) { return '<link rel="stylesheet" href="' + escape(item.theme + file) + '">'; }).join('') + '<style>html{scroll-behavior:auto}body{padding-top:20px!important} .site-header{position:relative!important} .reveal{opacity:1!important;transform:none!important}.hero__track{display:block!important;transform:none!important}.hero__slide{margin-bottom:24px!important}.acc__body{grid-template-rows:1fr!important}.acc__list{max-height:none!important} [data-rgp-selected]{outline:3px solid #2271b1!important;outline-offset:2px} [contenteditable]{outline:3px solid #dca629!important} .rgp-slot{background:#edf4fa;color:#16446b;padding:20px;font:16px Arial;display:block!important} [data-rgp-temporary-visible]{display:block!important;position:relative!important;visibility:visible!important;opacity:1!important}</style></head><body class="' + escape(item.bodyClass || '') + '">' + htmlBody + '</body></html>';
  }
  load(item.html);
  function block() {
    return selected && selected.closest('article,.doc,.legal-document,.card,.media-card,.about-media-card,.jury-card,.jury-directory__item,.award,.about-goal,.acc__item,.faq-item,li,section,.hero__slide');
  }
  function safeURL(value) { return /^(https?:\/\/|mailto:|tel:|#|[^:]*$)/i.test(value) && !/^\s*(javascript|data):/i.test(value); }
  document.querySelectorAll('[data-rgp-op]').forEach(function (button) { button.onclick = function () {
    var op = button.dataset.rgpOp;
    if (op === 'source') {
      if (source.hidden) { source.value = sourceHTML(); source.hidden = false; frame.hidden = true; }
      else { load(source.value); source.hidden = true; frame.hidden = false; markDirty(); }
      return;
    }
    if (op === 'parent') {
      if (selected && selected.parentElement && selected.parentElement !== frame.contentDocument.body) {
        selected.removeAttribute('data-rgp-selected'); selected = selected.parentElement; selected.setAttribute('data-rgp-selected', '');
        message('Выбран: ' + selected.tagName.toLowerCase() + '.' + selected.className);
      }
      return;
    }
    if (op === 'hidden') {
      frame.contentDocument.querySelectorAll('[hidden]').forEach(function (el) { el.hidden = false; el.dataset.rgpTemporaryVisible = '1'; }); return;
    }
    if (!selected) { message('Сначала выберите элемент в макете.'); return; }
    if (selected.closest('form,[data-rgp-placeholder]') && op !== 'text') { message('Структура форм/общих блоков защищена. Галерею редактируйте отдельно.'); return; }
    if (op === 'text') {
      if (selected.matches('form,input,select,textarea') || selected.querySelector('form,input,select,textarea')) { message('Выберите отдельную текстовую подпись, без полей формы.'); return; }
      var value = prompt('Текст выбранного элемента (дочерняя разметка заменится). Для сохранения выделения/ссылок используйте двойной клик в макете.', selected.textContent);
      if (value !== null) { selected.textContent = value; markDirty(); } return;
    }
    if (op === 'properties') {
      var fields = { alt: 'Описание изображения', title: 'Подсказка', 'aria-label': 'Название для экранного диктора', 'data-copy': 'Текст для копирования' };
      var propertyTarget = selected;
      if (selected.closest('[data-map]')) { propertyTarget = selected.closest('[data-map]'); fields = { 'data-map-lat': 'Широта', 'data-map-lon': 'Долгота', 'data-map-title': 'Название точки', 'data-map-address': 'Адрес точки' }; }
      Object.keys(fields).forEach(function (attr) {
        if (attr === 'data-copy' && !propertyTarget.hasAttribute(attr)) return;
        if (attr === 'alt' && propertyTarget.tagName !== 'IMG') return;
        var value = prompt(fields[attr], propertyTarget.getAttribute(attr) || '');
        if (value !== null) { if (value) propertyTarget.setAttribute(attr, value); else propertyTarget.removeAttribute(attr); markDirty(); }
      }); return;
    }
    if (op === 'image') {
      var el = selected.closest('img,video') || selected.querySelector('img,video');
      if (!el) { message('Выберите изображение или плеер.'); return; }
      choose('image', function (items) {
        var media = items[0]; el.setAttribute(el.tagName === 'VIDEO' ? 'poster' : 'src', media.url);
        if (el.tagName === 'IMG') { el.alt = media.alt || media.title || ''; el.width = media.width; el.height = media.height; el.removeAttribute('srcset'); }
        markDirty();
      }); return;
    }
    if (op === 'background') { var bg = selected; choose('image', function (items) { bg.style.backgroundImage = 'url("' + items[0].url + '")'; markDirty(); }); return; }
    if (op === 'link' || op === 'video') {
      var target = op === 'link' ? (selected.closest('a') || selected.querySelector('a')) : (selected.closest('video') || selected.querySelector('video'));
      if (!target) { message('Выберите ссылку или видео.'); return; }
      var attr = op === 'link' ? 'href' : 'src';
      var old = target.getAttribute(attr);
      var url = prompt('Введите URL. Оставьте пустым для выбора файла из медиатеки.', old || '');
      function setURL(next) {
        if (!safeURL(next)) { message('Недопустимая ссылка.'); return; }
        // Update opening/download links that refer to the same document in this card.
        var container = target.closest('article,.media-card,.about-media-card') || target;
        container.querySelectorAll('[href],[src]').forEach(function (el) { ['href','src'].forEach(function (name) { if (el.getAttribute(name) === old) el.setAttribute(name, next); }); });
        target.setAttribute(attr, next); markDirty();
      }
      if (url === '') choose(op === 'video' ? 'video' : '', function (items) { setURL(items[0].url); });
      else if (url !== null) setURL(url);
      return;
    }
    var card = block();
    if (!card || card.querySelector('form') || card.closest('form')) { message('Выберите карточку или секцию без формы.'); return; }
    if (op === 'clone') {
      var copy = card.cloneNode(true);
      // Renumber IDs and local aria references to avoid duplicates.
      var suffix = '-copy-' + Date.now(); var ids = {};
      [copy].concat(Array.from(copy.querySelectorAll('[id]'))).forEach(function (el) { if (el.id) { ids[el.id] = el.id + suffix; el.id += suffix; } });
      copy.querySelectorAll('*').forEach(function (el) { ['for','aria-controls','aria-labelledby','aria-describedby'].forEach(function (name) { if (el.hasAttribute(name)) el.setAttribute(name, el.getAttribute(name).split(' ').map(function (v) { return ids[v] || v; }).join(' ')); }); });
      copy.querySelectorAll('a[href^="#"]').forEach(function (el) { var ref = el.getAttribute('href').slice(1); if (ids[ref]) el.setAttribute('href', '#' + ids[ref]); });
      copy.removeAttribute('data-rgp-selected'); card.after(copy);
    }
    if (op === 'delete' && confirm('Удалить выбранную карточку/секцию?')) { card.remove(); selected = null; }
    if (op === 'up' && card.previousElementSibling) card.previousElementSibling.before(card);
    if (op === 'down' && card.nextElementSibling) card.nextElementSibling.after(card);
    markDirty();
  }; });
  source.addEventListener('input', markDirty);
  document.querySelector('[data-rgp-title]').addEventListener('input', markDirty);
  document.querySelector('[data-rgp-description]').addEventListener('input', markDirty);
  document.querySelector('[data-rgp-save]').onclick = async function () {
    try { await request('rgp_save_content', { target: item.target, html: sourceHTML(), title: document.querySelector('[data-rgp-title]').value, description: document.querySelector('[data-rgp-description]').value }); dirty = false; }
    catch (error) { message(error.message); }
  };
  window.addEventListener('beforeunload', function (event) { if (dirty) { event.preventDefault(); event.returnValue = ''; } });
})();
