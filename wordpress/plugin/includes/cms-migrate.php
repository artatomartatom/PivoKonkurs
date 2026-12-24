<?php
if (!defined('ABSPATH')) { exit; }
function rgp_cms_has($node,$class) { return $node instanceof DOMElement && in_array($class,preg_split('/\s+/',trim($node->getAttribute('class'))),true); }
function rgp_cms_xpath_class($class) { return "contains(concat(' ',normalize-space(@class),' '),' ".$class." ')"; }
function rgp_cms_inner($node) { $s=''; foreach($node->childNodes as $child){$s.=$node->ownerDocument->saveHTML($child);} return $s; }
function rgp_cms_text($node) {
    $s=$node instanceof DOMNode?$node->ownerDocument->saveHTML($node):(string)$node;
    $s=preg_replace('~<br\s*/?>~i',' ',$s);
    return trim(preg_replace('/\s+/u',' ',html_entity_decode(wp_strip_all_tags($s),ENT_QUOTES,'UTF-8')));
}
function rgp_cms_parse($html) {
    $svg=array();
    // Protect comments before SVG: an SVG placeholder inside an existing comment would close it early.
    $html=preg_replace_callback('~<!--.*?-->~s',function($m)use(&$svg){$key='<!--rgp-comment-'.count($svg).'-->'; $svg[$key]=$m[0]; return $key;},$html);
    $html=preg_replace_callback('~<svg\b[^>]*>.*?</svg>~si',function($m)use(&$svg){$key='<!--rgp-svg-'.count($svg).'-->'; $svg[$key]=$m[0]; return $key;},$html);
    $doc=new DOMDocument('1.0','UTF-8'); $old=libxml_use_internal_errors(true);
    $ok=$doc->loadHTML('<?xml encoding="UTF-8"><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
    libxml_clear_errors(); libxml_use_internal_errors($old);
    if(!$ok){throw new RuntimeException('Не удалось разобрать макет.');}
    return array($doc,$doc->getElementsByTagName('body')->item(0),$svg);
}
function rgp_cms_heading($node) {
    if($node instanceof DOMElement){
        foreach(array('h1','h2','h3','h4','summary') as $tag){ $list=$node->getElementsByTagName($tag); if($list->length){return mb_substr(rgp_cms_text($list->item(0)),0,100);} }
    }
    return '';
}
function rgp_cms_field_label($node,$prefix) { $text=rgp_cms_text($node); return $prefix.($text!==''?' — '.mb_substr($text,0,90):''); }
function rgp_cms_inline_node($node) {
    foreach($node->childNodes as $c){
        if($c instanceof DOMComment){return false;}
        if($c instanceof DOMElement){
            if(!in_array(strtolower($c->tagName),array('a','br','b','strong','em','i','s','small','sup','sub'),true)||$c->hasAttribute('class')||!rgp_cms_inline_node($c)){return false;}
        }
    }
    return true;
}
function rgp_cms_extract_fields($node,$title,$svg,$prior=array()) {
    $schema=$prior; $values=array();
    $add=function($type,$value,$label)use(&$schema,&$values){
        $key='f'.substr(hash('sha256',$type.'|'.wp_json_encode($value,JSON_UNESCAPED_UNICODE)),0,14);
        if(!isset($schema[$key])){$schema[$key]=array('type'=>$type,'label'=>$label,'default'=>$value);}
        $values[$key]=$value; return '%%RGP_'.$key.'%%';
    };
    $walk=function($el)use(&$walk,$add,$title){
        if($el instanceof DOMText){
            $s=$el->nodeValue;
            if(preg_match('/[\pL\pN]/u',$s)&&strpos($s,'[rgp_')===false&&strpos($s,'%%RGP_')===false){
                $trim=trim($s); $new=$trim===$title?'%%RGP_title%%':$add('text',$trim,'Текст — '.mb_substr($trim,0,90));
                $el->nodeValue=str_replace($trim,$new,$s);
            }
            return;
        }
        if(!($el instanceof DOMElement)){return;}
        $tag=strtolower($el->tagName);
        if(in_array($tag,array('script','style','svg'),true)){return;}
        if(rgp_cms_has($el,'doc__name') && $title!==''){
            while($el->firstChild){$el->removeChild($el->firstChild);}
            $el->appendChild($el->ownerDocument->createTextNode('%%RGP_title%%')); return;
        }
        if($tag==='dl'&&rgp_cms_has($el,'expert-timeline')){
            $rows=array(); foreach(iterator_to_array($el->childNodes) as $row){
                if(!($row instanceof DOMElement)){continue;}
                $dt=$row->getElementsByTagName('dt')->item(0);$dd=$row->getElementsByTagName('dd')->item(0);
                if($dt&&$dd){$rows[]=array('date'=>rgp_cms_text($dt),'text'=>rgp_cms_text($dd));}
            }
            while($el->firstChild){$el->removeChild($el->firstChild);}
            $el->appendChild($el->ownerDocument->createTextNode($add('timeline',$rows,'Хронология: даты и описания'))); return;
        }
        // Plain lists are edited with the ordinary WordPress rich-text list tools.
        if(in_array($tag,array('ul','ol'),true)&&$el->getElementsByTagName('li')->length){
            $simple=true;
            foreach($el->childNodes as $li){if($li instanceof DOMElement&&($li->tagName!=='li'||$li->hasAttributes()||!rgp_cms_inline_node($li))){$simple=false;}}
            if($simple){
                $html=$el->ownerDocument->saveHTML($el);$token=$add('rich',$html,rgp_cms_field_label($el,'Список'));
                $el->parentNode->replaceChild($el->ownerDocument->createTextNode($token),$el);return;
            }
        }
        if(in_array($tag,array('h1','h2','h3','h4','h5','h6','p','li','dt','dd','td','th','figcaption'),true)&&rgp_cms_inline_node($el)&&trim($el->textContent)!==''&&strpos(rgp_cms_inner($el),'%%RGP_CONTACT_')===false){
            $text=rgp_cms_text($el); $inner=rgp_cms_inner($el);
            $token=$text===$title?'%%RGP_title%%':$add(strpos($inner,'<')!==false?'inline':'text',strpos($inner,'<')!==false?$inner:$el->textContent,rgp_cms_field_label($el,$tag[0]==='h'?'Заголовок':'Текст'));
            while($el->firstChild){$el->removeChild($el->firstChild);}$el->appendChild($el->ownerDocument->createTextNode($token));
        } else {foreach(iterator_to_array($el->childNodes) as $child){$walk($child);}}
        foreach(array('src','poster','href','alt','title','aria-label','data-copy','data-map-lat','data-map-lon','data-map-title','data-map-address','placeholder') as $attr){
            if(!$el->hasAttribute($attr)){continue;}$value=$el->getAttribute($attr);
            if($value===''||strpos($value,'%%RGP_')!==false||($attr==='href'&&strpos($value,'#')===0)){continue;}
            if($attr==='src'&&($el->hasAttribute('data-photo-image')||$el->hasAttribute('data-lb-img')||strpos($value,'data:')===0)){continue;}
            $type='attribute';$label='Подпись';
            if($attr==='src'||$attr==='poster'){$type=$tag==='video'&&$attr==='src'?'video':'image';$label=$attr==='poster'?'Обложка видео':($type==='video'?'Файл видео':'Изображение');}
            if($attr==='href'){$type=preg_match('~\.(pdf|zip|docx?|xlsx?)(?:\?|$)~i',$value)?'file':'url';$label=$type==='file'?'Документ / файл':'Ссылка';}
            $labels=array('alt'=>'Описание изображения','title'=>'Подсказка','aria-label'=>'Название для экранного диктора','data-copy'=>'Текст для копирования','data-map-lat'=>'Широта карты','data-map-lon'=>'Долгота карты','data-map-title'=>'Название точки карты','data-map-address'=>'Адрес точки карты','placeholder'=>'Подсказка поля');
            $label=$labels[$attr]??$label;
            if($title!==''&&strpos($value,$title)!==false&&$type==='attribute'){$token=str_replace($title,'%%RGP_title%%',$value);}
            else{$token=$add($type,$value,rgp_cms_field_label($el,$label));}
            $el->setAttribute($attr,$token);
        }
        if($el->hasAttribute('style')){
            $style=preg_replace_callback('~url\([\x22\x27]?([^\x22\x27)]+)[\x22\x27]?\)~',function($m)use($add){return 'url('.$add('background',$m[1],'Фоновое изображение').')';},$el->getAttribute('style'));
            $el->setAttribute('style',$style);
        }
    };
    $walk($node);
    return array('template'=>strtr($node->ownerDocument->saveHTML($node),$svg),'schema'=>$schema,'values'=>$values);
}
function rgp_cms_identity_node($node,$type) {
    if(in_array($type,array('rgp_video','rgp_jury'),true)){
        $tag=$type==='rgp_video'?'video':'img'; $item=$node->getElementsByTagName($tag)->item(0);
        if($item){return $type.'|'.$item->getAttribute('src');}
    }
    if(in_array($type,array('rgp_document','rgp_presentation','rgp_article'),true)){
        foreach($node->getElementsByTagName('a') as $a){if(preg_match('~\.(pdf|zip)(?:\?|$)~i',$a->getAttribute('href'))){return $type.'|'.$a->getAttribute('href');}}
        if($node->tagName==='a'){return $type.'|'.$node->getAttribute('href');}
    }
    $title=rgp_cms_heading($node);
    if($title===''){
        foreach(array('doc__name','jury-directory__text') as $c){$xp=new DOMXPath($node->ownerDocument);$n=$xp->query('.//*['.rgp_cms_xpath_class($c).']',$node)->item(0);if($n){$title=rgp_cms_text($n);break;}}
    }
    return $type.'|'.($title?:rgp_cms_text($node));
}
function rgp_cms_store($node,$type,$group,$svg,$identity='') {
    $map=get_option('rgp_cms_identity',array());
    $identity=$identity?:rgp_cms_identity_node($node,$type);$key=hash('sha256',$identity);
    $id=isset($map[$key])&&(get_post_type($map[$key])===$type)?(int)$map[$key]:0;
    $title=rgp_cms_heading($node);
    if($type==='rgp_jury'){
        $img=$node->getElementsByTagName('img')->item(0);if($img&&$img->getAttribute('alt')!==''){$title=$img->getAttribute('alt');}
        if($title===''||$title==='Руководство'){$xp=new DOMXPath($node->ownerDocument);$n=$xp->query('.//strong',$node)->item(0);if($n){$title=rgp_cms_text($n);}}
    }
    if($title===''){
        $xp=new DOMXPath($node->ownerDocument);$n=$xp->query('.//*['.rgp_cms_xpath_class('doc__name').']',$node)->item(0);
        if($n){$title=rgp_cms_text($n);}
    }
    if($title===''&&preg_match('/\[rgp_collection group="([^"]+)"\]/',rgp_cms_inner($node),$m)){$title=rgp_cms_groups()[$m[1]]['label']??'Подборка';}
    if($title===''){$title=mb_substr(rgp_cms_text($node),0,110);}
    if($title===''){$title=rgp_cms_types()[$type];}
    $prior=$id?(get_post_meta($id,'_rgp_schema',true)?:array()):array();
    $clone=$node->cloneNode(true);$legal=rgp_cms_has($clone,'legal-document');$document_file='';$read_url='';
    if($type==='rgp_document'&&$legal){
        foreach($clone->getElementsByTagName('a') as $link){$url=$link->getAttribute('href');if(preg_match('~\.(pdf|zip)(?:\?|$)~i',$url)){$document_file=$url;}elseif(strpos($url,'.html')!==false){$read_url=$url;}}
        $xp=new DOMXPath($clone->ownerDocument);$actions=$xp->query('.//*['.rgp_cms_xpath_class('legal-document__actions').']',$clone)->item(0);
        if($actions){while($actions->firstChild){$actions->removeChild($actions->firstChild);}$actions->appendChild($clone->ownerDocument->createTextNode('[rgp_document_actions]'));}
    }
    $result=rgp_cms_extract_fields($clone,$id?get_the_title($id):$title,$svg,$prior);
    if($type==='rgp_document'){
        if($legal){
            $result['schema']['document_file']=array('type'=>'file','label'=>'Файл документа (оставьте пустым, если ещё не опубликован)','default'=>$document_file);
            $result['schema']['read_url']=array('type'=>'url','label'=>'Страница для чтения на сайте (необязательно)','default'=>$read_url);
            $result['values']['document_file']=$document_file;$result['values']['read_url']=$read_url;
        }else{
            foreach($result['schema'] as $fk=>$field){if($field['type']==='file'){
                $result['template']=str_replace('%%RGP_'.$fk.'%%','%%RGP_document_file%%',$result['template']);
                $result['schema']['document_file']=array('type'=>'file','label'=>'Файл документа','default'=>$field['default']);
                if(isset($result['values'][$fk])){$result['values']['document_file']=$result['values'][$fk];}
                if($fk!=='document_file'){unset($result['schema'][$fk],$result['values'][$fk]);}break;
            }}
        }
    }
    if(!$id){
        $id=wp_insert_post(wp_slash(array('post_type'=>$type,'post_status'=>'publish','post_title'=>$title,'post_content'=>wp_json_encode($result['values'],JSON_UNESCAPED_UNICODE),'menu_order'=>count($map)*10)),true);
        if(is_wp_error($id)){throw new RuntimeException($id->get_error_message());}
        $map[$key]=$id;update_option('rgp_cms_identity',$map,false);
    } else {
        $values=rgp_cms_values($id)+$result['values'];
        wp_update_post(wp_slash(array('ID'=>$id,'post_content'=>wp_json_encode($values,JSON_UNESCAPED_UNICODE))));
    }
    $views=get_post_meta($id,'_rgp_views',true)?:array();
    if(!isset($views[$group])){$views[$group]=$result['template'];if(!isset($views['default'])){$views['default']=$result['template'];}update_post_meta($id,'_rgp_views',$views);}
    update_post_meta($id,'_rgp_schema',$result['schema']);
    $groups=get_post_meta($id,'_rgp_groups',true)?:array();if(!in_array($group,$groups,true)){$groups[]=$group;update_post_meta($id,'_rgp_groups',$groups);}
    return $id;
}
function rgp_cms_group($key,$type,$label,$target,$zone='collection') {
    $groups=rgp_cms_groups();if(!isset($groups[$key])){$groups[$key]=array('type'=>$type,'label'=>$label,'target'=>$target,'zone'=>$zone);update_option('rgp_cms_groups',$groups,false);}
}
function rgp_cms_collections($root,$target,$label,$svg) {
    $xp=new DOMXPath($root->ownerDocument);
    // Season records deliberately own their protocol, story and ceremony videos in a single edit form.
    $definitions=array(
        'rgp_slide'=>'.//*['.rgp_cms_xpath_class('hero__slide').']',
        'rgp_jury'=>'.//*['.rgp_cms_xpath_class('expert-profile').' or '.rgp_cms_xpath_class('jury-directory__item').' or '.rgp_cms_xpath_class('person').']',
        'rgp_award'=>'.//*['.rgp_cms_xpath_class('award').']',
        'rgp_presentation'=>'.//*['.rgp_cms_xpath_class('about-media-card').']',
        'rgp_video'=>'.//*['.rgp_cms_xpath_class('media-card').' and .//video]',
        'rgp_article'=>'.//*['.rgp_cms_xpath_class('media-card').' and not(.//video)]',
        'rgp_card'=>'.//*['.rgp_cms_xpath_class('card').']',
        'rgp_faq'=>'.//*['.rgp_cms_xpath_class('faq-item').']',
        'rgp_season'=>'.//*['.rgp_cms_xpath_class('winners-season').']',
        'rgp_document'=>'.//*['.rgp_cms_xpath_class('docs__list').']/li | .//*['.rgp_cms_xpath_class('legal-document').']',
    );
    foreach($definitions as $type=>$query){
        $sets=array();
        foreach(iterator_to_array($xp->query($query,$root)) as $node){
            $parent=$node->parentNode;if(!$parent){continue;}$hash=spl_object_id($parent);
            if(!isset($sets[$hash])){$sets[$hash]=array('parent'=>$parent,'nodes'=>array(),'path'=>$parent->getNodePath());}
            $sets[$hash]['nodes'][]=$node;
        }
        foreach($sets as $set){
            $group='g-'.substr(hash('sha256',$target.'|'.$type.'|'.$set['path']),0,18);
            $section=$set['parent'];while($section->parentNode&&$section!==$root&& !($section instanceof DOMElement&&in_array($section->tagName,array('section','nav'),true))){$section=$section->parentNode;}
            rgp_cms_group($group,$type,$label.' / '.rgp_cms_types()[$type].' / '.rgp_cms_heading($section),$target);
            $first=$set['nodes'][0];$set['parent']->insertBefore($root->ownerDocument->createTextNode('[rgp_collection group="'.$group.'"]'),$first);
            foreach($set['nodes'] as $node){rgp_cms_store($node,$type,$group,$svg);$node->parentNode->removeChild($node);}
        }
    }
}
function rgp_cms_migrate_target($target) {
    if(!class_exists('DOMDocument')){return new WP_Error('dom_required','Для структурированного импорта включите PHP-расширение DOM/XML.');}
    $ispart=in_array($target,array('header','footer'),true);
    $post=$ispart?null:get_post((int)$target);
    if(!$ispart&&(!$post||!get_post_meta($post->ID,'_rgp_managed',true))){return new WP_Error('page','Не найдена импортированная страница.');}
    if($ispart?get_option('rgp_cms_done_'.$target):get_post_meta($post->ID,'_rgp_cms_done',true)){return true;}
    $raw=$ispart?get_option('rgp_'.$target,''):$post->post_content;
    if($raw===''){return new WP_Error('empty','Сначала выполните первоначальный импорт.');}
    $label=$ispart?($target==='header'?'Шапка и меню':'Подвал'):rgp_cms_page_label($post);
    try{
        list($doc,$root,$svg)=rgp_cms_parse(rgp_contacts_tokenize($raw));
        if(!$root){throw new RuntimeException('Не найден корень макета.');}
        rgp_cms_import_menus($root,(string)$target);
        rgp_cms_collections($root,(string)$target,$label,$svg);
        if($ispart){
            $group='part-'.$target;rgp_cms_group($group,'rgp_block',$label,(string)$target,'shared');
            $id=rgp_cms_store($root,'rgp_block',$group,$svg,'shared|'.$target);
            wp_update_post(array('ID'=>$id,'post_title'=>$label));
            // The parser's artificial root must not be present on the public site.
            $views=get_post_meta($id,'_rgp_views',true);foreach($views as &$view){$view=preg_replace('~^<body[^>]*>(.*)</body>$~s','$1',$view);}unset($view);update_post_meta($id,'_rgp_views',$views);
            add_option('rgp_'.$target.'_backup_v1',$raw,'',false);
            update_option('rgp_'.$target,'[rgp_record id="'.$id.'"]',false);update_option('rgp_cms_done_'.$target,1,false);
        } else {
            $main=$root->getElementsByTagName('main')->item(0);
            if($main){
                $group='page-'.$post->ID.'-main';rgp_cms_group($group,'rgp_block',$label.' / Основные блоки',(string)$target,'main');
                $i=0;
                foreach(iterator_to_array($main->childNodes) as $node){
                    if($node instanceof DOMText && trim($node->nodeValue)!==''){
                        $wrap=$doc->createElement('div');$wrap->setAttribute('class','rgp-collection-slot');
                        $node->parentNode->replaceChild($wrap,$node);$wrap->appendChild($node);$node=$wrap;
                    }
                    if(!($node instanceof DOMElement)){continue;}
                    $identity='block|'.$target.'|'.(++$i).'|'.$node->tagName;
                    rgp_cms_store($node,'rgp_block',$group,$svg,$identity);$main->removeChild($node);
                }
                while($main->firstChild){$main->removeChild($main->firstChild);}
                $main->appendChild($doc->createTextNode('[rgp_collection group="'.$group.'"]'));
            }
            $extra=0;
            foreach(iterator_to_array($root->childNodes) as $node){
                if(!($node instanceof DOMElement)||$node===$main){continue;}
                $group='page-'.$post->ID.'-extra-'.(++$extra);rgp_cms_group($group,'rgp_block',$label.' / Вспомогательный блок '.$extra,(string)$target,'extra');
                $id=rgp_cms_store($node,'rgp_block',$group,$svg,'extra|'.$target.'|'.$extra);
                $node->parentNode->replaceChild($doc->createTextNode('[rgp_record id="'.$id.'"]'),$node);
            }
            add_post_meta($post->ID,'_rgp_layout_backup_v1',$raw,true);
            $frame=strtr(rgp_cms_inner($root),$svg);
            $expanded=rgp_cms_expand($frame);
            preg_match_all('/<form\b[^>]*\bid="([^"]+)"/i',$raw,$expected_forms);
            foreach($expected_forms[1] as $form_id){if(strpos($expanded,'id="'.$form_id.'"')===false){throw new RuntimeException('Проверка миграции: потеряна форма '.$form_id);}}

            $saved=wp_update_post(wp_slash(array('ID'=>$post->ID,'post_content'=>$frame)),true);if(is_wp_error($saved)){throw new RuntimeException($saved->get_error_message());}
            update_post_meta($post->ID,'_rgp_cms_done',1);
        }
        return true;
    }catch(Throwable $e){return new WP_Error('migration',$e->getMessage());}
}
function rgp_cms_migrate_step() {
    rgp_contacts_bootstrap();
    $targets=array('header','footer');
    foreach(get_posts(array('post_type'=>'page','post_status'=>'any','posts_per_page'=>-1,'meta_key'=>'_rgp_managed','meta_value'=>1,'orderby'=>'ID','order'=>'ASC')) as $p){$targets[]=$p->ID;}
    foreach($targets as $target){
        $done=in_array($target,array('header','footer'),true)?get_option('rgp_cms_done_'.$target):get_post_meta($target,'_rgp_cms_done',true);
        if(!$done){$r=rgp_cms_migrate_target($target);return is_wp_error($r)?$r:false;}
    }
    if(!get_option('rgp_cms_models')){
        $models=array();
        foreach(get_posts(array('post_type'=>array_keys(rgp_cms_types()),'post_status'=>'any','posts_per_page'=>-1,'orderby'=>'ID','order'=>'ASC')) as $p){
            $views=get_post_meta($p->ID,'_rgp_views',true)?:array();
            if($p->post_type==='rgp_block'&&preg_match('/<form\b/i',implode('',$views))){continue;}
            $models[$p->post_type][(string)$p->ID]=array('label'=>$p->post_title,'schema'=>get_post_meta($p->ID,'_rgp_schema',true)?:array(),'views'=>$views,'groups'=>get_post_meta($p->ID,'_rgp_groups',true)?:array());
        }
        update_option('rgp_cms_models',$models,false);
    }
    rgp_cms_upgrade_v3();
    update_option('rgp_cms_version',RGP_CMS_VERSION,false);flush_rewrite_rules();return true;
}

/**
 * One-time replacement of outdated default texts on already installed sites (2.1: заявки хранятся в админке).
 * Only exact original sentences are replaced; text that editors already changed is left untouched.
 */
const RGP_TEXT_FIXES_VERSION = 1;
function rgp_text_fixes() {
    return array(
        'Заявка принята почтовым сервисом' => 'Заявка принята',
        'Заявка передана почтовому сервису. Оргкомитет проверит данные и свяжется с вами. Счёт автоматически не выставляется.' => 'Заявка поступила в оргкомитет. Мы проверим данные и свяжемся с вами. Счёт автоматически не выставляется.',
        'Спасибо! Заявка передана почтовому сервису. Оргкомитет свяжется с вами после проверки.' => 'Спасибо! Заявка поступила в оргкомитет. Мы свяжемся с вами после проверки.',
        'Заявки передаются на сервер сайта и направляются в оргкомитет по электронной почте. Вложения удаляются из временного каталога после попытки отправки. Заявки не сохраняются в базе сайта. Согласия и основания обработки необходимо проверить перед публичным запуском.' => 'Заявки передаются на сервер сайта, сохраняются в закрытом разделе администрирования сайта и направляются в оргкомитет по электронной почте. Срок хранения заявок и вложений на сайте ограничен настройками администратора. Согласия и основания обработки необходимо проверить перед публичным запуском.',
    );
}
function rgp_text_fix_value($value, $map) {
    if (is_string($value)) { return strtr($value, $map); }
    if (is_array($value)) { foreach ($value as $k => $v) { $value[$k] = rgp_text_fix_value($v, $map); } }
    return $value;
}
function rgp_apply_text_fixes() {
    $map = rgp_text_fixes(); $changed = 0;
    foreach (get_posts(array('post_type' => array_keys(rgp_cms_types()), 'post_status' => 'any', 'posts_per_page' => -1)) as $p) {
        $values = rgp_cms_values($p->ID); $fixed = rgp_text_fix_value($values, $map);
        if ($values && $fixed !== $values) { wp_update_post(wp_slash(array('ID' => $p->ID, 'post_content' => wp_json_encode($fixed, JSON_UNESCAPED_UNICODE)))); $changed++; }
        $views = get_post_meta($p->ID, '_rgp_views', true);
        if (is_array($views) && ($new = rgp_text_fix_value($views, $map)) !== $views) { update_post_meta($p->ID, '_rgp_views', wp_slash($new)); $changed++; }
    }
    // Pages that were not structured yet (and shared header/footer) keep their layout in post_content / options.
    foreach (get_posts(array('post_type' => 'page', 'post_status' => 'any', 'posts_per_page' => -1, 'meta_key' => '_rgp_managed', 'meta_value' => 1)) as $p) {
        $new = strtr($p->post_content, $map); if ($new !== $p->post_content) { wp_update_post(wp_slash(array('ID' => $p->ID, 'post_content' => $new))); $changed++; }
    }
    foreach (array('rgp_header', 'rgp_footer') as $option) { $old = get_option($option); if (is_string($old) && ($new = strtr($old, $map)) !== $old) { update_option($option, $new); $changed++; } }
    $models = get_option('rgp_cms_models'); if (is_array($models) && ($new = rgp_text_fix_value($models, $map)) !== $models) { update_option('rgp_cms_models', $new, false); }
    update_option('rgp_text_fixes', RGP_TEXT_FIXES_VERSION, false);
    return $changed;
}
add_action('admin_init', function () {
    if ((int) get_option('rgp_text_fixes') >= RGP_TEXT_FIXES_VERSION || !current_user_can('manage_options') || !get_option('rgp_imported')) { return; }
    rgp_apply_text_fixes();
});
