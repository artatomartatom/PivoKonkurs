<?php
/**
 * Заявки в админке: каждая отправка обеих форм сохраняется приватной записью rgp_lead
 * (статус обработки, заметка, вложения, состояние письма, повторная отправка, CSV, автоудаление).
 */
if (!defined('ABSPATH')) { exit; }

const RGP_LEAD_STATUSES = array('new' => 'Новая', 'work' => 'В работе', 'done' => 'Обработана', 'spam' => 'Спам / не актуально');
const RGP_LEAD_KINDS = array('contact' => 'Обращение', 'registration' => 'Заявка на участие');

const RGP_LEADS_ROLE = 'rgp_leads_manager';
/** Users who may open requests but not the site management (the «Менеджер заявок» group and similar). */
function rgp_leads_only_user() { return current_user_can('rgp_manage_leads') && !current_user_can('edit_pages'); }
function rgp_leads_enabled() { return (bool) get_option('rgp_leads_store', 1); }

add_action('init', function () {
    $cap = 'rgp_manage_leads';
    register_post_type('rgp_lead', array(
        'labels' => array('name' => 'Заявки', 'singular_name' => 'Заявка', 'edit_item' => 'Заявка', 'all_items' => 'Заявки', 'search_items' => 'Найти заявку', 'not_found' => 'Заявок пока нет', 'not_found_in_trash' => 'В корзине заявок нет'),
        'public' => false, 'show_ui' => true,
        // Staff of the «Менеджер заявок» group get the native top-level menu (WordPress only grants list access that way
        // to users without edit_posts); everybody else finds «Заявки» inside the РОСГЛАВПИВО menu.
        'show_in_menu' => rgp_leads_only_user(), 'menu_icon' => 'dashicons-email-alt', 'menu_position' => 2, 'show_in_rest' => false, 'exclude_from_search' => true,
        'supports' => false, 'map_meta_cap' => false, 'delete_with_user' => false, 'rewrite' => false, 'query_var' => false,
        'capabilities' => array(
            'edit_post' => $cap, 'read_post' => $cap, 'delete_post' => $cap, 'edit_posts' => $cap, 'edit_others_posts' => $cap,
            'publish_posts' => $cap, 'read_private_posts' => $cap, 'delete_posts' => $cap, 'delete_private_posts' => $cap,
            'delete_published_posts' => $cap, 'delete_others_posts' => $cap, 'edit_private_posts' => $cap, 'edit_published_posts' => $cap,
            'create_posts' => 'do_not_allow',
        ),
    ));
    // Separate group for staff who handle only requests: no access to pages, content, settings or other users.
    if (!get_role(RGP_LEADS_ROLE)) { add_role(RGP_LEADS_ROLE, 'Менеджер заявок', array('read' => true, $cap => true)); }
    if (get_option('rgp_leads_caps') !== '1') {
        $admin = get_role('administrator'); if ($admin) { $admin->add_cap($cap); }
        update_option('rgp_leads_caps', '1', false);
    }
    if (!wp_next_scheduled('rgp_leads_cleanup')) { wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'rgp_leads_cleanup'); }
});

