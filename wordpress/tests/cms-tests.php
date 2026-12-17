<?php
/** TEST FIXTURE ONLY: copy alongside wp-load.php in disposable WordPress. */
require __DIR__.'/wp-load.php';
if(!defined('RGP_TESTING')||!RGP_TESTING){http_response_code(404);exit;}
wp_set_current_user(1);$checks=array();
function rgp_check($ok,$label){global $checks;$checks[$label]=(bool)$ok;if(!$ok){throw new Exception($label);}}
try{
    rgp_check((int)get_option('rgp_cms_version')===2,'structured migration complete');
    foreach(array('rgp_jury'=>5,'rgp_award'=>4,'rgp_presentation'=>3,'rgp_video'=>9,'rgp_article'=>4,'rgp_faq'=>6,'rgp_season'=>9,'rgp_slide'=>3) as $type=>$n){rgp_check((int)wp_count_posts($type)->publish===$n,$type.' imported');}
    foreach(array('home','about','jury','registration','winners','awards','gallery','faq','legal','policy') as $slug){
        $p=get_page_by_path($slug);$html=rgp_render($p->post_content);
        rgp_check(get_post_meta($p->ID,'_rgp_layout_backup_v1',true)!=='','backup '.$slug);
        rgp_check(strpos($html,'[rgp_')===false&&strpos($html,'%%RGP_')===false,'no unresolved placeholders '.$slug);
    }
    $home=get_page_by_path('home');$html=rgp_render($home->post_content);
    foreach(array('hero','commission','fee','dates','gallery','contacts','regForm') as $anchor){rgp_check(strpos($html,'id="'.$anchor.'"')!==false,'preserve homepage '.$anchor);}
    rgp_check(substr_count(preg_replace('~<!--.*?-->~s','',$html),'class="person reveal"')===5,'all five homepage jury cards');
    rgp_check(strpos($html,'http://assets/')===false,'relative media paths preserved');
    rgp_check(!preg_match('~href=["\'][^"\']*\.html(?:[?#"\'])~',$html),'canonical links in public HTML');
    $count=count(get_posts(array('post_type'=>array_keys(rgp_cms_types()),'post_status'=>'any','posts_per_page'=>-1)));
    rgp_check(rgp_cms_migrate_step()===true,'migration repeat success');
    rgp_check($count===count(get_posts(array('post_type'=>array_keys(rgp_cms_types()),'post_status'=>'any','posts_per_page'=>-1))),'migration no duplicate records');
    $award=rgp_cms_posts('rgp_award')[0];$original_title=$award->post_title;
    wp_update_post(array('ID'=>$award->ID,'post_title'=>'Проверка общей награды'));
    foreach(array('home','about','awards') as $slug){rgp_check(strpos(rgp_render(get_page_by_path($slug)->post_content),'Проверка общей награды')!==false,'shared award update '.$slug);}
    wp_update_post(array('ID'=>$award->ID,'post_status'=>'draft'));rgp_check(strpos(rgp_render($home->post_content),'Проверка общей награды')===false,'draft hidden');
    $_GET['rgp_preview_record']=$award->ID;$_GET['rgp_preview_nonce']=wp_create_nonce('rgp_preview_'.$award->ID);
    rgp_check(strpos(rgp_render($home->post_content),'Проверка общей награды')!==false,'authorized draft preview');
    wp_set_current_user(0);rgp_check(strpos(rgp_render($home->post_content),'Проверка общей награды')===false,'anonymous preview denied');
    unset($_GET['rgp_preview_record'],$_GET['rgp_preview_nonce']);wp_set_current_user(1);
    wp_update_post(array('ID'=>$award->ID,'post_title'=>$original_title,'post_status'=>'publish'));
    $original_values=rgp_cms_values($award->ID);$changed=$original_values;$first=array_key_first($changed);$changed[$first]='assets/img/award-gold-standard.png';
    $revision=wp_save_post_revision($award->ID);wp_update_post(wp_slash(array('ID'=>$award->ID,'post_content'=>wp_json_encode($changed,JSON_UNESCAPED_UNICODE))));
    $revisions=wp_get_post_revisions($award->ID);$restore=0;foreach($revisions as $r){if(json_decode($r->post_content,true)===$original_values){$restore=$r->ID;break;}}
    rgp_check($restore>0,'structured field revision exists');wp_restore_post_revision($restore);
    rgp_check(rgp_cms_values($award->ID)===$original_values,'structured field revision restored');
    $contacts=get_option('rgp_contacts',array());update_option('rgp_contacts',array('phone'=>'8 999 123-45-67','email'=>'public@example.org')+$contacts);
    $html=rgp_render($home->post_content);rgp_check(strpos($html,'tel:89991234567')!==false&&strpos($html,'data-copy="8 999 123-45-67"')!==false,'central phone/copy synchronized');
    rgp_check(strpos($html,'mailto:public@example.org')!==false,'central public email');update_option('rgp_contacts',$contacts);
    $locations=get_theme_mod('nav_menu_locations');rgp_check(!empty($locations['primary'])&&!empty($locations['footer_info'])&&!empty($locations['footer_nav']),'three native WordPress menus');
    rgp_check(rgp_cms_clean('javascript:alert(1)','url')==='','reject executable URL');
    rgp_check(strpos(rgp_cms_clean('<p onclick="alert(1)">Text<script>alert(1)</script></p>','rich'),'onclick')===false,'strip rich-text event handlers');
    rgp_check(rgp_cms_clean(array('bad'),'text')==='','reject scalar array');
    rgp_check(isset(rgp_cms_models('rgp_jury')[array_key_first(rgp_cms_models('rgp_jury'))]['views']),'new record models available');
    // Outdated default texts on installed sites are replaced once; edited texts stay.
    $fixId=wp_insert_post(wp_slash(array('post_type'=>'rgp_block','post_status'=>'draft','post_title'=>'text-fix fixture','post_content'=>wp_json_encode(array('a'=>'Заявка принята почтовым сервисом','b'=>'Заявка принята почтовым сервисом — моя правка','c'=>array('Заявки передаются на сервер сайта и направляются в оргкомитет по электронной почте. Вложения удаляются из временного каталога после попытки отправки. Заявки не сохраняются в базе сайта. Согласия и основания обработки необходимо проверить перед публичным запуском.')),JSON_UNESCAPED_UNICODE))));
    update_post_meta($fixId,'_rgp_views',array('x'=>'<p class="eyebrow">Заявка принята почтовым сервисом</p>'));
    delete_option('rgp_text_fixes');rgp_apply_text_fixes();$fv=rgp_cms_values($fixId);
    rgp_check($fv['a']==='Заявка принята'&&strpos($fv['c'][0],'сохраняются в закрытом разделе')!==false&&get_post_meta($fixId,'_rgp_views',true)['x']==='<p class="eyebrow">Заявка принята</p>','outdated default texts replaced');
    rgp_check($fv['b']==='Заявка принята — моя правка'||$fv['b']==='Заявка принята почтовым сервисом — моя правка','text fix keeps surrounding editor text');
    rgp_check((int)get_option('rgp_text_fixes')===RGP_TEXT_FIXES_VERSION,'text fixes run once');
    wp_delete_post($fixId,true);
    echo wp_json_encode(array('success'=>true,'checks'=>$checks));
}catch(Throwable $e){http_response_code(500);echo wp_json_encode(array('success'=>false,'failed'=>$e->getMessage(),'checks'=>$checks));}
