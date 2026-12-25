<?php
/** Structured content model. Layout templates are private implementation details, never editor input. */
if (!defined('ABSPATH')) { exit; }
define('RGP_CMS_VERSION', 3);
function rgp_cms_types() {
    return array('rgp_slide'=>'Слайды', 'rgp_jury'=>'Жюри', 'rgp_award'=>'Награды', 'rgp_document'=>'Документы', 'rgp_presentation'=>'Презентации', 'rgp_video'=>'Видео', 'rgp_card'=>'Карточки главной', 'rgp_article'=>'Публикации СМИ', 'rgp_faq'=>'Вопросы и ответы', 'rgp_season'=>'Сезоны победителей', 'rgp_block'=>'Блоки страниц');
}
/** Sections shown to editors: only types that have a real placement on the site (or existing records). */
function rgp_cms_visible_types() {
    $used=array('rgp_block'=>true);foreach(rgp_cms_groups() as $g){$used[$g['type']]=true;}
    $out=array();foreach(rgp_cms_types() as $type=>$label){$c=wp_count_posts($type);if(isset($used[$type])||(int)$c->publish+(int)$c->draft>0||!get_option('rgp_cms_version')){$out[$type]=$label;}}
    return $out;
}
add_action('init', function () {
    foreach (rgp_cms_types() as $type=>$label) {
        $add=$type==='rgp_season'?'Добавить сезон':($type==='rgp_block'?'Добавить блок':'Добавить');
        register_post_type($type, array('labels'=>array('name'=>$label,'singular_name'=>$label,'add_new'=>$add,'add_new_item'=>$add,'edit_item'=>'Редактировать','all_items'=>$label,'not_found'=>'Элементы не найдены','search_items'=>'Поиск'), 'public'=>false,'show_ui'=>true,'show_in_menu'=>false,'show_in_rest'=>false,'supports'=>array('title','revisions'),'capability_type'=>'page','map_meta_cap'=>true,'delete_with_user'=>false));
    }
});
function rgp_cms_page_label($post) {
    $labels=array('home'=>'Главная','about'=>'О конкурсе','jury'=>'Жюри','registration'=>'Регистрация','winners'=>'Победители','awards'=>'Награды','gallery'=>'Галерея','faq'=>'Вопрос-ответ','legal'=>'Правовые документы','policy'=>'Политика');
    return $labels[$post->post_name]??$post->post_title;
}
function rgp_cms_preview_id() {
    $id=absint($_GET['rgp_preview_record']??0);$nonce=is_string($_GET['rgp_preview_nonce']??null)?sanitize_text_field(wp_unslash($_GET['rgp_preview_nonce'])):'';
    return $id&&current_user_can('edit_post',$id)&&wp_verify_nonce($nonce,'rgp_preview_'.$id)?$id:0;
}
function rgp_cms_values($id) { $v=json_decode(get_post_field('post_content',$id),true); return is_array($v)?$v:array(); }
function rgp_cms_posts($type, $extra=array()) {
    $posts=get_posts(array_merge(array('post_type'=>$type,'post_status'=>'publish','posts_per_page'=>-1,'orderby'=>array('menu_order'=>'ASC','ID'=>'ASC'),'suppress_filters'=>false),$extra));
    $preview=rgp_cms_preview_id();
    if($preview&&in_array(get_post_type($preview),(array)$type,true)&&!in_array($preview,array_map(function($p){return $p->ID;},$posts),true)){
        $p=get_post($preview);if($p&&in_array($p->post_status,array('draft','pending','private'),true)){$posts[]=$p;usort($posts,function($a,$b){return ($a->menu_order<=>$b->menu_order)?:($a->ID<=>$b->ID);});}
    }
    return $posts;
}
function rgp_cms_groups() { return get_option('rgp_cms_groups',array()); }
function rgp_cms_records($group) {
    $result=array();
    foreach (rgp_cms_posts(array_keys(rgp_cms_types())) as $post) {
        if (in_array($group,get_post_meta($post->ID,'_rgp_groups',true)?:array(),true)) { $result[]=$post; }
    }
    return $result;
}
function rgp_cms_clean($value, $type) {
    if ($type==='timeline') {
        $rows=array();
        foreach (is_array($value)?array_slice($value,0,200):array() as $row) {
            if (!is_array($row)) { continue; }
            $date=is_scalar($row['date']??null)?sanitize_text_field((string)$row['date']):'';
            $text=is_scalar($row['text']??null)?sanitize_textarea_field((string)$row['text']):'';
            if ($date!=='' || $text!=='') { $rows[]=array('date'=>$date,'text'=>$text); }
        }
        return $rows;
    }
    if ($type==='jury_bio') { return rgp_bio_clean($value); }
    if ($type==='checkbox') { return empty($value)?'':'1'; }
    if ($type==='filemeta') { return is_scalar($value)?sanitize_text_field((string)$value):''; }
    if (!is_scalar($value)) { return ''; }
    $value=(string)$value;
    // Free blocks behave like ordinary WordPress content: administrators may paste any code, others get safe HTML.
    if ($type==='content') { return current_user_can('unfiltered_html')?$value:wp_kses_post($value); }
    if ($type==='rich') { return wp_kses_post($value); }
    if ($type==='inline') { $value=preg_replace('~</p>\s*<p[^>]*>~i','<br><br>',$value); $value=preg_replace('~</?p\b[^>]*>~i','',$value); return wp_kses($value,array('a'=>array('href'=>true,'target'=>true,'rel'=>true),'br'=>array(),'b'=>array(),'strong'=>array(),'em'=>array(),'i'=>array(),'s'=>array(),'sup'=>array(),'sub'=>array(),'small'=>array())); }
    if (in_array($type,array('url','image','file','video','background'),true)) {
        $value=trim($value);
        if (preg_match('~^(?:javascript|data|vbscript):~i',$value) || strpos($value,'//')===0) { return ''; }
        if ($type==='url') { $value=rgp_cms_page_path($value); }
        if (preg_match('~^(assets/|(?:index|about|jury|registration|winners|awards|gallery|faq|legal|policy)\.html)~', $value)) { return substr(esc_url_raw('/'.$value),1); }
        return esc_url_raw($value,$type==='url'?array('http','https','mailto','tel'):array('http','https'));
    }
    return sanitize_textarea_field($value);
}
function rgp_cms_clean_repeater($rows,$columns) {
    $out=array();
    foreach(is_array($rows)?array_slice($rows,0,50,true):array() as $i=>$row){
        if(!is_array($row)||$i==='__i__'){continue;}$clean=array();$filled=false;
        foreach($columns as $col=>$c){$clean[$col]=rgp_cms_clean($row[$col]??'',$c['type']);if($clean[$col]!==''){$filled=true;}}
        if($filled){$out[]=$clean;}
    }
    return $out;
}
function rgp_cms_format($value, $type) {
    if ($type==='timeline') {
        $html=''; foreach ((array)$value as $row) { if(is_array($row)) { $html.='<div><dt>'.esc_html($row['date']??'').'</dt><dd>'.nl2br(esc_html($row['text']??'')).'</dd></div>'; } } return $html;
    }
    if ($type==='jury_bio') { return rgp_bio_render($value); }
    if ($type==='rich' || $type==='inline') { return rgp_cms_clean($value,$type); }
    if ($type==='background') { return esc_attr(str_replace(array('"',"'",'(',')','\\'),array('%22','%27','%28','%29','%5C'),(string)$value)); }
    if (in_array($type,array('url','image','file','video'),true)) { return preg_match('~^(assets/|(?:index|about|jury|registration|winners|awards|gallery|faq|legal|policy)\.html)~',(string)$value) ? esc_attr((string)$value) : esc_url((string)$value); }
    if ($type==='attribute') { return esc_attr((string)$value); }
    return esc_html((string)$value);
}
function rgp_cms_view($id,$view='default') {
    static $stack=array(); if(isset($stack[$id])) { return ''; }
    $stack[$id]=true; try {
    $post=get_post($id);
    if (!$post || ($post->post_status!=='publish' && rgp_cms_preview_id()!==(int)$id)) { return ''; }
    if (rgp_native_key($id)) { return rgp_cms_expand(rgp_native_render($post,rgp_cms_values($id))); }
    $views=get_post_meta($id,'_rgp_views',true)?:array();
    $template=$views[$view]??($views['default']??reset($views));
    if (!is_string($template)) { return ''; }
    $schema=get_post_meta($id,'_rgp_schema',true)?:array(); $values=rgp_shared_values($id,rgp_cms_values($id));
    $replace=array('%%RGP_title%%'=>esc_html(rgp_shared_title($post)));
    foreach ($schema as $key=>$field) {
        // Format, size and pages always describe the file that is selected now.
        if (rgp_cms_is_filemeta($field)) { $replace['%%RGP_'.$key.'%%']=esc_html(rgp_cms_filemeta_value($schema,$values,$key)); continue; }
        $replace['%%RGP_'.$key.'%%']=rgp_cms_format($values[$key]??($field['default']??''),$field['type']);
    }
    $html=rgp_ui_render(strtr($template,$replace));
    if($post->post_type==='rgp_document'){
        $html=preg_replace_callback('~(<span class="doc__name">)([^<]*)(</span>)~u',function($m){return $m[1].preg_replace('/(№.+)$/u','<span class="doc__number">$1</span>',$m[2]).$m[3];},$html);
        $file=$values['document_file']??'';$read=$values['read_url']??'';$actions='';
        if($read!==''){$actions.='<a class="legal-text-button" href="'.esc_attr($read).'">Читать на сайте ↗</a>';}
        if($file!==''){$actions.='<a class="legal-text-button" href="'.esc_attr($file).'" target="_blank" rel="noopener">'.esc_html(rgp_ui('pdf_open')).'</a><a class="legal-text-button" href="'.esc_attr($file).'" download>'.esc_html(rgp_ui('download')).'</a>';}
        else{$actions.='<span class="rgp-missing-file">Файл пока не опубликован</span>';}
        $html=str_replace('[rgp_document_actions]',$actions,$html);
    }
    // New/duplicated items receive their own anchors, including nested ARIA references.
    if (get_post_meta($id,'_rgp_fresh',true)) {
        preg_match_all('/\bid="([^"]+)"/',implode('', $views),$matches);
        foreach (array_unique($matches[1]) as $anchor) {
            $new='item-'.$id.'-'.$anchor;
            $html=str_replace(array('id="'.$anchor.'"','href="#'.$anchor.'"','aria-controls="'.$anchor.'"','aria-labelledby="'.$anchor.'"','aria-describedby="'.$anchor.'"'),array('id="'.$new.'"','href="#'.$new.'"','aria-controls="'.$new.'"','aria-labelledby="'.$new.'"','aria-describedby="'.$new.'"'),$html);
        }
        if($post->post_type==='rgp_jury'){foreach(array_unique($matches[1]) as $anchor){$html=str_replace('.html#'.$anchor.'"','.html#item-'.$id.'-'.$anchor.'"',$html);}}
    }
    $html=preg_replace('~<img\b(?![^>]*(?:data-photo-image|data-lb-img))(?=[^>]*\bsrc="")[^>]*>~i','',$html);
    if(in_array($post->post_type,array('rgp_document','rgp_presentation'),true)){
        $empty_file=$post->post_type==='rgp_document'?empty($values['document_file']):false;
        if($empty_file&&strpos($template,'[rgp_document_actions]')===false){
            $html=preg_replace_callback('~<a\b([^>]*\bhref=""[^>]*)>(.*?)</a>~si',function($m){preg_match('/class="([^"]*)"/',$m[1],$c);return '<span class="'.esc_attr($c[1]??'').'" aria-disabled="true">'.$m[2].'</span>';},$html);
            $html=preg_replace('~(</(?:li|div|article)>)\s*$~','<small class="rgp-missing-file">Файл пока не опубликован.</small>$1',$html);
        }
    }
    return rgp_cms_expand($html);
    } finally { unset($stack[$id]); }
}
function rgp_cms_expand($html,$depth=0) {
    if ($depth>12) { return ''; }
    $html=preg_replace_callback('/\[rgp_collection group="([a-zA-Z0-9_-]+)"\]/',function($m)use($depth){
        $out=''; foreach(rgp_cms_records($m[1]) as $p){ $out.=rgp_cms_view($p->ID,$m[1]); } return $out;
    },$html);
    $html=preg_replace_callback('/\[rgp_menu location="([a-z_]+)"\]/',function($m){return rgp_cms_menu($m[1]);},$html);
    $html=preg_replace_callback('/\[rgp_record id="(\d+)"\]/',function($m){ return rgp_cms_view((int)$m[1]); },$html);
    return rgp_categories_expand($html);
}
/** Links to pages of this site are stored as site paths: «jury.html#x» and «https://this-site/jury/#x» become «/jury/#x». */
function rgp_cms_page_path($value) {
    $value=trim((string)$value);
    if (preg_match('~^(?:\./)?(index|about|jury|registration|winners|awards|gallery|faq|legal|policy)\.html((?:[?#].*)?)$~i',$value,$m)) { return ($m[1]==='index'?'/':'/'.strtolower($m[1]).'/').$m[2]; }
    $home=preg_replace('~^https?:~i','',untrailingslashit(home_url()));
    $bare=preg_replace('~^https?:~i','',$value);
    if ($home!==''&&($bare===$home||strpos($bare,$home.'/')===0||strpos($bare,$home.'#')===0||strpos($bare,$home.'?')===0)) { $rest=substr($bare,strlen($home)); return $rest===''||$rest[0]!=='/'?'/'.$rest:$rest; }
    return $value;
}
function rgp_cms_links($html) {
    // Relative page links work from any WordPress installation directory. External URLs are untouched.
    $html=rgp_local_urls_in($html); // files of this site still linked with the old (test) domain
    return preg_replace_callback('~(\b(?:href|action)=["\'])(?:\./)?(index|about|jury|registration|winners|awards|gallery|faq|legal|policy)\.html((?:[?#][^"\']*)?)(["\'])~i',function($m){
        return $m[1].esc_url(home_url($m[2]==='index'?'/':'/'.$m[2].'/').html_entity_decode($m[3],ENT_QUOTES,'UTF-8')).$m[4];
    },$html);
}
function rgp_cms_template_html($id) {
    $page=get_post($id); return $page?rgp_cms_links(rgp_cms_expand($page->post_content)):'';
}
