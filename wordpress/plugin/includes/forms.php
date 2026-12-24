<?php
if (!defined('ABSPATH')) { exit; }
function rgp_front_config() {
    return array('deadline' => get_option('rgp_deadline', '2026-12-31T23:59') . ':00+03:00', 'mapKey' => get_option('rgp_map_key', ''), 'endpoint' => admin_url('admin-post.php'), 'tokenUrl' => admin_url('admin-ajax.php?action=rgp_form_token'), 'captcha' => rgp_captcha_front(), 'nonce' => wp_create_nonce('rgp_submit'));
}
add_action('wp_ajax_nopriv_rgp_form_token', 'rgp_form_token');
add_action('wp_ajax_rgp_form_token', 'rgp_form_token');
function rgp_form_token() { nocache_headers(); wp_send_json_success(array('nonce' => wp_create_nonce('rgp_submit'))); }
function rgp_prepare_forms($html) {
    $html = preg_replace_callback('~<form\b([^>]*\bid="(regForm|entryForm)"[^>]*)>~', function ($m) {
        $attrs = preg_replace('/\s+(?:method|action|enctype)="[^"]*"/', '', $m[1]);
        $kind = $m[2] === 'entryForm' ? 'registration' : 'contact';
        return '<form' . $attrs . ' method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="rgp_submit"><input type="hidden" name="kind" value="' . $kind . '"><input type="hidden" name="rgp_nonce" value="' . esc_attr(wp_create_nonce('rgp_submit')) . '"><label class="rgp-hp" aria-hidden="true">Не заполнять<input name="website" tabindex="-1" autocomplete="off"></label><div class="rgp-mail-status" role="status" hidden></div>';
    }, $html);
    // Captcha and fields added by other plugins (action «rgp_form_fields») go right before the submit button.
    return preg_replace_callback('~(<form\b[^>]*\bid="(regForm|entryForm)"[^>]*>)(.*?)(</form>)~s', function ($m) {
        $kind = $m[2] === 'entryForm' ? 'registration' : 'contact';
        ob_start(); do_action('rgp_form_fields', $kind); $extra = rgp_captcha_markup() . ob_get_clean();
        if ($extra === '') { return $m[0]; }
        $body = $m[3]; $pos = false;
        if (preg_match_all('~<button\b[^>]*type="submit"~', $body, $b, PREG_OFFSET_CAPTURE)) { $last = end($b[0]); $pos = $last[1]; }
        $wrap = '<div class="rgp-form-extra">' . $extra . '</div>';
        $body = $pos === false ? $body . $wrap : substr($body, 0, $pos) . $wrap . substr($body, $pos);
        return $m[1] . $body . $m[4];
    }, $html);
}
function rgp_form_error($message, $status = 422) { return new WP_Error('rgp_form', $message, array('status' => $status)); }
function rgp_scalar($input, $name, $max = 5000) {
    if (!isset($input[$name])) { return ''; }
    if (!is_scalar($input[$name])) { throw new InvalidArgumentException('Неверный формат поля: ' . $name); }
    $value = sanitize_textarea_field((string) $input[$name]);
    if ((function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : preg_match_all('/./us', $value)) > $max) { throw new InvalidArgumentException('Слишком длинное поле: ' . $name); }
    return $value;
}
function rgp_validate($raw) {
    try {
        $kind = rgp_scalar($raw, 'kind', 20);
        if (!in_array($kind, array('contact', 'registration'), true)) { return rgp_form_error('Неизвестная форма.'); }
        $labels = array('name' => 'ФИО', 'phone' => 'Телефон', 'contactPhone' => 'Телефон', 'email' => 'E-mail', 'company' => 'Компания', 'address' => 'Адрес', 'edo' => 'Оператор/ID ЭДО', 'position' => 'Должность', 'source' => 'Источник информации', 'topic' => 'Тема', 'channel' => 'Способ связи', 'comment' => 'Комментарий');
        $data = array();
        foreach ($labels as $key => $label) { $data[$key] = rgp_scalar($raw, $key, $key === 'comment' ? 5000 : ($key === 'address' ? 500 : 254)); }
        $phone_key = $kind === 'registration' ? 'contactPhone' : 'phone';
        $required = $kind === 'registration' ? array('name','company','address','edo','contactPhone','email','source') : array('name','phone');
        foreach ($required as $key) { if ($data[$key] === '') { return rgp_form_error('Заполните поле «' . $labels[$key] . '».'); } }
        if (!preg_match('/^[78]\d{10}$/', preg_replace('/\D/', '', $data[$phone_key]))) { return rgp_form_error('Введите полный российский номер телефона.'); }
        if (($data['email'] !== '' && !is_email($data['email'])) || preg_match('/[\r\n]/', $data['email'])) { return rgp_form_error('Проверьте e-mail.'); }
        if (!in_array(rgp_scalar($raw, 'privacy', 10), array('1','on'), true)) { return rgp_form_error('Необходимо согласие на обработку персональных данных.'); }
        if ($kind === 'registration' && !in_array(rgp_scalar($raw, 'rules', 10), array('1','on'), true)) { return rgp_form_error('Подтвердите согласие с правилами конкурса.'); }
        $fields = array(); foreach ($labels as $key => $label) { if ($data[$key] !== '') { $fields[$label] = $data[$key]; } }
        $sample_list = array();
        $body = ($kind === 'registration' ? 'Заявка на участие' : 'Обращение с сайта') . "\n\n";
        foreach ($labels as $key => $label) { if ($data[$key] !== '') { $body .= $label . ': ' . $data[$key] . "\n"; } }
        if ($kind === 'registration') {
            $samples = $raw['samples'] ?? null;
            if (!is_array($samples) || count($samples) < 1 || count($samples) > 50) { return rgp_form_error('Укажите от 1 до 50 образцов.'); }
            $n = 0;
            foreach ($samples as $sample) {
                if (!is_array($sample)) { return rgp_form_error('Неверный формат образца.'); }
                $name = rgp_scalar($sample, 'name', 200); $category = rgp_scalar($sample, 'category', 3); $styles = rgp_category_map();
                $filtration = rgp_scalar($sample, 'filtration', 20); $alcohol = rgp_scalar($sample, 'alcohol', 6);
                if (!$name || !ctype_digit($category) || (int) $category < 1 || ($styles ? !isset($styles[(int) $category]) : (int) $category > 999) || !in_array($filtration, array('filtered','unfiltered'), true) || !preg_match('/^\d{1,3}(?:\.\d{1,2})?$/', $alcohol) || (float) $alcohol > 100) { return rgp_form_error('Проверьте название, стиль, фильтрацию и алкоголь каждого образца.'); }
                $style = $styles[(int) $category] ?? '';
                $sample_list[] = array('name' => $name, 'category' => (int) $category, 'category_name' => $style, 'filtration' => $filtration === 'filtered' ? 'Фильтрованное' : 'Нефильтрованное', 'alcohol' => $alcohol);
                $body .= "\nОбразец " . (++$n) . ': ' . $name . "\nСтиль №: " . $category . ($style !== '' ? ' — ' . $style : '') . "\nФильтрация: " . ($filtration === 'filtered' ? 'Фильтрованное' : 'Нефильтрованное') . "\nСпирт, %: " . $alcohol . "\n";
            }
        }
        $body .= "\nСогласие с обработкой данных: подтверждено." . ($kind === 'registration' ? "\nСогласие с правилами: подтверждено." : '') . "\nДата (UTC): " . gmdate('c');
        return array('kind' => $kind, 'body' => $body, 'reply' => $data['email'], 'fields' => $fields, 'samples' => $sample_list, 'name' => $data['name'], 'company' => $data['company'], 'phone' => $data[$phone_key], 'email' => $data['email']);
    } catch (InvalidArgumentException $e) { return rgp_form_error($e->getMessage()); }
}
function rgp_uploads($files, $kind) {
    $flat = array();
    foreach (array('files','requisites') as $key) {
        if (!isset($files[$key])) { continue; }
        $f = $files[$key];
        if (!is_array($f) || !isset($f['name'], $f['error'], $f['tmp_name'], $f['size'])) { return rgp_form_error('Неверный формат вложения.'); }
        $names = is_array($f['name']) ? $f['name'] : array($f['name']);
        foreach ($names as $i => $name) {
            $item = array('name' => $name, 'field' => $key);
            foreach (array('error','tmp_name','size') as $attr) { $item[$attr] = is_array($f[$attr]) ? ($f[$attr][$i] ?? null) : $f[$attr]; }
            if ($item['error'] === UPLOAD_ERR_NO_FILE) { continue; }
            $flat[] = $item;
        }
    }
    if ($kind === 'registration' && !array_filter($flat, function ($f) { return $f['field'] === 'requisites'; })) { return rgp_form_error('Прикрепите реквизиты предприятия.'); }
    if (count($flat) > 9) { return rgp_form_error('Не более 9 вложений.'); }
    $total = 0;
    foreach ($flat as $item) {
        if (!is_string($item['name']) || !is_string($item['tmp_name']) || $item['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($item['tmp_name'])) { return rgp_form_error('Ошибка загрузки вложения. Попробуйте ещё раз.'); }
        $size = filesize($item['tmp_name']); $total += $size;
        if (!$size || $total > 9 * 1024 * 1024) { return rgp_form_error('Общий размер вложений — не более 9 МБ.'); }
        $ext = strtolower(pathinfo($item['name'], PATHINFO_EXTENSION));
        $mimes = array('jpg'=>array('image/jpeg'),'jpeg'=>array('image/jpeg'),'png'=>array('image/png'),'gif'=>array('image/gif'),'pdf'=>array('application/pdf'),'txt'=>array('text/plain'),'zip'=>array('application/zip','application/x-zip-compressed'),'docx'=>array('application/zip','application/vnd.openxmlformats-officedocument.wordprocessingml.document'),'doc'=>array('application/msword','application/CDFV2','application/x-ole-storage'),'xls'=>array('application/vnd.ms-excel','application/CDFV2','application/x-ole-storage'));
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($item['tmp_name']);
        if (!isset($mimes[$ext]) || !in_array($mime, $mimes[$ext], true)) { return rgp_form_error('Недопустимый тип вложения: ' . sanitize_file_name($item['name'])); }
        // Reject executable content even when disguised as a text or document file.
        $prefix = file_get_contents($item['tmp_name'], false, null, 0, 4096);
        if (stripos($prefix, '<?php') !== false || stripos($prefix, '<script') !== false) { return rgp_form_error('Недопустимое содержимое вложения.'); }
    }
    return $flat;
}
/** Splits a list of addresses (comma, semicolon, space or new line). Returns unique valid addresses or WP_Error. */
function rgp_parse_emails($text, $max = 20) {
    $out = array(); $bad = array();
    foreach (preg_split('/[\s,;]+/u', (string) $text, -1, PREG_SPLIT_NO_EMPTY) as $part) {
        $email = strtolower(sanitize_email($part));
        if ($email === '' || !is_email($email)) { $bad[] = $part; continue; }
        $out[$email] = $email;
    }
    if ($bad) { return new WP_Error('rgp_email', 'Неверный e-mail: ' . implode(', ', array_map('sanitize_text_field', $bad))); }
    if (count($out) > $max) { return new WP_Error('rgp_email', 'Слишком много адресов: не больше ' . $max . '.'); }
    return array_values($out);
}
/** Recipients of a form: its own list when filled in, otherwise the common list. */
function rgp_recipients($kind = '') {
    if (in_array($kind, array('registration', 'contact'), true)) {
        $own = rgp_parse_emails(get_option('rgp_recipient_' . $kind, ''));
        if (!is_wp_error($own) && $own) { return $own; }
    }
    $common = rgp_parse_emails(get_option('rgp_recipient', 'mail@artatom.ru'));
    return is_wp_error($common) ? array() : $common;
}
/**
 * Sends one separate letter to every recipient (addresses do not see each other, one bad mailbox does not block the rest).
 * $only limits delivery to the given addresses (resend to those who did not get it). Returns true or WP_Error with
 * data ['sent' => delivered addresses, 'failed' => address => error].
 */
function rgp_deliver($data, $files, $only = null) {
    $recipients = rgp_recipients($data['kind'] ?? '');
    if (is_array($only) && $only) { $recipients = array_values(array_intersect($recipients, $only)) ?: $recipients; }
    if (!$recipients) { return rgp_form_error('Почта оргкомитета не настроена.', 503); }
    // Private, short-lived copies only, never wp-content/uploads or Media Library.
    $dir = trailingslashit(sys_get_temp_dir()) . 'rgp-' . bin2hex(random_bytes(16));
    if (!mkdir($dir, 0700)) { return rgp_form_error('Не удалось подготовить вложения.', 503); }
    $attachments = array();
    try {
        foreach ($files as $i => $file) {
            $path = $dir . '/' . $i . '-' . sanitize_file_name($file['name']);
            if (!copy($file['tmp_name'], $path)) { return rgp_form_error('Ошибка обработки вложения.', 503); }
            chmod($path, 0600); $attachments[] = $path;
        }
        $headers = array('Content-Type: text/plain; charset=UTF-8');
        if ($data['reply']) { $headers[] = 'Reply-To: ' . sanitize_email($data['reply']); }
        $subject = '[РОСГЛАВПИВО] ' . ($data['kind'] === 'registration' ? 'Заявка на участие' : 'Обращение с сайта');
        $sent = array(); $failed = array();
        foreach ($recipients as $to) {
            $GLOBALS['rgp_mail_error'] = '';
            if (wp_mail($to, $subject, $data['body'], $headers, $attachments)) { $sent[] = $to; }
            else { $failed[$to] = trim($GLOBALS['rgp_mail_error'] ?? '') ?: 'почтовая функция сервера вернула отказ'; }
        }
        $GLOBALS['rgp_mail_error'] = '';
        if (!$failed) { return true; }
        $message = $sent ? 'Письмо дошло не до всех получателей.' : 'Почтовый сервис не принял заявку. Повторите позже или свяжитесь с оргкомитетом.';
        return new WP_Error('rgp_mail', $message, array('status' => 503, 'sent' => $sent, 'failed' => $failed));
    } finally {
        foreach (glob($dir . '/*') ?: array() as $file) { unlink($file); }
        rmdir($dir);
    }
}
add_action('wp_mail_failed', function ($error) { $GLOBALS['rgp_mail_error'] = $error->get_error_message(); });
add_action('admin_post_nopriv_rgp_submit', 'rgp_submit');
add_action('admin_post_rgp_submit', 'rgp_submit');
function rgp_submit() {
    nocache_headers();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_send_json_error(array('message' => 'Требуется POST.'), 405); }
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 10 * 1024 * 1024) { wp_send_json_error(array('message' => 'Запрос превышает 10 МБ.'), 413); }
    $raw = wp_unslash($_POST);
    if (!is_string($raw['rgp_nonce'] ?? null) || !wp_verify_nonce($raw['rgp_nonce'], 'rgp_submit')) { wp_send_json_error(array('message' => 'Обновите страницу и повторите отправку.'), 403); }
    if (!empty($raw['website'])) { wp_send_json_error(array('message' => 'Отправка отклонена.'), 422); }
    // Do not trust forwarded IP headers. Store only a salted IP hash for 10 minutes.
    $key = 'rgp_rate_' . hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', wp_salt('nonce'));
    $attempts = (int) get_transient($key);
    if ($attempts >= 5) { wp_send_json_error(array('message' => 'Слишком много попыток. Повторите через 10 минут.'), 429); }
    set_transient($key, $attempts + 1, 10 * MINUTE_IN_SECONDS);
    $captcha = rgp_captcha_verify($raw);
    if (is_wp_error($captcha)) { wp_send_json_error(array('message' => $captcha->get_error_message()), 422); }
    // Extension point for other plugins: return WP_Error to reject the submission.
    $extra = apply_filters('rgp_validate_submission', true, $raw, sanitize_key($raw['kind'] ?? ''));
    if (is_wp_error($extra)) { wp_send_json_error(array('message' => $extra->get_error_message()), 422); }
    $result = rgp_validate($raw);
    $message = 'Заявка передана почтовому сервису. Оргкомитет свяжется с вами после проверки.';
    if (!is_wp_error($result)) {
        $files = rgp_uploads($_FILES, $result['kind']);
        if (is_wp_error($files)) { $result = $files; }
        else {
            // Saved in the admin first: a mail outage no longer loses the request. The visitor sees success
            // only after the request is stored or accepted by the mail transport; failures are flagged in admin.
            $lead = rgp_leads_enabled() ? rgp_lead_store($result, $files) : 0;
            if ($lead && !is_wp_error($lead)) {
                rgp_lead_mail_status($lead, rgp_deliver($result, rgp_lead_mail_files($lead)));
                $result = true; $message = 'Заявка принята. Оргкомитет свяжется с вами после проверки.';
            } else {
                $result = rgp_deliver($result, $files);
                // Without storage the request counts as accepted once at least one recipient got the letter.
                if (is_wp_error($result) && !empty($result->get_error_data()['sent'])) { $result = true; $message = 'Заявка принята. Оргкомитет свяжется с вами после проверки.'; }
            }
        }
    }
    if (is_wp_error($result)) { wp_send_json_error(array('message' => $result->get_error_message()), $result->get_error_data()['status'] ?? 422); }
    wp_send_json_success(array('message' => $message));
}
