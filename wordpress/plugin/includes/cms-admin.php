<?php
if (!defined('ABSPATH')) { exit; }
function rgp_cms_models($type) { return get_option('rgp_cms_models',array())[$type]??array(); }
function rgp_cms_model($type,$key='') {
    $models=rgp_cms_models($type);return $models[$key]??(reset($models)?:array());
}
/** Model for a new record: fixed-field (native) model or a layout copied from an imported element. Returns [model, native key]. */
function rgp_cms_new_model($type,$key) {
    $natives=rgp_native_models()[$type]??array();
    if(strpos($key,'native-')===0&&isset($natives[substr($key,7)])){return array($natives[substr($key,7)],substr($key,7));}
    if($type==='rgp_season'){return array($natives['season'],'season');}
    return array(rgp_cms_model($type,$key),'');
}
function rgp_cms_edit_data($post) {
    $native=rgp_native_key($post->ID);
    if($native&&($m=rgp_native_model($post->post_type,$native))){return array('schema'=>$m['schema'],'values'=>rgp_cms_values($post->ID),'groups'=>get_post_meta($post->ID,'_rgp_groups',true)?:array(),'views'=>array(),'native'=>$native);}
    $schema=get_post_meta($post->ID,'_rgp_schema',true);
    if($schema){return array('schema'=>$schema,'values'=>rgp_cms_values($post->ID),'groups'=>get_post_meta($post->ID,'_rgp_groups',true)?:array(),'views'=>get_post_meta($post->ID,'_rgp_views',true)?:array());}
    $key=is_string($_GET['rgp_model']??null)?sanitize_key($_GET['rgp_model']):'';list($model,$native)=rgp_cms_new_model($post->post_type,$key);
    $model['values']=array();$model['new']=true;$model['native']=$native;
    $group=is_string($_GET['rgp_group']??null)?sanitize_key($_GET['rgp_group']):'';
    if($group!==''&&isset(rgp_cms_groups()[$group])&&rgp_cms_groups()[$group]['type']===$post->post_type){$model['groups']=array($group);}
    elseif($native||empty($model['groups'])){
        // A section that exists in one place only is preselected, so a new element never ends up invisible by accident.
        $own=array_keys(array_filter(rgp_cms_groups(),function($g)use($post){return $g['type']===$post->post_type&&$g['type']!=='rgp_block';}));
        if(count($own)===1){$model['groups']=$own;}
    }
    return $model;
}
/** Captions of buttons, icons and screen-reader labels: kept, but out of the way of everyday editing. */
function rgp_cms_is_technical($field) {
    $t=$field['type']??'';$d=(string)($field['default']??'');
    if($t==='attribute'){return strpos((string)($field['label']??''),'Описание изображения')!==0;}
    if(in_array($t,array('image','background'),true)&&strpos($d,'/icons/')!==false){return true;}
    return $t==='text'&&preg_match('/^(Открыть|Скачать|К началу|Перейти|Назад|Сезон|Фото|Далее|Закрыть|↑|↓|↗)/u',trim($d));
}
function rgp_cms_default_input($field) {
    $value=$field['default']??'';
    if($field['type']==='timeline'||$field['type']==='jury_bio'){return array();}
    if(in_array($field['type'],array('attribute'),true)){return $value;}
    if(in_array($field['type'],array('image','background'),true)&&strpos((string)$value,'/icons/')!==false){return $value;}
    if(is_string($value)&&preg_match('/^(Открыть|Скачать|К началу|Перейти|Назад|PDF|Сезон|Фото|Далее|Закрыть|↑|↓|↗)/u',trim($value))){return $value;}
    return '';
}
add_action('add_meta_boxes',function($type,$post){
    if(isset(rgp_cms_types()[$type])){
        add_meta_box('rgp-cms-fields','Содержание','rgp_cms_fields_box',$type,'normal','high');
        add_meta_box('rgp-cms-placement','Порядок и размещение','rgp_cms_placement_box',$type,'side','default');
    }
    if($type==='page'&&get_post_meta($post->ID,'_rgp_managed',true)){
        remove_post_type_support('page','editor');
        add_meta_box('rgp-page-blocks','Блоки и SEO страницы','rgp_cms_page_box','page','normal','high');
    }
},10,2);
add_filter('use_block_editor_for_post',function($use,$post){return isset(rgp_cms_types()[$post->post_type])||get_post_meta($post->ID,'_rgp_managed',true)?false:$use;},20,2);
function rgp_cms_fields_box($post) {
    $data=rgp_cms_edit_data($post);wp_nonce_field('rgp_cms_content','rgp_content_nonce');
    if(isset($_GET['rgp_unshared'])){echo '<div class="notice notice-success inline"><p>Блок стал отдельным: изменения его текстов теперь касаются только этой страницы.</p></div>';}
    if(rgp_shared_edit_notice($post)){return;}
    if(!empty($data['new'])){
        $selected=is_string($_GET['rgp_model']??null)?sanitize_key($_GET['rgp_model']):'';$models=rgp_cms_models($post->post_type);$natives=rgp_native_models()[$post->post_type]??array();
        if($post->post_type!=='rgp_season'){
            echo '<p><label>Макет нового элемента <select data-rgp-model><option value="">По умолчанию</option>';
            foreach($natives as $key=>$model){echo '<option value="native-'.esc_attr($key).'" '.selected($selected,'native-'.$key,false).'>'.esc_html($model['label']).'</option>';}
            foreach($models as $key=>$model){echo '<option value="'.esc_attr($key).'" '.selected($selected,(string)$key,false).'>Как «'.esc_html($model['label']).'»</option>';}
            echo '</select></label> <small>Выберите макет до ввода текста. Смена макета перезагрузит форму.</small></p>';
        }
        echo '<input type="hidden" name="rgp_model" value="'.esc_attr($selected).'">';
    }
    if(empty($data['schema'])){echo '<p>В этом блоке нет отдельных текстовых полей. Содержимое находится в связанных разделах ниже. Если это новый элемент — сначала выполните структурированный импорт.</p>';}
    $views=implode('',$data['views']??array());
    if(strpos($views,'[rgp_categor')!==false){echo '<div class="notice notice-info inline"><p>Список категорий (стилей) этого блока редактируется целиком на странице <a href="'.esc_url(admin_url('admin.php?page=rgp-categories')).'">РОСГЛАВПИВО → Категории (стили)</a>.</p></div>';}
    if(!empty($data['native'])&&$post->post_type==='rgp_season'){echo '<p class="description">Название наверху — год сезона (например, 2027). Новый сезон автоматически встаёт первым; порядок можно изменить на странице «Контент страниц → Победители». Формат, размер и число страниц протокола определяются по выбранному файлу.</p>';}
    elseif(!empty($data['native'])){echo '<p class="description">Обычный редактор WordPress: текст, заголовки, списки, изображения из медиатеки, таблицы, вставка шорткодов любых плагинов (формы, капча, галереи). Вкладка «Текст» — для HTML-кода.</p>';}
    else{echo '<p class="description">Название наверху — видимый заголовок элемента. Файл выбирается из медиатеки или ссылкой; формат и размер файла подставляются автоматически. Черновик скрывает элемент на всех его размещениях.</p>';}
    echo '<div class="rgp-fields">';
    $index=0;$tech='';
    foreach($data['schema']??array() as $key=>$field){
        $value=$data['values'][$key]??(!empty($data['new'])?rgp_cms_default_input($field):($field['default']??''));
        $id='rgp_field_'.(++$index);$name='rgp_values['.$key.']';$type=$field['type'];
        ob_start();
        echo '<div class="rgp-field" data-field-type="'.esc_attr($type).'"><label class="rgp-field-label" for="'.$id.'">'.esc_html(rgp_cms_is_filemeta($field)?'Формат и размер файла':rgp_cms_field_caption($field['label'],$data,$post)).'</label>';
        if(rgp_cms_is_filemeta($field)){
            $current=empty($data['new'])?rgp_cms_filemeta_value($data['schema'],$data['values'],$key):'Файл пока не выбран';
            echo '<p class="rgp-filemeta" id="'.$id.'"><strong data-rgp-filemeta>'.esc_html($current).'</strong><br><small>Определяется автоматически по выбранному файлу — вручную менять не нужно.</small></p>';
        }elseif($type==='checkbox'){
            echo '<label><input type="checkbox" id="'.$id.'" name="'.esc_attr($name).'" value="1" '.checked(!empty($value),true,false).'> '.esc_html($field['help']??'Да').'</label>';
        }elseif($type==='repeater'){
            echo rgp_cms_repeater($name,$field,(array)$value);
        }elseif($type==='content'){
            wp_editor((string)$value,str_replace('-','_',$id),array('textarea_name'=>$name,'textarea_rows'=>16,'media_buttons'=>true,'quicktags'=>true));
        }elseif($type==='jury_bio'){
            echo rgp_bio_input($name,(array)$value);
        }elseif($type==='timeline'){
            echo '<div class="rgp-timeline" data-name="'.esc_attr($name).'"><div class="rgp-timeline-rows">';
            foreach((array)$value as $i=>$row){echo rgp_cms_timeline_row($name,$i,$row);}
            echo '</div><button type="button" class="button" data-rgp-add-row>Добавить строку</button></div>';
        }elseif(in_array($type,array('rich','inline'),true)){
            wp_editor((string)$value,str_replace('-','_',$id),array('textarea_name'=>$name,'textarea_rows'=>5,'media_buttons'=>false,'quicktags'=>false,'teeny'=>false,'tinymce'=>array('toolbar1'=>'formatselect,bold,italic,bullist,numlist,link,unlink,undo,redo','toolbar2'=>'','wpautop'=>false)));
        }elseif(in_array($type,array('image','file','video','background'),true)){
            echo rgp_cms_media_input($id,$name,$type,(string)$value);
        }elseif($type==='text'&&($post->post_type==='rgp_faq'||mb_strlen((string)$value)>100||mb_strlen((string)($field['default']??''))>100||strpos((string)$value,"\n")!==false)){
            echo '<textarea class="large-text" rows="4" id="'.$id.'" name="'.esc_attr($name).'">'.esc_textarea($value).'</textarea>';
        }elseif($type==='url'){
            echo rgp_cms_url_input($id,$name,(string)$value);
        }else{echo '<input class="large-text" id="'.$id.'" name="'.esc_attr($name).'" value="'.esc_attr($value).'">';}
        echo '</div>';
        $html=ob_get_clean();
        if(empty($data['native'])&&rgp_cms_is_technical($field)){$tech.=$html;}else{echo $html;}
    }
    echo '</div>';
    if(strpos($views,'%%RGP_UI_')!==false){echo '<p class="description rgp-ui-note">Служебные надписи этого элемента (сообщения видеоплеера, «Открыть ↗», «Скачать ↓» и т. п.) общие для всего сайта и меняются один раз: <a href="'.esc_url(admin_url('admin.php?page=rgp-ui-texts')).'">РОСГЛАВПИВО → Общие надписи</a>.</p>';}
    if($tech!==''){echo '<details class="rgp-tech"><summary>Служебные подписи, иконки и подсказки для экранного диктора — менять обычно не нужно</summary><div class="rgp-fields">'.$tech.'</div></details>';}
    $related=array();foreach($data['views']??array() as $view){preg_match_all('/\[rgp_collection group="([^"]+)"\]/',$view,$m);$related=array_merge($related,$m[1]);}
    if($related){echo '<h3>Связанные разделы</h3><ul>';foreach(array_unique($related) as $g){$info=rgp_cms_groups()[$g]??null;if($info){echo '<li><a href="'.esc_url(admin_url('edit.php?post_type='.$info['type'].'&rgp_group='.$g)).'">'.esc_html($info['label']).'</a></li>';}}echo '</ul>';}
}
/** Readable field caption: placeholders of other fields in imported labels are replaced by their current text. */
function rgp_cms_field_caption($label,$data,$post) {
    // Referenced texts may themselves contain references: resolve them (a few levels deep), then drop leftovers.
    $raw=function($key)use($data,$post){if(strpos($key,'UI_')===0){return rgp_ui(substr($key,3));}$v=$key==='title'?$post->post_title:($data['values'][$key]??($data['schema'][$key]['default']??''));return is_scalar($v)?(string)$v:'';};
    $expand=function($text,$depth)use(&$expand,$raw){return preg_replace_callback('/%%RGP_(\w+)%%/',function($m)use($expand,$raw,$depth){return $depth>3?'':$expand($raw($m[1]),$depth+1);},$text);};
    $label=preg_replace_callback('/%%RGP_(\w+)%%/',function($m)use($expand,$raw){
        $v=trim(preg_replace('/\s+/u',' ',wp_strip_all_tags($expand($raw($m[1]),1))));
        return $v===''?'…':'«'.(mb_strlen($v)>60?mb_substr($v,0,60).'…':$v).'»';
    },(string)$label);
    $label=preg_replace('/\s*%%RGP_\w*%?$/u',' …',$label); // a reference cut off by the stored label length
    return preg_replace(array('/^(Текст|Заголовок) — /u','/^Ссылка — /u'),array('$1: ','Ссылка кнопки / ссылки '),$label);
}
/** Link field: a page of this site from the list, an anchor, or any address. */
function rgp_cms_url_input($id,$name,$value) {
    $value=rgp_cms_page_path($value);
    $pages=array();
    foreach(get_posts(array('post_type'=>'page','post_status'=>'publish','posts_per_page'=>-1,'orderby'=>'menu_order title','order'=>'ASC')) as $p){
        $path=rgp_cms_page_path(get_permalink($p));$pages[$path]=get_post_meta($p->ID,'_rgp_managed',true)?rgp_cms_page_label($p):$p->post_title;
    }
    $current=preg_replace('~[?#].*$~','',$value);
    $html='<div class="rgp-url-field"><select data-rgp-page-link aria-label="Страница сайта"><option value="">Страница сайта…</option>';
    foreach($pages as $path=>$label){$html.='<option value="'.esc_attr($path).'" '.selected($current,$path,false).'>'.esc_html($label.' — '.$path).'</option>';}
    $html.='</select> <input class="large-text" id="'.esc_attr($id).'" name="'.esc_attr($name).'" value="'.esc_attr($value).'" placeholder="/jury/ или https://…"></div>';
    $html.='<p class="description">Выберите страницу сайта из списка или впишите адрес: <code>/jury/</code> — страница этого сайта, <code>/jury/#experts</code> — раздел страницы, <code>#contacts</code> — раздел текущей страницы, <code>https://…</code> — другой сайт, <code>tel:</code> / <code>mailto:</code> — телефон и почта.</p>';
    return $html;
}
function rgp_cms_media_input($id,$name,$type,$value,$attrs='') {
    $html='<div class="rgp-media-field"><input type="text" class="large-text" id="'.esc_attr($id).'" name="'.esc_attr($name).'" value="'.esc_attr($value).'" data-rgp-media-value'.($type==='file'?' data-rgp-file':'').$attrs.'><p><button type="button" class="button" data-rgp-media="'.esc_attr(in_array($type,array('image','background'),true)?'image':($type==='video'?'video':'')).'">Выбрать из медиатеки</button> <button type="button" class="button" data-rgp-media-clear>Убрать</button></p>';
    if(in_array($type,array('image','background'),true)){$html.='<img class="rgp-media-preview" src="'.esc_url($value!==''?rgp_assets_url($value):'').'" alt="" '.($value===''?'hidden':'').'>';}
    return $html.'</div>';
}
/** Rows with fixed columns (e.g. videos of a season): add, remove, drag to reorder. */
function rgp_cms_repeater($name,$field,$rows) {
    $row=function($i,$r)use($name,$field){
        $h='<div class="rgp-repeater-row"><span class="dashicons dashicons-menu" title="Перетащить"></span><div class="rgp-repeater-cols">';
        foreach($field['columns'] as $col=>$c){
            $n=$name.'['.$i.']['.$col.']';$v=(string)($r[$col]??'');
            $h.='<label class="rgp-repeater-col"><span>'.esc_html($c['label']).'</span>';
            $h.=in_array($c['type'],array('image','video','file'),true)?rgp_cms_media_input('',$n,$c['type'],$v,' data-rgp-col="'.esc_attr($col).'"'):'<input class="large-text" name="'.esc_attr($n).'" value="'.esc_attr($v).'" data-rgp-col="'.esc_attr($col).'">';
            $h.='</label>';
        }
        return $h.'</div><button type="button" class="button-link button-link-delete" data-rgp-remove-row>Удалить</button></div>';
    };
    $html='<div class="rgp-repeater" data-name="'.esc_attr($name).'"><div class="rgp-repeater-rows">';
    foreach(array_values($rows) as $i=>$r){if(is_array($r)){$html.=$row($i,$r);}}
    $html.='</div><template>'.$row('__i__',array()).'</template><button type="button" class="button" data-rgp-add-repeater>'.esc_html($field['add']??'Добавить строку').'</button></div>';
    return $html;
}
function rgp_cms_timeline_row($name,$i,$row=array()) {
    return '<div class="rgp-timeline-row"><span class="dashicons dashicons-menu" title="Перетащить"></span><input placeholder="Дата / период" name="'.esc_attr($name.'['.$i.'][date]').'" value="'.esc_attr($row['date']??'').'"><textarea rows="3" placeholder="Описание" name="'.esc_attr($name.'['.$i.'][text]').'">'.esc_textarea($row['text']??'').'</textarea><button type="button" class="button" data-rgp-remove-row>Удалить</button></div>';
}
function rgp_cms_placement_box($post) {
    $data=rgp_cms_edit_data($post);
    echo '<p><label>Порядок (меньше — выше)<input class="small-text" type="number" name="menu_order" value="'.(int)$post->menu_order.'"></label></p><p>Показывать в разделах:</p>';
    foreach(rgp_cms_groups() as $key=>$group){if($group['type']!==$post->post_type){continue;}
        echo '<p><label><input type="checkbox" name="rgp_groups[]" value="'.esc_attr($key).'" '.checked(in_array($key,$data['groups']??array(),true),true,false).'> '.esc_html($group['label']).'</label></p>';
    }
    foreach($data['groups']??array() as $key){
        $target=rgp_cms_groups()[$key]['target']??'';$url=ctype_digit((string)$target)?get_permalink((int)$target):home_url('/');
        if($url){$url=add_query_arg(array('rgp_preview_record'=>$post->ID,'rgp_preview_nonce'=>wp_create_nonce('rgp_preview_'.$post->ID)),$url);echo '<p><a target="_blank" rel="noopener" href="'.esc_url($url).'">Предпросмотр на сайте</a></p>';break;}
    }
    echo '<p class="description">Изменение общего элемента применяется на всех отмеченных страницах. Чтобы скрыть его везде, сохраните как черновик. Для удаления используйте корзину.</p>';
}
add_filter('wp_insert_post_data',function($data,$postarr){
    $type=$data['post_type'];if(!isset(rgp_cms_types()[$type])||!isset($_POST['rgp_content_nonce'])){return $data;}
    $id=absint($postarr['ID']??0);
    if(!is_string($_POST['rgp_content_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rgp_content_nonce'])),'rgp_cms_content')||!current_user_can($id?'edit_post':'edit_pages',$id)){return $data;}
    if($id&&rgp_shared_source($id)){return $data;}
    $schema=$id?rgp_cms_schema($id):array();
    if(!$schema){$key=is_string($_POST['rgp_model']??null)?sanitize_key($_POST['rgp_model']):'';$schema=rgp_cms_new_model($type,$key)[0]['schema']??array();}
    $input=isset($_POST['rgp_values'])&&is_array($_POST['rgp_values'])?wp_unslash($_POST['rgp_values']):array();$values=array();$old=$id?rgp_cms_values($id):array();
    foreach($schema as $key=>$field){
        if(rgp_cms_is_filemeta($field)){$values[$key]=$old[$key]??'';if(isset($old[$key.'_for'])){$values[$key.'_for']=$old[$key.'_for'];}continue;}
        if($field['type']==='repeater'){$values[$key]=rgp_cms_clean_repeater($input[$key]??array(),$field['columns']);continue;}
        $values[$key]=rgp_cms_clean($input[$key]??'',$field['type']);
    }
    $json=wp_json_encode($values,JSON_UNESCAPED_UNICODE);if(strlen($json)>2000000){wp_die('Слишком большой объём текста. Сократите содержимое.');}
    $data['post_content']=wp_slash($json);
    if(trim(wp_strip_all_tags(wp_unslash($data['post_title'])))===''){$data['post_status']='draft';}
    return $data;
},10,2);
add_action('save_post',function($id,$post){
    if(wp_is_post_revision($id)||wp_is_post_autosave($id)||!isset(rgp_cms_types()[$post->post_type])||!is_string($_POST['rgp_content_nonce']??null)||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rgp_content_nonce'])),'rgp_cms_content')||!current_user_can('edit_post',$id)){return;}
    $schema=get_post_meta($id,'_rgp_schema',true);
    if(!$schema&&!rgp_native_key($id)){
        $key=is_string($_POST['rgp_model']??null)?sanitize_key($_POST['rgp_model']):'';list($model,$native)=rgp_cms_new_model($post->post_type,$key);
        if($native){
            update_post_meta($id,'_rgp_native',$native);update_post_meta($id,'_rgp_schema',wp_slash($model['schema']));update_post_meta($id,'_rgp_views',array());
            if($post->post_type==='rgp_season'){
                // The newest season is shown first.
                global $wpdb;$min=$wpdb->get_var($wpdb->prepare("SELECT MIN(menu_order) FROM {$wpdb->posts} WHERE post_type='rgp_season' AND ID<>%d AND post_status NOT IN ('trash','auto-draft')",$id));
                $wpdb->update($wpdb->posts,array('menu_order'=>($min===null?0:(int)$min-10)),array('ID'=>$id));clean_post_cache($id);
            }
        }else{update_post_meta($id,'_rgp_schema',wp_slash($model['schema']??array()));update_post_meta($id,'_rgp_views',wp_slash($model['views']??array()));update_post_meta($id,'_rgp_fresh',1);}
        if($post->post_type!=='rgp_season'&&(int)$post->menu_order===0){
            // A new element is added at the end of its section; the order can be changed by dragging.
            global $wpdb;$max=$wpdb->get_var($wpdb->prepare("SELECT MAX(menu_order) FROM {$wpdb->posts} WHERE post_type=%s AND ID<>%d AND post_status NOT IN ('trash','auto-draft')",$post->post_type,$id));
            if($max!==null&&(int)$max>0){$wpdb->update($wpdb->posts,array('menu_order'=>(int)$max+10),array('ID'=>$id));clean_post_cache($id);}
        }
    }
    $groups=array();foreach(is_array($_POST['rgp_groups']??null)?$_POST['rgp_groups']:array() as $group){if(is_string($group)&&isset(rgp_cms_groups()[$group])&&rgp_cms_groups()[$group]['type']===$post->post_type){$groups[]=sanitize_key($group);}}
    update_post_meta($id,'_rgp_groups',$groups);
},10,2);
function rgp_cms_page_box($post) {
    wp_nonce_field('rgp_page_seo','rgp_page_nonce');
    echo '<p><label>Описание страницы для поисковиков<textarea class="large-text" rows="3" name="rgp_description">'.esc_textarea(get_post_meta($post->ID,'_rgp_description',true)).'</textarea></label></p><p>Название вверху — SEO-заголовок. Тексты и порядок блоков меняются отдельно:</p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=rgp-content&target='.$post->ID)).'">Открыть блоки страницы</a>';
}
add_action('save_post_page',function($id){if(is_string($_POST['rgp_page_nonce']??null)&&wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rgp_page_nonce'])),'rgp_page_seo')&&current_user_can('edit_post',$id)&&is_string($_POST['rgp_description']??null)){update_post_meta($id,'_rgp_description',sanitize_textarea_field(wp_unslash($_POST['rgp_description'])));}});
function rgp_cms_pages_admin() {
    if(!current_user_can('edit_pages')){return;}
    $target=is_scalar($_GET['target']??null)?sanitize_text_field(wp_unslash($_GET['target'])):'';
    echo '<div class="wrap"><h1>Контент страниц</h1><p>Выберите страницу, затем нужный блок. Тексты, изображения, ссылки и списки редактируются обычными полями. Повторяющиеся карточки находятся в отдельных разделах меню.</p><div class="rgp-page-tabs">';
    foreach(array('header'=>'Шапка и меню','footer'=>'Подвал') as $key=>$label){echo '<a class="button'.($target===$key?' button-primary':'').'" '.($target===$key?'aria-current="page" ':'').'href="'.esc_url(admin_url('admin.php?page=rgp-content&target='.$key)).'">'.esc_html($label).'</a> ';}
    foreach(get_posts(array('post_type'=>'page','post_status'=>'any','meta_key'=>'_rgp_managed','meta_value'=>1,'posts_per_page'=>-1,'orderby'=>'ID','order'=>'ASC')) as $p){$cur=$target===(string)$p->ID;echo '<a class="button'.($cur?' button-primary':'').'" '.($cur?'aria-current="page" ':'').'href="'.esc_url(admin_url('admin.php?page=rgp-content&target='.$p->ID)).'">'.esc_html(rgp_cms_page_label($p)).'</a> ';}
    echo '</div>';
    if($target!==''){
        $groups=array_filter(rgp_cms_groups(),function($g)use($target){return (string)$g['target']===$target;});
        foreach(array_keys($groups) as $gk){foreach(rgp_cms_records($gk) as $rp){if(strpos(implode('',(array)get_post_meta($rp->ID,'_rgp_views',true)),'[rgp_categor')!==false){echo '<div class="notice notice-info inline"><p>На этой странице есть список категорий (стилей). Он редактируется целиком: <a class="button" href="'.esc_url(admin_url('admin.php?page=rgp-categories')).'">Категории (стили)</a></p></div>';break 2;}}}
        foreach($groups as $key=>$group){
            echo '<h2>'.esc_html($group['label']).'</h2>';
            $type=$group['type'];$isblock=$type==='rgp_block';$types=rgp_cms_types();
            if(!$isblock){echo '<p class="description">Раздел «'.esc_html($types[$type]).'». Перетащите элементы за значок ☰ и нажмите «Сохранить порядок». Черновики на сайте не отображаются.</p>';}
            else{echo '<p class="description">Перетащите строки за значок ☰ и нажмите «Сохранить порядок». Черновики на сайте не отображаются.</p>';}
            echo '<ul class="rgp-order-list" data-rgp-order="'.esc_attr($key).'">';
            foreach(get_posts(array('post_type'=>$type,'post_status'=>array('publish','draft','pending','private','future'),'posts_per_page'=>-1,'orderby'=>array('menu_order'=>'ASC','ID'=>'ASC'))) as $p){
                if(!in_array($key,get_post_meta($p->ID,'_rgp_groups',true)?:array(),true)){continue;}
                echo '<li data-id="'.$p->ID.'"><span class="dashicons dashicons-menu"></span><a href="'.esc_url(get_edit_post_link($p->ID)).'">'.esc_html($p->post_title!==''?$p->post_title:'(без названия)').'</a> <span>'.esc_html($p->post_status==='publish'?'Опубликовано':'Скрыто / черновик').'</span>'.(rgp_shared_source($p->ID)||($isblock&&rgp_shared_copies($p->ID))?' <span class="rgp-shared-badge" title="Тексты блока общие для нескольких страниц">общий блок</span>':'').'</li>';
            }
            echo '</ul><p>';
            if($type==='rgp_season'){echo '<a class="button button-primary" href="'.esc_url(admin_url('post-new.php?post_type=rgp_season&rgp_group='.$key)).'">Добавить сезон</a> ';}
            else{echo '<a class="button" href="'.esc_url(admin_url('post-new.php?post_type='.$type.'&rgp_group='.$key)).'">'.($isblock?'Добавить блок из макета':'Добавить элемент').'</a> ';}
            if($isblock){echo '<a class="button" href="'.esc_url(admin_url('post-new.php?post_type=rgp_block&rgp_model=native-free&rgp_group='.$key)).'">Добавить свободный блок (обычный редактор)</a> ';}
            if(!$isblock){echo '<a class="button" href="'.esc_url(admin_url('edit.php?post_type='.$type.'&rgp_group='.$key)).'">Открыть список</a> ';}
            echo '<button class="button button-primary" data-rgp-save-order="'.esc_attr($key).'">Сохранить порядок</button></p><p role="status" data-rgp-status></p>';
        }
        if(!$groups){echo '<p>Сначала выполните импорт / обновление структуры.</p>';}
        if(ctype_digit($target)){echo '<p><a class="button" href="'.esc_url(get_edit_post_link((int)$target)).'">Заголовок и SEO страницы</a></p>';}
    }
    echo '</div>';
}
add_filter('parent_file',function($parent){$s=get_current_screen();return $s&&isset(rgp_cms_types()[$s->post_type])?'rgp-site':$parent;});
add_filter('post_row_actions',function($actions,$post){
    if(isset(rgp_cms_types()[$post->post_type])&&current_user_can('edit_post',$post->ID)&&$post->post_status!=='trash'){
        $actions['rgp_duplicate']='<a href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=rgp_duplicate&id='.$post->ID),'rgp_duplicate_'.$post->ID)).'">Дублировать в черновик</a>';
    }
    return $actions;
},10,2);
add_action('admin_post_rgp_duplicate',function(){
    $id=absint($_GET['id']??0);$source=get_post($id);
    if(!$source||!isset(rgp_cms_types()[$source->post_type])||!current_user_can('edit_post',$id)){wp_die('Недостаточно прав.',403);}check_admin_referer('rgp_duplicate_'.$id);
    if($source->post_type==='rgp_block'&&preg_match('/<form\b/i',implode('',get_post_meta($id,'_rgp_views',true)?:array()))){wp_die('Блок с формой нельзя дублировать: на странице должна оставаться одна форма.');}
    $new=wp_insert_post(wp_slash(array('post_type'=>$source->post_type,'post_status'=>'draft','post_title'=>$source->post_title.' — копия','post_content'=>wp_json_encode(rgp_shared_values($id,rgp_cms_values($id)),JSON_UNESCAPED_UNICODE),'menu_order'=>$source->menu_order+1)),true);
    if(is_wp_error($new)){wp_die(esc_html($new->get_error_message()));}
    foreach(array('_rgp_schema','_rgp_views','_rgp_groups','_rgp_native') as $key){$v=get_post_meta($id,$key,true);if($v!==''){update_post_meta($new,$key,wp_slash($v));}}update_post_meta($new,'_rgp_fresh',1);
    wp_safe_redirect(get_edit_post_link($new,'raw'));exit;
});
foreach(rgp_cms_types() as $type=>$label){
    add_filter('manage_'.$type.'_posts_columns',function($cols){return array('cb'=>$cols['cb'],'title'=>'Название','rgp_order'=>'Порядок','rgp_places'=>'Размещение','date'=>'Дата');});
    add_action('manage_'.$type.'_posts_custom_column',function($column,$id){
        if($column==='rgp_order'){echo (int)get_post_field('menu_order',$id);}
        if($column==='rgp_places'){foreach(get_post_meta($id,'_rgp_groups',true)?:array() as $key){echo esc_html(rgp_cms_groups()[$key]['label']??$key).'<br>';}}
    },10,2);
}
add_action('restrict_manage_posts',function($type){if(!isset(rgp_cms_types()[$type])){return;}$selected=is_string($_GET['rgp_group']??null)?sanitize_key($_GET['rgp_group']):'';echo '<select name="rgp_group"><option value="">Все размещения</option>';foreach(rgp_cms_groups() as $key=>$g){if($g['type']===$type){echo '<option value="'.esc_attr($key).'" '.selected($selected,$key,false).'>'.esc_html($g['label']).'</option>';}}echo '</select>';});
add_action('pre_get_posts',function($query){if(!is_admin()||!$query->is_main_query()||!isset(rgp_cms_types()[$query->get('post_type')])){return;}
    if(!$query->get('orderby')){$query->set('orderby',array('menu_order'=>'ASC','ID'=>'ASC'));}
    $g=is_string($_GET['rgp_group']??null)?sanitize_key($_GET['rgp_group']):'';if($g!==''&&isset(rgp_cms_groups()[$g])){$query->set('meta_query',array(array('key'=>'_rgp_groups','value'=>'"'.$g.'"','compare'=>'LIKE')));}
});
add_action('wp_ajax_rgp_reorder',function(){
    rgp_admin_guard('edit_pages');$group=is_string($_POST['group']??null)?sanitize_key($_POST['group']):'';$info=rgp_cms_groups()[$group]??null;
    $ids=is_string($_POST['ids']??null)?json_decode(wp_unslash($_POST['ids']),true):null;
    if(!$info||!is_array($ids)||count($ids)>1000){wp_send_json_error(array('message'=>'Неверный список.'),422);}
    foreach($ids as $id){if(!is_scalar($id)||!current_user_can('edit_post',absint($id))||!in_array($group,get_post_meta(absint($id),'_rgp_groups',true)?:array(),true)){wp_send_json_error(array('message'=>'Недостаточно прав или неверный раздел.'),403);}}
    foreach(array_values($ids) as $i=>$id){wp_update_post(array('ID'=>absint($id),'menu_order'=>$i*10));}wp_send_json_success(array('message'=>'Порядок сохранён.'));
});
