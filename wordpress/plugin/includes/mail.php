<?php
/**
 * Отправитель писем и встроенный SMTP (без отдельного плагина) + тестовое письмо.
 * Если включён другой SMTP-плагин, оставьте здесь «Способ отправки: сервер хостинга».
 */
if (!defined('ABSPATH')) { exit; }

function rgp_mail_settings() {
    return wp_parse_args(get_option('rgp_mail', array()), array('from' => '', 'from_name' => 'РОСГЛАВПИВО', 'mode' => 'php', 'host' => '', 'port' => 465, 'secure' => 'ssl', 'user' => '', 'pass' => ''));
}
function rgp_smtp_password() {
    if (defined('RGP_SMTP_PASSWORD')) { return (string) RGP_SMTP_PASSWORD; }
    return (string) rgp_mail_settings()['pass'];
}
add_filter('wp_mail_from', function ($from) { $s = rgp_mail_settings(); return is_email($s['from']) ? $s['from'] : $from; }, 20);
add_filter('wp_mail_from_name', function ($name) { $s = rgp_mail_settings(); return $s['from_name'] !== '' ? $s['from_name'] : $name; }, 20);
add_action('phpmailer_init', function ($mailer) {
    $s = rgp_mail_settings();
    // Envelope sender (Return-Path) = From: required for SPF alignment when the hosting sendmail/exim is used.
    if (is_email($s['from'])) { $mailer->Sender = $s['from']; }
    if ($s['mode'] !== 'smtp' || $s['host'] === '') { return; }
    $mailer->isSMTP();
    $mailer->Host = $s['host'];
    $mailer->Port = (int) $s['port'];
    $mailer->SMTPSecure = in_array($s['secure'], array('ssl', 'tls'), true) ? $s['secure'] : '';
    $mailer->SMTPAutoTLS = $s['secure'] !== 'none';
    $mailer->SMTPAuth = $s['user'] !== '';
    $mailer->Username = $s['user'];
    $mailer->Password = rgp_smtp_password();
    $mailer->Timeout = 20;
}, 20);

