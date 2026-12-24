<?php if (!defined('ABSPATH')) { exit; } ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head><meta charset="<?php bloginfo('charset'); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><?php wp_head(); ?></head>
<body <?php body_class(get_post_meta(rgp_theme_page_id(), '_rgp_body_class', true)); ?>>
<?php wp_body_open();
if (have_posts()) {
    while (have_posts()) {
        the_post();
        if (function_exists('rgp_render')) {
            // Imported layouts are saved by trusted site administrators only.
            if (get_post_meta(get_the_ID(), '_rgp_managed', true)) {
                echo rgp_render(get_the_content());
            } else {
                echo rgp_render('[rgp_header]') . '<main id="top" class="section rgp-page"><div class="wrap rgp-free-block__content"><h1>' . esc_html(get_the_title()) . '</h1>';
                echo apply_filters('the_content', get_the_content());
                echo '</div></main>' . rgp_render('[rgp_footer]');
            } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        } else {
            echo '<p>Для работы сайта активируйте плагин RGP Site.</p>';
        }
    }
} else {
    echo '<main class="wrap"><h1>Страница не найдена</h1><a href="' . esc_url(home_url('/')) . '">На главную</a></main>';
}
wp_footer(); ?>
</body></html>
