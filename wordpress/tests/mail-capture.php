<?php
/** TEST FIXTURE ONLY. Never include in the installable plugin/theme. */
if (!defined('ABSPATH') || !defined('RGP_TESTING') || !RGP_TESTING) { return; }
add_filter('pre_wp_mail', function ($pre, $args) {
    $args['attachment_sizes'] = array_map('filesize', $args['attachments']);
    file_put_contents(sys_get_temp_dir() . '/rgp-test-mail.json', wp_json_encode($args));
    return get_option('rgp_test_mail_fail') ? false : true;
}, 10, 2);
