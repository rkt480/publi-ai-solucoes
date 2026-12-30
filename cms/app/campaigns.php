<?php
const PLACES=['before'=>'Antes do texto','first'=>'Após o primeiro parágrafo','third'=>'Após o terceiro parágrafo','every'=>'A cada N parágrafos','middle'=>'No meio do texto','faq'=>'Antes das perguntas frequentes','end'=>'No final do artigo','manual'=>'Posição manual no editor'];
function campaignsReady(){
 global $c;
 return q('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',$c['DB_PREFIX'].'banners')->fetchColumn();
}
function campaignDestination($url){
 if(preg_match('/^\+?[0-9 ().-]+$/D',$url)){
  $digits=preg_replace('/\D/','',$url);
  return preg_match('/^[1-9][0-9]{9,14}$/D',$digits)?'https://wa.me/'.$digits:'';
 }
 if(preg_match('~^wa\.me/~i',$url))$url='https://'.$url;
 if(preg_match('~^https://wa\.me/([^/?#]+)(.*)$~iD',$url,$parts)&&preg_match('/^\+?[0-9 ().-]+$/D',$parts[1])){
  $phone=campaignDestination($parts[1]);
  if(!$phone)return '';
  $url=$phone.$parts[2];
 }
 return validUrl($url)?$url:'';
}
function campaignError($field,$message){
 if(($_SERVER['HTTP_X_BANNER_FORM']??'')==='1'){
  http_response_code(422);header('Content-Type: application/json');
  exit(json_encode(compact('field','message')));
 }
 fail($message,422);
}
function campaignSave(){
 $id=(int)val('campaign');
 $row=$id?q('SELECT * FROM @banners WHERE id=?',$id)->fetch():[];
 if($id&&!$row)fail('Banner inexistente.',404);
 if(val('op')==='toggle'){
  q('UPDATE @banners SET enabled=1-enabled WHERE id=?',$id);
  audit('Alteração de status do banner '.$id);go();
 }
 $ad=$row?json_decode($row['creative'],true):[];
 $place=val('place');$url=campaignDestination(val('destination'));
 if(!val('advertiser'))campaignError('advertiser','Informe o nome da campanha ou do anunciante.');
 if(!$url)campaignError('destination','Informe um link com https://, um caminho iniciado por / ou o WhatsApp com DDI e DDD. Exemplo: +55 (11) 99999-9999.');
 if(!val('alt'))campaignError('alt','Descreva a oferta do banner no texto alternativo.');
 if(!isset(PLACES[$place]))campaignError('place','Escolha uma posição para o banner.');
 if(empty($ad['desktop'])&&($_FILES['desktop']['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)campaignError('desktop','Selecione a imagem principal.');
 $start=val('starts')?:nowLocal();$end=val('ends')?:null;
 if(!strtotime($start)||($end&&strtotime($end)<=strtotime($start)))campaignError('ends','O fim deve ser depois do início.');
 $posts=val('scope')==='all'?[]:array_values(array_unique(array_filter(array_map('intval',$_POST['posts']??[]))));
 if(!$posts&&val('scope')!=='all')campaignError('scope','Selecione pelo menos um artigo.');
 $step=(int)val('step');
 if($place==='every'&&($step<1||$step>100))campaignError('step','Use intervalo de 1 a 100.');
 require_once ROOT.'/app/upload.php';
 q('START TRANSACTION');
 foreach(['desktop','mobile'] as $size){
  if($size==='mobile'&&isset($_POST['clearMobile']))unset($ad['mobile']);
  [, $src]=uploadImage($size);
  if($src)$ad[$size]=$src;
 }
 if(empty($ad['desktop']))fail('Envie a imagem principal.',422);
 $ad=array_merge($ad,compact('place','url','posts','step'),['alt'=>val('alt'),'blank'=>isset($_POST['blank'])]);
 $params=[val('advertiser'),json_encode($ad,JSON_THROW_ON_ERROR),(int)isset($_POST['enabled']),date('Y-m-d H:i:s',strtotime($start)),$end?date('Y-m-d H:i:s',strtotime($end)):null];
 if($id)$params[]=$id;
 q(($id?'UPDATE':'INSERT INTO').' @banners SET advertiser=?,creative=?,enabled=?,starts=?,ends=?'.($id?' WHERE id=?':''),...$params);
 audit($id?'Edição do banner '.$id:'Cadastro de banner');q('COMMIT');
 if(($_SERVER['HTTP_X_BANNER_FORM']??'')==='1'){
  $_SESSION['flash']='Banner salvo.';
  header('Content-Type: application/json');exit(json_encode(['saved'=>true]));
 }
 go();
}
function campaignSlots($body){
 // Only top-level paragraphs count. Nested list items, quotes and tables stay intact.
 $parts=preg_split('~(</?(?:blockquote|table|ol|ul|pre)>|<p>.*?</p>)~s',$body,-1,PREG_SPLIT_DELIM_CAPTURE);
 $out='';$index=0;$depth=0;
 foreach($parts as $part){
  if(preg_match('~^<(/?)(?:blockquote|table|ol|ul|pre)>$~D',$part,$tag)){
   $depth+=($tag[1]==='/'?-1:1);
   $out.=$part;continue;
  }
  if($depth>0){$out.=$part;continue;}
  if(preg_match('~^<p>(?:\s*)\[banner:(\d+)\]\s*</p>$~D',$part,$m)){
   $out.='<!--ad:manual:'.(int)$m[1].'-->';continue;
  }
  $out.=$part;
  if(str_starts_with($part,'<p>')&&trim(html_entity_decode(strip_tags($part)))!=='')$out.='<!--ad:p:'.(++$index).'-->';
 }
 return $out;
}
function campaignOutput($html,$post){
 global $mount;
 $groups=[];
 if(campaignsReady()){
  $now=nowLocal();
  foreach(q('SELECT id,creative FROM @banners WHERE enabled=1 AND starts<=? AND (ends IS NULL OR ends>?)',$now,$now) as $row){
   $ad=json_decode($row['creative'],true);
   if($ad['posts']&&!in_array((int)$post,$ad['posts'],true))continue;
   $groups[$ad['place']][(int)$row['id']]=$ad;
  }
 }
 $middle=(int)ceil(substr_count($html,'<!--ad:p:')/2);
 $last=null;
 $html=preg_replace_callback('~<!--ad:([a-z]+)(?::(\d+))?-->~',function($m)use($groups,$middle,$mount,&$last){
  $slot=$m[1];$i=(int)($m[2]??0);
  $pool=$groups[$slot]??[];
  if($slot==='manual')$pool=array_intersect_key($pool,[$i=>1]);
  if($slot==='p'){
   foreach(['first'=>1,'third'=>3,'middle'=>$middle] as $key=>$n)if($n===$i)$pool+=($groups[$key]??[]);
   foreach($groups['every']??[] as $id=>$a)if($i%max(1,$a['step'])===0)$pool[$id]=$a;
  }
  if(!$pool)return '';
  if(count($pool)>1)unset($pool[$last]);
  $last=$id=array_rand($pool);$a=$pool[$id];
  $mobile=empty($a['mobile'])?'':'<source media="(max-width: 680px)" srcset="'.h($mount.$a['mobile']).'">';
  return '<figure style="margin:32px 0"><figcaption style="font:11px system-ui;letter-spacing:.1em;margin-bottom:7px">PUBLICIDADE</figcaption><a data-campaign="'.$id.'" href="'.h($a['url']).'" rel="sponsored noopener" '.($a['blank']?'target="_blank"':'').'><picture>'.$mobile.'<img style="margin:0" loading="lazy" src="'.h($mount.$a['desktop']).'" alt="'.h($a['alt']).'"></picture></a></figure>';
 },$html);
 if($groups)$html=str_replace('</body>','<script src="'.h($mount).'/assets/campaigns.js" data-endpoint="'.h($mount).'/campaign-event"></script></body>',$html);
 header('Cache-Control: private, no-store');
 echo $html;
}
function campaignEvent(){
 global $base;
 if($_SERVER['REQUEST_METHOD']!=='POST'||($_SERVER['HTTP_ORIGIN']??'')!=='https://'.parse_url($base,PHP_URL_HOST))fail();
 $field=match($_POST['event']??''){'view'=>'impressions','click'=>'clicks',default=>fail()};
 $now=nowLocal();
 q("UPDATE @banners SET $field=$field+1 WHERE id=? AND enabled=1 AND starts<=? AND (ends IS NULL OR ends>?)",(int)($_POST['id']??0),$now,$now);
 http_response_code(204);exit;
}
