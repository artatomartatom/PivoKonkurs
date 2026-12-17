<?php
if (!defined('ABSPATH')) { exit; }
function rgp_contacts_defaults() {
    return array('phone'=>'8 800 201-72-26','email'=>'info@росглавпиво.рф','address'=>'Москва, ул. Врубеля, 12','hours'=>'9:00–18:00 МСК','telegram'=>'https://t.me/','max'=>'https://max.ru/','vk'=>'https://vk.com/');
}
function rgp_contacts_bootstrap() {
    if(get_option('rgp_contacts',null)!==null){return;}
    $values=rgp_contacts_defaults();$footer=get_option('rgp_footer','');
    if(preg_match('~<a[^>]+href="tel:([^"]+)"[^>]*>(.*?)</a>~s',$footer,$m)){$values['phone']=rgp_cms_text($m[2]);}
    if(preg_match('~href="mailto:([^"]+)"~',$footer,$m)){$values['email']=html_entity_decode($m[1],ENT_QUOTES,'UTF-8');}
    add_option('rgp_contacts',$values,'',false);
}
function rgp_contacts_tokenize($html) {
    $v=get_option('rgp_contacts',array())+rgp_contacts_defaults();
    $html=strtr($html,array($v['phone']=>'%%RGP_CONTACT_phone%%',$v['email']=>'%%RGP_CONTACT_email%%'));
    return strtr($html,array('8-800-2017-226'=>'%%RGP_CONTACT_phone%%','8 800 201-72-26'=>'%%RGP_CONTACT_phone%%','88002017226'=>'%%RGP_CONTACT_digits%%','info@росглавпиво.рф'=>'%%RGP_CONTACT_email%%','Москва, ул. Врубеля, 12'=>'%%RGP_CONTACT_address%%','9:00–18:00 МСК'=>'%%RGP_CONTACT_hours%%','9:00–18:00 МСК'=>'%%RGP_CONTACT_hours%%','https://t.me/"'=>'%%RGP_CONTACT_telegram%%"','https://max.ru/"'=>'%%RGP_CONTACT_max%%"','https://vk.com/"'=>'%%RGP_CONTACT_vk%%"'));
}
function rgp_contacts_render($html) {
    $values=get_option('rgp_contacts',array())+rgp_contacts_defaults();
    $values['digits']=preg_replace('/\D/','',$values['phone']);$map=array();
    foreach($values as $key=>$value){$map['%%RGP_CONTACT_'.$key.'%%']=esc_attr($value);}
    return strtr($html,$map);
}
function rgp_cms_import_menus($root,$target) {
    if(!in_array($target,array('header','footer'),true)){return;}
    $xp=new DOMXPath($root->ownerDocument);
    $navs=$xp->query($target==='header'?'.//nav[@id="mainNav"]':'.//nav['.rgp_cms_xpath_class('footer__nav').']',$root);
    foreach(iterator_to_array($navs) as $i=>$nav){
        $location=$target==='header'?'primary':($i===0?'footer_info':'footer_nav');
        $locations=get_theme_mod('nav_menu_locations',array());
        if(empty($locations[$location])){
            $name=array('primary'=>'Основное меню','footer_info'=>'Подвал — информация','footer_nav'=>'Подвал — навигация')[$location];
            $menu=wp_get_nav_menu_object('rgp-'.$location);
            $menu_id=$menu?$menu->term_id:wp_create_nav_menu($name);
            if(is_wp_error($menu_id)){throw new RuntimeException($menu_id->get_error_message());}
            if(!wp_get_nav_menu_items($menu_id)){
                foreach(iterator_to_array($nav->getElementsByTagName('a')) as $a){
                    $link=rgp_cms_links('<a href="'.$a->getAttribute('href').'"></a>');preg_match('/href="([^"]*)"/',$link,$m);
                    wp_update_nav_menu_item($menu_id,0,array('menu-item-title'=>rgp_cms_text($a),'menu-item-url'=>html_entity_decode($m[1]??'',ENT_QUOTES,'UTF-8'),'menu-item-status'=>'publish','menu-item-type'=>'custom'));
                }
            }
            $locations[$location]=(int)$menu_id;set_theme_mod('nav_menu_locations',$locations);
        }
        foreach(iterator_to_array($nav->childNodes) as $c){if(($c instanceof DOMElement&&$c->tagName==='a')||($c instanceof DOMText&&trim($c->nodeValue)==='')){$nav->removeChild($c);}}
        $nav->appendChild($root->ownerDocument->createTextNode('[rgp_menu location="'.$location.'"]'));
    }
}
function rgp_cms_menu($location) {
    $locations=get_theme_mod('nav_menu_locations',array());$items=empty($locations[$location])?array():wp_get_nav_menu_items($locations[$location]);
    $items=is_array($items)?$items:array();
    $walk=function($parent)use(&$walk,$items){
        $html='';foreach($items as $item){if((int)$item->menu_item_parent!==(int)$parent){continue;}
            $children=$walk($item->ID);$attrs=$item->target?' target="'.esc_attr($item->target).'" rel="noopener"':'';
            $a='<a href="'.esc_url($item->url).'"'.$attrs.'>'.esc_html($item->title).'</a>';
            $html.=$children?'<div class="rgp-menu-parent">'.$a.'<div class="rgp-submenu">'.$children.'</div></div>':$a;
        }return $html;
    };
    return $walk(0);
}
add_action('admin_post_rgp_contacts',function(){
    if(!current_user_can('manage_options')){wp_die('Недостаточно прав.',403);}check_admin_referer('rgp_contacts');
    $values=array();foreach(rgp_contacts_defaults() as $key=>$default){
        $v=isset($_POST['contact'][$key])&&is_string($_POST['contact'][$key])?wp_unslash($_POST['contact'][$key]):'';
        $values[$key]=in_array($key,array('telegram','max','vk'),true)?esc_url_raw($v,array('http','https')):sanitize_text_field($v);
    }
    if(!preg_match('/^[78]\d{10}$/',preg_replace('/\D/','',$values['phone']))||!preg_match('/^[^\s@<>]+@[^\s@<>]+\.[^\s@<>]+$/u',$values['email'])){wp_die('Проверьте телефон и e-mail. Изменения не сохранены.');}
    update_option('rgp_contacts',$values,false);wp_safe_redirect(admin_url('admin.php?page=rgp-contacts&saved=1'));exit;
});
function rgp_contacts_admin() {
    if(!current_user_can('manage_options')){return;}$v=get_option('rgp_contacts',array())+rgp_contacts_defaults();
    echo '<div class="wrap"><h1>Контакты и социальные сети</h1><p>Единые значения для шапки, подвала, форм, страницы контактов, кнопок звонка и копирования. Адрес получателя заявок настраивается отдельно. Контакт оператора в исходной политике не подменяется.</p>';
    if(isset($_GET['saved'])){echo '<div class="notice notice-success"><p>Контакты сохранены.</p></div>';}
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="rgp_contacts">';wp_nonce_field('rgp_contacts');
    echo '<table class="form-table">';$labels=array('phone'=>'Публичный телефон','email'=>'Публичный e-mail','address'=>'Адрес','hours'=>'Время работы','telegram'=>'Telegram','max'=>'MAX','vk'=>'ВКонтакте');
    foreach($labels as $key=>$label){echo '<tr><th><label for="contact-'.$key.'">'.esc_html($label).'</label></th><td><input class="regular-text" id="contact-'.$key.'" name="contact['.$key.']" value="'.esc_attr($v[$key]).'" '.(in_array($key,array('phone','email'),true)?'required':'').'></td></tr>';}
    echo '</table><p>Если меняются адрес/телефон, обновите также статичное изображение карты и QR-визитку в блоках страниц: содержание этих изображений автоматически не перерисовывается.</p>';submit_button('Сохранить контакты');echo '</form></div>';
}

add_action('template_redirect',function(){if(rgp_cms_preview_id()){nocache_headers();}},0);
add_action('wp_head',function(){if(rgp_cms_preview_id()){echo '<meta name="robots" content="noindex,nofollow">';}});
