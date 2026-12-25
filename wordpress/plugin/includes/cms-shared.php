<?php
/**
 * Texts that must be edited in one place only.
 *
 * 1. Interface captions (video player messages, «Открыть ↗», «Скачать PDF ↓» …) are site-wide settings:
 *    records reference them as %%RGP_UI_key%% instead of keeping their own copy.
 * 2. Blocks repeated on several pages with the same content (SEO text, registration call to action,
 *    cookie notice …) are linked: one block is edited, the copies on other pages show its texts.
 *    Each copy keeps its own page markup, order and visibility.
 */
if (!defined('ABSPATH')) { exit; }

function rgp_ui_defaults() {
    return array(
        'video_unsupported' => array('label' => 'Видео: браузер не может показать видео', 'text' => 'Ваш браузер не поддерживает встроенное видео.'),
        'video_error'       => array('label' => 'Видео: файл не загрузился', 'text' => 'Не удалось загрузить видео. Попробуйте открыть файл по ссылке ниже.'),
        'video_open'        => array('label' => 'Видео: ссылка на файл под плеером', 'text' => 'Открыть видео отдельным файлом ↗'),
        'open'              => array('label' => 'Кнопка «Открыть» (презентации)', 'text' => 'Открыть ↗'),
        'download'          => array('label' => 'Кнопка «Скачать» (презентации, документы)', 'text' => 'Скачать ↓'),
        'pdf_open'          => array('label' => 'Кнопка «Открыть PDF» (документы, статьи)', 'text' => 'Открыть PDF ↗'),
        'pdf_download'      => array('label' => 'Кнопка «Скачать PDF» (документы, статьи)', 'text' => 'Скачать PDF ↓'),
        'jury_back'         => array('label' => 'Жюри: ссылка из карточки к списку', 'text' => '↑ К руководству'),
    );
}
function rgp_ui($key) {
    $saved = get_option('rgp_ui_texts', array()); $defaults = rgp_ui_defaults();
    if (is_array($saved) && isset($saved[$key]) && is_string($saved[$key])) { return $saved[$key]; }
    return $defaults[$key]['text'] ?? '';
}
function rgp_ui_render($html) {
    return preg_replace_callback('/%%RGP_UI_([a-z_]+)%%/', function ($m) { return esc_html(rgp_ui($m[1])); }, (string) $html);
}

/**
 * Text fields holding an interface caption become references to the site-wide caption;
 * a link that repeats the file of the same record follows that file. Returns null when nothing changes.
 */
function rgp_ui_convert($schema, $views, $values, $type = '') {
    if (!is_array($schema) || !is_array($views)) { return null; }
    // A document has one file: extra file fields of imported layouts (the same PDF linked twice) follow «Файл документа».
    if ($type === 'rgp_document' && isset($schema['document_file'])) {
        foreach ($schema as $key => $f) {
            if ($key === 'document_file' || ($f['type'] ?? '') !== 'file') { continue; }
            $extra = trim((string) ($values[$key] ?? ($f['default'] ?? '')));
            if (trim((string) ($values['document_file'] ?? '')) === '' && $extra !== '') { $values['document_file'] = $extra; }
            $values[$key] = $values['document_file'] ?? ($schema['document_file']['default'] ?? '');
        }
    }
    $known = array(); foreach (rgp_ui_defaults() as $k => $d) { $known[$d['text']] = $k; }
    $removed = array(); $media = array(); $follow = array();
    if (isset($schema['document_file'])) { $d = trim((string) ($values['document_file'] ?? ($schema['document_file']['default'] ?? ''))); if ($d !== '') { $media[$d] = 'document_file'; } }
    foreach ($schema as $key => $f) {
        $v = $values[$key] ?? ($f['default'] ?? ''); if (!is_string($v)) { continue; }
        if (($f['type'] ?? '') === 'text' && isset($known[trim($v)])) { $removed[$key] = $known[trim($v)]; }
        if (in_array($f['type'] ?? '', array('video', 'file'), true) && trim($v) !== '') {
            // The same file in two fields: the second one follows the first, so changing the file once changes every link.
            if (isset($media[trim($v)]) && $media[trim($v)] !== $key) { $follow[$key] = $media[trim($v)]; } else { $media[trim($v)] = $key; }
        }
    }
    foreach ($schema as $key => $f) {
        $v = $values[$key] ?? ($f['default'] ?? '');
        if (($f['type'] ?? '') === 'url' && is_string($v) && trim($v) !== '' && isset($media[trim($v)])) { $follow[$key] = $media[trim($v)]; }
    }
    if (!$removed && !$follow) { return null; }
    $replace = array();
    foreach ($removed as $k => $ui) { $replace['%%RGP_' . $k . '%%'] = '%%RGP_UI_' . $ui . '%%'; }
    foreach ($follow as $k => $file) { $replace['%%RGP_' . $k . '%%'] = '%%RGP_' . $file . '%%'; }
    foreach ($views as $vk => $view) { if (is_string($view)) { $views[$vk] = strtr($view, $replace); } }
    foreach (array_merge(array_keys($removed), array_keys($follow)) as $k) { unset($schema[$k], $values[$k]); }
    foreach ($schema as $k => $f) {
        // Field captions referred to the removed fields («Файл видео — %%RGP_…%%»): name the record instead.
        $schema[$k]['label'] = preg_replace_callback('/%%RGP_(\w+)%%/', function ($m) use ($removed, $follow) {
            if (isset($removed[$m[1]])) { return '%%RGP_title%%'; }
            if (isset($follow[$m[1]])) { return '%%RGP_' . $follow[$m[1]] . '%%'; }
            return $m[0];
        }, (string) ($f['label'] ?? ''));
    }
    return array($schema, $views, $values);
}

