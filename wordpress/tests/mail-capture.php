<?php
/** TEST FIXTURE ONLY. Never include in the installable plugin/theme. */
if (!defined('ABSPATH') || !defined('RGP_TESTING') || !RGP_TESTING) { return; }
add_filter('pre_wp_mail', function ($pre, $args) {
    $args['attachment_sizes'] = array_map('filesize', $args['attachments']);
    file_put_contents(sys_get_temp_dir() . '/rgp-test-mail.json', wp_json_encode($args));
    $log = sys_get_temp_dir() . '/rgp-test-mails.json';
    $all = is_file($log) ? (json_decode(file_get_contents($log), true) ?: array()) : array(); $all[] = array('to' => $args['to'], 'subject' => $args['subject']);
    file_put_contents($log, wp_json_encode($all));
    if (in_array($args['to'], (array) get_option('rgp_test_mail_fail_to', array()), true)) { return false; }
    return get_option('rgp_test_mail_fail') ? false : true;
}, 10, 2);
