<?php
if (!defined('ABSPATH')) { exit; }
add_action('admin_menu', function () {
    add_menu_page('РОСГЛАВПИВО', 'РОСГЛАВПИВО', 'manage_options', 'rgp-site', 'rgp_admin_home', 'dashicons-awards');
    add_submenu_page('rgp-site', 'Контент сайта', 'Контент сайта', 'manage_options', 'rgp-content', 'rgp_admin_content');
    add_submenu_page('rgp-site', 'Фотогалерея', 'Фотогалерея', 'manage_options', 'rgp-gallery', 'rgp_admin_gallery');
});
add_action('admin_notices', function () {
    if (current_user_can('manage_options') && !get_option('rgp_imported')) { echo '<div class="notice notice-info"><p>РОСГЛАВПИВО: активируйте тему, затем выполните <a href="' . esc_url(admin_url('admin.php?page=rgp-site')) . '">импорт сайта</a>. Существующие страницы не перезаписываются.</p></div>'; }
});
function rgp_admin_assets() {
    wp_enqueue_media();
    wp_enqueue_style('rgp-admin', plugins_url('admin/admin.css', RGP_SITE_FILE), array(), '1.0.0');
    wp_enqueue_script('rgp-admin', plugins_url('admin/admin.js', RGP_SITE_FILE), array(), '1.0.0', true);
    wp_add_inline_script('rgp-admin', 'window.RGPAdmin=' . wp_json_encode(array('ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('rgp_admin'))) . ';', 'before');
}
add_action('admin_enqueue_scripts', function ($hook) { if (strpos($hook, 'rgp-') !== false) { rgp_admin_assets(); } });
function rgp_admin_home() {
    if (!current_user_can('manage_options')) { return; }
    if (isset($_POST['rgp_recipient'])) {
        check_admin_referer('rgp_settings');
        $recipient = sanitize_email(wp_unslash($_POST['rgp_recipient']));
        if (is_email($recipient)) {
            update_option('rgp_recipient', $recipient);
            $deadline = isset($_POST['rgp_deadline']) && is_string($_POST['rgp_deadline']) ? wp_unslash($_POST['rgp_deadline']) : '';
            if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $deadline) && strtotime($deadline . ':00+03:00') !== false) { update_option('rgp_deadline', $deadline); }
            update_option('rgp_map_key', sanitize_text_field(wp_unslash($_POST['rgp_map_key'] ?? '')));
            echo '<div class="notice notice-success"><p>Настройки сохранены.</p></div>';
        }
        else { echo '<div class="notice notice-error"><p>Укажите корректный e-mail.</p></div>'; }
    }
    ?><div class="wrap"><h1>РОСГЛАВПИВО — настройки сайта</h1>
    <form method="post"><?php wp_nonce_field('rgp_settings'); ?><h2>Заявки со всех форм</h2><label>Получатель писем <input type="email" required name="rgp_recipient" value="<?php echo esc_attr(get_option('rgp_recipient', 'mail@artatom.ru')); ?>"></label><p><label>Окончание приёма заявок (московское время) <input type="datetime-local" name="rgp_deadline" value="<?php echo esc_attr(get_option('rgp_deadline', '2026-12-31T23:59')); ?>" required></label><br>Меняет оба таймера. Даты в текстах страниц редактируются отдельно.</p>
    <p><label>Публичный ключ JavaScript API Яндекс.Карт <input class="regular-text" name="rgp_map_key" value="<?php echo esc_attr(get_option('rgp_map_key', '')); ?>"></label><br>Необязательно. Ограничьте использование ключа доменом сайта в кабинете Яндекса. Без ключа остаются статичная карта и ссылка на Яндекс.Карты.</p>
    <?php submit_button('Сохранить настройки'); ?></form>
    <p>Заявки и вложения не сохраняются в базе сайта. Для доставки настройте SMTP (например, WP Mail SMTP) через вашего почтового провайдера. Успех формы означает приём почтовым сервисом, не гарантирует попадание во «Входящие».</p>
    <h2>Первоначальный импорт</h2><p>Создаст 10 страниц, общую шапку и подвал, импортирует 68 фотографий и PDF/ZIP в медиатеку. Повторный запуск продолжит прерванный импорт, не перезапишет отредактированный контент. Дождитесь завершения.</p><button class="button button-primary" data-rgp-import>Импортировать / продолжить импорт</button><p role="status" data-rgp-status></p>
    <h2>Редактирование</h2><p><a href="<?php echo esc_url(admin_url('admin.php?page=rgp-content')); ?>">Контент сайта</a>: страницы, тексты, изображения, видео, PDF, карточки, контакты, меню, шапка и подвал. <a href="<?php echo esc_url(admin_url('admin.php?page=rgp-gallery')); ?>">Фотогалерея</a>: добавить, удалить, поменять порядок фотографий.</p>
    <p>Перед публичным запуском проверьте политику и согласия с ответственным за персональные данные. Включите HTTPS, резервное копирование, ограничение доступа к тестовому сайту и запрет индексации.</p></div><?php
}
function rgp_target($target) {
    if (in_array($target, array('header','footer'), true)) { return array('html' => get_option('rgp_' . $target, ''), 'title' => $target === 'header' ? 'Шапка и меню' : 'Подвал', 'styles' => array('css/style.css')); }
    $post = get_post((int) $target);
    if (!$post || $post->post_type !== 'page') { return null; }
    return array('html' => $post->post_content, 'title' => $post->post_title, 'description' => get_post_meta($post->ID, '_rgp_description', true), 'styles' => get_post_meta($post->ID, '_rgp_styles', true) ?: array('css/style.css'), 'bodyClass' => get_post_meta($post->ID, '_rgp_body_class', true));
}
function rgp_admin_content() {
    if (!rgp_can_edit()) { wp_die('Визуальный редактор макетов доступен администратору с правом unfiltered_html.'); }
    $target = isset($_GET['target']) && is_scalar($_GET['target']) ? sanitize_text_field(wp_unslash($_GET['target'])) : 'header';
    $item = rgp_target($target);
    if (!$item) { wp_die('Страница не найдена.'); }
    $pages = get_pages(array('sort_column' => 'menu_order,ID'));
    $item['target'] = $target; $item['theme'] = trailingslashit(get_template_directory_uri());
    // Raw source stays independent of rendered shortcodes and asset URL mapping.
    ?><div class="wrap rgp-editor"><h1>Контент сайта</h1><form method="get"><input type="hidden" name="page" value="rgp-content"><label>Раздел <select name="target"><option value="header" <?php selected($target, 'header'); ?>>Шапка и меню</option><option value="footer" <?php selected($target, 'footer'); ?>>Подвал</option><?php foreach ($pages as $page) { ?><option value="<?php echo (int) $page->ID; ?>" <?php selected($target, (string) $page->ID); ?>><?php echo esc_html($page->post_title); ?></option><?php } ?></select></label> <button class="button">Открыть</button></form>
    <p>Кликните по элементу. Текст меняется двойным кликом или кнопкой «Текст». Картинки/PDF выбираются из медиатеки; для видео задайте HTTPS-ссылку и обложку. Карточку/секцию можно дублировать, удалить или переместить. Служебные поля форм защищены. Галерея редактируется в отдельном разделе. Только администраторы могут менять макеты.</p>
    <div class="rgp-toolbar"><button class="button button-primary" data-rgp-save>Сохранить</button><button class="button" data-rgp-op="text">Текст</button><button class="button" data-rgp-op="image">Изображение / обложка</button><button class="button" data-rgp-op="link">Ссылка / PDF</button><button class="button" data-rgp-op="video">Видео URL</button><button class="button" data-rgp-op="parent">Выбрать родительский блок</button><button class="button" data-rgp-op="properties">Свойства элемента</button><button class="button" data-rgp-op="background">Фоновое изображение</button><button class="button" data-rgp-op="clone">Дублировать карточку</button><button class="button" data-rgp-op="up">Выше</button><button class="button" data-rgp-op="down">Ниже</button><button class="button" data-rgp-op="delete">Удалить карточку</button><button class="button" data-rgp-op="hidden">Скрытые блоки</button><button class="button" data-rgp-op="source">HTML (расширенно)</button></div>
    <p><label>Заголовок страницы <input class="regular-text" data-rgp-title value="<?php echo esc_attr($item['title']); ?>"></label> <label>SEO-описание <input class="large-text" data-rgp-description value="<?php echo esc_attr($item['description'] ?? ''); ?>"></label></p><p role="status" data-rgp-status></p><iframe title="Визуальный редактор контента" data-rgp-frame></iframe><textarea data-rgp-source hidden spellcheck="false"></textarea>
    </div><script type="application/json" id="rgp-editor-data"><?php echo wp_json_encode($item, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script><?php
}
function rgp_admin_gallery() {
    if (!current_user_can('manage_options')) { return; }
    ?><div class="wrap"><h1>Фотогалерея</h1><p>Порядок одинаковый в галерее и просмотрщике главной. «Удалить» исключает фото из подборки, но не удаляет оригинал из медиатеки.</p><button class="button" data-rgp-add-photos>Добавить фото</button> <button class="button button-primary" data-rgp-save-photos>Сохранить порядок</button><p role="status" data-rgp-status></p><div data-rgp-photos class="rgp-photos"></div><script type="application/json" id="rgp-photos-data"><?php echo wp_json_encode(rgp_photos(), JSON_HEX_TAG); ?></script></div><?php
}
function rgp_admin_guard() {
    if (!rgp_can_edit()) { wp_send_json_error(array('message' => 'Недостаточно прав.'), 403); }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_send_json_error(array('message' => 'Требуется POST.'), 405); }
    check_ajax_referer('rgp_admin', 'nonce');
}
add_action('wp_ajax_rgp_import', function () {
    rgp_admin_guard(); @set_time_limit(120);
    $result = rgp_import();
    if (is_wp_error($result)) { wp_send_json_error(array('message' => $result->get_error_message()), 422); }
    wp_send_json_success(array('done' => $result === true, 'message' => $result === true ? 'Импорт завершён. Откройте сайт и проверьте формы.' : 'Импортировано фото: ' . (int) get_option('rgp_import_cursor')));
});
add_action('wp_ajax_rgp_save_content', function () {
    rgp_admin_guard();
    $target = isset($_POST['target']) && is_scalar($_POST['target']) ? sanitize_text_field(wp_unslash($_POST['target'])) : '';
    if (!rgp_target($target) || !is_string($_POST['html'] ?? null)) { wp_send_json_error(array('message' => 'Неверный раздел.'), 422); }
    $html = wp_unslash($_POST['html']);
    if (strlen($html) > 2000000 || preg_match('~<script\b|\bon\w+\s*=|javascript\s*:~i', $html)) { wp_send_json_error(array('message' => 'Скрипты/обработчики в контенте запрещены.'), 422); }
    if (in_array($target, array('header','footer'), true)) { update_option('rgp_' . $target, $html, false); }
    else {
        $result = wp_update_post(wp_slash(array('ID' => (int) $target, 'post_content' => $html, 'post_title' => sanitize_text_field(wp_unslash($_POST['title'] ?? '')))), true);
        if (is_wp_error($result)) { wp_send_json_error(array('message' => 'Не удалось сохранить страницу.'), 500); }
        update_post_meta((int) $target, '_rgp_description', sanitize_text_field(wp_unslash($_POST['description'] ?? '')));
    }
    wp_send_json_success(array('message' => 'Сохранено.'));
});
add_action('wp_ajax_rgp_save_photos', function () {
    rgp_admin_guard();
    $ids = json_decode(wp_unslash($_POST['ids'] ?? ''), true);
    if (!is_array($ids) || count($ids) > 1000) { wp_send_json_error(array('message' => 'Неверная подборка.'), 422); }
    $clean = array();
    foreach ($ids as $id) { $id = absint($id); if (!$id || !wp_attachment_is_image($id)) { wp_send_json_error(array('message' => 'Выберите только изображения из медиатеки.'), 422); } $clean[] = $id; }
    update_option('rgp_photos', array_values(array_unique($clean)), false);
    wp_send_json_success(array('message' => 'Фотогалерея сохранена.'));
});