/* ---------- Linked blocks ---------- */

/** Source block whose texts this copy shows (0 when the block is independent). */
function rgp_shared_source($id) {
    $src = (int) get_post_meta($id, '_rgp_shared_from', true);
    if (!$src || $src === (int) $id) { return 0; }
    $p = get_post($src);
    return $p && $p->post_type === 'rgp_block' && $p->post_status !== 'trash' ? $src : 0;
}
function rgp_shared_copies($src) {
    return get_posts(array('post_type' => 'rgp_block', 'post_status' => array('publish', 'draft', 'pending', 'private', 'future'), 'posts_per_page' => -1, 'meta_key' => '_rgp_shared_from', 'meta_value' => (int) $src, 'orderby' => 'ID', 'order' => 'ASC'));
}
/** Values of a copy taken from its source, field by field. */
function rgp_shared_values($id, $values) {
    $src = rgp_shared_source($id); if (!$src) { return $values; }
    $map = get_post_meta($id, '_rgp_shared_map', true); if (!is_array($map)) { return $values; }
    $sv = rgp_cms_values($src); $ss = get_post_meta($src, '_rgp_schema', true) ?: array();
    foreach ($map as $ck => $sk) {
        if (array_key_exists($sk, $sv)) { $values[$ck] = $sv[$sk]; } elseif (isset($ss[$sk]['default'])) { $values[$ck] = $ss[$sk]['default']; }
        if (array_key_exists($sk . '_for', $sv)) { $values[$ck . '_for'] = $sv[$sk . '_for']; }
    }
    return $values;
}
function rgp_shared_title($post) {
    $src = rgp_shared_source($post->ID);
    return $src ? (string) get_post_field('post_title', $src) : $post->post_title;
}
/** Pages a block is placed on (labels). */
function rgp_shared_places($id) {
    $out = array(); $groups = rgp_cms_groups();
    foreach ((array) get_post_meta($id, '_rgp_groups', true) as $g) {
        $t = (string) ($groups[$g]['target'] ?? '');
        if (ctype_digit($t) && ($p = get_post((int) $t))) { $out[] = array('label' => rgp_cms_page_label($p), 'url' => admin_url('admin.php?page=rgp-content&target=' . $t)); }
        elseif ($t !== '') { $out[] = array('label' => $t === 'header' ? 'Шапка' : ($t === 'footer' ? 'Подвал' : $t), 'url' => admin_url('admin.php?page=rgp-content&target=' . $t)); }
    }
    return $out;
}
/** A copy gets its own texts again (current texts of the source), e.g. before it is changed for one page only. */
function rgp_shared_detach($id) {
    if (!get_post_meta($id, '_rgp_shared_from', true)) { return; }
    $values = rgp_shared_values($id, rgp_cms_values($id));
    delete_post_meta($id, '_rgp_shared_from'); delete_post_meta($id, '_rgp_shared_map');
    wp_update_post(wp_slash(array('ID' => $id, 'post_content' => wp_json_encode($values, JSON_UNESCAPED_UNICODE))));
}
/** The source is removed: the first copy becomes the new source of the others. */
function rgp_shared_source_removed($id) {
    if (get_post_type($id) !== 'rgp_block') { return; }
    $copies = get_posts(array('post_type' => 'rgp_block', 'post_status' => 'any', 'posts_per_page' => -1, 'meta_key' => '_rgp_shared_from', 'meta_value' => (int) $id, 'orderby' => 'ID', 'order' => 'ASC'));
    if (!$copies) { return; }
    $first = array_shift($copies); $first_map = get_post_meta($first->ID, '_rgp_shared_map', true) ?: array();
    rgp_shared_detach($first->ID);
    foreach ($copies as $c) {
        // copy key → old source key → key of the new source
        $old = get_post_meta($c->ID, '_rgp_shared_map', true) ?: array(); $back = array_flip($first_map); $map = array();
        foreach ($old as $ck => $sk) { if (isset($back[$sk])) { $map[$ck] = $back[$sk]; } }
        update_post_meta($c->ID, '_rgp_shared_from', $first->ID); update_post_meta($c->ID, '_rgp_shared_map', $map);
    }
}
add_action('wp_trash_post', 'rgp_shared_source_removed');
add_action('before_delete_post', 'rgp_shared_source_removed');

