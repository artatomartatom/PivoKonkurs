<?php
/**
 * Plugin Name: RGP Site — контент и заявки
 * Description: Импорт сайта, визуальное редактирование страниц и общих блоков, медиагалерея и отправка заявок.
 * Version: 2.0.0
 * Requires at least: 6.6
 * Requires PHP: 8.1
 * License: GPL-2.0-or-later
 */
if (!defined('ABSPATH')) { exit; }
define('RGP_SITE_FILE', __FILE__);
require_once __DIR__ . '/includes/content.php';
require_once __DIR__ . '/includes/forms.php';
require_once __DIR__ . '/includes/cms.php';
require_once __DIR__ . '/includes/cms-site.php';
require_once __DIR__ . '/includes/cms-migrate.php';
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/cms-admin.php';
register_activation_hook(__FILE__, function () {
    add_option('rgp_recipient', 'mail@artatom.ru');
    add_option('rgp_photos', array());
});
