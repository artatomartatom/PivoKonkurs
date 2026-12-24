<?php
/** Copy into the disposable test WordPress root; never deploy this test fixture. */
require __DIR__ . '/wp-load.php';
if (!defined('RGP_TESTING') || !RGP_TESTING) { http_response_code(404); exit; }
if (isset($_GET['mode'])) {
    $mode = sanitize_key($_GET['mode']);
    delete_transient('rgp_rate_'.hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '',wp_salt('nonce')));
    if ($mode === 'fail' || $mode === 'success') { update_option('rgp_test_mail_fail', $mode === 'fail' ? 1 : 0); }
    if ($mode === 'clearleads') { foreach (get_posts(array('post_type'=>'rgp_lead','post_status'=>'any','posts_per_page'=>-1,'fields'=>'ids')) as $id) { wp_delete_post($id, true); } update_option('rgp_leads_store', 1); }
    if ($mode === 'nostore' || $mode === 'store') { update_option('rgp_leads_store', $mode === 'store' ? 1 : 0); }
    if ($mode === 'nocaptcha' || $mode === 'altcha') { update_option('rgp_captcha', array('provider' => $mode === 'altcha' ? 'altcha' : ''), false); }
    if ($mode === 'login') { wp_set_password('rgp-test-local-only', 1); }
    if ($mode === 'manager') {
        $u = get_user_by('login', 'manager');
        $id = $u ? $u->ID : wp_insert_user(array('user_login' => 'manager', 'user_email' => 'manager@example.org', 'user_pass' => 'rgp-test-local-only', 'role' => RGP_LEADS_ROLE));
        wp_set_password('rgp-test-local-only', $id); (new WP_User($id))->set_role(RGP_LEADS_ROLE);
    }
    if ($mode === 'capture') {
        $mail = json_decode(file_get_contents(sys_get_temp_dir().'/rgp-test-mail.json'), true);
        $mail['attachments_exist'] = array_map('file_exists', $mail['attachments']);
        wp_send_json($mail);
    }
    wp_send_json_success();
}
$checks = array();
function rgp_assert_test($condition, $name) { global $checks; $checks[$name] = (bool) $condition; if (!$condition) { throw new Exception($name); } }
try {
    wp_set_current_user(1);
    $pages = get_posts(array('post_type'=>'page','posts_per_page'=>-1,'meta_key'=>'_rgp_managed','meta_value'=>1));
    rgp_assert_test(count($pages) === 10, '10 managed pages');
    rgp_assert_test(count(rgp_photos()) === 68, '68 photos imported');
    $home = get_page_by_path('home');
    $original = $home->post_content;
    $count = wp_count_posts('attachment')->inherit;
    wp_update_post(wp_slash(array('ID'=>$home->ID,'post_content'=>$original . '<!-- test-edit -->')));
    $r = rgp_import();
    rgp_assert_test($r === true && str_contains(get_post($home->ID)->post_content, 'test-edit'), 'repeat import preserves edits');
    rgp_assert_test($count === wp_count_posts('attachment')->inherit, 'repeat import no duplicate media');
    wp_update_post(wp_slash(array('ID'=>$home->ID,'post_content'=>$original)));
    $contact = array('kind'=>'contact','name'=>'Тест','phone'=>'+7 (999) 123-45-67','privacy'=>'1','email'=>'test@example.org');
    rgp_assert_test(!is_wp_error(rgp_validate($contact)), 'valid contact');
    foreach (array('name','phone','privacy') as $field) { $bad=$contact; unset($bad[$field]); rgp_assert_test(is_wp_error(rgp_validate($bad)), 'required '.$field); }
    $bad=$contact; $bad['email']="test@example.org\r\nBcc: spam@example.org";
    rgp_assert_test(is_wp_error(rgp_validate($bad)), 'reject mail header injection');
    $bad=$contact; $bad['name']=array('array attack'); rgp_assert_test(is_wp_error(rgp_validate($bad)), 'reject array scalar');
    $bad=$contact; $bad['name']=str_repeat('a',255); rgp_assert_test(is_wp_error(rgp_validate($bad)), 'enforce character limit');
    $registration = $contact + array('company'=>'ООО Тест','address'=>'Москва','edo'=>'Тест 123','contactPhone'=>'+79991234567','source'=>'Иное','rules'=>'on','samples'=>array(array('name'=>'Лагер','category'=>'53','filtration'=>'unfiltered','alcohol'=>'4.3')));
    $registration['kind']='registration';
    rgp_assert_test(!is_wp_error(rgp_validate($registration)), 'valid registration');
    foreach (array('company','address','edo','contactPhone','source','rules','samples') as $field) { $bad=$registration; unset($bad[$field]); rgp_assert_test(is_wp_error(rgp_validate($bad)), 'registration required '.$field); }
    foreach (array('category'=>'54','filtration'=>'invalid','alcohol'=>'101') as $field=>$value) { $bad=$registration; $bad['samples'][0][$field]=$value; rgp_assert_test(is_wp_error(rgp_validate($bad)), 'sample reject '.$field); }
    rgp_assert_test(is_wp_error(rgp_uploads(array(), 'registration')), 'requisites required');
    rgp_assert_test(is_wp_error(rgp_uploads(array('files'=>array('name'=>array(array('bad')),'error'=>array(0),'tmp_name'=>array('/etc/passwd'),'size'=>array(1))), 'contact')), 'malformed upload rejected');
    $tmpBefore = glob(sys_get_temp_dir().'/rgp-*', GLOB_ONLYDIR);
    update_option('rgp_recipient','mail@artatom.ru');
    update_option('rgp_test_mail_fail',0);
    rgp_assert_test(rgp_deliver(rgp_validate($contact),array())===true, 'mail transport success');
    $mail=json_decode(file_get_contents(sys_get_temp_dir().'/rgp-test-mail.json'),true);
    rgp_assert_test($mail['to']==='mail@artatom.ru', 'default recipient');
    update_option('rgp_recipient','replacement@example.org');
    rgp_deliver(rgp_validate($registration),array());
    $mail=json_decode(file_get_contents(sys_get_temp_dir().'/rgp-test-mail.json'),true);
    rgp_assert_test($mail['to']==='replacement@example.org', 'replacement recipient');
    update_option('rgp_recipient','mail@artatom.ru'); update_option('rgp_test_mail_fail',1);
    rgp_assert_test(is_wp_error(rgp_deliver(rgp_validate($contact),array())), 'mail failure returned');
    update_option('rgp_test_mail_fail',0);
    rgp_assert_test($tmpBefore===glob(sys_get_temp_dir().'/rgp-*',GLOB_ONLYDIR), 'private attachment directories cleaned');
    // Заявки в админке.
    rgp_assert_test(current_user_can('rgp_manage_leads') && !get_role('editor')->has_cap('rgp_manage_leads'), 'leads: administrators only by default');
    rgp_assert_test(!get_post_type_object('rgp_lead')->public && !get_post_type_object('rgp_lead')->publicly_queryable, 'leads: post type not public');
    $tmp = tempnam(sys_get_temp_dir(), 'rgpt'); file_put_contents($tmp, 'requisites body');
    $data = rgp_validate($registration);
    $lead = rgp_lead_store($data, array(array('name' => 'Реквизиты ООО.txt', 'tmp_name' => $tmp, 'field' => 'requisites')));
    @unlink($tmp);
    rgp_assert_test(is_int($lead) && get_post_status($lead) === 'private' && get_post_meta($lead, '_rgp_status', true) === 'new', 'leads: stored privately as new');
    $fields = get_post_meta($lead, '_rgp_fields', true);
    rgp_assert_test($fields['Компания'] === 'ООО Тест' && get_post_meta($lead, '_rgp_samples', true)[0]['category'] === 53, 'leads: structured fields and samples');
    rgp_assert_test(get_post_meta($lead, '_rgp_samples', true)[0]['category_name'] === (rgp_category_map()[53] ?? '-') && strpos($data['body'], 'Стиль №: 53 — ' . rgp_category_map()[53]) !== false, 'leads: style number and name from the categories list');
    $folder = rgp_lead_folder($lead); $stored = get_post_meta($lead, '_rgp_files', true);
    rgp_assert_test($folder && is_file($folder . '/' . $stored[0]['file']) && preg_match('/^[a-f0-9]{32}\.bin$/', $stored[0]['file']) && file_exists(rgp_leads_dir() . '/.htaccess') && file_exists(rgp_leads_dir() . '/index.php'), 'leads: attachment in protected storage with random name');
    rgp_assert_test(strlen(get_option('rgp_leads_secret')) === 32, 'leads: unguessable storage folder');
    $mailFiles = rgp_lead_mail_files($lead);
    rgp_assert_test($mailFiles[0]['name'] === sanitize_file_name('Реквизиты ООО.txt') && file_get_contents($mailFiles[0]['tmp_name']) === 'requisites body', 'leads: original attachment name for e-mail');
    update_option('rgp_test_mail_fail', 1);
    rgp_lead_mail_status($lead, rgp_deliver($data, $mailFiles));
    rgp_assert_test(get_post_meta($lead, '_rgp_mail', true) === 'failed' && rgp_leads_count('_rgp_mail', 'failed') >= 1, 'leads: mail failure flagged');
    update_option('rgp_test_mail_fail', 0);
    rgp_assert_test(rgp_lead_resend($lead) && get_post_meta($lead, '_rgp_mail', true) === 'sent', 'leads: resend succeeds');
    $mail = json_decode(file_get_contents(sys_get_temp_dir().'/rgp-test-mail.json'), true);
    rgp_assert_test(count($mail['attachments']) === 1 && $mail['attachment_sizes'][0] === 15 && is_file($folder . '/' . $stored[0]['file']), 'leads: resend attaches stored file and keeps it');
    wp_delete_post($lead, true);
    rgp_assert_test(!is_dir($folder), 'leads: deleting lead removes files');
    $old = rgp_lead_store(rgp_validate($contact), array());
    wp_update_post(array('ID' => $old, 'post_date' => gmdate('Y-m-d H:i:s', time() - 400 * DAY_IN_SECONDS), 'post_date_gmt' => gmdate('Y-m-d H:i:s', time() - 400 * DAY_IN_SECONDS)));
    $fresh = rgp_lead_store(rgp_validate($contact), array());
    do_action('rgp_leads_cleanup');
    rgp_assert_test(!get_post($old) && get_post($fresh), 'leads: retention removes only expired leads');
    $erasers = apply_filters('wp_privacy_personal_data_erasers', array());
    $exporters = apply_filters('wp_privacy_personal_data_exporters', array());
    rgp_assert_test(count(call_user_func($exporters['rgp-leads']['callback'], 'test@example.org', 1)['data']) >= 1, 'leads: privacy export by e-mail');
    call_user_func($erasers['rgp-leads']['callback'], 'test@example.org', 1);
    rgp_assert_test(!get_post($fresh), 'leads: privacy erase by e-mail');
    // Несколько получателей.
    $log = sys_get_temp_dir().'/rgp-test-mails.json'; $sent = function () use ($log) { return is_file($log) ? array_column(json_decode(file_get_contents($log), true), 'to') : array(); };
    rgp_assert_test(rgp_parse_emails("A@example.org, b@example.org;\n b@example.org  c@example.org") === array('a@example.org','b@example.org','c@example.org'), 'recipients: list parsed, normalised, deduplicated');
    rgp_assert_test(is_wp_error(rgp_parse_emails('a@example.org, not-an-email')) && is_wp_error(rgp_parse_emails(implode(',', array_map(function ($i) { return "u$i@example.org"; }, range(1, 21))))), 'recipients: invalid address and too many rejected');
    update_option('rgp_recipient', 'a@example.org, b@example.org'); update_option('rgp_recipient_registration', 'reg@example.org'); update_option('rgp_recipient_contact', '');
    @unlink($log);
    rgp_assert_test(rgp_deliver(rgp_validate($contact), array()) === true && $sent() === array('a@example.org','b@example.org'), 'recipients: separate letter to each address');
    @unlink($log); rgp_deliver(rgp_validate($registration), array());
    rgp_assert_test($sent() === array('reg@example.org') && rgp_recipients('contact') === array('a@example.org','b@example.org'), 'recipients: own list per form, common list as fallback');
    update_option('rgp_test_mail_fail_to', array('b@example.org'));
    $lead = rgp_lead_store(rgp_validate($contact), array()); rgp_lead_mail_status($lead, rgp_deliver(rgp_validate($contact), array()));
    rgp_assert_test(get_post_meta($lead, '_rgp_mail', true) === 'partial' && strpos(get_post_meta($lead, '_rgp_mail_error', true), 'b@example.org') !== false && get_post_meta($lead, '_rgp_mail_sent_to', true) === array('a@example.org') && rgp_leads_count('_rgp_mail', array('failed','partial')) >= 1, 'recipients: partial delivery flagged with failed address');
    delete_option('rgp_test_mail_fail_to'); @unlink($log);
    rgp_assert_test(rgp_lead_resend($lead) && get_post_meta($lead, '_rgp_mail', true) === 'sent' && $sent() === array('b@example.org'), 'recipients: resend goes only to the missed address');
    update_option('rgp_test_mail_fail_to', array('a@example.org'));
    rgp_assert_test(is_wp_error(rgp_deliver(rgp_validate($contact), array())) && !empty(rgp_deliver(rgp_validate($contact), array())->get_error_data()['sent']), 'recipients: one bad mailbox does not block the others');
    delete_option('rgp_test_mail_fail_to'); wp_delete_post($lead, true);
    update_option('rgp_recipient', 'mail@artatom.ru'); delete_option('rgp_recipient_registration'); delete_option('rgp_recipient_contact');
    // Группа «Менеджер заявок».
    $role = get_role(RGP_LEADS_ROLE);
    rgp_assert_test($role && $role->has_cap('rgp_manage_leads') && $role->has_cap('read'), 'leads role: access to requests');
    rgp_assert_test(!$role->has_cap('edit_pages') && !$role->has_cap('edit_posts') && !$role->has_cap('manage_options') && !$role->has_cap('upload_files') && !$role->has_cap('list_users'), 'leads role: no site management');
    // Отправитель и SMTP.
    $saved = get_option('rgp_mail', null);
    update_option('rgp_mail', array('from' => 'noreply@artatom.ru', 'from_name' => 'РОСГЛАВПИВО', 'mode' => 'smtp', 'host' => 'mail.example.org', 'port' => 587, 'secure' => 'tls', 'user' => 'noreply@artatom.ru', 'pass' => 'secret-test'));
    require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php'; require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php'; require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
    $mailer = new PHPMailer\PHPMailer\PHPMailer(true); do_action_ref_array('phpmailer_init', array(&$mailer));
    rgp_assert_test($mailer->Mailer === 'smtp' && $mailer->Host === 'mail.example.org' && $mailer->Port === 587 && $mailer->SMTPSecure === 'tls' && $mailer->SMTPAuth && $mailer->Password === 'secret-test' && $mailer->Sender === 'noreply@artatom.ru', 'mail: SMTP settings applied');
    rgp_assert_test(apply_filters('wp_mail_from', 'wordpress@localhost') === 'noreply@artatom.ru' && apply_filters('wp_mail_from_name', 'WordPress') === 'РОСГЛАВПИВО', 'mail: sender address and name');
    rgp_mail_settings_save(array('rgp_mail_from' => 'noreply@artatom.ru', 'rgp_mail_mode' => 'php', 'rgp_smtp_pass' => ''));
    rgp_assert_test(rgp_mail_settings()['pass'] === 'secret-test' && rgp_mail_settings()['mode'] === 'php', 'mail: empty password field keeps stored password');
    $mailer = new PHPMailer\PHPMailer\PHPMailer(true); do_action_ref_array('phpmailer_init', array(&$mailer));
    rgp_assert_test($mailer->Mailer === 'mail' && $mailer->Sender === 'noreply@artatom.ru', 'mail: hosting mode keeps PHP mail with envelope sender');
    if ($saved === null) { delete_option('rgp_mail'); } else { update_option('rgp_mail', $saved); }
    delete_transient('rgp_rate_'.hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '',wp_salt('nonce')));
    echo wp_json_encode(array('success'=>true,'checks'=>$checks));
} catch (Throwable $e) { http_response_code(500); echo wp_json_encode(array('success'=>false,'failed'=>$e->getMessage(),'checks'=>$checks)); }