/** Identical blocks on different pages: same title, same field types and same texts, in the same order. */
function rgp_shared_link() {
    $sets = array();
    foreach (get_posts(array('post_type' => 'rgp_block', 'post_status' => array('publish', 'draft', 'pending', 'private'), 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC')) as $p) {
        if (rgp_native_key($p->ID) || get_post_meta($p->ID, '_rgp_shared_from', true)) { continue; }
        $schema = get_post_meta($p->ID, '_rgp_schema', true); if (!is_array($schema) || !$schema) { continue; }
        $views = implode('', (array) get_post_meta($p->ID, '_rgp_views', true));
        if (preg_match('/<form\b/i', $views)) { continue; } // forms stay single
        $values = rgp_cms_values($p->ID); $sig = array($p->post_title);
        foreach ($schema as $k => $f) { $sig[] = array($f['type'] ?? '', rgp_cms_is_filemeta($f) ? '' : ($values[$k] ?? ($f['default'] ?? ''))); }
        $sets[md5(serialize($sig))][] = $p;
    }
    $linked = 0;
    foreach ($sets as $set) {
        if (count($set) < 2) { continue; }
        $src = array_shift($set); $skeys = array_keys(get_post_meta($src->ID, '_rgp_schema', true));
        foreach ($set as $copy) {
            $ckeys = array_keys(get_post_meta($copy->ID, '_rgp_schema', true));
            if (count($ckeys) !== count($skeys)) { continue; }
            $map = array_combine($ckeys, $skeys);
            update_post_meta($copy->ID, '_rgp_shared_from', $src->ID); update_post_meta($copy->ID, '_rgp_shared_map', $map);
            // Blocks that followed this one now follow the same source directly (no chains).
            foreach (get_posts(array('post_type' => 'rgp_block', 'post_status' => 'any', 'posts_per_page' => -1, 'meta_key' => '_rgp_shared_from', 'meta_value' => (int) $copy->ID)) as $sub) {
                $old = get_post_meta($sub->ID, '_rgp_shared_map', true) ?: array(); $new = array();
                foreach ($old as $k => $via) { if (isset($map[$via])) { $new[$k] = $map[$via]; } }
                update_post_meta($sub->ID, '_rgp_shared_from', $src->ID); update_post_meta($sub->ID, '_rgp_shared_map', $new);
            }
            $linked++;
        }
    }
    return $linked;
}

/** One-time upgrade: interface captions become site-wide, repeated blocks become linked. */
function rgp_shared_upgrade() {
    foreach (get_posts(array('post_type' => array_keys(rgp_cms_types()), 'post_status' => 'any', 'posts_per_page' => -1)) as $p) {
        if (rgp_native_key($p->ID)) { continue; }
        $r = rgp_ui_convert(get_post_meta($p->ID, '_rgp_schema', true), get_post_meta($p->ID, '_rgp_views', true), rgp_cms_values($p->ID), $p->post_type);
        if (!$r) { continue; }
        update_post_meta($p->ID, '_rgp_schema', wp_slash($r[0])); update_post_meta($p->ID, '_rgp_views', wp_slash($r[1]));
        wp_update_post(wp_slash(array('ID' => $p->ID, 'post_content' => wp_json_encode($r[2], JSON_UNESCAPED_UNICODE))));
    }
    $models = get_option('rgp_cms_models', array());
    if (is_array($models)) {
        foreach ($models as $type => $list) {
            foreach ((array) $list as $k => $m) {
                $r = rgp_ui_convert($m['schema'] ?? array(), $m['views'] ?? array(), array(), $type);
                if ($r) { $models[$type][$k]['schema'] = $r[0]; $models[$type][$k]['views'] = $r[1]; }
            }
        }
        update_option('rgp_cms_models', $models, false);
    }
    rgp_shared_link();
    update_option('rgp_shared_version', 1, false);
}
add_action('admin_init', function () {
    if ((int) get_option('rgp_cms_version') >= 3 && (int) get_option('rgp_shared_version') < 1 && current_user_can('edit_pages')) { rgp_shared_upgrade(); }
}, 6);

/* ---------- Admin ---------- */

add_action('admin_menu', function () {
    add_submenu_page('rgp-site', 'Общие надписи', 'Общие надписи', 'edit_pages', 'rgp-ui-texts', 'rgp_ui_admin');
}, 20);
function rgp_ui_admin() {
    if (!current_user_can('edit_pages')) { return; }
    echo '<div class="wrap"><h1>Общие надписи</h1><p>Служебные надписи, одинаковые во всём сайте. Меняются здесь один раз — сразу во всех видео, документах, презентациях и карточках. В карточках эти надписи больше не вводятся.</p>';
    if (isset($_GET['saved'])) { echo '<div class="notice notice-success"><p>Надписи сохранены.</p></div>'; }
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="rgp_ui_texts">'; wp_nonce_field('rgp_ui_texts');
    echo '<table class="form-table">';
    foreach (rgp_ui_defaults() as $key => $d) {
        echo '<tr><th><label for="rgp-ui-' . esc_attr($key) . '">' . esc_html($d['label']) . '</label></th><td><input class="large-text" id="rgp-ui-' . esc_attr($key) . '" name="ui[' . esc_attr($key) . ']" value="' . esc_attr(rgp_ui($key)) . '"><p class="description">Исходный вариант: ' . esc_html($d['text']) . '</p></td></tr>';
    }
    echo '</table>'; submit_button('Сохранить надписи'); echo '</form></div>';
}
add_action('admin_post_rgp_ui_texts', function () {
    if (!current_user_can('edit_pages')) { wp_die('Недостаточно прав.', 403); }
    check_admin_referer('rgp_ui_texts');
    $in = isset($_POST['ui']) && is_array($_POST['ui']) ? wp_unslash($_POST['ui']) : array(); $out = array();
    foreach (rgp_ui_defaults() as $key => $d) { $out[$key] = is_string($in[$key] ?? null) ? sanitize_text_field($in[$key]) : $d['text']; }
    update_option('rgp_ui_texts', $out, false);
    wp_safe_redirect(admin_url('admin.php?page=rgp-ui-texts&saved=1')); exit;
});
/** Notice on the edit screen. Returns true when the fields must not be shown (linked copy). */
function rgp_shared_edit_notice($post) {
    if ($post->post_type !== 'rgp_block') { return false; }
    $src = rgp_shared_source($post->ID);
    $list = function ($ids) { $out = array(); foreach ($ids as $id) { foreach (rgp_shared_places($id) as $pl) { $out[$pl['label']] = '<a href="' . esc_url($pl['url']) . '">' . esc_html($pl['label']) . '</a>'; } } return implode(', ', $out); };
    if ($src) {
        $ids = array_merge(array($src), wp_list_pluck(rgp_shared_copies($src), 'ID'));
        echo '<div class="notice notice-info inline rgp-shared-notice"><p><strong>Общий блок.</strong> Этот же текст показывается на страницах: ' . $list($ids) . '. Тексты меняются в одном месте — изменения сразу появятся везде.</p>';
        echo '<p><a class="button button-primary" href="' . esc_url(get_edit_post_link($src)) . '">Редактировать общий блок</a> ';
        echo '<a class="button" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=rgp_unshare&id=' . $post->ID), 'rgp_unshare_' . $post->ID)) . '">Сделать отдельным для этой страницы</a></p>';
        echo '<p class="description">Скрыть блок только на этой странице — сохраните его здесь как черновик.</p></div>';
        return true;
    }
    $copies = rgp_shared_copies($post->ID);
    if ($copies) {
        echo '<div class="notice notice-info inline rgp-shared-notice"><p><strong>Общий блок: ' . (count($copies) + 1) . ' страниц(ы).</strong> Изменения текстов применяются сразу на страницах: ' . $list(array_merge(array($post->ID), wp_list_pluck($copies, 'ID'))) . '. Порядок и скрытие (черновик) настраиваются на каждой странице отдельно.</p></div>';
    }
    return false;
}
add_action('admin_post_rgp_unshare', function () {
    $id = absint($_GET['id'] ?? 0);
    if (!$id || get_post_type($id) !== 'rgp_block' || !current_user_can('edit_post', $id)) { wp_die('Недостаточно прав.', 403); }
    check_admin_referer('rgp_unshare_' . $id);
    rgp_shared_detach($id);
    wp_safe_redirect(add_query_arg('rgp_unshared', 1, get_edit_post_link($id, 'raw'))); exit;
});
