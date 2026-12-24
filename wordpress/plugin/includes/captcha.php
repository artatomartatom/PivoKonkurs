<?php
/**
 * Captcha for the site forms.
 * Default: ALTCHA — self-hosted proof-of-work check, no keys, no external services, no cookies
 * (widget and PHP library are bundled: assets/altcha, lib/altcha, MIT licence).
 * Optional: Yandex SmartCaptcha, Google reCAPTCHA v2 or Cloudflare Turnstile (keys required).
 * Other plugins can add their own check through the standard hooks:
 *   do_action('rgp_form_fields', $kind)                         — print extra fields before the submit button;
 *   apply_filters('rgp_validate_submission', true, $post, $kind) — return WP_Error to reject a submission.
 */
if (!defined('ABSPATH')) { exit; }

/* PSR-4 autoloader for the bundled ALTCHA PHP library (namespace AltchaOrg\Altcha). */
spl_autoload_register(function ($class) {
    $prefix = 'AltchaOrg\\Altcha\\';
    if (strpos($class, $prefix) !== 0) { return; }
    $file = dirname(__DIR__) . '/lib/altcha/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) { require $file; }
});

const RGP_ALTCHA_COST = 5000;          // PBKDF2 iterations per attempt: about 1–3 s on a phone.
const RGP_ALTCHA_LIFETIME = 10800; // long registration forms must not expire while being filled.

