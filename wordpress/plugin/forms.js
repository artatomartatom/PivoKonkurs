/* Live WordPress forms. No local/demo success path. */
(function () {
  'use strict';
  var config = window.RGPFormConfig;
  var busy = new WeakSet();
  /* Optional captcha (Yandex SmartCaptcha, reCAPTCHA v2, Turnstile): widgets are rendered into [data-rgp-captcha]. */
  var captcha = config.captcha;
  var widgets = new Map();
  function captchaApi() {
    if (!captcha) return null;
    return captcha.provider === 'yandex' ? window.smartCaptcha : captcha.provider === 'google' ? window.grecaptcha : window.turnstile;
  }
  window.rgpCaptchaReady = function () {
    var api = captchaApi();
    if (!api) return;
    document.querySelectorAll('[data-rgp-captcha]').forEach(function (box) {
      if (widgets.has(box)) return;
      var options = captcha.provider === 'yandex' ? { sitekey: captcha.key, hl: 'ru' } : { sitekey: captcha.key, language: 'ru', hl: 'ru' };
      widgets.set(box, api.render(box, options));
    });
  };
  function captchaReset(form) {
    var api = captchaApi();
    var box = form.querySelector('[data-rgp-captcha]');
    if (api && box && widgets.has(box)) { try { api.reset(widgets.get(box)); } catch (_) {} }
  }
  if (captcha && document.querySelector('[data-rgp-captcha]')) {
    var script = document.createElement('script');
    script.src = captcha.script; script.async = true; script.defer = true;
    document.head.appendChild(script);
  }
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
        if (captcha && form.querySelector('[data-rgp-captcha]') && !data.get(captcha.field)) throw new Error('Подтвердите, что вы не робот.');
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
        captchaReset(form);
        if (button) button.disabled = false;
      }
    }
  };
})();
