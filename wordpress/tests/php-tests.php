<?php
/** Copy into the disposable test WordPress root; never deploy this test fixture. */
require __DIR__ . '/wp-load.php';
if (!defined('RGP_TESTING') || !RGP_TESTING) { http_response_code(404); exit; }
if (isset($_GET['mode'])) {
    $mode = sanitize_key($_GET['mode']);
    delete_transient('rgp_rate_'.hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '',wp_salt('nonce')));
    if ($mode === 'fail' || $mode === 'success') { update_option('rgp_test_mail_fail', $mode === 'fail' ? 1 : 0); }
    if ($mode === 'login') { wp_set_password('rgp-test-local-only', 1); }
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
    delete_transient('rgp_rate_'.hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '',wp_salt('nonce')));
    echo wp_json_encode(array('success'=>true,'checks'=>$checks));
} catch (Throwable $e) { http_response_code(500); echo wp_json_encode(array('success'=>false,'failed'=>$e->getMessage(),'checks'=>$checks)); }
