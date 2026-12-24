<?php
if (!defined('ABSPATH')) { exit; }
add_action('admin_menu', function () {
    add_menu_page('РОСГЛАВПИВО','РОСГЛАВПИВО','edit_pages','rgp-site','rgp_admin_home','dashicons-awards');
    add_submenu_page('rgp-site','Панель сайта','Панель сайта','edit_pages','rgp-site','rgp_admin_home');
    add_submenu_page('rgp-site','Контент страниц','Контент страниц','edit_pages','rgp-content','rgp_cms_pages_admin');
    foreach(rgp_cms_visible_types() as $type=>$label){if($type!=='rgp_block'){add_submenu_page('rgp-site',$label,$label,'edit_pages','edit.php?post_type='.$type);}}
    add_submenu_page('rgp-site','Категории (стили)','Категории (стили)','edit_pages','rgp-categories','rgp_categories_admin');
    add_submenu_page('rgp-site','Фотогалерея','Фотогалерея','edit_pages','rgp-gallery','rgp_admin_gallery');
    add_submenu_page('rgp-site','Контакты и соцсети','Контакты и соцсети','manage_options','rgp-contacts','rgp_contacts_admin');
    add_submenu_page('rgp-site','Меню сайта','Меню сайта','edit_theme_options','nav-menus.php');
    add_submenu_page('rgp-site','Почта и настройки','Почта и настройки','manage_options','rgp-settings','rgp_admin_settings');
});
add_action('admin_notices',function(){
    if(current_user_can('manage_options')&&(int)get_option('rgp_cms_version')<RGP_CMS_VERSION){echo '<div class="notice notice-warning"><p>РОСГЛАВПИВО 2: выполните <a href="'.esc_url(admin_url('admin.php?page=rgp-site')).'">импорт / обновление структуры контента</a>. Изменённые тексты будут перенесены, исходные макеты сохранены в резервных копиях.</p></div>';}
});
function rgp_admin_assets() {
    wp_enqueue_media();wp_enqueue_editor();
    wp_enqueue_style('rgp-admin',plugins_url('admin/admin.css',RGP_SITE_FILE),array(),'3.1.0');
    wp_enqueue_script('rgp-admin',plugins_url('admin/admin.js',RGP_SITE_FILE),array('jquery','jquery-ui-sortable','editor'),'3.1.0',true);
    wp_add_inline_script('rgp-admin','window.RGPAdmin='.wp_json_encode(array('ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('rgp_admin'))).';','before');
}
add_action('admin_enqueue_scripts',function($hook){
    $screen=get_current_screen();if(strpos($hook,'rgp-')!==false||($screen&&(isset(rgp_cms_types()[$screen->post_type])||$screen->post_type==='rgp_lead'))){rgp_admin_assets();}
});
function rgp_admin_home() {
    if(!current_user_can('edit_pages')){return;}
    echo '<div class="wrap"><h1>РОСГЛАВПИВО — управление сайтом</h1><p>Обычная работа выполняется в разделах ниже. Каждый элемент — отдельная запись WordPress с полями, черновиком, корзиной и историей изменений. Редактировать HTML не требуется.</p><div class="rgp-dashboard">';
    if(current_user_can('rgp_manage_leads')){echo '<a class="rgp-dashboard__leads" href="'.esc_url(admin_url('edit.php?post_type=rgp_lead')).'"><strong>Заявки</strong><span>Новых: '.rgp_leads_count('_rgp_status','new').' · писем не отправлено: '.rgp_leads_count('_rgp_mail','failed').'</span></a>';}
    foreach(rgp_cms_visible_types() as $type=>$label){$count=wp_count_posts($type);echo '<a href="'.esc_url(admin_url($type==='rgp_block'?'admin.php?page=rgp-content':'edit.php?post_type='.$type)).'"><strong>'.esc_html($label).'</strong><span>Опубликовано: '.(int)$count->publish.' · черновиков: '.(int)$count->draft.'</span></a>';}
    foreach(array('rgp-gallery'=>'Фотогалерея','rgp-contacts'=>'Контакты и соцсети','rgp-settings'=>'Почта и настройки') as $slug=>$label){echo '<a href="'.esc_url(admin_url('admin.php?page='.$slug)).'"><strong>'.esc_html($label).'</strong></a>';}
    echo '</div>';
    if(current_user_can('manage_options')){
        echo '<h2>Установка и обновление</h2><p>Для чистой установки: «Первоначальный импорт». Для обновления версии 1: «Обновить структуру». Миграция идёт по страницам, использует текущие тексты из БД, сохраняет резервные макеты и не повторяет уже обработанные страницы. Перед обновлением сделайте резервную копию БД/uploads.</p><button class="button button-primary" data-rgp-import>Первоначальный импорт / продолжить</button> <button class="button" data-rgp-migrate>Обновить структуру контента / продолжить</button><p role="status" data-rgp-status></p><p>Версия структуры: '.(int)get_option('rgp_cms_version').' / '.RGP_CMS_VERSION.'. <a href="'.esc_url(admin_url('nav-menus.php')).'">Открыть меню сайта</a>.</p>';
    }
    echo '</div>';
}
function rgp_admin_settings() {
    if(!current_user_can('manage_options')){return;}
    if(isset($_POST['rgp_recipient'])){
        check_admin_referer('rgp_settings');
        $lists=array();$errors=array();
        foreach(array('rgp_recipient'=>'Общие получатели','rgp_recipient_registration'=>'Заявки на участие','rgp_recipient_contact'=>'Обращения') as $key=>$label){
            $parsed=rgp_parse_emails(is_string($_POST[$key]??null)?wp_unslash($_POST[$key]):'');
            if(is_wp_error($parsed)){$errors[]=$label.': '.$parsed->get_error_message();}else{$lists[$key]=$parsed;}
        }
        if(!$errors&&!$lists['rgp_recipient']){$errors[]='Укажите хотя бы один общий адрес.';}
        if(!$errors){
            foreach($lists as $key=>$list){update_option($key,implode(', ',$list));}
            $date=is_string($_POST['rgp_deadline']??null)?wp_unslash($_POST['rgp_deadline']):'';
            if(preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/',$date)&&strtotime($date.':00+03:00')!==false){update_option('rgp_deadline',$date);}
            update_option('rgp_map_key',sanitize_text_field(is_string($_POST['rgp_map_key']??null)?wp_unslash($_POST['rgp_map_key']):''));
            rgp_mail_settings_save($_POST);
            rgp_captcha_settings_save($_POST);
            update_option('rgp_leads_store',empty($_POST['rgp_leads_store'])?0:1);
            update_option('rgp_leads_days',min(3650,absint($_POST['rgp_leads_days']??365)));
            $editor=get_role('editor');if($editor){if(empty($_POST['rgp_leads_editors'])){$editor->remove_cap('rgp_manage_leads');}else{$editor->add_cap('rgp_manage_leads');}}
            echo '<div class="notice notice-success"><p>Настройки сохранены.</p></div>';
        }else{echo '<div class="notice notice-error"><p>Настройки не сохранены. '.esc_html(implode(' ',$errors)).'</p></div>';}
    }
    $editor=get_role('editor');
    echo '<div class="wrap"><h1>Почта и настройки</h1><form method="post">';wp_nonce_field('rgp_settings');
    $list=function($key,$default=''){return str_replace(', ',"\n",(string)get_option($key,$default));};
    echo '<h2>Заявки</h2><table class="form-table"><tr><th><label for="rgp-recipient">Получатели писем обеих форм</label></th><td><textarea id="rgp-recipient" name="rgp_recipient" class="large-text" rows="3" required>'.esc_textarea($list('rgp_recipient','mail@artatom.ru')).'</textarea><p class="description">Один или несколько адресов — каждый с новой строки или через запятую (до 20). Каждый получает отдельное письмо с вложениями. Не меняет публичные контакты сайта.</p></td></tr>';
    echo '<tr><th><label for="rgp-recipient-registration">Только для заявок на участие</label></th><td><textarea id="rgp-recipient-registration" name="rgp_recipient_registration" class="large-text" rows="2">'.esc_textarea($list('rgp_recipient_registration')).'</textarea><p class="description">Необязательно. Если заполнено, заявки на участие уходят сюда вместо общего списка.</p></td></tr>';
    echo '<tr><th><label for="rgp-recipient-contact">Только для обращений (вопросы)</label></th><td><textarea id="rgp-recipient-contact" name="rgp_recipient_contact" class="large-text" rows="2">'.esc_textarea($list('rgp_recipient_contact')).'</textarea><p class="description">Необязательно. Если заполнено, формы «Задать вопрос» уходят сюда вместо общего списка.</p></td></tr>';
    echo '<tr><th>Сохранять заявки в админке</th><td><label><input type="checkbox" name="rgp_leads_store" value="1" '.checked(rgp_leads_enabled(),true,false).'> Да — раздел «Заявки»: статус, заметки, вложения, повторная отправка письма, CSV</label><p class="description">Заявка сохраняется до отправки письма, поэтому сбой почты её не теряет. Хранение персональных данных на сайте должно быть отражено в политике обработки данных.</p></td></tr>';
    echo '<tr><th><label for="rgp-leads-days">Автоудаление заявок</label></th><td>через <input id="rgp-leads-days" class="small-text" type="number" min="0" max="3650" name="rgp_leads_days" value="'.(int)get_option('rgp_leads_days',365).'"> дней (0 — не удалять). Вложения удаляются вместе с заявкой.</td></tr>';
    $managers=count(get_users(array('role'=>RGP_LEADS_ROLE,'fields'=>'ID')));
    echo '<tr><th>Доступ к заявкам</th><td><p>Администраторы — всегда.</p><p><strong>Группа «Менеджер заявок»</strong> — только раздел «Заявки»: просмотр, статус, заметки, вложения, повторная отправка письма, CSV. Страницы, контент, настройки и пользователи им недоступны. Сейчас в группе: '.$managers.'. <a href="'.esc_url(admin_url('user-new.php')).'">Добавить сотрудника</a> (роль «Менеджер заявок») · <a href="'.esc_url(admin_url('users.php?role='.RGP_LEADS_ROLE)).'">список</a>.</p>'.($editor?'<p><label><input type="checkbox" name="rgp_leads_editors" value="1" '.checked($editor->has_cap('rgp_manage_leads'),true,false).'> также роль «Редактор» (редакторы контента сайта)</label></p>':'').'</td></tr></table>';
    rgp_mail_settings_fields();
    rgp_captcha_settings_fields();
    echo '<h2>Сайт</h2><table class="form-table"><tr><th><label for="rgp-deadline">Окончание приёма заявок</label></th><td><input type="datetime-local" id="rgp-deadline" name="rgp_deadline" required value="'.esc_attr(get_option('rgp_deadline','2026-12-31T23:59')).'"><p class="description">Московское время. По этой дате считаются дни в счётчике на главной и во всплывающем окне, и подставляется дата под счётчиком и в окне («Приём заявок завершится …»). Даты в остальных текстах (календарь конкурса, «Как получить награду», FAQ) меняются отдельно в «Контенте страниц».</p></td></tr><tr><th><label for="rgp-map-key">Ключ API Яндекс.Карт</label></th><td><input type="text" id="rgp-map-key" name="rgp_map_key" class="regular-text" value="'.esc_attr(get_option('rgp_map_key','')).'"><p class="description">Необязательный публичный ключ, ограничьте его вашим доменом в кабинете Яндекса.</p></td></tr></table>';
    submit_button('Сохранить настройки');
    echo '</form>';rgp_mail_test_form();echo '</div>';
}
function rgp_admin_gallery() {
    if(!current_user_can('edit_pages')){return;}
    echo '<div class="wrap"><h1>Фотогалерея</h1><p>Общая подборка для галереи и главной. Удаление из подборки не удаляет оригинал из медиатеки.</p><button class="button" data-rgp-add-photos>Добавить фото</button> <button class="button button-primary" data-rgp-save-photos>Сохранить порядок</button><p role="status" data-rgp-status></p><div data-rgp-photos class="rgp-photos"></div><script type="application/json" id="rgp-photos-data">'.wp_json_encode(rgp_photos(),JSON_HEX_TAG).'</script></div>';
}
function rgp_admin_guard($cap='manage_options') {
    if(!current_user_can($cap)){wp_send_json_error(array('message'=>'Недостаточно прав.'),403);}
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){wp_send_json_error(array('message'=>'Требуется POST.'),405);}check_ajax_referer('rgp_admin','nonce');
}
add_action('wp_ajax_rgp_import',function(){
    rgp_admin_guard();@set_time_limit(120);$r=rgp_import();
    if(is_wp_error($r)){wp_send_json_error(array('message'=>$r->get_error_message()),422);}
    wp_send_json_success(array('done'=>$r===true,'message'=>$r===true?'Импорт и структурирование завершены. Откройте нужный раздел в меню.':'Импортируется контент. Фото: '.(int)get_option('rgp_import_cursor').'. Дождитесь завершения.'));
});
add_action('wp_ajax_rgp_migrate',function(){
    rgp_admin_guard();@set_time_limit(120);$r=rgp_cms_migrate_step();
    if(is_wp_error($r)){wp_send_json_error(array('message'=>$r->get_error_message()),422);}
    wp_send_json_success(array('done'=>$r===true,'message'=>$r===true?'Структура обновлена. Контент доступен в отдельных разделах меню.':'Обрабатывается следующая страница. Не закрывайте вкладку.'));
});
add_action('wp_ajax_rgp_save_photos',function(){
    rgp_admin_guard('edit_pages');$ids=is_string($_POST['ids']??null)?json_decode(wp_unslash($_POST['ids']),true):null;
    if(!is_array($ids)||count($ids)>1000){wp_send_json_error(array('message'=>'Неверная подборка.'),422);}$clean=array();
    foreach($ids as $id){if(!is_scalar($id)||!wp_attachment_is_image(absint($id))){wp_send_json_error(array('message'=>'Выберите изображения из медиатеки.'),422);}$clean[]=absint($id);}
    update_option('rgp_photos',array_values(array_unique($clean)),false);wp_send_json_success(array('message'=>'Фотогалерея сохранена.'));
});
