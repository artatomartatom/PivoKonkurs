/* Live WordPress forms. No local/demo success path. */
(function () {
  'use strict';
  var config = window.RGPFormConfig;
  var busy = new WeakSet();
  /* Captcha. ALTCHA (default, no keys): <altcha-widget> is already in the form markup, only its script is loaded.
     Yandex SmartCaptcha, reCAPTCHA v2, Turnstile: widgets are rendered into [data-rgp-captcha]. */
  var captcha = config.captcha;
  var widgets = new Map();
  function captchaApi() {
    if (!captcha || captcha.provider === 'altcha') return null;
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
  function altchaWidget(form) { return form.querySelector('altcha-widget'); }
  /* The visitor pressed «Отправить» before the background check finished: start it / wait for it. */
  function altchaReady(form) {
    var widget = altchaWidget(form);
    if (!widget || typeof widget.getState !== 'function') return Promise.resolve();
    if (widget.getState() === 'verified') return Promise.resolve();
    return new Promise(function (resolve, reject) {
      var timer = setTimeout(function () { done(); reject(new Error('Проверка «я не робот» не завершилась. Отметьте её вручную и отправьте форму ещё раз.')); }, 90000);
      function done() { clearTimeout(timer); widget.removeEventListener('statechange', onState); }
      function onState(event) {
        var state = event.detail && event.detail.state;
        if (state === 'verified') { done(); resolve(); }
        if (state === 'error') { done(); reject(new Error('Проверка «я не робот» не пройдена. Отметьте её ещё раз.')); }
      }
      widget.addEventListener('statechange', onState);
      if (widget.getState() !== 'verifying') widget.verify();
    });
  }
  function captchaReset(form) {
    var widget = altchaWidget(form);
    if (widget && typeof widget.reset === 'function') { try { widget.reset(); } catch (_) {} return; }
    var api = captchaApi();
    var box = form.querySelector('[data-rgp-captcha]');
    if (api && box && widgets.has(box)) { try { api.reset(widgets.get(box)); } catch (_) {} }
  }
  if (captcha && document.querySelector('[data-rgp-captcha]')) {
    // Scripts are loaded one after another (ALTCHA: widget, then its Russian texts).
    (captcha.scripts || []).reduce(function (previous, src) {
      return previous.then(function () { return new Promise(function (resolve) {
        var script = document.createElement('script');
        script.src = src; script.async = true; script.onload = resolve; script.onerror = resolve;
        document.head.appendChild(script);
      }); });
    }, Promise.resolve());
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
        if (captcha && captcha.provider === 'altcha' && altchaWidget(form)) {
          if (status) status.textContent = 'Проверяем, что вы не робот…';
          await altchaReady(form);
          if (status) status.textContent = 'Отправляем заявку…';
        }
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
