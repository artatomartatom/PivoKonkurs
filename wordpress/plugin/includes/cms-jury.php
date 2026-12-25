<?php
/**
 * v3.3
 * - Jury biography: one field with any number of sections (heading, dated rows, paragraphs) instead of
 *   a fixed list of imported fields that differed for every person.
 * - Files of this site linked with an old domain (test site) are shown from this site when the file exists here.
 */
if (!defined('ABSPATH')) { exit; }

/* ---------- Biography sections ---------- */

function rgp_bio_paragraphs($text) {
    return array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/u', str_replace("\r", '', (string) $text))), 'strlen'));
}
function rgp_bio_clean($value) {
    $value = is_array($value) ? $value : array(); $out = array('intro' => '', 'sections' => array());
    $out['intro'] = is_scalar($value['intro'] ?? null) ? sanitize_textarea_field((string) $value['intro']) : '';
    foreach (is_array($value['sections'] ?? null) ? array_slice($value['sections'], 0, 50) : array() as $k => $s) {
        if (!is_array($s) || $k === '__S__') { continue; }
        $rows = array();
        foreach (is_array($s['rows'] ?? null) ? array_slice($s['rows'], 0, 100) : array() as $rk => $r) {
            if (!is_array($r) || $rk === '__R__') { continue; }
            $date = is_scalar($r['date'] ?? null) ? sanitize_text_field((string) $r['date']) : '';
            $text = is_scalar($r['text'] ?? null) ? sanitize_textarea_field((string) $r['text']) : '';
            if ($date !== '' || $text !== '') { $rows[] = array('date' => $date, 'text' => $text); }
        }
        $heading = is_scalar($s['heading'] ?? null) ? sanitize_text_field((string) $s['heading']) : '';
        $text = is_scalar($s['text'] ?? null) ? sanitize_textarea_field((string) $s['text']) : '';
        if ($heading !== '' || $text !== '' || $rows) { $out['sections'][] = array('heading' => $heading, 'rows' => $rows, 'text' => $text); }
    }
    return $out;
}
function rgp_bio_render($value) {
    $v = is_array($value) ? $value : array(); $html = '';
    foreach (rgp_bio_paragraphs($v['intro'] ?? '') as $p) { $html .= '<p>' . esc_html($p) . '</p>'; }
    foreach ((array) ($v['sections'] ?? array()) as $s) {
        if (!is_array($s)) { continue; }
        $rows = ''; foreach ((array) ($s['rows'] ?? array()) as $r) { if (is_array($r)) { $rows .= '<div><dt>' . esc_html($r['date'] ?? '') . '</dt><dd>' . nl2br(esc_html($r['text'] ?? '')) . '</dd></div>'; } }
        $paras = ''; foreach (rgp_bio_paragraphs($s['text'] ?? '') as $p) { $paras .= '<p>' . esc_html($p) . '</p>'; }
        $heading = trim((string) ($s['heading'] ?? ''));
        if ($heading === '' && $rows === '' && $paras === '') { continue; }
        $html .= '<section class="expert-block">' . ($heading !== '' ? '<h3>' . esc_html($heading) . '</h3>' : '') . ($rows !== '' ? '<dl class="expert-timeline">' . $rows . '</dl>' : '') . $paras . '</section>';
    }
    return $html;
}
function rgp_bio_section_html($name, $i, $s = array()) {
    $n = $name . '[sections][' . $i . ']';
    $h = '<div class="rgp-bio-section" data-rgp-bio-section><div class="rgp-bio-head"><span class="dashicons dashicons-menu" title="Перетащить раздел"></span>';
    $h .= '<input class="large-text" name="' . esc_attr($n . '[heading]') . '" value="' . esc_attr($s['heading'] ?? '') . '" placeholder="Заголовок раздела, например «Образование»" aria-label="Заголовок раздела">';
    $h .= '<button type="button" class="button-link button-link-delete" data-rgp-bio-remove>Удалить раздел</button></div>';
    $h .= '<p class="rgp-bio-label">Даты и события (необязательно)</p><div class="rgp-bio-rows" data-rgp-bio-rows data-name="' . esc_attr($n) . '">';
    foreach (array_values((array) ($s['rows'] ?? array())) as $ri => $r) { $h .= rgp_bio_row_html($n, $ri, (array) $r); }
    $h .= '</div><p><button type="button" class="button" data-rgp-bio-add-row>+ Строка с датой</button></p>';
    $h .= '<label class="rgp-bio-label">Текст раздела (необязательно; новый абзац — через пустую строку)<textarea class="large-text" rows="4" name="' . esc_attr($n . '[text]') . '">' . esc_textarea($s['text'] ?? '') . '</textarea></label></div>';
    return $h;
}
function rgp_bio_row_html($n, $ri, $r = array()) {
    $rn = $n . '[rows][' . $ri . ']';
    return '<div class="rgp-bio-row" data-rgp-bio-row><span class="dashicons dashicons-menu" title="Перетащить строку"></span><input name="' . esc_attr($rn . '[date]') . '" value="' . esc_attr($r['date'] ?? '') . '" placeholder="Год / период" aria-label="Год или период"><textarea rows="2" name="' . esc_attr($rn . '[text]') . '" placeholder="Событие" aria-label="Событие">' . esc_textarea($r['text'] ?? '') . '</textarea><button type="button" class="button" data-rgp-bio-remove-row aria-label="Удалить строку">×</button></div>';
}
function rgp_bio_input($name, $value) {
    $v = is_array($value) ? $value : array();
    $h = '<div class="rgp-bio" data-rgp-bio data-name="' . esc_attr($name) . '">';
    $h .= '<label class="rgp-bio-label">Вводный текст над разделами (необязательно)<textarea class="large-text" rows="3" name="' . esc_attr($name . '[intro]') . '">' . esc_textarea($v['intro'] ?? '') . '</textarea></label>';
    $h .= '<div class="rgp-bio-sections" data-rgp-bio-sections>';
    foreach (array_values((array) ($v['sections'] ?? array())) as $i => $s) { $h .= rgp_bio_section_html($name, $i, (array) $s); }
    $h .= '</div><p><button type="button" class="button button-primary" data-rgp-bio-add>+ Добавить раздел</button></p>';
    $h .= '<template data-rgp-bio-template>' . rgp_bio_section_html($name, '__S__') . '</template>';
    $h .= '<template data-rgp-bio-row-template>' . rgp_bio_row_html($name . '[sections][__S__]', '__R__') . '</template>';
    $h .= '<p class="description">У каждого члена жюри — своё число разделов: «+ Добавить раздел», «Удалить раздел», порядок — перетаскиванием за ☰. В разделе можно заполнить даты, текст или и то и другое.</p></div>';
    return $h;
}

