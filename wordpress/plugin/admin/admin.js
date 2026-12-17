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
  document.querySelectorAll('[data-rgp-media]').forEach(function (button) {
    button.onclick = function () {
      choose(button.dataset.rgpMedia, function (items) {
        var wrapper = button.closest('.rgp-media-field'); var input = wrapper.querySelector('[data-rgp-media-value]');
        input.value = items[0].url; input.dispatchEvent(new Event('change', { bubbles: true }));
        var image = wrapper.querySelector('img'); if (image) { image.src = items[0].url; image.hidden = false; }
      });
    };
  });
  document.querySelectorAll('[data-rgp-media-clear]').forEach(function (button) { button.onclick = function () {
    var wrapper = button.closest('.rgp-media-field'); wrapper.querySelector('input').value = '';
    var image = wrapper.querySelector('img'); if (image) { image.hidden = true; image.removeAttribute('src'); }
  }; });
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
