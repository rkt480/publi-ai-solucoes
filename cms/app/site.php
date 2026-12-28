<?php
require ROOT.'/app/campaigns.php';
if($path==='/campaign-event')campaignEvent();
if($_SERVER['REQUEST_METHOD']!=='GET'&&$_SERVER['REQUEST_METHOD']!=='HEAD')fail('Método inválido',405);
if($path==='/robots.txt'){
 header('Content-Type: text/plain');exit("User-agent: *\nDisallow: $mount/admin\nSitemap: $base/sitemap.xml");
}
$select="SELECT p.id,kind,title,slug,summary,body,cta,url,starts,path,alt FROM @posts p LEFT JOIN @media m ON p.media=m.id WHERE status='publicado'";
$list=$select." AND kind!='banner' ORDER BY starts DESC";
if($path==='/sitemap.xml'){
 header('Content-Type: application/xml');
 echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>'.h($base).'/</loc></url>';
 $mapQuery="SELECT p.slug,s.payload FROM @posts p LEFT JOIN @seo s ON s.slot=CONCAT('post:',p.id) WHERE status='publicado' AND kind!='banner'";
 if(!seoInstalled())$mapQuery="SELECT slug,NULL AS payload FROM @posts WHERE status='publicado' AND kind!='banner'";
 foreach(q($mapQuery) as $a){
 $data=json_decode($a['payload']??'{}',true);
 if(!empty($data['noindex'])||isset($options['routes'][$a['slug']])||(!empty($data['canonical'])&&absoluteUrl($data['canonical'])!==$base.'/p/'.$a['slug']))continue;
 echo '<url><loc>'.h($base.'/p/'.$a['slug']).'</loc></url>';
 }
 exit('</urlset>');
}
$api=str_starts_with($path,'/api/');
$route=$api?substr($path,4):$path;
$item=null;
if(preg_match('~^/p/([a-z0-9-]+)$~D',$route,$match)){
 if(!$api&&isset($options['routes'][$match[1]])){
  $query=$_SERVER['QUERY_STRING']??'';
  header('Location: '.$base.'/p/'.$options['routes'][$match[1]].($query?'?'.$query:''),true,301);exit;
 }
 $item=q($select." AND kind!='banner' AND slug=?",$match[1])->fetch()?:fail('Conteúdo indisponível',404);
 if(!$api&&$_SERVER['REQUEST_METHOD']==='GET')q('UPDATE @posts SET views=views+1 WHERE id=?',$item['id']);
}elseif($route!==($api?'/p':'/'))fail('Página inexistente',404);
if($item)$item['body']=restoreMedia($item['body']);
if($api){header('X-Robots-Tag: noindex');header('Content-Type: application/json');if($item)exit(json_encode($item));
 $all=q($list)->fetchAll();
 foreach($all as &$row)$row['body']=restoreMedia($row['body']);
 exit(json_encode($all));}
$file=$store.'/cache/'.hash('sha256',serialize([3,$settings,$name,$base,$path])).'.html';
$showCampaigns=($item['kind']??'')==='artigo';
if(is_file($file)&&filemtime($file)>time()-600){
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
if($item){
 echo '<article><nav><a href="'.h($mount).'/">Início</a> / '.h($title).'</nav><h1>'.h($title).'</h1><p>'.h($item['summary']).'</p>';
 picture($item);
 if($showCampaigns)echo '<!--ad:before-->';
 articleContent($showCampaigns?campaignSlots($item['body']):$item['body'],$s);
 actionLink($item);
 if($showCampaigns)echo '<!--ad:end-->';
 echo '</article>';
}else{
 foreach(q($select." AND kind='banner'") as $p){
 echo '<aside>';picture($p);echo '<h2>'.h($p['title']).'</h2>'.$p['body'];actionLink($p);echo '</aside>';
 }
 echo '<h1>Publicações</h1>';
 $rows=q($list)->fetchAll();
 if(!$rows)echo 'Ainda não há publicações.';
 foreach($rows as $p){
 echo '<a class="row" href="'.h($mount).'/p/'.h($p['slug']).'">';picture($p);
 echo '<div><small>'.date('d.m.Y',strtotime($p['starts'])).'</small><h2>'.h($p['title']).' ↗</h2>'.h($p['summary']).'</div></a>';
 }
}
echo '</main></body></html>';
$tmp=tempnam(dirname($file),'page');
$html=ob_get_clean();
file_put_contents($tmp,$html);rename($tmp,$file);
if($showCampaigns)campaignOutput($html,$item['id']);else echo $html;
