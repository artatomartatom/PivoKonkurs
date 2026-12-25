<?php
/**
 * Version 3 of the content model, built from editor feedback:
 * - file size / pages next to documents and protocols are calculated from the chosen file;
 * - seasons of winners are ordinary records with fixed fields (year, protocol, story, videos);
 * - beer categories are one list edited as plain text (add / remove / renumber at once);
 * - a «free block» with the standard WordPress editor (media, shortcodes) can be added to any page.
 */
if (!defined('ABSPATH')) { exit; }

/* ---------- Native (fixed-field) records ---------- */

function rgp_native_models() {
    return array(
        'rgp_season' => array(
            'season' => array('label' => 'Сезон победителей', 'schema' => array(
                'featured' => array('type' => 'checkbox', 'label' => 'Крупная карточка', 'help' => 'Для последних сезонов с описанием и видео.'),
                'protocol_title' => array('type' => 'text', 'label' => 'Название протокола', 'default' => 'Протокол заседания жюри конкурса'),
                'protocol_file' => array('type' => 'file', 'label' => 'Файл протокола (PDF)'),
                'protocol_meta' => array('type' => 'filemeta', 'label' => 'Формат и размер файла'),
                'story' => array('type' => 'rich', 'label' => 'Описание сезона (необязательно)'),
                'videos' => array('type' => 'repeater', 'label' => 'Видео сезона (необязательно)', 'add' => 'Добавить видео', 'columns' => array(
                    'title' => array('type' => 'text', 'label' => 'Заголовок'),
                    'video' => array('type' => 'video', 'label' => 'Файл MP4 или ссылка'),
                    'poster' => array('type' => 'image', 'label' => 'Обложка'),
                )),
            )),
        ),
        'rgp_block' => array(
            'free' => array('label' => 'Свободный блок — обычный редактор WordPress (текст, фото, таблицы, шорткоды плагинов)', 'schema' => array(
                'heading' => array('type' => 'text', 'label' => 'Заголовок блока (необязательно)'),
                'content' => array('type' => 'content', 'label' => 'Содержимое'),
            )),
        ),
    );
}
function rgp_native_key($id) { $k = get_post_meta($id, '_rgp_native', true); return is_string($k) ? $k : ''; }
function rgp_native_model($type, $key) { return rgp_native_models()[$type][$key] ?? null; }
/** Schema of a record: fixed schema for native records, stored schema for imported layouts. */
function rgp_cms_schema($id) {
    $native = rgp_native_key($id);
    if ($native && ($model = rgp_native_model(get_post_type($id), $native))) { return $model['schema']; }
    return get_post_meta($id, '_rgp_schema', true) ?: array();
}
function rgp_native_render($post, $values) {
    $key = rgp_native_key($post->ID);
    if ($post->post_type === 'rgp_season' && $key === 'season') { return rgp_render_season($post, $values); }
    if ($post->post_type === 'rgp_block' && $key === 'free') { return rgp_render_free_block($post, $values); }
    return '';
}
function rgp_render_season($post, $v) {
    $year = trim($post->post_title); $slug = sanitize_title($year) ?: (string) $post->ID; $y = esc_html($year);
    $html = '<article class="winners-season' . (!empty($v['featured']) ? ' winners-season--featured' : '') . '" id="season-' . esc_attr($slug) . '" aria-labelledby="year-' . esc_attr($slug) . '" tabindex="-1">';
    $html .= '<div class="winners-season__year"><p class="winners-season__label">Сезон</p><h3 id="year-' . esc_attr($slug) . '">' . $y . '</h3></div><div class="winners-season__content">';
    $file = (string) ($v['protocol_file'] ?? ''); $title = trim((string) ($v['protocol_title'] ?? ''));
    if ($file !== '' || $title !== '') {
        // Stored description is used only for the file it was written for (files hosted elsewhere cannot be measured).
        $stored = ($v['protocol_meta_for'] ?? '') === $file ? (string) ($v['protocol_meta'] ?? '') : '';
        $meta = $file !== '' ? (rgp_file_meta($file) ?: ($stored ?: strtoupper(pathinfo(wp_parse_url($file, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION)))) : 'Файл пока не опубликован';
        $html .= '<div class="winners-protocol"><span class="winners-protocol__icon" aria-hidden="true"><img src="assets/img/icons/pdf_svg.svg" alt="" width="32" height="40" loading="lazy"></span><div class="winners-protocol__text"><h4>' . esc_html($title ?: 'Протокол') . '</h4><p>' . esc_html($meta) . '</p></div>';
        if ($file !== '') {
            $href = rgp_cms_format($file, 'file');
            $html .= '<div class="winners-protocol__actions"><a class="winners-text-button" href="' . $href . '" target="_blank" rel="noopener" aria-label="Открыть протокол ' . esc_attr($year) . '">Открыть <span aria-hidden="true">↗</span></a><a class="winners-text-button" href="' . $href . '" download aria-label="Скачать протокол ' . esc_attr($year) . '">Скачать <span aria-hidden="true">↓</span></a></div>';
        }
        $html .= '</div>';
    }
    $story = trim((string) ($v['story'] ?? ''));
    if (wp_strip_all_tags($story) !== '') { $html .= '<div class="winners-season__story">' . wp_kses_post($story) . '</div>'; }
    $videos = array_filter((array) ($v['videos'] ?? array()), function ($r) { return is_array($r) && trim((string) ($r['video'] ?? '')) !== ''; });
    if ($videos) {
        $html .= '<div class="winners-videos">';
        foreach ($videos as $r) {
            $t = trim((string) ($r['title'] ?? '')) ?: 'Видео ' . $year; $src = rgp_cms_format($r['video'], 'video'); $poster = trim((string) ($r['poster'] ?? ''));
            $html .= '<div class="winners-video"><h4>' . esc_html($t) . '</h4><div class="media-player"><video controls playsinline preload="none" aria-label="' . esc_attr($t) . '" src="' . $src . '"' . ($poster !== '' ? ' poster="' . rgp_cms_format($poster, 'image') . '"' : '') . '>' . esc_html(rgp_ui('video_unsupported')) . '</video><p class="media-player__error" role="status" hidden>' . esc_html(rgp_ui('video_error')) . '</p><a class="media-player__link" href="' . $src . '" target="_blank" rel="noopener" aria-label="' . esc_attr(preg_replace('/\s*[↗↓]$/u', '', rgp_ui('video_open')) . ': ' . $t) . '">' . esc_html(rgp_ui('video_open')) . '</a></div></div>';
        }
        $html .= '</div>';
    }
    return $html . '</div></article>';
}
function rgp_render_free_block($post, $v) {
    $heading = trim((string) ($v['heading'] ?? ''));
    $content = (string) ($v['content'] ?? '');
    // Same pipeline as ordinary WordPress posts: paragraphs, embeds and shortcodes of any plugin (forms, captcha, galleries…).
    $content = apply_filters('the_content', $content);
    return '<section class="section rgp-free-block" id="block-' . (int) $post->ID . '"><div class="wrap">' . ($heading !== '' ? '<h2>' . esc_html($heading) . '</h2>' : '') . '<div class="rgp-free-block__content">' . $content . '</div></div></section>';
}

/* ---------- File format / size / pages ---------- */

/** Local path of a site file given as stored value (assets/…, uploads URL, theme URL or site URL). */
function rgp_file_local_path($value) {
    $value = rgp_local_url(trim((string) $value)); if ($value === '') { return ''; }
    $url = preg_match('~^assets/~', $value) ? rgp_assets_url($value) : $value;
    if (preg_match('~^assets/~', $value) && is_file(get_template_directory() . '/' . $value)) { return get_template_directory() . '/' . $value; }
    $strip = function ($u) { return preg_replace('~^https?:~i', '', (string) $u); };
    $u = $strip(strtok($url, '?#')); $up = wp_upload_dir(null, false);
    $roots = array(array($strip($up['baseurl']), $up['basedir']), array($strip(get_template_directory_uri()), get_template_directory()), array($strip(home_url()), untrailingslashit(ABSPATH)));
    foreach ($roots as $r) {
        if ($r[0] !== '' && strpos($u, trailingslashit($r[0])) === 0) {
            $rel = rawurldecode(substr($u, strlen(trailingslashit($r[0]))));
            if (strpos($rel, '..') !== false) { return ''; }
            $path = trailingslashit($r[1]) . $rel; return is_file($path) ? $path : '';
        }
    }
    return '';
}
/** «PDF · 366 КБ · 7 стр.» for local files; '' when the file is not on this site. */
function rgp_file_meta($value) {
    $path = rgp_file_local_path($value); if ($path === '') { return ''; }
    $size = (int) filesize($path); $ext = strtoupper(pathinfo($path, PATHINFO_EXTENSION));
    $key = 'rgp_fm_' . md5($path . '|' . $size . '|' . filemtime($path));
    $cached = get_transient($key); if (is_string($cached) && $cached !== '') { return $cached; }
    $meta = $ext . ' · ' . max(1, (int) ceil($size / 1024)) . ' КБ';
    if ($ext === 'PDF' && $size <= 60 * 1024 * 1024) {
        $data = (string) file_get_contents($path);
        $pages = preg_match_all('~/Type\s*/Page(?![a-zA-Z])~', $data);
        if (preg_match_all('~/Count\s+(\d+)~', $data, $m)) { $pages = max($pages, max(array_map('intval', $m[1]))); }
        if ($pages > 0) { $meta .= ' · ' . $pages . ' стр.'; }
    }
    set_transient($key, $meta, MONTH_IN_SECONDS);
    return $meta;
}
/** Text fields of imported layouts that only described the file (format · size · pages) become automatic. */
function rgp_cms_is_filemeta($field) {
    if (($field['type'] ?? '') === 'filemeta') { return true; }
    return ($field['type'] ?? '') === 'text' && preg_match('/^(PDF|DOCX?|XLSX?|ZIP|PPTX?|RAR)\s·\s\d+\sКБ(\s·\s\d+\sстр\.)?$/u', trim((string) ($field['default'] ?? '')));
}
function rgp_cms_record_file($schema, $values) {
    foreach ($schema as $k => $f) { if (($f['type'] ?? '') === 'file') { $v = (string) ($values[$k] ?? ($f['default'] ?? '')); if ($v !== '') { return $v; } } }
    return '';
}
function rgp_cms_filemeta_value($schema, $values, $key) {
    $file = rgp_cms_record_file($schema, $values);
    if ($file === '') { return 'Файл пока не опубликован'; }
    $measured = rgp_file_meta($file); if ($measured) { return $measured; }
    if (($values[$key . '_for'] ?? null) === $file && (string) ($values[$key] ?? '') !== '') { return (string) $values[$key]; }
    // A file on another site cannot be measured: the old description is kept only while the original file is selected.
    $original = rgp_cms_record_file($schema, array());
    $ext = strtoupper(pathinfo(wp_parse_url($file, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));
    return $file === $original ? (string) ($schema[$key]['default'] ?? $ext) : $ext;
}
add_action('wp_ajax_rgp_file_meta', function () {
    rgp_admin_guard('edit_pages');
    $raw = is_string($_POST['url'] ?? null) ? trim(wp_unslash($_POST['url'])) : '';
    $url = preg_match('~^assets/~', $raw) ? sanitize_text_field($raw) : esc_url_raw($raw);
    $meta = $url === '' ? 'Файл пока не опубликован' : rgp_file_meta($url);
    wp_send_json_success(array('meta' => $meta ?: 'Файл на другом сайте — размер не определяется', 'message' => ''));
});

/* ---------- Categories (beer styles) ---------- */

function rgp_categories() { $c = get_option('rgp_categories', array()); return is_array($c) ? $c : array(); }
/** Number => «Name» for validation, e-mails and the admin list of requests. */
function rgp_category_map() {
    $out = array(); foreach (rgp_categories() as $g) { foreach ((array) ($g['items'] ?? array()) as $i) { $out[(int) $i['n']] = (string) $i['name']; } }
    return $out;
}
function rgp_categories_to_text($groups) {
    $lines = array();
    foreach ($groups as $g) { $lines[] = '# ' . $g['title']; foreach ($g['items'] as $i) { $lines[] = $i['n'] . '. ' . $i['name']; } $lines[] = ''; }
    return trim(implode("\n", $lines));
}
/** Parses «# Group» / «12. Style» lines. Styles without a number continue the numbering. */
function rgp_categories_from_text($text, $renumber = false) {
    $groups = array(); $n = 0; $seen = array();
    foreach (preg_split('/\R/u', (string) $text) as $no => $line) {
        $line = trim(preg_replace('/\s+/u', ' ', $line)); if ($line === '') { continue; }
        if ($line[0] === '#') {
            $title = trim(ltrim($line, '# ')); if ($title === '') { return new WP_Error('rgp_cat', 'Строка ' . ($no + 1) . ': пустое название группы.'); }
            $groups[] = array('title' => mb_substr($title, 0, 120), 'items' => array()); continue;
        }
        if (!$groups) { return new WP_Error('rgp_cat', 'Строка ' . ($no + 1) . ': сначала укажите группу строкой вида «# Светлый лагер».'); }
        if (preg_match('/^(\d{1,3})\s*[.)]\s*(.+)$/u', $line, $m)) { $num = (int) $m[1]; $name = $m[2]; } else { $num = $n + 1; $name = $line; }
        if ($renumber) { $num = $n + 1; }
        if ($num < 1) { return new WP_Error('rgp_cat', 'Строка ' . ($no + 1) . ': номер должен быть больше нуля.'); }
        if (isset($seen[$num])) { return new WP_Error('rgp_cat', 'Номер ' . $num . ' повторяется (строки ' . $seen[$num] . ' и ' . ($no + 1) . '). Исправьте номер или отметьте «Пронумеровать заново».'); }
        $seen[$num] = $no + 1; $n = $num;
        $groups[count($groups) - 1]['items'][] = array('n' => $num, 'name' => mb_substr(trim($name), 0, 160));
    }
    $groups = array_values(array_filter($groups, function ($g) { return $g['items']; }));
    if (!$groups) { return new WP_Error('rgp_cat', 'Список пуст.'); }
    return $groups;
}
function rgp_categories_range($g) { $nums = array_map(function ($i) { return (int) $i['n']; }, $g['items']); $a = min($nums); $b = max($nums); return $a === $b ? (string) $a : $a . '–' . $b; }
/** Accordion with the design markup. «ids» = awards/about variant (ARIA ids), otherwise the homepage variant. */
function rgp_categories_html($variant = 'ids') {
    $groups = rgp_categories(); if (!$groups) { return ''; }
    $cols = array(array(), array(), array()); $weights = array(0, 0, 0);
    foreach ($groups as $i => $g) {
        if ($variant === 'ids') { $c = min(2, (int) floor($i / max(1, (int) ceil(count($groups) / 3)))); }
        else { $c = array_keys($weights, min($weights))[0]; }
        $cols[$c][] = array($i + 1, $g); $weights[$c] += count($g['items']) + 2;
    }
    $html = '';
    foreach ($cols as $col) {
        if (!$col) { continue; }
        $html .= '<div class="acc__col">';
        foreach ($col as list($num, $g)) {
            $open = $num === 1; $ids = $variant === 'ids';
            $html .= '<div class="acc__item' . ($open ? ' is-open' : '') . '" data-acc="g' . $num . '"><button class="acc__head"' . ($ids ? ' aria-controls="styles-group-' . $num . '"' : '') . ' type="button" aria-expanded="' . ($open ? 'true' : 'false') . '"><span class="acc__title">' . esc_html($g['title']) . '</span><span class="acc__meta"><span class="acc__range">' . esc_html(rgp_categories_range($g)) . '</span><span class="acc__chev" aria-hidden="true"></span></span></button>';
            $html .= '<div class="acc__body"' . ($ids ? ' id="styles-group-' . $num . '" aria-hidden="' . ($open ? 'false' : 'true') . '"' . ($open ? '' : ' inert') : '') . '><ol class="acc__list">';
            foreach ($g['items'] as $it) { $html .= '<li><span class="acc__n">' . (int) $it['n'] . '</span>' . esc_html($it['name']) . '</li>'; }
            $html .= '</ol></div></div>';
        }
        $html .= '</div>';
    }
    return $html;
}
function rgp_category_options_html() {
    $html = '';
    foreach (rgp_categories() as $g) {
        $html .= '<optgroup label="' . esc_attr($g['title']) . '">';
        foreach ($g['items'] as $it) { $html .= '<option value="' . (int) $it['n'] . '">' . (int) $it['n'] . '. ' . esc_html($it['name']) . '</option>'; }
        $html .= '</optgroup>';
    }
    return $html;
}
function rgp_categories_expand($html) {
    if (strpos($html, '[rgp_categor') === false) { return $html; }
    $html = preg_replace_callback('/\[rgp_categories(?: variant="(ids|plain)")?\]/', function ($m) { return rgp_categories_html($m[1] ?? 'ids'); }, $html);
    return str_replace('[rgp_category_options]', rgp_category_options_html(), $html);
}
function rgp_categories_admin() {
    if (!current_user_can('edit_pages')) { return; }
    $error = ''; $text = null;
    if (isset($_POST['rgp_categories_text'])) {
        check_admin_referer('rgp_categories');
        $text = is_string($_POST['rgp_categories_text']) ? wp_unslash($_POST['rgp_categories_text']) : '';
        $parsed = rgp_categories_from_text($text, !empty($_POST['rgp_renumber']));
        if (is_wp_error($parsed)) { $error = $parsed->get_error_message(); }
        else { update_option('rgp_categories', $parsed, false); $text = null; $n = array_sum(array_map(function ($g) { return count($g['items']); }, $parsed)); echo '<div class="notice notice-success"><p>Сохранено: групп — ' . count($parsed) . ', стилей — ' . $n . '. Список обновлён на всех страницах и в форме регистрации.</p></div>'; }
    }
    if ($error) { echo '<div class="notice notice-error"><p>Не сохранено. ' . esc_html($error) . '</p></div>'; }
    $groups = rgp_categories();
    echo '<div class="wrap rgp-categories"><h1>Категории (стили пива)</h1>';
    echo '<p>Добавляйте, удаляйте и переставляйте стили и группы в таблице или правьте весь список текстом сразу, затем нажмите «Сохранить список». Список меняется на всех страницах с категориями (главная, «О конкурсе», «Награды») и в выпадающем списке формы регистрации.</p>';
    echo '<ul class="rgp-categories__rules"><li><code># Название группы</code> — начинает новую группу (раздел аккордеона).</li><li><code>12. Название стиля</code> — стиль с номером. Номер можно не писать: тогда он продолжит предыдущий.</li><li>Чтобы вставить или убрать стили и сдвинуть номера, отметьте «Пронумеровать заново по порядку».</li></ul>';
    echo '<form method="post">'; wp_nonce_field('rgp_categories');
    echo '<p><button type="submit" class="button button-primary" name="submit_top">Сохранить список</button></p>';
    echo '<div class="rgp-categories__grid"><div>';
    echo '<div data-rgp-cat-editor hidden><p class="description">В таблице номера идут подряд и пересчитываются автоматически при добавлении, удалении и перетаскивании стилей (☰).</p><div data-rgp-cat-groups></div><div class="rgp-cat-actions"><button type="button" class="button" data-rgp-cat-add-group>+ Добавить группу</button></div></div>';
    echo '<details class="rgp-cat-text" data-rgp-cat-text open><summary>Весь список текстом — вставить, заменить или удалить много строк сразу</summary>';
    echo '<textarea name="rgp_categories_text" id="rgp-categories-text" class="large-text code" rows="30" spellcheck="false" aria-label="Список категорий текстом">' . esc_textarea($text ?? rgp_categories_to_text($groups)) . '</textarea>';
    echo '<p><label><input type="checkbox" name="rgp_renumber" value="1" data-rgp-renumber> Пронумеровать заново по порядку (1, 2, 3…)</label></p></details>';
    submit_button('Сохранить список', 'primary', 'submit', false);
    echo '</div><div><h2>Сейчас на сайте</h2>';
    if (!$groups) { echo '<p>Список ещё не перенесён. Откройте «РОСГЛАВПИВО → Панель сайта» — обновление структуры выполнится автоматически.</p>'; }
    foreach ($groups as $g) { echo '<h3>' . esc_html($g['title']) . ' <small>(' . esc_html(rgp_categories_range($g)) . ')</small></h3><ol class="rgp-categories__list">'; foreach ($g['items'] as $it) { echo '<li value="' . (int) $it['n'] . '">' . esc_html($it['name']) . '</li>'; } echo '</ol>'; }
    echo '</div></div></form><p class="description">Заявки хранят номер и название стиля на момент отправки, поэтому изменение списка не меняет уже полученные заявки.</p></div>';
}

/* ---------- One-time upgrade of installed sites to the v3 model ---------- */

/** Template of a record with its current texts filled in (no publish check, no nested expansion). */
function rgp_cms_fill($id, $template) {
    $schema = get_post_meta($id, '_rgp_schema', true) ?: array(); $values = rgp_cms_values($id);
    $replace = array('%%RGP_title%%' => esc_html(get_the_title($id)));
    foreach ($schema as $k => $f) { $replace['%%RGP_' . $k . '%%'] = rgp_cms_format($values[$k] ?? ($f['default'] ?? ''), $f['type']); }
    return rgp_ui_render(strtr($template, $replace));
}
/** [start, end) of the element starting at $start, counting nested tags of the same name. */
function rgp_html_element_bounds($html, $start, $tag) {
    if (!preg_match_all('~<' . $tag . '\b|</' . $tag . '>~i', $html, $m, PREG_OFFSET_CAPTURE, $start)) { return null; }
    $depth = 0;
    foreach ($m[0] as $hit) { $depth += $hit[0][1] === '/' ? -1 : 1; if ($depth === 0) { return array($start, $hit[1] + strlen($hit[0])); } }
    return null;
}
function rgp_parse_categories_html($html) {
    list($doc, $root) = rgp_cms_parse($html); $xp = new DOMXPath($doc); $groups = array();
    foreach ($xp->query('//*[' . rgp_cms_xpath_class('acc__item') . ']') as $item) {
        $title = $xp->query('.//*[' . rgp_cms_xpath_class('acc__title') . ']', $item)->item(0);
        $g = array('title' => $title ? rgp_cms_text($title) : 'Группа', 'items' => array());
        foreach ($xp->query('.//*[' . rgp_cms_xpath_class('acc__list') . ']/li', $item) as $li) {
            $n = $xp->query('.//*[' . rgp_cms_xpath_class('acc__n') . ']', $li)->item(0); $num = $n ? (int) rgp_cms_text($n) : 0;
            if ($n) { $n->parentNode->removeChild($n); }
            $g['items'][] = array('n' => $num, 'name' => rgp_cms_text($li));
        }
        if ($g['items']) { $groups[] = $g; }
    }
    usort($groups, function ($a, $b) { return $a['items'][0]['n'] <=> $b['items'][0]['n']; });
    return $groups;
}
/** Replaces the hand-made category markup in a template with placeholders. Returns [template, extracted groups|null]. */
function rgp_v3_categories_template($id, $template) {
    $found = null;
    while (($p = strpos($template, '<div class="cats__acc">')) !== false) {
        $b = rgp_html_element_bounds($template, $p, 'div'); if (!$b) { break; }
        $fragment = substr($template, $b[0], $b[1] - $b[0]);
        if ($found === null && $id) { $found = rgp_parse_categories_html(rgp_cms_fill($id, $fragment)); }
        $variant = strpos($fragment, 'aria-controls="styles-group-') !== false ? 'ids' : 'plain';
        $template = substr($template, 0, $b[0]) . '<div class="cats__acc" data-rgp-categories>[rgp_categories variant="' . $variant . '"]</div>' . substr($template, $b[1]);
    }
    // Every sample style select (the first sample and the template for added samples).
    $offset = 0;
    while (preg_match('~<select\b[^>]*\bid="sample-[^"]+-category"[^>]*>~', $template, $m, PREG_OFFSET_CAPTURE, $offset)) {
        $b = rgp_html_element_bounds($template, $m[0][1], 'select'); if (!$b) { break; }
        $select = substr($template, $b[0], $b[1] - $b[0]); $first = strpos($select, '<optgroup'); $last = strrpos($select, '</optgroup>');
        if ($first !== false && $last !== false) { $select = substr($select, 0, $first) . '[rgp_category_options]' . substr($select, $last + strlen('</optgroup>')); $template = substr($template, 0, $b[0]) . $select . substr($template, $b[1]); }
        $offset = $b[0] + strlen($select);
    }
    return array($template, $found);
}
function rgp_v3_prune_schema($schema, $values, $views) {
    $all = implode('', $views);
    foreach (array_keys($schema) as $k) {
        if (in_array($k, array('document_file', 'read_url'), true)) { continue; }
        if (strpos($all, '%%RGP_' . $k . '%%') === false) { unset($schema[$k], $values[$k]); }
    }
    return array($schema, $values);
}
function rgp_v3_season_values($html) {
    list($doc) = rgp_cms_parse($html); $xp = new DOMXPath($doc); $q = function ($class, $ctx = null) use ($xp) { return $xp->query('.//*[' . rgp_cms_xpath_class($class) . ']', $ctx ?: $xp->document->documentElement)->item(0); };
    $article = $q('winners-season'); $v = array('featured' => $article && rgp_cms_has($article, 'winners-season--featured') ? '1' : '', 'protocol_title' => '', 'protocol_file' => '', 'protocol_meta' => '', 'story' => '', 'videos' => array());
    if ($p = $q('winners-protocol')) {
        $h = $p->getElementsByTagName('h4')->item(0); $v['protocol_title'] = $h ? rgp_cms_text($h) : '';
        foreach ($p->getElementsByTagName('a') as $a) { if ($a->getAttribute('href') !== '') { $v['protocol_file'] = $a->getAttribute('href'); break; } }
        $meta = $xp->query('.//*[' . rgp_cms_xpath_class('winners-protocol__text') . ']/p', $p)->item(0); $v['protocol_meta'] = $meta ? rgp_cms_text($meta) : ''; $v['protocol_meta_for'] = $v['protocol_file'];
    }
    if ($s = $q('winners-season__story')) { $v['story'] = trim(rgp_cms_inner($s)); }
    foreach ($xp->query('//*[' . rgp_cms_xpath_class('winners-video') . ']') as $w) {
        $h = $w->getElementsByTagName('h4')->item(0); $video = $w->getElementsByTagName('video')->item(0);
        if ($video) { $v['videos'][] = array('title' => $h ? rgp_cms_text($h) : '', 'video' => $video->getAttribute('src'), 'poster' => $video->getAttribute('poster')); }
    }
    return $v;
}
function rgp_cms_upgrade_v3() {
    // 1. Categories become one list.
    $types = array('rgp_block');
    foreach (get_posts(array('post_type' => $types, 'post_status' => 'any', 'posts_per_page' => -1)) as $p) {
        $views = get_post_meta($p->ID, '_rgp_views', true); if (!is_array($views)) { continue; }
        $changed = false;
        foreach ($views as $k => $view) {
            if (strpos($view, 'cats__acc') === false && !preg_match('~id="sample-[^"]+-category"~', $view)) { continue; }
            list($new, $found) = rgp_v3_categories_template($p->ID, $view);
            if ($found && !rgp_categories()) { update_option('rgp_categories', $found, false); }
            if ($new !== $view) { $views[$k] = $new; $changed = true; }
        }
        if ($changed) {
            list($schema, $values) = rgp_v3_prune_schema(get_post_meta($p->ID, '_rgp_schema', true) ?: array(), rgp_cms_values($p->ID), $views);
            update_post_meta($p->ID, '_rgp_views', wp_slash($views)); update_post_meta($p->ID, '_rgp_schema', wp_slash($schema));
            wp_update_post(wp_slash(array('ID' => $p->ID, 'post_content' => wp_json_encode($values, JSON_UNESCAPED_UNICODE))));
        }
    }
    // 2. Seasons get fixed fields; the old layout is kept as a backup.
    foreach (get_posts(array('post_type' => 'rgp_season', 'post_status' => 'any', 'posts_per_page' => -1)) as $p) {
        if (rgp_native_key($p->ID)) { continue; }
        $views = get_post_meta($p->ID, '_rgp_views', true) ?: array(); $template = $views['default'] ?? reset($views);
        if (!is_string($template) || $template === '') { continue; }
        $values = rgp_v3_season_values(rgp_cms_fill($p->ID, $template));
        add_post_meta($p->ID, '_rgp_v2_backup', wp_slash(array('views' => $views, 'schema' => get_post_meta($p->ID, '_rgp_schema', true), 'values' => rgp_cms_values($p->ID))), true);
        update_post_meta($p->ID, '_rgp_native', 'season'); update_post_meta($p->ID, '_rgp_schema', wp_slash(rgp_native_models()['rgp_season']['season']['schema'])); update_post_meta($p->ID, '_rgp_views', array());
        wp_update_post(wp_slash(array('ID' => $p->ID, 'post_content' => wp_json_encode($values, JSON_UNESCAPED_UNICODE))));
    }
    // 3. Templates for new elements follow the same changes.
    $models = get_option('rgp_cms_models', array());
    if (is_array($models)) {
        unset($models['rgp_season']);
        foreach ((array) ($models['rgp_block'] ?? array()) as $k => $m) {
            $views = (array) ($m['views'] ?? array()); $changed = false;
            foreach ($views as $vk => $view) { list($new) = rgp_v3_categories_template(0, (string) $view); if ($new !== $view) { $views[$vk] = $new; $changed = true; } }
            if ($changed) { $models['rgp_block'][$k]['views'] = $views; list($models['rgp_block'][$k]['schema']) = rgp_v3_prune_schema((array) ($m['schema'] ?? array()), array(), $views); }
        }
        update_option('rgp_cms_models', $models, false);
    }
    // 4. Two document columns on one page used to share the same name — add the column heading.
    $groups = rgp_cms_groups(); $labels = array();
    foreach ($groups as $g) { $labels[$g['label']] = ($labels[$g['label']] ?? 0) + 1; }
    foreach ($groups as $key => $g) {
        if ($g['type'] !== 'rgp_document' || $labels[$g['label']] < 2) { continue; }
        foreach (get_posts(array('post_type' => 'rgp_block', 'post_status' => 'any', 'posts_per_page' => -1)) as $p) {
            foreach ((array) get_post_meta($p->ID, '_rgp_views', true) as $view) {
                $pos = strpos((string) $view, '[rgp_collection group="' . $key . '"]'); if ($pos === false) { continue; }
                $before = rgp_cms_fill($p->ID, substr($view, 0, $pos));
                if (preg_match_all('~<h3 class="docs__title">(.*?)</h3>~su', $before, $m)) { $groups[$key]['label'] = $g['label'] . ' — ' . trim(wp_strip_all_tags(preg_replace('~<span[^>]*docs__title-ico[^>]*>.*?</span>~su', '', end($m[1])))); break 2; }
            }
        }
    }
    update_option('rgp_cms_groups', $groups, false);
    update_option('rgp_cms_version', 3, false);
    rgp_links_upgrade();
    rgp_shared_upgrade();
    rgp_v33_upgrade();
}
add_action('admin_init', function () {
    if ((int) get_option('rgp_cms_version') === 2 && current_user_can('edit_pages')) { rgp_cms_upgrade_v3(); }
    if ((int) get_option('rgp_cms_version') >= 3 && (int) get_option('rgp_links_version') < 1 && current_user_can('edit_pages')) { rgp_links_upgrade(); }
}, 5);
/** Stored «jury.html» and own-domain absolute page links become site paths («/jury/»). Other values are untouched. */
function rgp_links_upgrade() {
    foreach (get_posts(array('post_type' => array_keys(rgp_cms_types()), 'post_status' => 'any', 'posts_per_page' => -1)) as $p) {
        $schema = rgp_cms_schema($p->ID); $values = rgp_cms_values($p->ID); $changed = false;
        foreach ($schema as $key => $field) {
            if (($field['type'] ?? '') !== 'url') { continue; }
            foreach (array('values', 'default') as $where) {
                $current = $where === 'values' ? ($values[$key] ?? null) : ($field['default'] ?? null);
                if (!is_string($current)) { continue; }
                $new = rgp_cms_page_path($current); if ($new === $current) { continue; }
                if ($where === 'values') { $values[$key] = $new; } else { $schema[$key]['default'] = $new; }
                $changed = true;
            }
        }
        if ($changed) {
            if (!rgp_native_key($p->ID)) { update_post_meta($p->ID, '_rgp_schema', wp_slash($schema)); }
            wp_update_post(wp_slash(array('ID' => $p->ID, 'post_content' => wp_json_encode($values, JSON_UNESCAPED_UNICODE))));
        }
    }
    update_option('rgp_links_version', 1, false);
}
