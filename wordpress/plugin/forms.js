/* Live WordPress forms. No local/demo success path. */
(function () {
  'use strict';
  var config = window.RGPFormConfig;
  var busy = new WeakSet();
  window.RGPForms = {
    endpoint: config.endpoint,
    submit: async function (form) {
      if (busy.has(form)) throw new Error('Заявка уже отправляется.');
      busy.add(form);
      var button = form.querySelector('[type="submit"]');
      var status = form.querySelector('.rgp-mail-status');
      if (button) button.disabled = true;
      if (status) { status.hidden = false; status.textContent = 'Отправляем заявку…'; }
      try {
        var tokenResponse = await fetch(config.tokenUrl, { credentials: 'same-origin', cache: 'no-store' });
        var token = await tokenResponse.json();
        if (!tokenResponse.ok || !token.success) throw new Error('Не удалось проверить форму. Обновите страницу.');
        var data = new FormData(form);
        data.set('action', 'rgp_submit');
        data.set('kind', form.id === 'entryForm' ? 'registration' : 'contact');
        data.set('rgp_nonce', token.data.nonce);
        var response = await fetch(config.endpoint, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' } });
        var result;
        try { result = await response.json(); } catch (_) { throw new Error('Сервер не принял заявку. Проверьте размер вложений и повторите позже.'); }
        if (!response.ok || !result.success) throw new Error(result.data && result.data.message || 'Не удалось отправить заявку.');
        if (status) status.textContent = result.data.message;
        return { ok: true };
      } catch (error) {
        if (status) status.textContent = error.message || 'Ошибка сети. Повторите позже.';
        throw error;
      } finally {
        busy.delete(form);
        if (button) button.disabled = false;
      }
    }
  };
})();
