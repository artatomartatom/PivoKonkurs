<?php
/**
 * Captcha for the site forms: Yandex SmartCaptcha, Google reCAPTCHA v2 or Cloudflare Turnstile.
 * Other plugins can add their own check through the standard hooks:
 *   do_action('rgp_form_fields', $kind)                         — print extra fields before the submit button;
 *   apply_filters('rgp_validate_submission', true, $post, $kind) — return WP_Error to reject a submission.
 */
if (!defined('ABSPATH')) { exit; }

function rgp_captcha_providers() {
    return array(
        'yandex' => array('label' => 'Яндекс SmartCaptcha', 'script' => 'https://smartcaptcha.yandexcloud.net/captcha.js?render=onload&onload=rgpCaptchaReady', 'field' => 'smart-token', 'verify' => 'https://smartcaptcha.yandexcloud.net/validate', 'help' => 'Ключи: Yandex Cloud → SmartCaptcha → «Создать капчу», домен сайта. «Ключ клиента» и «Ключ сервера».'),
        'google' => array('label' => 'Google reCAPTCHA v2 («Я не робот»)', 'script' => 'https://www.google.com/recaptcha/api.js?onload=rgpCaptchaReady&render=explicit', 'field' => 'g-recaptcha-response', 'verify' => 'https://www.google.com/recaptcha/api/siteverify', 'help' => 'Ключи: google.com/recaptcha/admin, тип reCAPTCHA v2 «Флажок».'),
        'turnstile' => array('label' => 'Cloudflare Turnstile', 'script' => 'https://challenges.cloudflare.com/turnstile/v0/api.js?onload=rgpCaptchaReady&render=explicit', 'field' => 'cf-turnstile-response', 'verify' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify', 'help' => 'Ключи: панель Cloudflare → Turnstile → Add site.'),
    );
}
function rgp_captcha_settings() {
    $s = get_option('rgp_captcha', array());
    return wp_parse_args(is_array($s) ? $s : array(), array('provider' => '', 'site_key' => '', 'secret' => ''));
}
/** Provider data when the captcha is fully configured, otherwise null. */
function rgp_captcha_active() {
    $s = rgp_captcha_settings(); $p = rgp_captcha_providers()[$s['provider']] ?? null;
    return $p && $s['site_key'] !== '' && $s['secret'] !== '' ? $p + array('id' => $s['provider'], 'site_key' => $s['site_key'], 'secret' => $s['secret']) : null;
}
function rgp_captcha_front() { $c = rgp_captcha_active(); return $c ? array('provider' => $c['id'], 'key' => $c['site_key'], 'script' => $c['script'], 'field' => $c['field']) : null; }
function rgp_captcha_markup() { return rgp_captcha_active() ? '<div class="rgp-captcha" data-rgp-captcha></div>' : ''; }
function rgp_captcha_verify($post) {
    $c = rgp_captcha_active(); if (!$c) { return true; }
    $token = is_string($post[$c['field']] ?? null) ? trim($post[$c['field']]) : '';
    if ($token === '') { return new WP_Error('rgp_captcha', 'Подтвердите, что вы не робот.'); }
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $body = $c['id'] === 'yandex' ? array('secret' => $c['secret'], 'token' => $token, 'ip' => $ip) : array('secret' => $c['secret'], 'response' => $token, 'remoteip' => $ip);
    $response = wp_remote_post($c['verify'], array('timeout' => 8, 'body' => $body));
    // If the captcha service itself is unreachable, the request is not lost: other protections still apply.
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) >= 500) { return true; }
    $data = json_decode(wp_remote_retrieve_body($response), true);
    $ok = $c['id'] === 'yandex' ? (($data['status'] ?? '') === 'ok') : !empty($data['success']);
    return $ok ? true : new WP_Error('rgp_captcha', 'Проверка «я не робот» не пройдена. Повторите её и отправьте форму ещё раз.');
}
function rgp_captcha_settings_save($post) {
    $s = rgp_captcha_settings();
    $provider = is_string($post['rgp_captcha_provider'] ?? null) ? sanitize_key($post['rgp_captcha_provider']) : '';
    $s['provider'] = isset(rgp_captcha_providers()[$provider]) ? $provider : '';
    $s['site_key'] = sanitize_text_field(is_string($post['rgp_captcha_site_key'] ?? null) ? wp_unslash($post['rgp_captcha_site_key']) : '');
    $secret = is_string($post['rgp_captcha_secret'] ?? null) ? trim(sanitize_text_field(wp_unslash($post['rgp_captcha_secret']))) : '';
    if ($secret !== '') { $s['secret'] = $secret; }
    elseif (!empty($post['rgp_captcha_secret_clear'])) { $s['secret'] = ''; }
    update_option('rgp_captcha', $s, false);
}
function rgp_captcha_settings_fields() {
    $s = rgp_captcha_settings();
    echo '<h2>Защита форм (капча)</h2><p class="description">Капча добавляется в обе формы сайта перед кнопкой отправки и проверяется на сервере. Кроме того, формы уже защищены скрытым полем-ловушкой, одноразовым ключом и ограничением 5 отправок за 10 минут с одного IP.</p><table class="form-table">';
    echo '<tr><th><label for="rgp-captcha-provider">Сервис</label></th><td><select id="rgp-captcha-provider" name="rgp_captcha_provider"><option value="">Без капчи</option>';
    foreach (rgp_captcha_providers() as $k => $p) { echo '<option value="' . esc_attr($k) . '" ' . selected($s['provider'], $k, false) . '>' . esc_html($p['label']) . '</option>'; }
    echo '</select><ul class="description">'; foreach (rgp_captcha_providers() as $p) { echo '<li>' . esc_html($p['label'] . ': ' . $p['help']) . '</li>'; } echo '</ul></td></tr>';
    echo '<tr><th><label for="rgp-captcha-site-key">Ключ клиента (site key)</label></th><td><input type="text" id="rgp-captcha-site-key" name="rgp_captcha_site_key" class="regular-text" value="' . esc_attr($s['site_key']) . '" autocomplete="off"></td></tr>';
    echo '<tr><th><label for="rgp-captcha-secret">Ключ сервера (secret)</label></th><td><input type="password" id="rgp-captcha-secret" name="rgp_captcha_secret" class="regular-text" value="" autocomplete="new-password" placeholder="' . ($s['secret'] !== '' ? 'сохранён — оставьте пустым, чтобы не менять' : '') . '">' . ($s['secret'] !== '' ? ' <label><input type="checkbox" name="rgp_captcha_secret_clear" value="1"> удалить</label>' : '') . '<p class="description">Капча включается, когда выбраны сервис и оба ключа. Для разработчиков: хуки <code>rgp_form_fields</code> и <code>rgp_validate_submission</code> позволяют подключить проверку другого плагина.</p></td></tr></table>';
}