/** Private storage. RGP_LEADS_DIR in wp-config.php may point outside the public web root. */
function rgp_leads_dir() {
    if (defined('RGP_LEADS_DIR') && RGP_LEADS_DIR) { $dir = untrailingslashit(RGP_LEADS_DIR); }
    else {
        $secret = get_option('rgp_leads_secret');
        if (!$secret) { $secret = bin2hex(random_bytes(16)); add_option('rgp_leads_secret', $secret, '', false); }
        $dir = wp_upload_dir(null, false)['basedir'] . '/rgp-leads-' . $secret;
    }
    if (!is_dir($dir)) { wp_mkdir_p($dir); }
    if (is_dir($dir) && !file_exists($dir . '/index.php')) {
        file_put_contents($dir . '/index.php', "<?php\nhttp_response_code(404);\n");
        file_put_contents($dir . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    }
    return $dir;
}

function rgp_lead_store($data, $files) {
    $title = RGP_LEAD_KINDS[$data['kind']] . ' — ' . ($data['company'] !== '' ? $data['company'] . ', ' : '') . $data['name'];
    $id = wp_insert_post(array('post_type' => 'rgp_lead', 'post_status' => 'private', 'post_title' => wp_strip_all_tags(mb_substr($title, 0, 200)), 'post_content' => '', 'comment_status' => 'closed', 'ping_status' => 'closed'), true);
    if (is_wp_error($id)) { return $id; }
    // Plain text body is stored in meta to bypass content filters; all values were sanitized by rgp_validate().
    $meta = array('_rgp_kind' => $data['kind'], '_rgp_status' => 'new', '_rgp_body' => $data['body'], '_rgp_fields' => $data['fields'], '_rgp_samples' => $data['samples'],
        '_rgp_reply' => $data['reply'], '_rgp_name' => $data['name'], '_rgp_company' => $data['company'], '_rgp_phone' => $data['phone'], '_rgp_email' => $data['email'], '_rgp_mail' => 'pending');
    foreach ($meta as $key => $value) { update_post_meta($id, $key, wp_slash($value)); }
    $stored = array();
    if ($files) {
        $folder = rgp_leads_dir() . '/' . $id . '-' . bin2hex(random_bytes(8));
        if (!wp_mkdir_p($folder)) { wp_delete_post($id, true); return new WP_Error('rgp_store', 'Не удалось сохранить вложения.'); }
        foreach ($files as $file) {
            $name = bin2hex(random_bytes(16)) . '.bin';
            if (!copy($file['tmp_name'], $folder . '/' . $name)) { rgp_lead_delete_files($id, $folder); wp_delete_post($id, true); return new WP_Error('rgp_store', 'Не удалось сохранить вложения.'); }
            chmod($folder . '/' . $name, 0600);
            $stored[] = array('name' => sanitize_file_name($file['name']), 'file' => $name, 'size' => filesize($folder . '/' . $name), 'field' => $file['field'] ?? 'files');
        }
        update_post_meta($id, '_rgp_folder', basename($folder));
    }
    update_post_meta($id, '_rgp_files', $stored);
    return $id;
}
function rgp_lead_folder($id) { $f = get_post_meta($id, '_rgp_folder', true); return $f && preg_match('/^\d+-[a-f0-9]{16}$/', $f) ? rgp_leads_dir() . '/' . $f : ''; }
function rgp_lead_mail_files($id) {
    $folder = rgp_lead_folder($id); $out = array();
    foreach ((array) get_post_meta($id, '_rgp_files', true) as $f) { if ($folder && preg_match('/^[a-f0-9]{32}\.bin$/', $f['file'] ?? '')) { $out[] = array('name' => $f['name'], 'tmp_name' => $folder . '/' . $f['file']); } }
    return $out;
}
function rgp_lead_mail_status($id, $result) {
    $data = is_wp_error($result) ? (array) $result->get_error_data() : array();
    $sent = is_wp_error($result) ? (array) ($data['sent'] ?? array()) : rgp_recipients(get_post_meta($id, '_rgp_kind', true));
    $before = (array) get_post_meta($id, '_rgp_mail_sent_to', true);
    update_post_meta($id, '_rgp_mail_sent_to', array_values(array_unique(array_filter(array_merge($before, $sent)))));
    update_post_meta($id, '_rgp_mail', is_wp_error($result) ? ($sent ? 'partial' : 'failed') : 'sent');
    $error = '';
    if (is_wp_error($result)) {
        $error = trim(($GLOBALS['rgp_mail_error'] ?? '') ?: $result->get_error_message());
        if (!empty($data['failed'])) { $error = 'Не доставлено: ' . implode('; ', array_map(function ($to, $e) { return $to . ' — ' . $e; }, array_keys($data['failed']), $data['failed'])); }
    }
    update_post_meta($id, '_rgp_mail_error', wp_slash($error));
    update_post_meta($id, '_rgp_mail_time', time());
}
/** Human-readable mail state of a lead. */
function rgp_lead_mail_label($m) {
    if ($m === 'sent') { return '✓ отправлено'; }
    if ($m === 'partial') { return '<strong class="rgp-lead-failed">⚠ не всем получателям</strong>'; }
    if ($m === 'failed') { return '<strong class="rgp-lead-failed">✗ не отправлено</strong>'; }
    return '—';
}
function rgp_lead_delete_files($id, $folder = '') {
    $folder = $folder ?: rgp_lead_folder($id);
    if ($folder && is_dir($folder)) { foreach (glob($folder . '/*') ?: array() as $file) { unlink($file); } rmdir($folder); }
}
add_action('before_delete_post', function ($id) { if (get_post_type($id) === 'rgp_lead') { rgp_lead_delete_files($id); } });
add_action('rgp_leads_cleanup', function () {
    $days = (int) get_option('rgp_leads_days', 365); if ($days < 1) { return; }
    foreach (get_posts(array('post_type' => 'rgp_lead', 'post_status' => 'any', 'posts_per_page' => 200, 'fields' => 'ids', 'date_query' => array(array('before' => $days . ' days ago')))) as $id) { wp_delete_post($id, true); }
});
function rgp_leads_count($key, $value) {
    $q = new WP_Query(array('post_type' => 'rgp_lead', 'post_status' => 'private', 'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => false, 'meta_query' => array(array('key' => $key, 'value' => $value, 'compare' => is_array($value) ? 'IN' : '='))));
    return (int) $q->found_posts;
}

/* ----- Админка ----- */
add_action('admin_menu', function () {
    $new = rgp_leads_count('_rgp_status', 'new'); $title = 'Заявки' . ($new ? ' <span class="awaiting-mod">' . $new . '</span>' : '');
    if (rgp_leads_only_user()) {
        global $menu; foreach ((array) $menu as $i => $item) { if (($item[2] ?? '') === 'edit.php?post_type=rgp_lead') { $menu[$i][0] = $title; } }
        // A second item keeps the submenu: WordPress drops a lone «all items» entry and then cannot resolve the page parent
        // for users without edit_posts.
        add_submenu_page('edit.php?post_type=rgp_lead', 'Новые заявки', 'Новые' . ($new ? ' <span class="awaiting-mod">' . $new . '</span>' : ''), 'rgp_manage_leads', 'edit.php?post_type=rgp_lead&rgp_status=new');
        remove_menu_page('index.php'); return;
    }
    add_submenu_page('rgp-site', 'Заявки', $title, 'rgp_manage_leads', 'edit.php?post_type=rgp_lead', '', 1);
}, 20);
add_filter('parent_file', function ($parent) { $s = get_current_screen(); return $s && $s->post_type === 'rgp_lead' && !rgp_leads_only_user() ? 'rgp-site' : $parent; });
// The «Менеджер заявок» group lands on the requests list instead of an empty dashboard.
add_filter('login_redirect', function ($to, $requested, $user) {
    if ($user instanceof WP_User && $user->has_cap('rgp_manage_leads') && !$user->has_cap('edit_pages') && (!$requested || $requested === admin_url())) { return admin_url('edit.php?post_type=rgp_lead'); }
    return $to;
}, 10, 3);
add_action('load-index.php', function () { if (rgp_leads_only_user()) { wp_safe_redirect(admin_url('edit.php?post_type=rgp_lead')); exit; } });
add_action('admin_bar_menu', function ($bar) {
    if (!rgp_leads_only_user()) { return; }
    $bar->add_node(array('id' => 'rgp-leads', 'title' => 'Заявки', 'href' => admin_url('edit.php?post_type=rgp_lead')));
}, 80);
add_filter('submenu_file', function ($file) { $s = get_current_screen(); return $s && $s->post_type === 'rgp_lead' ? 'edit.php?post_type=rgp_lead' : $file; });
add_action('admin_notices', function () {
    if (!current_user_can('rgp_manage_leads')) { return; }
    $failed = rgp_leads_count('_rgp_mail', array('failed', 'partial'));
    if ($failed) { echo '<div class="notice notice-error"><p>Писем по заявкам не отправлено: <strong>' . $failed . '</strong>. Заявки сохранены в разделе <a href="' . esc_url(admin_url('edit.php?post_type=rgp_lead&rgp_mail=failed')) . '">«Заявки»</a>. ' . (current_user_can('manage_options') ? 'Проверьте <a href="' . esc_url(admin_url('admin.php?page=rgp-settings')) . '">настройки почты</a>, затем нажмите' : 'Сообщите администратору сайта или нажмите в карточке заявки') . ' «Отправить письмо повторно».</p></div>'; }
    if (isset($_GET['rgp_lead_msg']) && is_string($_GET['rgp_lead_msg'])) {
        $msg = array('sent' => array('success', 'Письмо отправлено.'), 'failed' => array('error', 'Письмо не дошло до всех или части получателей. Текст ошибки — в карточке заявки.'), 'saved' => array('success', 'Заявка сохранена.'))[sanitize_key($_GET['rgp_lead_msg'])] ?? null;
        if ($msg) { echo '<div class="notice notice-' . $msg[0] . ' is-dismissible"><p>' . esc_html($msg[1]) . '</p></div>'; }
    }
});
add_filter('manage_rgp_lead_posts_columns', function ($cols) {
    return array('cb' => $cols['cb'], 'title' => 'Заявка', 'rgp_kind' => 'Форма', 'rgp_contact' => 'Контакты', 'rgp_status' => 'Статус', 'rgp_mail' => 'Письмо', 'date' => 'Получена');
});
add_action('manage_rgp_lead_posts_custom_column', function ($column, $id) {
    if ($column === 'rgp_kind') { echo esc_html(RGP_LEAD_KINDS[get_post_meta($id, '_rgp_kind', true)] ?? ''); $n = count((array) get_post_meta($id, '_rgp_samples', true)); if ($n) { echo '<br><small>Образцов: ' . $n . '</small>'; } }
    if ($column === 'rgp_contact') {
        $phone = get_post_meta($id, '_rgp_phone', true); $email = get_post_meta($id, '_rgp_email', true);
        echo '<a href="tel:' . esc_attr(preg_replace('/[^\d+]/', '', $phone)) . '">' . esc_html($phone) . '</a>';
        if ($email) { echo '<br><a href="mailto:' . esc_attr($email) . '">' . esc_html($email) . '</a>'; }
    }
    if ($column === 'rgp_status') { $s = get_post_meta($id, '_rgp_status', true); echo '<span class="rgp-lead-status rgp-lead-status--' . esc_attr($s) . '">' . esc_html(RGP_LEAD_STATUSES[$s] ?? $s) . '</span>'; }
    if ($column === 'rgp_mail') { echo rgp_lead_mail_label(get_post_meta($id, '_rgp_mail', true)); }
}, 10, 2);
add_filter('post_row_actions', function ($actions, $post) {
    if ($post->post_type !== 'rgp_lead') { return $actions; }
    unset($actions['inline hide-if-no-js'], $actions['view']);
    if (isset($actions['edit'])) { $actions['edit'] = '<a href="' . esc_url(get_edit_post_link($post->ID)) . '">Открыть</a>'; }
    return $actions;
}, 10, 2);
add_filter('bulk_actions-edit-rgp_lead', function ($actions) {
    unset($actions['edit']);
    foreach (RGP_LEAD_STATUSES as $key => $label) { $actions['rgp_status_' . $key] = 'Статус: ' . $label; }
    return $actions;
});
add_filter('handle_bulk_actions-edit-rgp_lead', function ($redirect, $action, $ids) {
    if (strpos($action, 'rgp_status_') !== 0) { return $redirect; }
    $status = substr($action, 11); if (!isset(RGP_LEAD_STATUSES[$status])) { return $redirect; }
    foreach ($ids as $id) { if (current_user_can('edit_post', $id)) { update_post_meta((int) $id, '_rgp_status', $status); } }
    return add_query_arg('rgp_lead_msg', 'saved', $redirect);
}, 10, 3);
add_action('restrict_manage_posts', function ($type) {
    if ($type !== 'rgp_lead') { return; }
    $get = function ($k) { return is_string($_GET[$k] ?? null) ? sanitize_key($_GET[$k]) : ''; };
    echo '<select name="rgp_kind"><option value="">Все формы</option>'; foreach (RGP_LEAD_KINDS as $k => $l) { echo '<option value="' . $k . '" ' . selected($get('rgp_kind'), $k, false) . '>' . esc_html($l) . '</option>'; } echo '</select>';
    echo '<select name="rgp_status"><option value="">Все статусы</option>'; foreach (RGP_LEAD_STATUSES as $k => $l) { echo '<option value="' . $k . '" ' . selected($get('rgp_status'), $k, false) . '>' . esc_html($l) . '</option>'; } echo '</select>';
    echo '<select name="rgp_mail"><option value="">Письмо: любое</option><option value="failed" ' . selected($get('rgp_mail'), 'failed', false) . '>Письмо не отправлено (всем или части)</option><option value="sent" ' . selected($get('rgp_mail'), 'sent', false) . '>Письмо отправлено</option></select>';
});
add_action('manage_posts_extra_tablenav', function ($which) {
    $s = get_current_screen(); if ($which !== 'top' || !$s || $s->post_type !== 'rgp_lead') { return; }
    $args = array('action' => 'rgp_leads_export'); foreach (array('rgp_kind', 'rgp_status', 'rgp_mail') as $k) { if (is_string($_GET[$k] ?? null) && $_GET[$k] !== '') { $args[$k] = sanitize_key($_GET[$k]); } }
    echo '<div class="alignleft actions"><a class="button" href="' . esc_url(wp_nonce_url(add_query_arg($args, admin_url('admin-post.php')), 'rgp_leads_export')) . '">Скачать CSV (Excel)</a></div>';
});
function rgp_leads_meta_query() {
    $mq = array();
    foreach (array('rgp_kind' => '_rgp_kind', 'rgp_status' => '_rgp_status', 'rgp_mail' => '_rgp_mail') as $param => $key) {
        $v = is_string($_GET[$param] ?? null) ? sanitize_key($_GET[$param]) : '';
        if ($v === 'failed' && $key === '_rgp_mail') { $mq[] = array('key' => $key, 'value' => array('failed', 'partial'), 'compare' => 'IN'); }
        elseif ($v !== '') { $mq[] = array('key' => $key, 'value' => $v); }
    }
    return $mq;
}
add_action('pre_get_posts', function ($q) {
    if (!is_admin() || !$q->is_main_query() || $q->get('post_type') !== 'rgp_lead') { return; }
    if ($mq = rgp_leads_meta_query()) { $q->set('meta_query', $mq); }
    if (!$q->get('orderby')) { $q->set('orderby', 'date'); $q->set('order', 'DESC'); }
    // Search across all submitted values, not only the title.
    if ($q->get('s') !== '') { $s = $q->get('s'); $q->set('s', ''); $q->set('meta_query', array_merge($mq, array(array('key' => '_rgp_body', 'value' => $s, 'compare' => 'LIKE')))); }
});

add_action('add_meta_boxes_rgp_lead', function ($post) {
    remove_meta_box('submitdiv', 'rgp_lead', 'side'); remove_meta_box('slugdiv', 'rgp_lead', 'normal');
    add_meta_box('rgp_lead_data', 'Данные заявки', 'rgp_lead_box', 'rgp_lead', 'normal', 'high');
    add_meta_box('rgp_lead_work', 'Обработка', 'rgp_lead_work_box', 'rgp_lead', 'side', 'high');
});
add_action('edit_form_top', function ($post) {
    if ($post->post_type !== 'rgp_lead') { return; }
    echo '<h2 class="rgp-lead-title">' . esc_html(get_the_title($post)) . '</h2><p>Получена: ' . esc_html(wp_date('d.m.Y H:i', get_post_timestamp($post))) . ' · <a href="' . esc_url(admin_url('edit.php?post_type=rgp_lead')) . '">← Все заявки</a></p>';
    if (get_post_meta($post->ID, '_rgp_status', true) === 'new' && current_user_can('edit_post', $post->ID)) { update_post_meta($post->ID, '_rgp_status', 'work'); }
});
function rgp_lead_box($post) {
    echo '<table class="widefat striped rgp-lead-table"><tbody>';
    foreach ((array) get_post_meta($post->ID, '_rgp_fields', true) as $label => $value) {
        $html = esc_html($value);
        if (in_array($label, array('Телефон'), true)) { $html = '<a href="tel:' . esc_attr(preg_replace('/[^\d+]/', '', $value)) . '">' . $html . '</a>'; }
        if ($label === 'E-mail') { $html = '<a href="mailto:' . esc_attr($value) . '">' . $html . '</a>'; }
        echo '<tr><th scope="row">' . esc_html($label) . '</th><td>' . nl2br($html) . '</td></tr>';
    }
    echo '</tbody></table>';
    $samples = (array) get_post_meta($post->ID, '_rgp_samples', true);
    if ($samples) {
        echo '<h3>Образцы (' . count($samples) . ')</h3><table class="widefat striped"><thead><tr><th>№</th><th>Название</th><th>Стиль №</th><th>Фильтрация</th><th>Спирт, %</th></tr></thead><tbody>';
        foreach ($samples as $i => $s) { echo '<tr><td>' . ($i + 1) . '</td><td>' . esc_html($s['name']) . '</td><td>' . (int) $s['category'] . (!empty($s['category_name']) ? ' — ' . esc_html($s['category_name']) : '') . '</td><td>' . esc_html($s['filtration']) . '</td><td>' . esc_html($s['alcohol']) . '</td></tr>'; }
        echo '</tbody></table>';
    }
    $files = (array) get_post_meta($post->ID, '_rgp_files', true);
    echo '<h3>Вложения</h3>';
    if (!$files) { echo '<p>Нет вложений.</p>'; }
    else { echo '<ul class="rgp-lead-files">'; foreach ($files as $i => $f) { echo '<li><a class="button" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=rgp_lead_file&lead=' . $post->ID . '&file=' . $i), 'rgp_lead_file_' . $post->ID)) . '">⬇ ' . esc_html($f['name']) . '</a> <small>' . esc_html(size_format((int) $f['size'])) . ($f['field'] === 'requisites' ? ' · реквизиты' : '') . '</small></li>'; } echo '</ul>'; }
    echo '<p class="description">Согласия на обработку данных' . (get_post_meta($post->ID, '_rgp_kind', true) === 'registration' ? ' и с правилами конкурса' : '') . ' подтверждены отправителем.</p>';
}
function rgp_lead_work_box($post) {
    wp_nonce_field('rgp_lead_save', 'rgp_lead_nonce');
    $status = get_post_meta($post->ID, '_rgp_status', true);
    echo '<input type="hidden" name="post_status" value="private"><input type="hidden" name="visibility" value="private">';
    echo '<p><label for="rgp-lead-status"><strong>Статус</strong></label><br><select id="rgp-lead-status" name="rgp_lead_status">';
    foreach (RGP_LEAD_STATUSES as $k => $l) { echo '<option value="' . $k . '" ' . selected($status, $k, false) . '>' . esc_html($l) . '</option>'; }
    echo '</select></p><p><label for="rgp-lead-note"><strong>Заметка (видна только в админке)</strong></label><textarea id="rgp-lead-note" class="widefat" rows="5" name="rgp_lead_note">' . esc_textarea(get_post_meta($post->ID, '_rgp_note', true)) . '</textarea></p>';
    echo '<p><button class="button button-primary button-large" type="submit" name="save" value="1">Сохранить</button></p><hr>';
    $mail = get_post_meta($post->ID, '_rgp_mail', true);
    echo '<p><strong>Письмо на почту:</strong> ' . rgp_lead_mail_label($mail);
    $time = (int) get_post_meta($post->ID, '_rgp_mail_time', true); if ($time) { echo '<br><small>' . esc_html(wp_date('d.m.Y H:i', $time)) . '</small>'; }
    $error = get_post_meta($post->ID, '_rgp_mail_error', true); if ($error) { echo '<br><small>Ошибка: ' . esc_html($error) . '</small>'; }
    echo '</p><p><a class="button" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=rgp_lead_resend&lead=' . $post->ID), 'rgp_lead_resend_' . $post->ID)) . '">Отправить письмо ' . ($mail === 'sent' ? 'ещё раз' : 'повторно') . '</a></p>';
    $kind = get_post_meta($post->ID, '_rgp_kind', true); $got = (array) get_post_meta($post->ID, '_rgp_mail_sent_to', true);
    echo '<p class="description">Получатели этой формы: ' . esc_html(implode(', ', rgp_recipients($kind))) . ($got ? '<br>Уже получили: ' . esc_html(implode(', ', $got)) : '') . ($mail === 'partial' ? '<br>Повторная отправка уйдёт только тем, кто письмо не получил.' : '') . '</p><hr>';
    echo '<p><a class="submitdelete" href="' . esc_url(get_delete_post_link($post->ID)) . '">Переместить в корзину</a></p>';
}
add_action('save_post_rgp_lead', function ($id) {
    if (!is_string($_POST['rgp_lead_nonce'] ?? null) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rgp_lead_nonce'])), 'rgp_lead_save') || !current_user_can('edit_post', $id)) { return; }
    $status = is_string($_POST['rgp_lead_status'] ?? null) ? sanitize_key($_POST['rgp_lead_status']) : '';
    if (isset(RGP_LEAD_STATUSES[$status])) { update_post_meta($id, '_rgp_status', $status); }
    if (is_string($_POST['rgp_lead_note'] ?? null)) { update_post_meta($id, '_rgp_note', sanitize_textarea_field(wp_unslash($_POST['rgp_lead_note']))); }
});
add_filter('wp_insert_post_data', function ($data, $raw) {
    // Leads are never published, whatever arrives from the edit form.
    if ($data['post_type'] === 'rgp_lead' && !in_array($data['post_status'], array('trash', 'private'), true)) { $data['post_status'] = 'private'; }
    return $data;
}, 10, 2);
add_filter('redirect_post_location', function ($location, $id) { return get_post_type($id) === 'rgp_lead' ? add_query_arg('rgp_lead_msg', 'saved', remove_query_arg('message', $location)) : $location; }, 10, 2);

function rgp_lead_guard($action) {
    $id = absint($_GET['lead'] ?? 0);
    if (!$id || get_post_type($id) !== 'rgp_lead' || !current_user_can('edit_post', $id)) { wp_die('Недостаточно прав.', 403); }
    check_admin_referer($action . '_' . $id);
    return $id;
}
add_action('admin_post_rgp_lead_file', function () {
    $id = rgp_lead_guard('rgp_lead_file'); $i = absint($_GET['file'] ?? -1);
    $files = (array) get_post_meta($id, '_rgp_files', true); $f = $files[$i] ?? null; $folder = rgp_lead_folder($id);
    if (!$f || !$folder || !preg_match('/^[a-f0-9]{32}\.bin$/', $f['file']) || !is_file($folder . '/' . $f['file'])) { wp_die('Файл не найден.', 404); }
    nocache_headers();
    header('Content-Type: application/octet-stream'); header('X-Content-Type-Options: nosniff');
    header("Content-Disposition: attachment; filename=\"" . sanitize_file_name($f['name']) . "\"; filename*=UTF-8''" . rawurlencode($f['name']));
    header('Content-Length: ' . filesize($folder . '/' . $f['file']));
    readfile($folder . '/' . $f['file']); exit;
});
function rgp_lead_resend($id) {
    $data = array('kind' => get_post_meta($id, '_rgp_kind', true), 'body' => get_post_meta($id, '_rgp_body', true), 'reply' => get_post_meta($id, '_rgp_reply', true));
    $only = null;
    if (get_post_meta($id, '_rgp_mail', true) === 'partial') { $only = array_values(array_diff(rgp_recipients($data['kind']), (array) get_post_meta($id, '_rgp_mail_sent_to', true))); }
    $result = rgp_deliver($data, rgp_lead_mail_files($id), $only); rgp_lead_mail_status($id, $result);
    return !is_wp_error($result);
}
add_action('admin_post_rgp_lead_resend', function () {
    $id = rgp_lead_guard('rgp_lead_resend');
    wp_safe_redirect(add_query_arg(array('post' => $id, 'action' => 'edit', 'rgp_lead_msg' => rgp_lead_resend($id) ? 'sent' : 'failed'), admin_url('post.php'))); exit;
});
add_action('admin_post_rgp_leads_export', function () {
    if (!current_user_can('rgp_manage_leads')) { wp_die('Недостаточно прав.', 403); }
    check_admin_referer('rgp_leads_export');
    $ids = get_posts(array('post_type' => 'rgp_lead', 'post_status' => 'private', 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC', 'meta_query' => rgp_leads_meta_query()));
    $labels = array(); foreach ($ids as $id) { foreach (array_keys((array) get_post_meta($id, '_rgp_fields', true)) as $l) { $labels[$l] = true; } }
    $labels = array_keys($labels);
    $cell = function ($v) { $v = (string) $v; return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v; };
    nocache_headers();
    header('Content-Type: text/csv; charset=UTF-8'); header('Content-Disposition: attachment; filename="rgp-zayavki-' . gmdate('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array_merge(array('Дата', 'Форма', 'Статус', 'Письмо'), $labels, array('Образцы', 'Вложения', 'Заметка')), ';');
    foreach ($ids as $id) {
        $fields = (array) get_post_meta($id, '_rgp_fields', true);
        $samples = array_map(function ($s) { return $s['name'] . ' (стиль ' . $s['category'] . (!empty($s['category_name']) ? ' ' . $s['category_name'] : '') . ', ' . $s['filtration'] . ', ' . $s['alcohol'] . '%)'; }, (array) get_post_meta($id, '_rgp_samples', true));
        $row = array(get_the_date('d.m.Y H:i', $id), RGP_LEAD_KINDS[get_post_meta($id, '_rgp_kind', true)] ?? '', RGP_LEAD_STATUSES[get_post_meta($id, '_rgp_status', true)] ?? '', get_post_meta($id, '_rgp_mail', true) === 'sent' ? 'отправлено' : 'не отправлено');
        foreach ($labels as $l) { $row[] = $fields[$l] ?? ''; }
        $row[] = implode('; ', $samples); $row[] = implode('; ', wp_list_pluck((array) get_post_meta($id, '_rgp_files', true), 'name')); $row[] = get_post_meta($id, '_rgp_note', true);
        fputcsv($out, array_map($cell, $row), ';');
    }
    fclose($out); exit;
});

/* Инструменты WordPress «Экспорт/Удаление персональных данных» находят заявки по e-mail. */
add_filter('wp_privacy_personal_data_exporters', function ($exporters) {
    $exporters['rgp-leads'] = array('exporter_friendly_name' => 'Заявки РОСГЛАВПИВО', 'callback' => function ($email) {
        $items = array();
        foreach (get_posts(array('post_type' => 'rgp_lead', 'post_status' => 'any', 'posts_per_page' => -1, 'meta_key' => '_rgp_email', 'meta_value' => $email)) as $p) {
            $data = array(); foreach ((array) get_post_meta($p->ID, '_rgp_fields', true) as $l => $v) { $data[] = array('name' => $l, 'value' => $v); }
            $items[] = array('group_id' => 'rgp-leads', 'group_label' => 'Заявки', 'item_id' => 'rgp-lead-' . $p->ID, 'data' => $data);
        }
        return array('data' => $items, 'done' => true);
    });
    return $exporters;
});
add_filter('wp_privacy_personal_data_erasers', function ($erasers) {
    $erasers['rgp-leads'] = array('eraser_friendly_name' => 'Заявки РОСГЛАВПИВО', 'callback' => function ($email) {
        $n = 0; foreach (get_posts(array('post_type' => 'rgp_lead', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '_rgp_email', 'meta_value' => $email)) as $id) { wp_delete_post($id, true); $n++; }
        return array('items_removed' => $n > 0, 'items_retained' => false, 'messages' => array(), 'done' => true);
    });
    return $erasers;
});
