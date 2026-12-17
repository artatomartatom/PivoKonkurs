<?php
if (!defined('ABSPATH')) { exit; }
function rgp_can_edit() { return current_user_can('manage_options') && current_user_can('unfiltered_html'); }
function rgp_seed() {
    $file = get_template_directory() . '/seed.json';
    return is_readable($file) ? json_decode(file_get_contents($file), true) : null;
}
function rgp_photos() {
    $items = get_option('rgp_photos', array());
    $photos = array();
    foreach ($items as $id) {
        $full = wp_get_attachment_image_src((int) $id, 'full');
        $thumb = wp_get_attachment_image_src((int) $id, 'medium_large');
        if ($full) { $photos[] = array('id' => (int) $id, 'full' => $full[0], 'thumb' => $thumb ? $thumb[0] : $full[0], 'width' => $full[1], 'height' => $full[2]); }
    }
    return $photos;
}
function rgp_gallery_html() {
    $html = '';
    foreach (rgp_photos() as $i => $photo) {
        $n = $i + 1;
        $html .= '<a class="gallery-shot" id="photo-' . $n . '" href="' . esc_url($photo['full']) . '" data-photo="' . $n . '" aria-label="Открыть фото ' . $n . '"><img src="' . esc_url($photo['thumb']) . '" alt="Фото конкурса ' . $n . '" loading="' . ($n <= 4 ? 'eager' : 'lazy') . '" decoding="async" width="' . (int) $photo['width'] . '" height="' . (int) $photo['height'] . '"><span class="gallery__zoom" aria-hidden="true"></span></a>';
    }
    return $html;
}
function rgp_assets($html) {
    $base = trailingslashit(get_template_directory_uri());
    // Only local relative paths; external MP4/PDF URLs stay byte-for-byte unchanged.
    $html = preg_replace_callback('~(?<=[\x22\x27(])((?:assets|css|js)/[^\x22\x27)\s<>]+)~u', function ($m) use ($base) {
        $map = get_option('rgp_media_map', array());
        $clean = preg_replace('/\?.*$/', '', $m[1]);
        return esc_url($map[$clean] ?? ($base . $m[1]));
    }, $html);
    return $html;
}
function rgp_render($html, $forms = true) {
    $html = str_replace(array('[rgp_header]', '[rgp_footer]', '[rgp_gallery]'), array(get_option('rgp_header', ''), get_option('rgp_footer', ''), rgp_gallery_html()), $html);
    if (function_exists('rgp_cms_expand')) { $html = rgp_contacts_render(rgp_cms_links(rgp_cms_expand($html))); }
    $html = str_replace('[rgp_gallery]', rgp_gallery_html(), $html);
    $photos = rgp_photos();
    $html = preg_replace('/data-photo-count="\d+"/', 'data-photo-count="' . count($photos) . '"', $html);
    // Homepage previews follow the same editable gallery, not hard-coded filenames.
    $html = preg_replace_callback('~(<button[^>]*data-gallery-open="(\d+)"[^>]*>)(.*?)(</button>)~s', function ($m) use ($photos) {
        $p = $photos[(int) $m[2] - 1] ?? null;
        if (!$p) { return ''; }
        return $m[1] . '<img src="' . esc_url($p['thumb']) . '" alt="Фото конкурса ' . (int) $m[2] . '" loading="lazy" width="' . (int) $p['width'] . '" height="' . (int) $p['height'] . '"><span class="gallery__zoom" aria-hidden="true"></span>' . $m[4];
    }, $html);
    $html = rgp_assets($html);
    if ($forms) { $html = rgp_prepare_forms($html); }
    return $html;
}
function rgp_import_media($relative) {
    $map = get_option('rgp_media_map', array());
    if (isset($map[$relative])) { return $map[$relative]; }
    $source = get_template_directory() . '/' . $relative;
    if (!is_readable($source) || !preg_match('~^assets/.*\.(jpe?g|png|gif|pdf|zip|webp)$~i', $relative)) { return ''; }
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $tmp = wp_tempnam(basename($relative));
    if (!$tmp || !copy($source, $tmp)) { return ''; }
    $id = media_handle_sideload(array('name' => basename($relative), 'tmp_name' => $tmp), 0);
    if (is_wp_error($id)) { @unlink($tmp); return ''; }
    update_post_meta($id, '_rgp_source', $relative);
    $url = wp_get_attachment_url($id);
    $map[$relative] = $url;
    update_option('rgp_media_map', $map, false);
    return $url;
}
function rgp_import() {
    $seed = rgp_seed();
    if (!$seed) { return new WP_Error('missing_theme', 'Активируйте тему РОСГЛАВПИВО из подготовленного ZIP.'); }
    // Explicit, non-destructive import. Never overwrite an existing edited page or shared block.
    foreach (array('header', 'footer') as $part) { add_option('rgp_' . $part, $seed[$part], '', false); }
    $created = array();
    foreach ($seed['pages'] as $item) {
        $slug = $item['slug'] === 'index' ? 'home' : $item['slug'];
        $existing = get_page_by_path($slug);
        if ($existing) {
            if ($slug === 'home' && get_post_meta($existing->ID, '_rgp_managed', true)) { $created['home'] = $existing->ID; }
            continue;
        }
        $id = wp_insert_post(wp_slash(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => $item['title'], 'post_name' => $slug, 'post_content' => $item['content'])), true);
        if (is_wp_error($id)) { return $id; }
        foreach (array('styles', 'scripts', 'body_class', 'description') as $key) { update_post_meta($id, '_rgp_' . $key, $item[$key]); }
        update_post_meta($id, '_rgp_managed', 1);
        $created[$slug] = $id;
    }
    if (isset($created['home'])) { update_option('show_on_front', 'page'); update_option('page_on_front', $created['home']); }
    // Idempotent media import; no duplicated attachments on repeated execution.
    $ids = array();
    $cursor = (int) get_option('rgp_import_cursor', 0);
    foreach (array_slice($seed['photos'], $cursor, 3) as $photo) {
        $url = rgp_import_media('assets/img/gallery/' . $photo['file']);
        if (!$url) { return new WP_Error('media_failed', 'Не удалось импортировать фото: ' . $photo['file']); }
        $ids[] = attachment_url_to_postid($url);
        update_option('rgp_import_cursor', ++$cursor, false);
    }
    if ($cursor < count($seed['photos'])) { return false; }
    $ids = array();
    foreach ($seed['photos'] as $photo) { $ids[] = attachment_url_to_postid(get_option('rgp_media_map', array())['assets/img/gallery/' . $photo['file']] ?? ''); }
    if (!get_option('rgp_gallery_initialized')) { update_option('rgp_photos', $ids, false); update_option('rgp_gallery_initialized', 1); }
    foreach (glob(get_template_directory() . '/assets/docs/*') as $file) { rgp_import_media('assets/docs/' . basename($file)); }
    update_option('permalink_structure', '/%postname%/');
    flush_rewrite_rules();
    update_option('rgp_imported', 1);
    return function_exists('rgp_cms_migrate_step') ? rgp_cms_migrate_step() : true;
}
// Managed layouts use the dedicated visual editor, not wpautop/Gutenberg rewriting.
add_filter('use_block_editor_for_post', function ($use, $post) { return get_post_meta($post->ID, '_rgp_managed', true) ? false : $use; }, 10, 2);
add_filter('page_row_actions', function ($actions, $post) {
    if (get_post_meta($post->ID, '_rgp_managed', true) && rgp_can_edit()) { $actions['rgp'] = '<a href="' . esc_url(admin_url('admin.php?page=rgp-content&target=' . $post->ID)) . '">Блоки страницы</a>'; }
    return $actions;
}, 10, 2);

function rgp_assets_url($relative) {
    if (preg_match('~^https?://~i', $relative)) { return $relative; }
    $map=get_option('rgp_media_map',array()); return $map[$relative]??trailingslashit(get_template_directory_uri()).ltrim($relative,'/');
}