/** Imported jury profile → one biography field. Returns [schema, views, values] or null. */
function rgp_jury_convert($schema, $views, $values) {
    if (!is_array($schema) || !is_array($views) || isset($schema['bio'])) { return null; }
    $get = function ($k) use ($schema, $values) { return $values[$k] ?? ($schema[$k]['default'] ?? ''); };
    $bio = null; $changed = false;
    foreach ($views as $vk => $view) {
        if (!is_string($view) || strpos($view, 'expert-profile__content') === false) { continue; }
        if (!preg_match('~(<h2\b[^>]*>%%RGP_title%%</h2>)(.*?)(</div>\s*</div>\s*</section>\s*)$~s', $view, $m, PREG_OFFSET_CAPTURE)) { return null; }
        $segment = $m[2][0];
        $parsed = array('intro' => array(), 'sections' => array());
        $rest = preg_replace_callback('~<section class="expert-block">(.*?)</section>|<p>%%RGP_(\w+)%%</p>~s', function ($x) use (&$parsed, $get) {
            if (!empty($x[2])) { $parsed['intro'][] = (string) $get($x[2]); return ''; }
            $inner = $x[1]; $s = array('heading' => '', 'rows' => array(), 'text' => array());
            $inner = preg_replace_callback('~<h3>%%RGP_(\w+)%%</h3>~', function ($y) use (&$s, $get) { $s['heading'] = (string) $get($y[1]); return ''; }, $inner);
            $inner = preg_replace_callback('~<dl class="expert-timeline">%%RGP_(\w+)%%</dl>~', function ($y) use (&$s, $get) { foreach ((array) $get($y[1]) as $r) { if (is_array($r)) { $s['rows'][] = array('date' => (string) ($r['date'] ?? ''), 'text' => (string) ($r['text'] ?? '')); } } return ''; }, $inner);
            $inner = preg_replace_callback('~<p>%%RGP_(\w+)%%</p>~', function ($y) use (&$s, $get) { $s['text'][] = (string) $get($y[1]); return ''; }, $inner);
            if (trim($inner) !== '') { $parsed['bad'] = true; }
            $s['text'] = implode("\n\n", $s['text']); $parsed['sections'][] = $s; return '';
        }, $segment);
        if (trim($rest) !== '' || !empty($parsed['bad'])) { return null; } // unknown markup: keep the record as it is
        $bio = array('intro' => implode("\n\n", $parsed['intro']), 'sections' => $parsed['sections']);
        $views[$vk] = substr($view, 0, $m[2][1]) . "\n          %%RGP_bio%%\n        " . $m[3][0];
        $changed = true;
    }
    if (!$changed) { return null; }
    list($schema, $values) = rgp_v3_prune_schema($schema, $values, $views);
    $schema['bio'] = array('type' => 'jury_bio', 'label' => 'Биография — разделы', 'default' => array('intro' => '', 'sections' => array()));
    $values['bio'] = $bio;
    return array($schema, $views, $values);
}