function rgp_mail_settings_save($post) {
    $old = rgp_mail_settings();
    $value = function ($key) use ($post) { return is_string($post[$key] ?? null) ? trim(wp_unslash($post[$key])) : ''; };
    $from = sanitize_email($value('rgp_mail_from'));
    $new = array(
        'from' => is_email($from) ? $from : '',
        'from_name' => sanitize_text_field($value('rgp_mail_from_name')),
        'mode' => $value('rgp_mail_mode') === 'smtp' ? 'smtp' : 'php',
        'host' => preg_replace('/[^a-z0-9.\-]/i', '', $value('rgp_smtp_host')),
        'port' => min(65535, max(1, absint($value('rgp_smtp_port')) ?: 465)),
        'secure' => in_array($value('rgp_smtp_secure'), array('ssl', 'tls', 'none'), true) ? $value('rgp_smtp_secure') : 'ssl',
        'user' => sanitize_text_field($value('rgp_smtp_user')),
        'pass' => $old['pass'],
    );
    // The password is write-only: an empty field keeps the stored one.
    if ($value('rgp_smtp_pass') !== '') { $new['pass'] = wp_unslash($post['rgp_smtp_pass']); }
    if (!empty($post['rgp_smtp_pass_clear'])) { $new['pass'] = ''; }
    update_option('rgp_mail', $new, false);
}
function rgp_mail_settings_fields() {
    $s = rgp_mail_settings(); $const = defined('RGP_SMTP_PASSWORD');
    $site = wp_parse_url(home_url(), PHP_URL_HOST);
    echo '<h2>Отправка писем</h2><table class="form-table">';
    echo '<tr><th><label for="rgp-mail-from">Адрес отправителя (From)</label></th><td><input type="email" id="rgp-mail-from" name="rgp_mail_from" class="regular-text" value="' . esc_attr($s['from']) . '" placeholder="noreply@' . esc_attr($site) . '"><p class="description">Существующий ящик на вашем почтовом домене. Для SMTP — обычно тот же адрес, что и логин. Пусто — WordPress подставит wordpress@' . esc_html($site) . ', такие письма часто попадают в спам.</p></td></tr>';
    echo '<tr><th><label for="rgp-mail-from-name">Имя отправителя</label></th><td><input type="text" id="rgp-mail-from-name" name="rgp_mail_from_name" class="regular-text" value="' . esc_attr($s['from_name']) . '"></td></tr>';
    echo '<tr><th>Способ отправки</th><td><label><input type="radio" name="rgp_mail_mode" value="php" ' . checked($s['mode'], 'php', false) . '> Почтовый сервер хостинга (PHP mail / exim) — или отдельный SMTP-плагин</label><br><label><input type="radio" name="rgp_mail_mode" value="smtp" ' . checked($s['mode'], 'smtp', false) . '> SMTP-сервер (рекомендуется: ящик в ISPmanager, Яндекс 360, Mail.ru и т. п.)</label></td></tr>';
    echo '<tr class="rgp-smtp"><th><label for="rgp-smtp-host">SMTP-сервер</label></th><td><input type="text" id="rgp-smtp-host" name="rgp_smtp_host" class="regular-text" value="' . esc_attr($s['host']) . '" placeholder="mail.artatom.ru / smtp.yandex.ru"> <label>Порт <input class="small-text" type="number" name="rgp_smtp_port" value="' . (int) $s['port'] . '"></label> <select name="rgp_smtp_secure" aria-label="Шифрование">';
    foreach (array('ssl' => 'SSL (обычно порт 465)', 'tls' => 'STARTTLS (обычно 587)', 'none' => 'Без шифрования (25)') as $k => $l) { echo '<option value="' . $k . '" ' . selected($s['secure'], $k, false) . '>' . esc_html($l) . '</option>'; }
    echo '</select></td></tr>';
    echo '<tr class="rgp-smtp"><th><label for="rgp-smtp-user">Логин SMTP</label></th><td><input type="text" id="rgp-smtp-user" name="rgp_smtp_user" class="regular-text" value="' . esc_attr($s['user']) . '" autocomplete="off"><p class="description">Обычно полный адрес ящика.</p></td></tr>';
    echo '<tr class="rgp-smtp"><th><label for="rgp-smtp-pass">Пароль SMTP</label></th><td>';
    if ($const) { echo '<p>Задан в <code>wp-config.php</code> константой <code>RGP_SMTP_PASSWORD</code>.</p>'; }
    else { echo '<input type="password" id="rgp-smtp-pass" name="rgp_smtp_pass" class="regular-text" value="" autocomplete="new-password" placeholder="' . ($s['pass'] !== '' ? 'сохранён — оставьте пустым, чтобы не менять' : '') . '">' . ($s['pass'] !== '' ? ' <label><input type="checkbox" name="rgp_smtp_pass_clear" value="1"> удалить</label>' : '') . '<p class="description">Хранится в базе сайта и не показывается. Надёжнее: <code>define(\'RGP_SMTP_PASSWORD\', \'…\');</code> в wp-config.php.</p>'; }
    echo '</td></tr></table>';
}
add_action('admin_post_rgp_mail_test', function () {
    if (!current_user_can('manage_options')) { wp_die('Недостаточно прав.', 403); }
    check_admin_referer('rgp_mail_test');
    $list = rgp_parse_emails(is_string($_POST['rgp_test_to'] ?? null) ? wp_unslash($_POST['rgp_test_to']) : '');
    $list = is_wp_error($list) || !$list ? rgp_recipients() : $list;
    $ok = true; $errors = array();
    foreach ($list as $to) {
        $GLOBALS['rgp_mail_error'] = '';
        if (!wp_mail($to, '[РОСГЛАВПИВО] Тестовое письмо', "Это тестовое письмо с сайта " . home_url('/') . ".\nЕсли вы его получили, отправка заявок работает. Проверьте также, не попало ли письмо в «Спам».\n\nДата: " . wp_date('d.m.Y H:i:s'), array('Content-Type: text/plain; charset=UTF-8'))) { $ok = false; $errors[] = $to . ': ' . (($GLOBALS['rgp_mail_error'] ?? '') ?: 'отказ почтовой функции'); }
    }
    set_transient('rgp_mail_test_' . get_current_user_id(), array('ok' => $ok, 'to' => implode(', ', $list), 'error' => implode('; ', $errors)), 300);
    wp_safe_redirect(admin_url('admin.php?page=rgp-settings#rgp-mail-test')); exit;
});
function rgp_mail_test_form() {
    $result = get_transient('rgp_mail_test_' . get_current_user_id());
    echo '<h2 id="rgp-mail-test">Тестовое письмо</h2>';
    if ($result) {
        delete_transient('rgp_mail_test_' . get_current_user_id());
        if ($result['ok']) { echo '<div class="notice notice-success inline"><p>Сервер принял письмо для <strong>' . esc_html($result['to']) . '</strong>. Проверьте «Входящие» и «Спам» — приём сервером ещё не гарантирует доставку.</p></div>'; }
        else { echo '<div class="notice notice-error inline"><p>Письмо не отправлено. ' . ($result['error'] ? 'Ошибка: <code>' . esc_html($result['error']) . '</code>' : 'Почтовая функция сервера вернула отказ.') . '</p></div>'; }
    }
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="rgp_mail_test">'; wp_nonce_field('rgp_mail_test');
    echo '<p><label>Кому <input type="text" name="rgp_test_to" class="large-text" value="' . esc_attr(implode(', ', rgp_recipients())) . '"></label> <button class="button">Отправить тестовое письмо</button></p><p class="description">Сначала сохраните настройки выше.</p></form>';
}
