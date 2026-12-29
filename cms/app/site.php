<?php
require ROOT.'/app/campaigns.php';
$track=!empty(seoRead('growth')['ready']);
if($track&&$path==='/vitals'){require ROOT.'/app/performance.php';recordMetric();}
if($path==='/campaign-event')campaignEvent();
if($_SERVER['REQUEST_METHOD']!=='GET'&&$_SERVER['REQUEST_METHOD']!=='HEAD')fail('Método inválido',405);
if($path==='/robots.txt')robotsText();
if(preg_match('~^/([a-f0-9]{32})\.txt$~D',$path,$key)&&hash_equals($options['indexKey']??'',$key[1])){
 header('Content-Type: text/plain');exit($key[1]);
}
$select="SELECT p.id,kind,title,slug,summary,body,cta,url,starts,path,alt FROM @posts p LEFT JOIN @media m ON p.media=m.id WHERE status='publicado'";
$list=$select." AND kind!='banner' ORDER BY starts DESC";
if(in_array($path,['/sitemap.xml','/images.xml']))siteMap($path==='/images.xml');
$archive=null;
if(preg_match('~^/(autor|categoria)/~',$path))$archive=archiveRoute($path);
if(isset($_GET['categoria'])&&!is_string($_GET['categoria']))fail('Categoria inválida',400);
if($path==='/'&&isset(TOPICS[$_GET['categoria']??''])&&!isset($_GET['busca'])){
 header('Location: '.$base.'/categoria/'.$_GET['categoria'],true,301);exit;
}
$api=str_starts_with($path,'/api/');
$route=$api?substr($path,4):$path;
$item=null;
if(preg_match('~^/p/([a-z0-9-]+)$~D',$route,$match)){
 if(!$api&&isset($options['routes'][$match[1]])){
  $query=$_SERVER['QUERY_STRING']??'';
  header('Location: '.$base.'/p/'.$options['routes'][$match[1]].($query?'?'.$query:''),true,301);exit;
 }
 $item=q($select." AND kind!='banner' AND slug=?",$match[1])->fetch()?:missingPage();
 if(!$api&&$_SERVER['REQUEST_METHOD']==='GET')q('UPDATE @posts SET views=views+1 WHERE id=?',$item['id']);
}elseif(!$archive&&$route!==($api?'/p':'/'))missingPage();
if($item)$item['body']=restoreMedia($item['body']);
if($api){header('X-Robots-Tag: noindex');header('Content-Type: application/json');if($item)exit(json_encode($item));
 $all=q($list)->fetchAll();
 foreach($all as &$row)$row['body']=restoreMedia($row['body']);
 exit(json_encode($all));}
$filtered=!$item&&($archive||isset($_GET['categoria'])||isset($_GET['busca']));
$topic=$archive['topic']??($filtered?(string)($_GET['categoria']??''):'');
$term=$filtered?trim((string)($_GET['busca']??'')):'';
if(strlen($term)>240)fail('Reduza a pesquisa.',422);
if($track&&!$filtered&&$_SERVER['REQUEST_METHOD']==='GET'){
 q("INSERT INTO @performance(day,post_id,metric,bucket) VALUES(?,?,'views',0) ON DUPLICATE KEY UPDATE hits=hits+1",date('Y-m-d'),$item['id']??0);
}
if(!empty($options['ga'])){
 header("Content-Security-Policy: default-src 'self'; script-src 'self' https://www.googletagmanager.com; connect-src 'self' https://*.google-analytics.com https://*.analytics.google.com https://www.googletagmanager.com; img-src 'self' https://*.google-analytics.com https://*.googletagmanager.com; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
}
$file=$store.'/cache/'.hash('sha256',serialize([12,$track,$settings,$name,$base,$path])).'.html';
$showCampaigns=($item['kind']??'')==='artigo';
if(!$filtered&&is_file($file)&&filemtime($file)>time()-600){
 if($showCampaigns)campaignOutput(file_get_contents($file),$item['id']);else readfile($file);
 exit;
}
ob_start();
require ROOT.'/app/meta.php';
function picture($p){
 if($p['path']){
 $src=h($GLOBALS["mount"].$p['path']);$small=str_replace('.','-sm.',$src);
 echo '<img src="'.$src.'" srcset="'.$small.' 640w, '.$src.' 1600w" alt="'.h($p['alt']).'">';
 }
}
function actionLink($p){if($p['url'])echo '<a class="btn" href="'.h($p['url']).'">'.h($p['cta']?:'Saiba mais').' ↗</a>';}
require ROOT.'/app/portal.php';
if($filtered){ob_end_flush();exit;}
$tmp=tempnam(dirname($file),'page');
$html=ob_get_clean();
file_put_contents($tmp,$html);rename($tmp,$file);
if($showCampaigns)campaignOutput($html,$item['id']);else echo $html;