function rgp_captcha_providers() {
    return array(
        'altcha' => array('label' => 'ALTCHA — без ключей и внешних сервисов (рекомендуется)', 'keys' => false, 'field' => 'altcha', 'help' => 'Проверка выполняется в браузере посетителя за 1–3 секунды и проверяется этим же сайтом. Ключи и регистрация не нужны, данные никуда не передаются, cookie не используются.'),
        'yandex' => array('label' => 'Яндекс SmartCaptcha', 'keys' => true, 'script' => 'https://smartcaptcha.yandexcloud.net/captcha.js?render=onload&onload=rgpCaptchaReady', 'field' => 'smart-token', 'verify' => 'https://smartcaptcha.yandexcloud.net/validate', 'help' => 'Ключи: Yandex Cloud → SmartCaptcha → «Создать капчу», домен сайта. «Ключ клиента» и «Ключ сервера».'),
        'google' => array('label' => 'Google reCAPTCHA v2 («Я не робот»)', 'keys' => true, 'script' => 'https://www.google.com/recaptcha/api.js?onload=rgpCaptchaReady&render=explicit', 'field' => 'g-recaptcha-response', 'verify' => 'https://www.google.com/recaptcha/api/siteverify', 'help' => 'Ключи: google.com/recaptcha/admin, тип reCAPTCHA v2 «Флажок».'),
        'turnstile' => array('label' => 'Cloudflare Turnstile', 'keys' => true, 'script' => 'https://challenges.cloudflare.com/turnstile/v0/api.js?onload=rgpCaptchaReady&render=explicit', 'field' => 'cf-turnstile-response', 'verify' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify', 'help' => 'Ключи: панель Cloudflare → Turnstile → Add site.'),
    );
}
function rgp_captcha_settings() {
    $s = get_option('rgp_captcha', null);
    // ALTCHA is on by default, including sites updated from earlier versions where the captcha was never configured.
    if (!is_array($s)) { $s = array('provider' => 'altcha'); }
    return wp_parse_args($s, array('provider' => '', 'site_key' => '', 'secret' => ''));
}
/** Provider data when the captcha is fully configured, otherwise null. */
function rgp_captcha_active() {
    $s = rgp_captcha_settings(); $p = rgp_captcha_providers()[$s['provider']] ?? null;
    if (!$p) { return null; }
    if (!$p['keys']) { return $p + array('id' => $s['provider']); }
    return $s['site_key'] !== '' && $s['secret'] !== '' ? $p + array('id' => $s['provider'], 'site_key' => $s['site_key'], 'secret' => $s['secret']) : null;
}
function rgp_captcha_front() {
    $c = rgp_captcha_active(); if (!$c) { return null; }
    if ($c['id'] === 'altcha') {
        $base = plugins_url('assets/altcha/', RGP_SITE_FILE); $ver = '3.9.2';
        return array('provider' => 'altcha', 'field' => 'altcha', 'scripts' => array($base . 'altcha.min.js?ver=' . $ver, $base . 'altcha-ru.js?ver=' . $ver));
    }
    return array('provider' => $c['id'], 'key' => $c['site_key'], 'scripts' => array($c['script']), 'field' => $c['field']);
}
function rgp_captcha_markup() {
    $c = rgp_captcha_active(); if (!$c) { return ''; }
    if ($c['id'] === 'altcha') {
        // A fresh challenge is fetched from this site; verification starts when the visitor begins filling in the form.
        return '<div class="rgp-captcha rgp-captcha--altcha" data-rgp-captcha><altcha-widget challenge="' . esc_url(admin_url('admin-ajax.php?action=rgp_altcha_challenge')) . '" name="altcha" language="ru" auto="onfocus" hidelogo></altcha-widget></div>';
    }
    return '<div class="rgp-captcha" data-rgp-captcha></div>';
}

/* ---------- ALTCHA server side ---------- */

function rgp_altcha_secret($name) {
    $key = 'rgp_altcha_' . $name; $value = get_option($key);
    if (!is_string($value) || strlen($value) < 32) { $value = wp_generate_password(64, false, false); update_option($key, $value, false); }
    return $value;
}
function rgp_altcha() { return new \AltchaOrg\Altcha\Altcha(rgp_altcha_secret('hmac')); }
function rgp_altcha_challenge() {
    $challenge = rgp_altcha()->createChallenge(new \AltchaOrg\Altcha\CreateChallengeOptions(
        algorithm: new \AltchaOrg\Altcha\Algorithm\Pbkdf2(),
        cost: RGP_ALTCHA_COST,
        expiresAt: time() + RGP_ALTCHA_LIFETIME,
    ));
    return $challenge->toArray();
}
foreach (array('wp_ajax_rgp_altcha_challenge', 'wp_ajax_nopriv_rgp_altcha_challenge') as $hook) {
    add_action($hook, function () {
        nocache_headers();
        if (!rgp_captcha_active() || rgp_captcha_active()['id'] !== 'altcha') { wp_send_json(array('error' => 'disabled'), 404); }
        wp_send_json(rgp_altcha_challenge());
    });
}
function rgp_altcha_verify($payload) {
    if (!is_string($payload) || $payload === '' || strlen($payload) > 8192) { return false; }
    try {
        $result = rgp_altcha()->verifySolution(new \AltchaOrg\Altcha\VerifySolutionOptions(payload: $payload, algorithm: new \AltchaOrg\Altcha\Algorithm\Pbkdf2()));
    } catch (\Throwable $e) { return false; }
    if (!$result->verified) { return false; }
    // Each solved challenge is accepted once (its signature is unique) until it would expire anyway.
    $data = json_decode((string) base64_decode($payload, true), true);
    $signature = is_array($data) ? (string) ($data['challenge']['signature'] ?? '') : '';
    if ($signature === '') { return false; }
    $used = 'rgp_altcha_used_' . md5($signature);
    if (get_transient($used)) { return false; }
    set_transient($used, 1, RGP_ALTCHA_LIFETIME + 60);
    return true;
}

function rgp_captcha_verify($post) {
    $c = rgp_captcha_active(); if (!$c) { return true; }
    $token = is_string($post[$c['field']] ?? null) ? trim($post[$c['field']]) : '';
    if ($token === '') { return new WP_Error('rgp_captcha', 'Подтвердите, что вы не робот.'); }
    if ($c['id'] === 'altcha') {
        return rgp_altcha_verify($token) ? true : new WP_Error('rgp_captcha', 'Проверка «я не робот» не пройдена или устарела. Отметьте её ещё раз и отправьте форму.');
    }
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
    echo '<h2>Защита форм (капча)</h2><p class="description">Капча добавляется в обе формы сайта перед кнопкой отправки и проверяется на сервере. Кроме того, формы защищены скрытым полем-ловушкой, одноразовым ключом и ограничением 5 отправок за 10 минут с одного IP.</p><table class="form-table">';
    echo '<tr><th><label for="rgp-captcha-provider">Сервис</label></th><td><select id="rgp-captcha-provider" name="rgp_captcha_provider"><option value="">Без капчи</option>';
    foreach (rgp_captcha_providers() as $k => $p) { echo '<option value="' . esc_attr($k) . '" ' . selected($s['provider'], $k, false) . '>' . esc_html($p['label']) . '</option>'; }
    echo '</select><ul class="description">'; foreach (rgp_captcha_providers() as $p) { echo '<li>' . esc_html(preg_replace('/ —.*$/u', '', $p['label']) . ': ' . $p['help']) . '</li>'; } echo '</ul></td></tr>';
    echo '<tr class="rgp-captcha-keys"><th><label for="rgp-captcha-site-key">Ключ клиента (site key)</label></th><td><input type="text" id="rgp-captcha-site-key" name="rgp_captcha_site_key" class="regular-text" value="' . esc_attr($s['site_key']) . '" autocomplete="off"><p class="description">Только для Яндекса, Google и Cloudflare. Для ALTCHA не нужен.</p></td></tr>';
    echo '<tr class="rgp-captcha-keys"><th><label for="rgp-captcha-secret">Ключ сервера (secret)</label></th><td><input type="password" id="rgp-captcha-secret" name="rgp_captcha_secret" class="regular-text" value="" autocomplete="new-password" placeholder="' . ($s['secret'] !== '' ? 'сохранён — оставьте пустым, чтобы не менять' : '') . '">' . ($s['secret'] !== '' ? ' <label><input type="checkbox" name="rgp_captcha_secret_clear" value="1"> удалить</label>' : '') . '<p class="description">Для разработчиков: хуки <code>rgp_form_fields</code> и <code>rgp_validate_submission</code> позволяют подключить проверку другого плагина.</p></td></tr></table>';
}
