<?php
/**
 * Plugin Name: RGP Site — контент и заявки
 * Description: Импорт сайта, структурированное управление контентом, медиагалерея, заявки в админке и отправка писем.
 * Version: 3.3.0
 * Requires at least: 6.6
 * Requires PHP: 8.1
 * License: GPL-2.0-or-later
 */
if (!defined('ABSPATH')) { exit; }
define('RGP_SITE_FILE', __FILE__);
require_once __DIR__ . '/includes/content.php';
require_once __DIR__ . '/includes/forms.php';
require_once __DIR__ . '/includes/captcha.php';
require_once __DIR__ . '/includes/leads.php';
require_once __DIR__ . '/includes/mail.php';
require_once __DIR__ . '/includes/cms.php';
require_once __DIR__ . '/includes/cms-site.php';
require_once __DIR__ . '/includes/cms-migrate.php';
require_once __DIR__ . '/includes/cms-v3.php';
require_once __DIR__ . '/includes/cms-shared.php';
require_once __DIR__ . '/includes/cms-jury.php';
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/cms-admin.php';
register_activation_hook(__FILE__, function () {
    add_option('rgp_recipient', 'mail@artatom.ru');
    add_option('rgp_photos', array());
    delete_option('rgp_leads_caps');
});
register_deactivation_hook(__FILE__, function () { wp_clear_scheduled_hook('rgp_leads_cleanup'); });
