<?php
if($_SERVER['REQUEST_METHOD']!=='GET'&&$_SERVER['REQUEST_METHOD']!=='HEAD')fail('Método inválido',405);
if($path==='/robots.txt'){
 header('Content-Type: text/plain');exit("User-agent: *\nDisallow: /admin\nSitemap: $base/sitemap.xml");
}
$select="SELECT p.id,kind,title,slug,summary,body,cta,url,starts,path,alt FROM @posts p LEFT JOIN @media m ON p.media=m.id WHERE status='publicado'";
$list=$select." AND kind!='banner' ORDER BY starts DESC";
if($path==='/sitemap.xml'){
 header('Content-Type: application/xml');
 echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>'.h($base).'/</loc></url>';
 foreach(q($list) as $a)echo '<url><loc>'.h($base.'/p/'.$a['slug']).'</loc></url>';
 exit('</urlset>');
}
$api=str_starts_with($path,'/api/');
$route=$api?substr($path,4):$path;
$item=null;
if(preg_match('~^/p/([a-z0-9-]+)$~D',$route,$match)){
 $item=q($select." AND kind!='banner' AND slug=?",$match[1])->fetch()?:fail('Conteúdo indisponível',404);
 if(!$api&&$_SERVER['REQUEST_METHOD']==='GET')q('UPDATE @posts SET views=views+1 WHERE id=?',$item['id']);
}elseif($route!==($api?'/p':'/'))fail('Página inexistente',404);
if($api){header('Content-Type: application/json');exit(json_encode($item?:q($list)->fetchAll()));}
$file=$store.'/cache/'.hash('sha256',serialize([$settings,$name,$base,$path])).'.html';
if(is_file($file)&&filemtime($file)>time()-600){readfile($file);exit;}
ob_start();
$title=$item['title']??'Publicações';
$desc=$item['summary']??"Publicações de $name";
$link=$base.$path;
$schema=['@context'=>'https://schema.org','@type'=>$item?($item['kind']==='artigo'?'Article':'WebPage'):'CollectionPage','headline'=>$title,'description'=>$desc,'url'=>$link];
headPage($title,'<meta name="description" content="'.h($desc).'"><link rel="canonical" href="'.h($link).'"><meta property="og:title" content="'.h($title).'"><meta property="og:url" content="'.h($link).'"><meta property="og:description" content="'.h($desc).'">'.(empty($item['path'])?'':'<meta property="og:image" content="'.h($base.$item['path']).'">').'<script type="application/ld+json">'.json_encode($schema,JSON_HEX_TAG).'</script>');
function picture($p){
 if($p['path']){
 $src=h($GLOBALS["mount"].$p['path']);$small=str_replace('.','-sm.',$src);
 echo '<img src="'.$src.'" srcset="'.$small.' 640w, '.$src.' 1600w" alt="'.h($p['alt']).'">';
 }
}
function actionLink($p){if($p['url'])echo '<a class="btn" href="'.h($p['url']).'">'.h($p['cta']?:'Saiba mais').' ↗</a>';}
if($item){
 echo '<article><nav><a href="'.h($mount).'/">Início</a> / '.h($title).'</nav><h1>'.h($title).'</h1><p>'.h($desc).'</p>';
 picture($item);echo $item['body'];actionLink($item);echo '</article>';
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
file_put_contents($tmp,ob_get_contents());rename($tmp,$file);
