<?php
const TOPICS=['ia'=>'Inteligência artificial','negocios'=>'Negócios','marketing'=>'Marketing','tecnologia'=>'Tecnologia'];
function seoRead($key){
 try{
  $raw=q('SELECT payload FROM @seo WHERE slot=?',$key)->fetchColumn();
  return $raw?json_decode($raw,true,512,JSON_THROW_ON_ERROR):[];
 }catch(PDOException $e){
  if($e->getCode()!=='42S02')throw $e;
  return [];
 }
}
function seoWrite($key,$data){
 q('INSERT INTO @seo(slot,payload) VALUES(?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)',$key,json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
function validUrl($url){
 if(preg_match('/[\x00-\x20\\\\]/',$url))return false;
 return preg_match('~^/(?!/)~',$url)||(str_starts_with($url,'https://')&&filter_var($url,FILTER_VALIDATE_URL));
}
function absoluteUrl($url){
 global $base,$mount;
 return str_starts_with($url,'/')?substr($base,0,strlen($base)-strlen($mount)).$url:$url;
}
function seoInput(){
 $data=['modified'=>nowLocal()];
 foreach(['topic','seoTitle','description','focus','secondary','canonical','socialTitle','socialText','socialImage','entities','answer','sources','schema','author'] as $key)$data[$key]=val($key);
 foreach(['canonical','socialImage'] as $key)if($data[$key]&&!validUrl($data[$key]))fail('Use um endereço HTTPS ou um caminho iniciado por barra.',422);
 if(!in_array($data['schema'],['','Article','BlogPosting','WebPage','NewsArticle'],true))fail();
 foreach(explode("\n",$data['sources']) as $source)if(trim($source)&&!validUrl(trim($source)))fail('Use uma URL HTTPS por linha nas fontes.',422);
 $data['noindex']=isset($_POST['noindex']);
 $data['toc']=isset($_POST['toc']);
 foreach($_POST['question']??[] as $i=>$question){
  $answer=trim($_POST['reply'][$i]??'');
  if(trim($question)===''&&$answer==='')continue;
  if(trim($question)===''||$answer==='')fail('Complete a pergunta e a resposta.',422);
  $data['faq'][]=[trim($question),$answer];
 }
 return $data;
}
function saveOptions(){
 global $options;
 $bing=val('bing');
 if($bing&&!preg_match('/^[a-zA-Z0-9_-]+$/D',$bing))fail('Confira a verificação Bing.',422);
 $newsletter=val('newsletter');
 if($newsletter&&!validUrl($newsletter))fail('Confira o link da newsletter.',422);
 $ga=strtoupper(val('ga'));$verify=val('verify');$routes=[];
 if($ga!==''&&!preg_match('/^(?:G|GTM)-[A-Z0-9]+$/D',$ga))fail('Informe somente o ID G- do GA4 ou GTM- do Google Tag Manager.',422);
 if($verify&&!preg_match('/^[\w-]+$/D',$verify))fail('Informe apenas o token do Search Console.',422);
 foreach(explode("\n",val('routes')) as $line){
  if(!trim($line))continue;
  if(!preg_match('/^([a-z0-9-]+)\s+([a-z0-9-]+)$/D',trim($line),$m))fail('Use dois slugs por linha.',422);
  $routes[$m[1]]=$m[2];
 }
 foreach($routes as $from=>$to){
  if(isset($routes[$to])||!q("SELECT id FROM @posts WHERE slug=? AND status='publicado' AND kind!='banner'",$to)->fetchColumn())fail('Confira o destino publicado e evite cadeias de redirecionamento.',422);
 }
 q('START TRANSACTION');
 seoWrite('options',array_merge($options,compact('ga','verify','routes','newsletter','bing')));refreshSite();q('COMMIT');
}
$options=seoRead('options');

function seoInstalled(){
 global $c;
 return (bool)q('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',$c['DB_PREFIX'].'seo')->fetchColumn();
}
function restoreMedia($html){
 global $mount;
 return str_replace('<img loading="lazy" src="cms-media:/uploads/', '<img loading="lazy" src="'.h($mount).'/uploads/', $html);
}

require_once ROOT.'/app/discovery.php';
