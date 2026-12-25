<?php
/**
 * TEST FIXTURE ONLY: copy alongside wp-load.php in a disposable WordPress with RGP_TESTING=true.
 * Simulates a site edited in version 1 (layout editor), then runs the version 2 migration and
 * checks that the edited texts — not the original package defaults — appear in structured records
 * and on public pages. Destroys and recreates CMS records: never run on a real site.
 */
require __DIR__.'/wp-load.php';
if(!defined('RGP_TESTING')||!RGP_TESTING){http_response_code(404);exit;}
wp_set_current_user(1);$checks=array();
$check=function($name,$ok)use(&$checks){$checks[$name]=(bool)$ok;};
$pages=array();foreach(get_posts(array('post_type'=>'page','post_status'=>'any','posts_per_page'=>-1,'meta_key'=>'_rgp_managed','meta_value'=>1)) as $p){$pages[$p->post_name]=$p;}
// 1. Return to the exact version 1 state.
foreach($pages as $p){$b=get_post_meta($p->ID,'_rgp_layout_backup_v1',true);if($b){wp_update_post(wp_slash(array('ID'=>$p->ID,'post_content'=>$b)));}delete_post_meta($p->ID,'_rgp_cms_done');}
foreach(array('header','footer') as $part){$b=get_option('rgp_'.$part.'_backup_v1');if($b){update_option('rgp_'.$part,$b);}delete_option('rgp_cms_done_'.$part);}
foreach(get_posts(array('post_type'=>array_keys(rgp_cms_types()),'post_status'=>'any','posts_per_page'=>-1)) as $p){wp_delete_post($p->ID,true);}
foreach(array('rgp_cms_identity','rgp_cms_groups','rgp_cms_models','rgp_cms_version','rgp_contacts','rgp_categories') as $key){delete_option($key);}
// 2. Simulate editor changes made in version 1.
$edits=array(
    'faq'=>array('Кто может участвовать в конкурсе?','Кто может участвовать — изменено в v1?'),
    'awards'=>array('Золотой стандарт','Золотой стандарт (правка v1)'),
    'about'=>array('Конкурс призван стать ключевой площадкой','Конкурс (правка v1) призван стать ключевой площадкой'),
);
foreach($edits as $slug=>$pair){
    $content=get_post_field('post_content',$pages[$slug]->ID);$n=substr_count($content,$pair[0]);
    $check('v1 fixture edit applied: '.$slug,$n>0);
    wp_update_post(wp_slash(array('ID'=>$pages[$slug]->ID,'post_content'=>str_replace($pair[0],$pair[1],$content))));
}
$footer=get_option('rgp_footer');$check('v1 footer phone present',strpos($footer,'8-800-2017-226')!==false);
update_option('rgp_footer',str_replace(array('8-800-2017-226','tel:88002017226'),array('8 495 111-22-33','tel:84951112233'),$footer));
// 3. Upgrade.
$done=false;for($i=0;$i<100;$i++){$r=rgp_cms_migrate_step();if(is_wp_error($r)){$check('migration: '.$r->get_error_message(),false);break;}if($r===true){$done=true;break;}}
$check('migration completed',$done);
$check('v1 backups kept',(bool)get_post_meta($pages['faq']->ID,'_rgp_layout_backup_v1',true));
// 4. Edited values live in structured records, not only in markup.
$find=function($type,$needle){foreach(get_posts(array('post_type'=>$type,'post_status'=>'any','posts_per_page'=>-1)) as $p){if(strpos($p->post_title.' '.$p->post_content,$needle)!==false||strpos(wp_json_encode(rgp_cms_values($p->ID),JSON_UNESCAPED_UNICODE),$needle)!==false){return true;}}return false;};
$check('edited FAQ became FAQ record',$find('rgp_faq','изменено в v1'));
$check('edited award became award record',$find('rgp_award','правка v1'));
$check('edited about text became block field',$find('rgp_block','Конкурс (правка v1)'));
$contacts=get_option('rgp_contacts',array());$check('edited footer phone became shared contact',($contacts['phone']??'')==='8 495 111-22-33');
// 5. Public pages show the edited values and nothing of the replaced originals.
$render=function($slug){$r=wp_remote_get(home_url($slug==='home'?'/':'/'.$slug.'/'),array('timeout'=>60));return is_wp_error($r)?'':wp_remote_retrieve_body($r);};
$faq=$render('faq');$check('public FAQ shows v1 edit',strpos($faq,'изменено в v1')!==false&&strpos($faq,'Кто может участвовать в конкурсе?')===false);
$awards=$render('awards');$check('public awards shows v1 edit',strpos($awards,'Золотой стандарт (правка v1)')!==false);
$about=$render('about');$check('public about shows v1 edit',strpos($about,'Конкурс (правка v1)')!==false);
$check('public footer shows v1 phone',strpos($about,'8 495 111-22-33')!==false&&strpos($about,'tel:84951112233')!==false);
$check('categories re-extracted on upgrade',count(rgp_category_map())===53&&(int)get_option('rgp_cms_version')===3);
$check('no unresolved placeholders after upgrade',!preg_match('/\[rgp_(collection|field|menu|gallery)|%%RGP_/',$faq.$awards.$about));
$linked=get_posts(array('post_type'=>'rgp_block','post_status'=>'any','posts_per_page'=>-1,'meta_key'=>'_rgp_shared_from','fields'=>'ids'));
$check('repeated blocks linked and interface captions site-wide after upgrade',(int)get_option('rgp_shared_version')===1&&count($linked)>=20&&strpos(rgp_render(get_page_by_path('gallery')->post_content),'Не удалось загрузить видео')!==false);
$check('jury biographies and documents converted after upgrade',(int)get_option('rgp_v33_version')===1&&count(array_filter(get_posts(array('post_type'=>'rgp_jury','posts_per_page'=>-1)),function($p){return isset(rgp_cms_schema($p->ID)['bio']);}))===5);
wp_send_json(array('passed'=>!in_array(false,$checks,true),'checks'=>$checks));
