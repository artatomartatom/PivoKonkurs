<?php
if (!defined('ABSPATH')) { exit; }
add_action('after_setup_theme', function () {
    add_theme_support('title-tag');
    add_theme_support('menus');
    register_nav_menus(array('primary'=>'Основное меню','footer_info'=>'Подвал — информация','footer_nav'=>'Подвал — навигация'));
    add_theme_support('post-thumbnails');
    add_theme_support('html5', array('search-form', 'gallery', 'caption', 'style', 'script'));
});
add_filter('show_admin_bar', '__return_false');
add_filter('pre_get_document_title', function ($title) {
    $id = get_queried_object_id();
    return $id && get_post_meta($id, '_rgp_managed', true) ? get_the_title($id) : $title;
});
add_action('init', function () {
    add_rewrite_rule('^index\.html$', 'index.php', 'top');
    add_rewrite_rule('^(about|jury|registration|winners|awards|gallery|faq|legal|policy)\.html$', 'index.php?pagename=$matches[1]', 'top');
});
add_action('template_redirect', function () {
    $path = wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (is_string($path) && preg_match('~/(index|about|jury|registration|winners|awards|gallery|faq|legal|policy)\\.html$~', $path, $m)) {
        $url = home_url($m[1] === 'index' ? '/' : '/' . $m[1] . '/');
        $query = wp_parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);
        if ($query) { $url .= '?' . $query; }
        wp_safe_redirect($url, 301); exit;
    }
}, 1);
add_action('after_switch_theme', 'flush_rewrite_rules');
function rgp_theme_asset($path) { return get_template_directory_uri() . '/' . ltrim($path, '/'); }
function rgp_theme_page_id() { return get_queried_object_id(); }
add_action('wp_enqueue_scripts', function () {
    $id = rgp_theme_page_id();
    $styles = get_post_meta($id, '_rgp_styles', true) ?: array('css/style.css');
    foreach ($styles as $i => $file) {
        wp_enqueue_style('rgp-style-' . $i, rgp_theme_asset($file), array(), (string) filemtime(get_template_directory() . '/' . $file));
    }
    wp_enqueue_style('rgp-wordpress', get_stylesheet_uri(), array(), (string) filemtime(get_stylesheet_directory() . '/style.css'));
    if (function_exists('rgp_front_config')) {
        wp_enqueue_script('rgp-forms', plugins_url('forms.js', RGP_SITE_FILE), array(), (string) filemtime(plugin_dir_path(RGP_SITE_FILE) . 'forms.js'), true);
        wp_add_inline_script('rgp-forms', 'window.RGPFormConfig=' . wp_json_encode(rgp_front_config()) . ';', 'before');
    }
    $scripts = get_post_meta($id, '_rgp_scripts', true) ?: array('js/main.js');
    $previous = function_exists('rgp_front_config') ? array('rgp-forms') : array();
    foreach ($scripts as $i => $file) {
        // The live forms are provided by the companion plugin, never by a demo fallback.
        if (!function_exists('rgp_front_config') && in_array($file, array('js/main.js', 'js/registration.js'), true)) { continue; }
        $handle = 'rgp-script-' . $i;
        wp_enqueue_script($handle, rgp_theme_asset($file), $previous, (string) filemtime(get_template_directory() . '/' . $file), true);
        $previous = array($handle);
    }
    if (function_exists('rgp_photos')) {
        wp_add_inline_script('rgp-forms', 'window.rgpGallery=' . wp_json_encode(rgp_photos()) . ';', 'before');
    }
});
add_action('wp_head', function () {
    echo '<base href="' . esc_url(home_url('/')) . '">';
    echo '<link rel="icon" href="' . esc_url(rgp_theme_asset('assets/img/favicon/favicon.ico')) . '">';
    $description = get_post_meta(rgp_theme_page_id(), '_rgp_description', true);
    if ($description) { echo '<meta name="description" content="' . esc_attr($description) . '">'; }
});
