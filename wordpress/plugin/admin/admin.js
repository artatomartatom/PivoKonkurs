(function () {
  'use strict';
  var config = window.RGPAdmin;
  function message(text) { document.querySelectorAll('[data-rgp-status]').forEach(function (el) { el.textContent = text || ''; }); }
  async function request(action, values) {
    var data = new FormData(); data.set('action', action); data.set('nonce', config.nonce);
    Object.entries(values || {}).forEach(function (pair) { data.set(pair[0], pair[1]); });
    var response = await fetch(config.ajax, { method: 'POST', body: data, credentials: 'same-origin' });
    var result;
    try { result = await response.json(); } catch (_) { throw new Error('Ответ сервера не распознан. При импорте нажмите «Продолжить» — уже обработанный контент не повторится.'); }
    if (!response.ok || !result.success) throw new Error(result.data && result.data.message || 'Ошибка сохранения. Обновите страницу и повторите.');
    message(result.data.message); return result.data;
  }
  function choose(type, callback, multiple) {
    var picker = wp.media({ title: 'Выберите файл', library: type ? { type: type } : {}, multiple: !!multiple });
    picker.on('select', function () { callback(picker.state().get('selection').toJSON()); }); picker.open();
  }
  [['[data-rgp-import]', 'rgp_import'], ['[data-rgp-migrate]', 'rgp_migrate']].forEach(function (entry) {
    var button = document.querySelector(entry[0]); if (!button) return;
    button.onclick = async function () {
      document.querySelectorAll('[data-rgp-import],[data-rgp-migrate]').forEach(function (b) { b.disabled = true; });
      message('Обрабатываем контент…');
      try { var result; do { result = await request(entry[1]); } while (!result.done); }
      catch (error) { message(error.message); }
      finally { document.querySelectorAll('[data-rgp-import],[data-rgp-migrate]').forEach(function (b) { b.disabled = false; }); }
    };
  });
  // Format, size and page count of the protocol / document follow the chosen file.
  var metaTimer;
  async function refreshFileMeta(input, item) {
    var box = input.closest('.rgp-fields'); var target = box && box.querySelector('[data-rgp-filemeta]');
    if (!target) return;
    if (!input.value.trim()) { target.textContent = 'Файл пока не выбран'; return; }
    if (item && item.filesizeInBytes) {
      var ext = (item.subtype || item.filename.split('.').pop() || '').toUpperCase();
      target.textContent = (ext === 'MSWORD' ? 'DOC' : ext) + ' · ' + Math.max(1, Math.ceil(item.filesizeInBytes / 1024)) + ' КБ' + (ext === 'PDF' ? ' · …' : '');
    } else { target.textContent = 'Определяем…'; }
    try {
      var data = new FormData(); data.set('action', 'rgp_file_meta'); data.set('nonce', config.nonce); data.set('url', input.value.trim());
      var response = await fetch(config.ajax, { method: 'POST', body: data, credentials: 'same-origin' });
      var result = await response.json(); if (result.success) target.textContent = result.data.meta;
    } catch (_) { /* the value is recalculated on the site anyway */ }
  }
  document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-rgp-media]');
    if (button) {
      choose(button.dataset.rgpMedia, function (items) {
        var wrapper = button.closest('.rgp-media-field'); var input = wrapper.querySelector('[data-rgp-media-value]');
        input.value = items[0].url; input.dispatchEvent(new Event('change', { bubbles: true }));
        var image = wrapper.querySelector('img'); if (image) { image.src = items[0].url; image.hidden = false; }
        if (input.hasAttribute('data-rgp-file')) refreshFileMeta(input, items[0]);
      });
      return;
    }
    var clear = event.target.closest('[data-rgp-media-clear]');
    if (clear) {
      var wrapper = clear.closest('.rgp-media-field'); var input = wrapper.querySelector('input'); input.value = '';
      var image = wrapper.querySelector('img'); if (image) { image.hidden = true; image.removeAttribute('src'); }
      if (input.hasAttribute('data-rgp-file')) refreshFileMeta(input);
    }
  });
  document.addEventListener('input', function (event) {
    var input = event.target.closest && event.target.closest('[data-rgp-file]'); if (!input) return;
    clearTimeout(metaTimer); metaTimer = setTimeout(function () { refreshFileMeta(input); }, 600);
  });
  // Rows with fixed columns (videos of a season).
  document.querySelectorAll('.rgp-repeater').forEach(function (list) {
    var rows = list.querySelector('.rgp-repeater-rows'); var template = list.querySelector('template');
    function reindex() { Array.from(rows.children).forEach(function (row, i) {
      row.querySelectorAll('[data-rgp-col]').forEach(function (input) { input.name = list.dataset.name + '[' + i + '][' + input.dataset.rgpCol + ']'; });
    }); }
    list.querySelector('[data-rgp-add-repeater]').onclick = function () {
      rows.appendChild(template.content.firstElementChild.cloneNode(true)); reindex();
      var first = rows.lastElementChild.querySelector('input'); if (first) first.focus();
    };
    rows.addEventListener('click', function (e) { if (e.target.closest('[data-rgp-remove-row]')) { e.target.closest('.rgp-repeater-row').remove(); reindex(); } });
    jQuery(rows).sortable({ handle: '.dashicons-menu', update: reindex });
    reindex();
  });
  // Categories: table editor synchronised with the plain-text list that is actually submitted.
  var catEditor = document.querySelector('[data-rgp-cat-editor]');
  if (catEditor) {
    var catText = document.getElementById('rgp-categories-text'); var catBox = catEditor.querySelector('[data-rgp-cat-groups]');
    var catGroups = [];
    function catParse(text) {
      var groups = [];
      text.split(/\r?\n/).forEach(function (line) {
        line = line.replace(/\s+/g, ' ').trim(); if (!line) return;
        if (line[0] === '#') { groups.push({ title: line.replace(/^#+\s*/, ''), items: [] }); return; }
        if (!groups.length) groups.push({ title: 'Новая группа', items: [] });
        var m = line.match(/^\d{1,3}\s*[.)]\s*(.+)$/); groups[groups.length - 1].items.push(m ? m[1] : line);
      });
      return groups;
    }
    function catSerialize() {
      var n = 0;
      catText.value = catGroups.map(function (g) { return '# ' + (g.title.trim() || 'Без названия') + '\n' + g.items.filter(function (i) { return i.trim(); }).map(function (i) { return (++n) + '. ' + i.trim(); }).join('\n'); }).join('\n\n');
    }
    function el(tag, attrs, text) { var e = document.createElement(tag); Object.keys(attrs || {}).forEach(function (k) { e.setAttribute(k, attrs[k]); }); if (text) e.textContent = text; return e; }
    function catRender(focus) {
      catBox.replaceChildren(); var n = 0;
      catGroups.forEach(function (g, gi) {
        var card = el('div', { class: 'rgp-cat-group' }); var head = el('div', { class: 'rgp-cat-group__head' });
        var title = el('input', { type: 'text', value: g.title, 'aria-label': 'Название группы ' + (gi + 1), placeholder: 'Название группы' });
        title.oninput = function () { g.title = title.value; catSerialize(); };
        head.appendChild(el('span', { class: 'dashicons dashicons-category', 'aria-hidden': 'true' })); head.appendChild(title);
        [['↑', -1, 'Группу выше'], ['↓', 1, 'Группу ниже']].forEach(function (op) {
          var b = el('button', { type: 'button', class: 'button', title: op[2], 'aria-label': op[2] }, op[0]);
          b.onclick = function () { var j = gi + op[1]; if (j < 0 || j >= catGroups.length) return; catGroups.splice(j, 0, catGroups.splice(gi, 1)[0]); catSync(); }; head.appendChild(b);
        });
        var del = el('button', { type: 'button', class: 'button button-link-delete' }, 'Удалить группу');
        del.onclick = function () { if (!g.items.length || window.confirm('Удалить группу «' + g.title + '» вместе со стилями (' + g.items.length + ')?')) { catGroups.splice(gi, 1); catSync(); } };
        head.appendChild(del); card.appendChild(head);
        var list = el('ol', { class: 'rgp-cat-items' });
        g.items.forEach(function (name, ii) {
          var row = el('li', { class: 'rgp-cat-item' }); row.dataset.g = gi; row.dataset.i = ii;
          row.appendChild(el('span', { class: 'dashicons dashicons-menu', title: 'Перетащить' })); row.appendChild(el('b', {}, String(++n) + '.'));
          var input = el('input', { type: 'text', value: name, 'aria-label': 'Стиль ' + n, class: 'large-text' });
          input.oninput = function () { g.items[ii] = input.value; catSerialize(); };
          input.onkeydown = function (e) { if (e.key === 'Enter') { e.preventDefault(); g.items.splice(ii + 1, 0, ''); catSync([gi, ii + 1]); } };
          row.appendChild(input);
          var x = el('button', { type: 'button', class: 'button-link button-link-delete', 'aria-label': 'Удалить стиль ' + n }, 'Удалить');
          x.onclick = function () { g.items.splice(ii, 1); catSync(); }; row.appendChild(x);
          list.appendChild(row);
          if (focus && focus[0] === gi && focus[1] === ii) setTimeout(function () { input.focus(); });
        });
        card.appendChild(list);
        var bulk = el('div', { class: 'rgp-cat-bulk' });
        var add = el('button', { type: 'button', class: 'button' }, '+ Добавить стиль');
        add.onclick = function () { g.items.push(''); catSync([gi, g.items.length - 1]); };
        var many = el('textarea', { rows: '2', placeholder: 'Несколько стилей сразу — по одному на строке', 'aria-label': 'Добавить несколько стилей в группу ' + (gi + 1) });
        var addMany = el('button', { type: 'button', class: 'button' }, 'Добавить списком');
        addMany.onclick = function () { var lines = many.value.split(/\r?\n/).map(function (l) { return l.replace(/^\s*\d{1,3}\s*[.)]\s*/, '').trim(); }).filter(Boolean); if (!lines.length) return; g.items = g.items.concat(lines); catSync(); };
        bulk.appendChild(add); bulk.appendChild(many); bulk.appendChild(addMany); card.appendChild(bulk);
        catBox.appendChild(card);
      });
      jQuery(catBox).find('.rgp-cat-items').sortable({ handle: '.dashicons-menu', connectWith: '.rgp-cat-items', update: function (event, ui) {
        if (this !== ui.item.parent()[0]) return;
        var next = [];
        jQuery(catBox).find('.rgp-cat-items').each(function (gi) { next[gi] = jQuery(this).children().map(function () { var r = this; return catGroups[Number(r.dataset.g)].items[Number(r.dataset.i)]; }).get(); });
        next.forEach(function (items, gi) { catGroups[gi].items = items; }); catSync();
      } });
    }
    function catSync(focus) { catSerialize(); catRender(focus); }
    catGroups = catParse(catText.value); catRender();
    catEditor.hidden = false; catEditor.parentNode.querySelector('[data-rgp-cat-text]').open = false;
    catText.addEventListener('input', function () { catGroups = catParse(catText.value); catRender(); });
    catEditor.querySelector('[data-rgp-cat-add-group]').onclick = function () { catGroups.push({ title: '', items: [''] }); catSync(); var inputs = catBox.querySelectorAll('.rgp-cat-group__head input'); inputs[inputs.length - 1].focus(); };
  }
  // Link fields: choosing a page fills the address (an anchor already typed is kept).
  document.querySelectorAll('[data-rgp-page-link]').forEach(function (select) {
    select.addEventListener('change', function () {
      if (!select.value) return;
      var input = select.parentNode.querySelector('input'); var hash = (input.value.match(/#.*$/) || [''])[0];
      input.value = select.value + hash; input.dispatchEvent(new Event('change', { bubbles: true }));
    });
  });
  var selector = document.querySelector('[data-rgp-model]');
  if (selector) selector.onchange = function () {
    var url = new URL(window.location.href); url.searchParams.set('rgp_model', selector.value); window.location.assign(url.href);
  };
  document.querySelectorAll('.rgp-timeline').forEach(function (list) {
    var rows = list.querySelector('.rgp-timeline-rows');
    function reindex() { Array.from(rows.children).forEach(function (row, i) {
      row.querySelector('input').name = list.dataset.name + '[' + i + '][date]';
      row.querySelector('textarea').name = list.dataset.name + '[' + i + '][text]';
    }); }
    list.querySelector('[data-rgp-add-row]').onclick = function () {
      var row = document.createElement('div'); row.className = 'rgp-timeline-row';
      row.innerHTML = '<span class="dashicons dashicons-menu" title="Перетащить"></span><input placeholder="Дата / период"><textarea rows="3" placeholder="Описание"></textarea><button type="button" class="button" data-rgp-remove-row>Удалить</button>';
      rows.appendChild(row); reindex(); row.querySelector('input').focus();
    };
    rows.addEventListener('click', function (e) { if (e.target.closest('[data-rgp-remove-row]')) { e.target.closest('.rgp-timeline-row').remove(); reindex(); } });
    jQuery(rows).sortable({ handle: '.dashicons-menu', update: reindex });
  });
  document.querySelectorAll('[data-rgp-order]').forEach(function (list) { jQuery(list).sortable({ handle: '.dashicons-menu' }); });
  document.querySelectorAll('[data-rgp-save-order]').forEach(function (button) { button.onclick = async function () {
    var list = Array.from(document.querySelectorAll('[data-rgp-order]')).find(function (el) { return el.dataset.rgpOrder === button.dataset.rgpSaveOrder; });
    button.disabled = true;
    var status = button.parentNode.nextElementSibling;
    try { var saved = await request('rgp_reorder', { group: button.dataset.rgpSaveOrder, ids: JSON.stringify(Array.from(list.children).map(function (el) { return Number(el.dataset.id); })) }); message(''); if (status) status.textContent = saved.message; }
    catch (error) { message(''); if (status) status.textContent = error.message; } finally { button.disabled = false; }
  }; });
  var postForm = document.querySelector('#post');
  if (postForm && document.querySelector('.rgp-fields')) {
    var title = document.querySelector('#title'); if (title) title.required = true;
    postForm.addEventListener('submit', function () { if (window.tinymce) window.tinymce.triggerSave(); });
  }
  // SMTP fields are shown only for the SMTP sending mode.
  var modes = document.querySelectorAll('[name=rgp_mail_mode]');
  function smtpRows() { var smtp = document.querySelector('[name=rgp_mail_mode]:checked'); document.querySelectorAll('.rgp-smtp').forEach(function (row) { row.style.display = smtp && smtp.value === 'smtp' ? '' : 'none'; }); }
  modes.forEach(function (input) { input.addEventListener('change', smtpRows); }); if (modes.length) smtpRows();
  var galleryData = document.getElementById('rgp-photos-data');
  if (!galleryData) return;
  var photos = JSON.parse(galleryData.textContent); var list = document.querySelector('[data-rgp-photos]');
  function renderPhotos() {
    list.replaceChildren();
    photos.forEach(function (photo, index) {
      var card = document.createElement('div'); card.dataset.index = index;
      var img = document.createElement('img'); img.src = photo.thumb; img.alt = 'Фото ' + (index + 1); card.appendChild(img);
      [['←', -1], ['→', 1], ['Удалить', 0]].forEach(function (op) {
        var button = document.createElement('button'); button.type = 'button'; button.className = 'button'; button.textContent = op[0];
        button.onclick = function () {
          if (!op[1]) photos.splice(index, 1);
          else { var next = index + op[1]; if (next < 0 || next >= photos.length) return; [photos[index], photos[next]] = [photos[next], photos[index]]; }
          renderPhotos();
        }; card.appendChild(button);
      }); list.appendChild(card);
    });
    jQuery(list).sortable({ update: function () { photos = Array.from(list.children).map(function (card) { return photos[Number(card.dataset.index)]; }); renderPhotos(); } });
  }
  renderPhotos();
  document.querySelector('[data-rgp-add-photos]').onclick = function () { choose('image', function (items) {
    items.forEach(function (item) { if (!photos.some(function (p) { return p.id === item.id; })) photos.push({ id: item.id, full: item.url, thumb: item.sizes && item.sizes.thumbnail ? item.sizes.thumbnail.url : item.url }); }); renderPhotos();
  }, true); };
  document.querySelector('[data-rgp-save-photos]').onclick = function () { request('rgp_save_photos', { ids: JSON.stringify(photos.map(function (p) { return p.id; })) }).catch(function (e) { message(e.message); }); };
})();
/* Captcha settings: key rows only for providers that need keys (ALTCHA works without them). */
(function () {
  var select = document.getElementById('rgp-captcha-provider');
  if (!select) return;
  function sync() {
    var needsKeys = select.value !== '' && select.value !== 'altcha';
    document.querySelectorAll('.rgp-captcha-keys').forEach(function (row) { row.style.display = needsKeys ? '' : 'none'; });
  }
  select.addEventListener('change', sync); sync();
})();
/* Jury biography: sections (heading, dated rows, text) are added, removed and reordered freely. */
(function ($) {
  var uid = Date.now();
  function next() { uid += 1; return 'n' + uid; }
  function fromTemplate(tpl, map) {
    var html = tpl.innerHTML; Object.keys(map).forEach(function (k) { html = html.split(k).join(map[k]); });
    var box = document.createElement('div'); box.innerHTML = html.trim(); return box.firstElementChild;
  }
  function sortable(el, handle) { if ($ && $.fn.sortable) { $(el).sortable({ handle: handle, axis: 'y' }); } }
  document.querySelectorAll('[data-rgp-bio]').forEach(function (bio) {
    var sections = bio.querySelector('[data-rgp-bio-sections]');
    sortable(sections, '.rgp-bio-head > .dashicons-menu');
    sections.querySelectorAll('[data-rgp-bio-rows]').forEach(function (rows) { sortable(rows, '.dashicons-menu'); });
    bio.addEventListener('click', function (e) {
      var t = e.target;
      if (t.closest('[data-rgp-bio-add]')) {
        var s = fromTemplate(bio.querySelector('[data-rgp-bio-template]'), { '__S__': next() });
        sections.appendChild(s); sortable(s.querySelector('[data-rgp-bio-rows]'), '.dashicons-menu');
        s.querySelector('input').focus();
      } else if (t.closest('[data-rgp-bio-remove]')) {
        var sec = t.closest('[data-rgp-bio-section]');
        var heading = sec.querySelector('input').value;
        if (window.confirm('Удалить раздел' + (heading ? ' «' + heading + '»' : '') + '? Изменение вступит в силу после «Обновить».')) { sec.remove(); }
      } else if (t.closest('[data-rgp-bio-add-row]')) {
        var rows = t.closest('[data-rgp-bio-section]').querySelector('[data-rgp-bio-rows]');
        var name = rows.getAttribute('data-name');
        var tpl = bio.querySelector('[data-rgp-bio-row-template]');
        var row = fromTemplate(tpl, { '__R__': next() });
        row.querySelectorAll('[name]').forEach(function (f) { f.name = f.name.replace(/^.*?\[rows\]/, name + '[rows]'); });
        rows.appendChild(row); row.querySelector('input').focus();
      } else if (t.closest('[data-rgp-bio-remove-row]')) {
        t.closest('[data-rgp-bio-row]').remove();
      }
    });
  });
})(window.jQuery);
