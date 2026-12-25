<?php
/** TEST FIXTURE ONLY: copy alongside wp-load.php in disposable WordPress. */
require __DIR__.'/wp-load.php';
if(!defined('RGP_TESTING')||!RGP_TESTING){http_response_code(404);exit;}
wp_set_current_user(1);$checks=array();
function rgp_check($ok,$label){global $checks;$checks[$label]=(bool)$ok;if(!$ok){throw new Exception($label);}}
try{
    rgp_check((int)get_option('rgp_cms_version')===3,'structured migration complete');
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
    // v3: one list of categories everywhere.
    $map=rgp_category_map();rgp_check(count($map)===53&&isset($map[1],$map[53])&&!isset($map[54])&&count(rgp_categories())===15,'categories extracted: 53 styles in 15 groups');
    foreach(array('home'=>'plain','about'=>'ids','awards'=>'ids') as $slug=>$variant){$h=rgp_render(get_page_by_path($slug)->post_content);
        rgp_check(substr_count($h,'class="acc__n"')===53&&substr_count($h,'data-acc="g')===15,'categories rendered from the list: '.$slug);
        rgp_check(($variant==='ids')===(strpos($h,'id="styles-group-15"')!==false),'categories accessibility variant: '.$slug);}
    $reg=rgp_render(get_page_by_path('registration')->post_content);rgp_check(substr_count($reg,'<optgroup')===30&&strpos($reg,'[rgp_category')===false&&strpos($reg,'<option value="53">53. ')!==false,'registration select from the list');
    $parsed=rgp_categories_from_text("# A\n1. One\nTwo\n# B\n7. Seven\nEight");rgp_check(!is_wp_error($parsed)&&$parsed[0]['items'][1]['n']===2&&$parsed[1]['items'][1]['n']===8,'categories text: unnumbered lines continue numbering');
    rgp_check(is_wp_error(rgp_categories_from_text("# A\n1. One\n1. Two")),'categories text: duplicate number rejected');
    $re=rgp_categories_from_text("# A\n5. One\n5. Two\n# B\n9. Three",true);rgp_check(!is_wp_error($re)&&$re[1]['items'][0]['n']===3,'categories text: renumber');
    rgp_check(is_wp_error(rgp_categories_from_text("Style without group")),'categories text: group required');
    $saved=rgp_categories();$more=$saved;$more[14]['items'][]=array('n'=>54,'name'=>'Тестовый стиль');update_option('rgp_categories',$more,false);
    $h=rgp_render(get_page_by_path('awards')->post_content);rgp_check(strpos($h,'Тестовый стиль')!==false&&substr_count($h,'class="acc__n"')===54,'added style appears on pages');
    rgp_check(strpos(rgp_render(get_page_by_path('registration')->post_content),'<option value="54">54. Тестовый стиль</option>')!==false,'added style appears in the form');
    update_option('rgp_categories',$saved,false);
    // v3: winners seasons with fixed fields, automatic file description.
    $w=rgp_render(get_page_by_path('winners')->post_content);
    rgp_check(substr_count($w,'<article class="winners-season')===9&&substr_count($w,'winners-season--featured')===2,'winners: 9 seasons, 2 featured');
    rgp_check(substr_count($w,'<video ')===4&&strpos($w,'2025_nagrazhdenie_rgp_s_visshimi_mp4.mp4')!==false&&strpos($w,'poster="')!==false,'winners: videos and posters kept');
    foreach(array('2017'=>'PDF · 366 КБ · 7 стр.','2021'=>'PDF · 2375 КБ · 14 стр.','2026'=>'PDF · 393 КБ · 5 стр.') as $y=>$meta){rgp_check(strpos($w,$meta)!==false&&strpos($w,'id="season-'.$y.'"')!==false,'winners: file description '.$y);}
    rgp_check(strpos($w,'Протокол')!==false&&strpos($w,'aria-label="Скачать протокол 2017"')!==false,'winners: protocol actions');
    rgp_check(rgp_file_meta('assets/docs/2017_protokol_pdf.pdf')==='PDF · 366 КБ · 7 стр.'&&rgp_file_meta('assets/docs/contest-2027.zip')==='ZIP · 1194 КБ','file description computed from file');
    rgp_check(rgp_file_meta('https://example.org/x.pdf')==='','foreign file not measured');
    $seasons=rgp_cms_posts('rgp_season');$sg=get_post_meta($seasons[0]->ID,'_rgp_groups',true);rgp_check(rgp_native_key($seasons[0]->ID)==='season'&&get_post_meta($seasons[0]->ID,'_rgp_v2_backup',true),'seasons converted with backup');
    $new=wp_insert_post(wp_slash(array('post_type'=>'rgp_season','post_status'=>'publish','post_title'=>'2027','menu_order'=>-100,'post_content'=>wp_json_encode(array('protocol_title'=>'Протокол 2027','protocol_file'=>'assets/docs/2018_protokol_pdf.pdf','videos'=>array(array('title'=>'Видео 2027','video'=>'assets/2026_noch_pobediteley_mp4.mp4','poster'=>''))),JSON_UNESCAPED_UNICODE))));
    update_post_meta($new,'_rgp_native','season');update_post_meta($new,'_rgp_groups',$sg);
    $w=rgp_render(get_page_by_path('winners')->post_content);
    rgp_check(strpos($w,'id="season-2027"')!==false&&strpos($w,'id="season-2027"')<strpos($w,'id="season-2026"')&&strpos($w,'Протокол 2027')!==false,'new season added first');
    $part=substr($w,strpos($w,'id="season-2027"'),3000);rgp_check(strpos($part,'PDF · 1172 КБ · 8 стр.')!==false&&strpos($part,'Видео 2027')!==false,'new season: description follows chosen file');
    wp_delete_post($new,true);
    // v3: free block with the standard editor and plugin shortcodes.
    add_shortcode('rgp_test_shortcode',function(){return '<span class="from-plugin">SHORTCODE-OK</span>';});
    $hg=null;foreach(rgp_cms_groups() as $k=>$g){if($g['type']==='rgp_block'&&(string)$g['target']===(string)$home->ID){$hg=$k;break;}}
    $free=wp_insert_post(wp_slash(array('post_type'=>'rgp_block','post_status'=>'publish','post_title'=>'free','menu_order'=>99999,'post_content'=>wp_json_encode(array('heading'=>'Свободный блок','content'=>"Абзац один\n\nАбзац два [rgp_test_shortcode]"),JSON_UNESCAPED_UNICODE))));
    update_post_meta($free,'_rgp_native','free');update_post_meta($free,'_rgp_groups',array($hg));
    $h=rgp_render($home->post_content);rgp_check($hg&&strpos($h,'class="section rgp-free-block"')!==false&&strpos($h,'SHORTCODE-OK')!==false&&strpos($h,'<p>Абзац один</p>')!==false,'free block: editor content and shortcodes');
    wp_delete_post($free,true);
    // v3: page links are stored as site paths, not as files of the static prototype.
    rgp_check(rgp_cms_page_path('jury.html#experts')==='/jury/#experts'&&rgp_cms_page_path('index.html')==='/'&&rgp_cms_page_path(home_url('/about/'))==='/about/'&&rgp_cms_page_path('https://example.org/jury.html')==='https://example.org/jury.html'&&rgp_cms_clean('faq.html','url')==='/faq/','page link normalisation');
    $html_links=0;$url_fields=0;foreach(get_posts(array('post_type'=>array_keys(rgp_cms_types()),'post_status'=>'any','posts_per_page'=>-1)) as $p){$sc=rgp_cms_schema($p->ID);$vals=rgp_cms_values($p->ID);foreach($sc as $k=>$f){if(($f['type']??'')==='url'){$url_fields++;if(preg_match('~\.html(?:[#?]|$)~',(string)($vals[$k]??''))){$html_links++;}}}}
    rgp_check($url_fields>0&&$html_links===0&&(int)get_option('rgp_links_version')===1,'no stored links to .html files ('.$url_fields.' link fields)');
    // v3.2: interface captions and blocks repeated on several pages are edited once.
    $ui_copies=0;foreach(get_posts(array('post_type'=>array_keys(rgp_cms_types()),'post_status'=>'any','posts_per_page'=>-1)) as $p){$vals=rgp_cms_values($p->ID);foreach(rgp_cms_schema($p->ID) as $k=>$f){foreach(rgp_ui_defaults() as $d){if(($f['type']??'')==='text'&&trim((string)($vals[$k]??''))===$d['text']){$ui_copies++;}}}}
    rgp_check($ui_copies===0&&(int)get_option('rgp_shared_version')===1,'no per-record copies of interface captions');
    $gallery_page=get_page_by_path('gallery');$winners_page=get_page_by_path('winners');
    update_option('rgp_ui_texts',array('video_error'=>'Видео временно недоступно — общий текст'));
    $g=rgp_render($gallery_page->post_content);$w=rgp_render($winners_page->post_content);
    rgp_check(substr_count($g,'Видео временно недоступно — общий текст')===9&&substr_count($w,'Видео временно недоступно — общий текст')===4&&strpos($g.$w,'Не удалось загрузить видео')===false,'video caption changed once: 9 gallery + 4 winners videos');
    delete_option('rgp_ui_texts');
    rgp_check(substr_count(rgp_render($gallery_page->post_content),'Не удалось загрузить видео')===9&&strpos(rgp_render($gallery_page->post_content),'%%RGP_')===false,'default interface caption');
    $cookie=null;foreach(get_posts(array('post_type'=>'rgp_block','post_status'=>'publish','posts_per_page'=>-1,'orderby'=>'ID','order'=>'ASC')) as $p){if(strpos($p->post_title,'Используем файлы cookie')===0&&!rgp_shared_source($p->ID)&&rgp_shared_copies($p->ID)){$cookie=$p;break;}}
    rgp_check($cookie&&count(rgp_shared_copies($cookie->ID))>=7,'repeated cookie notice linked to one block');
    $copies=rgp_shared_copies($cookie->ID);$cv=rgp_cms_values($cookie->ID);$ck=null;foreach(rgp_cms_schema($cookie->ID) as $k=>$f){if($f['type']==='text'||$f['type']==='inline'){$ck=$k;break;}}
    $old=$cv[$ck];$cv[$ck]='Общий текст cookie для проверки';wp_update_post(wp_slash(array('ID'=>$cookie->ID,'post_content'=>wp_json_encode($cv,JSON_UNESCAPED_UNICODE))));
    $shown=0;foreach(array('about','jury','registration','winners','awards','gallery','faq','legal') as $slug){if(strpos(rgp_render(get_page_by_path($slug)->post_content),'Общий текст cookie для проверки')!==false){$shown++;}}
    rgp_check($shown===8,'one edit of a linked block shows on 8 pages');
    $first=$copies[0];rgp_shared_detach($first->ID);
    rgp_check(!get_post_meta($first->ID,'_rgp_shared_from',true)&&in_array('Общий текст cookie для проверки',rgp_cms_values($first->ID),true),'detached copy keeps current texts');
    $cv[$ck]='Второй общий текст';wp_update_post(wp_slash(array('ID'=>$cookie->ID,'post_content'=>wp_json_encode($cv,JSON_UNESCAPED_UNICODE))));
    rgp_check(strpos(rgp_cms_view($first->ID),'Второй общий текст')===false&&strpos(rgp_cms_view($copies[1]->ID),'Второй общий текст')!==false,'detached copy independent, others follow');
    $cv[$ck]=$old;wp_update_post(wp_slash(array('ID'=>$cookie->ID,'post_content'=>wp_json_encode($cv,JSON_UNESCAPED_UNICODE))));
    $fv=rgp_cms_values($first->ID);$fv[array_search('Общий текст cookie для проверки',$fv,true)]=$old;wp_update_post(wp_slash(array('ID'=>$first->ID,'post_content'=>wp_json_encode($fv,JSON_UNESCAPED_UNICODE))));
    rgp_shared_link();rgp_check((int)get_post_meta($first->ID,'_rgp_shared_from',true)===$cookie->ID,'identical block linked again');
    wp_trash_post($cookie->ID);
    rgp_check(!get_post_meta($copies[0]->ID,'_rgp_shared_from',true)&&(int)get_post_meta($copies[1]->ID,'_rgp_shared_from',true)===$copies[0]->ID&&strpos(wp_strip_all_tags(rgp_cms_view($copies[1]->ID)),mb_substr(wp_strip_all_tags($old),0,25))!==false,'removing the source block keeps the copies');
    add_filter('wp_untrash_post_status','wp_untrash_post_set_previous_status',10,3);wp_untrash_post($cookie->ID);rgp_shared_link();
    rgp_check(get_post_status($cookie->ID)==='publish'&&count(rgp_shared_copies($cookie->ID))===count($copies)&&!rgp_shared_copies($copies[0]->ID),'restored block linked again');
    // v3.3: jury biography sections; one file per document; files of the old domain.
    $bios=0;$old_fields=0;foreach(get_posts(array('post_type'=>'rgp_jury','posts_per_page'=>-1)) as $p){$sc=rgp_cms_schema($p->ID);if(($sc['bio']['type']??'')==='jury_bio'&&!empty(rgp_cms_values($p->ID)['bio']['sections'])){$bios++;}foreach($sc as $f){if(($f['type']??'')==='timeline'){$old_fields++;}}}
    rgp_check($bios===5&&$old_fields===0&&(int)get_option('rgp_v33_version')===1,'5 jury biographies as sections');
    $jury_html=rgp_render(get_page_by_path('jury')->post_content);
    rgp_check(substr_count($jury_html,'class="expert-block"')>=15&&substr_count($jury_html,'<dl class="expert-timeline">')>=6&&strpos($jury_html,'%%RGP_')===false,'jury page renders all sections');
    $jp=get_posts(array('post_type'=>'rgp_jury','posts_per_page'=>1,'orderby'=>'menu_order','order'=>'ASC'))[0];$jv=rgp_cms_values($jp->ID);$jold=$jv['bio'];
    $jv['bio']=rgp_cms_clean(array('intro'=>'','sections'=>array('a'=>array('heading'=>'Раздел из теста','rows'=>array(array('date'=>'2030','text'=>'Событие'))),'b'=>array('heading'=>'','text'=>'','rows'=>array()))),'jury_bio');
    wp_update_post(wp_slash(array('ID'=>$jp->ID,'post_content'=>wp_json_encode($jv,JSON_UNESCAPED_UNICODE))));
    $jury_html=rgp_render(get_page_by_path('jury')->post_content);
    rgp_check(count($jv['bio']['sections'])===1&&strpos($jury_html,'<h3>Раздел из теста</h3><dl class="expert-timeline"><div><dt>2030</dt>')!==false,'biography with a different number of sections');
    $jv['bio']=$jold;wp_update_post(wp_slash(array('ID'=>$jp->ID,'post_content'=>wp_json_encode($jv,JSON_UNESCAPED_UNICODE))));
    $multi=0;foreach(get_posts(array('post_type'=>'rgp_document','post_status'=>'any','posts_per_page'=>-1)) as $p){$n=0;foreach(rgp_cms_schema($p->ID) as $f){if(($f['type']??'')==='file'){$n++;}}if($n>1){$multi++;}}
    rgp_check($multi===0,'documents have one file field');
    $doc=null;foreach(get_posts(array('post_type'=>'rgp_document','posts_per_page'=>-1)) as $p){if(strpos($p->post_title,'Протокол Координационного совета')===0){$doc=$p;}}
    $dv=rgp_cms_values($doc->ID);$dold=$dv['document_file'];$dv['document_file']='assets/docs/test-new-protocol.pdf';wp_update_post(wp_slash(array('ID'=>$doc->ID,'post_content'=>wp_json_encode($dv,JSON_UNESCAPED_UNICODE))));
    $where=0;foreach(array('home','registration','awards','faq') as $slug){$h=rgp_render(get_page_by_path($slug)->post_content);if(strpos($h,'test-new-protocol.pdf')!==false&&strpos($h,basename($dold))===false){$where++;}}
    rgp_check($where===4,'changing the document file changes it on all 4 pages');
    $dv['document_file']=$dold;wp_update_post(wp_slash(array('ID'=>$doc->ID,'post_content'=>wp_json_encode($dv,JSON_UNESCAPED_UNICODE))));
    $att=get_posts(array('post_type'=>'attachment','posts_per_page'=>1,'post_status'=>'inherit'))[0];$rel=get_post_meta($att->ID,'_wp_attached_file',true);$up=wp_upload_dir(null,false);
    rgp_check(rgp_local_url('https://pivo-kon.test.artatom.ru/wp-content/uploads/'.$rel)===trailingslashit($up['baseurl']).$rel&&rgp_local_url('https://pivo-kon.test.artatom.ru/wp-content/uploads/2020/01/missing.pdf')==='https://pivo-kon.test.artatom.ru/wp-content/uploads/2020/01/missing.pdf'&&rgp_local_url('https://example.org/wp-content/uploads/'.$rel)==='https://example.org/wp-content/uploads/'.$rel,'old-domain file links point to this site when the file is here');
    rgp_check(strpos(rgp_cms_links('<a href="https://pivo-kon.test.artatom.ru/wp-content/uploads/'.$rel.'">x</a>'),trailingslashit($up['baseurl']).$rel)!==false,'old-domain links rewritten on pages');
    // v3: captcha and extension hooks.
    update_option('rgp_captcha',array('provider'=>'yandex','site_key'=>'site-test','secret'=>'secret-test'),false);
    add_action('rgp_form_fields',function($kind){echo '<span class="hooked-'.esc_attr($kind).'"></span>';});
    $h=rgp_render($home->post_content);rgp_check(substr_count($h,'data-rgp-captcha')>=1&&strpos($h,'hooked-contact')!==false,'captcha and hooked fields in forms');
    rgp_check(is_wp_error(rgp_captcha_verify(array())),'captcha token required');
    rgp_check(rgp_front_config()['captcha']['provider']==='yandex','captcha front configuration');
    delete_option('rgp_captcha');$h=rgp_render($home->post_content);rgp_check(rgp_captcha_active()['id']==='altcha'&&substr_count($h,'<altcha-widget')===1&&is_wp_error(rgp_captcha_verify(array())),'ALTCHA on by default, no keys');
    rgp_check(strpos(rgp_render(get_page_by_path('registration')->post_content),'<altcha-widget')!==false,'ALTCHA in the registration form');
    $alt=rgp_altcha();$pb=new \AltchaOrg\Altcha\Algorithm\Pbkdf2();$ch=\AltchaOrg\Altcha\Challenge::fromArray(rgp_altcha_challenge());
    $sol=$alt->solveChallenge(new \AltchaOrg\Altcha\SolveChallengeOptions(algorithm:$pb,challenge:$ch));
    $payload=base64_encode(wp_json_encode(array('challenge'=>$ch->toArray(),'solution'=>array('counter'=>$sol->counter,'derivedKey'=>$sol->derivedKey))));
    rgp_check($sol&&rgp_captcha_verify(array('altcha'=>$payload))===true,'ALTCHA solution accepted');
    rgp_check(is_wp_error(rgp_captcha_verify(array('altcha'=>$payload))),'ALTCHA solution cannot be reused');
    $ch2=rgp_altcha_challenge();$sol2=$alt->solveChallenge(new \AltchaOrg\Altcha\SolveChallengeOptions(algorithm:$pb,challenge:\AltchaOrg\Altcha\Challenge::fromArray($ch2)));$ch2['parameters']['cost']=1;
    $forged=base64_encode(wp_json_encode(array('challenge'=>$ch2,'solution'=>array('counter'=>$sol2->counter,'derivedKey'=>$sol2->derivedKey))));
    rgp_check(is_wp_error(rgp_captcha_verify(array('altcha'=>$forged))),'ALTCHA tampered challenge rejected');
    update_option('rgp_captcha',array('provider'=>''),false);rgp_check(rgp_captcha_verify(array())===true&&strpos(rgp_render($home->post_content),'data-rgp-captcha')===false,'captcha can be switched off');
    delete_option('rgp_captcha');
    echo wp_json_encode(array('success'=>true,'checks'=>$checks));
}catch(Throwable $e){http_response_code(500);echo wp_json_encode(array('success'=>false,'failed'=>$e->getMessage(),'checks'=>$checks));}