/* ---------- Files of this site under an old domain ---------- */

function rgp_legacy_hosts() {
    return apply_filters('rgp_legacy_hosts', array('pivo-kon.test.artatom.ru', 'pivo-kon2.test.artatom.ru', 'www.pivo-kon.test.artatom.ru'));
}
/** https://old-domain/wp-content/uploads/… or /assets/… → the same file on this site, if it exists here. */
function rgp_local_url($url) {
    if (!is_string($url) || !preg_match('~^https?://([^/"\'\s]+)(/(?:wp-content/uploads|assets)/[^?#"\'\s]+)([?#][^"\'\s]*)?$~i', $url, $m)) { return $url; }
    $host = strtolower($m[1]); $own = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
    if ($host === $own || !in_array($host, rgp_legacy_hosts(), true)) { return $url; }
    $path = $m[2]; $rel = rawurldecode($path); if (strpos($rel, '..') !== false) { return $url; }
    if (strpos($path, '/wp-content/uploads/') === 0) {
        $up = wp_upload_dir(null, false); $sub = substr($path, strlen('/wp-content/uploads/'));
        return is_file(trailingslashit($up['basedir']) . rawurldecode($sub)) ? trailingslashit($up['baseurl']) . $sub . ($m[3] ?? '') : $url;
    }
    return is_file(untrailingslashit(ABSPATH) . $rel) ? home_url($path) . ($m[3] ?? '') : $url;
}
function rgp_local_urls_in($html) {
    $hosts = implode('|', array_map(function ($h) { return preg_quote($h, '~'); }, rgp_legacy_hosts()));
    if ($hosts === '') { return $html; }
    return preg_replace_callback('~https?://(?:' . $hosts . ')/(?:wp-content/uploads|assets)/[^"\'\s<>)]+~i', function ($m) { return rgp_local_url($m[0]); }, (string) $html);
}

/* ---------- One-time upgrade ---------- */

function rgp_v33_upgrade() {
    foreach (get_posts(array('post_type' => array_diff(array_keys(rgp_cms_types()), array('rgp_block')), 'post_status' => 'any', 'posts_per_page' => -1)) as $p) {
        if (rgp_native_key($p->ID)) { continue; }
        $schema = get_post_meta($p->ID, '_rgp_schema', true); $views = get_post_meta($p->ID, '_rgp_views', true); $values = rgp_cms_values($p->ID); $changed = false;
        if ($r = rgp_ui_convert($schema, $views, $values, $p->post_type)) { list($schema, $views, $values) = $r; $changed = true; }
        if ($p->post_type === 'rgp_jury' && ($r = rgp_jury_convert($schema, $views, $values))) { list($schema, $views, $values) = $r; $changed = true; }
        foreach ((array) $schema as $k => $f) {
            if (in_array($f['type'] ?? '', array('file', 'image', 'video', 'url'), true) && is_string($values[$k] ?? null) && ($l = rgp_local_url($values[$k])) !== $values[$k]) { $values[$k] = $l; $changed = true; }
        }
        if (!$changed) { continue; }
        update_post_meta($p->ID, '_rgp_schema', wp_slash($schema)); update_post_meta($p->ID, '_rgp_views', wp_slash($views));
        wp_update_post(wp_slash(array('ID' => $p->ID, 'post_content' => wp_json_encode($values, JSON_UNESCAPED_UNICODE))));
    }
    $models = get_option('rgp_cms_models', array());
    if (is_array($models)) {
        foreach ($models as $type => $list) {
            if ($type === 'rgp_block') { continue; }
            foreach ((array) $list as $k => $m) {
                $s = $m['schema'] ?? array(); $v = $m['views'] ?? array();
                if ($r = rgp_ui_convert($s, $v, array(), $type)) { list($s, $v) = $r; }
                if ($type === 'rgp_jury' && ($r = rgp_jury_convert($s, $v, array()))) { list($s, $v) = $r; $s['bio']['default'] = $r[2]['bio']; }
                $models[$type][$k]['schema'] = $s; $models[$type][$k]['views'] = $v;
            }
        }
        update_option('rgp_cms_models', $models, false);
    }
    update_option('rgp_v33_version', 1, false);
}
add_action('admin_init', function () {
    if ((int) get_option('rgp_cms_version') >= 3 && (int) get_option('rgp_shared_version') >= 1 && (int) get_option('rgp_v33_version') < 1 && current_user_can('edit_pages')) { rgp_v33_upgrade(); }
}, 7);
