<?php
$s=$item?seoRead('post:'.$item['id']):[];
$title=$item['title']??'Publicações';
$desc=($s['description']??'')?:($item['summary']??"Publicações de $name");
$seoTitle=($s['seoTitle']??'')?:$title.' · '.$name;
$link=empty($s['canonical'])?$base.$path:absoluteUrl($s['canonical']);
$image=empty($s['socialImage'])?(!empty($item['path'])?$base.$item['path']:''):absoluteUrl($s['socialImage']);
$type=($s['schema']??'')?:($item?($item['kind']==='artigo'?'Article':'WebPage'):'CollectionPage');
$schema=['@type'=>$type,'headline'=>$title,'description'=>$desc,'url'=>$link];
if($image)$schema['image']=$image;
if($item)$schema['datePublished']=date(DATE_ATOM,strtotime($item['starts']));
if(!empty($s['author']))$schema['author']=['@type'=>'Person','name'=>$s['author']];
foreach(array_filter(array_map('trim',explode(',',$s['entities']??''))) as $entity)$schema['about'][]=['@type'=>'Thing','name'=>$entity];
$graph=[$schema];
if($item)$graph[]=['@type'=>'BreadcrumbList','itemListElement'=>[
 ['@type'=>'ListItem','position'=>1,'name'=>'Início','item'=>$base.'/'],
 ['@type'=>'ListItem','position'=>2,'name'=>$title,'item'=>$link]]];
$faq=['@type'=>'FAQPage'];
foreach($s['faq']??[] as [$question,$reply])$faq['mainEntity'][]=['@type'=>'Question','name'=>$question,'acceptedAnswer'=>['@type'=>'Answer','text'=>$reply]];
if(isset($faq['mainEntity']))$graph[]=$faq;
$meta='<link rel="canonical" href="'.h($link).'">';
foreach(['description'=>$desc,'robots'=>empty($s['noindex'])?'index,follow':'noindex,follow','google-site-verification'=>$options['verify']??'','og:title'=>($s['socialTitle']??'')?:$seoTitle,'og:description'=>($s['socialText']??'')?:$desc,'og:image'=>$image,'og:url'=>$link,'og:type'=>$item?'article':'website','twitter:card'=>$image?'summary_large_image':'summary'] as $key=>$v){
 if($v!=='')$meta.='<meta '.(str_starts_with($key,'og:')?'property':'name').'="'.$key.'" content="'.h($v).'">';
}
$meta.='<script type="application/ld+json">'.json_encode(['@context'=>'https://schema.org','@graph'=>$graph],JSON_HEX_TAG).'</script>';
if(!empty($options['ga'])){
 header("Content-Security-Policy: default-src 'self'; script-src 'self' https://www.googletagmanager.com; connect-src 'self' https://*.google-analytics.com https://*.analytics.google.com https://www.googletagmanager.com; img-src 'self' https://*.google-analytics.com; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
 $meta.='<script defer data-id="'.h($options['ga']).'" src="'.h($mount).'/assets/analytics.js"></script>';
}
headPage($seoTitle,$meta,true);
function articleContent($body,$s){
 if(!empty($s['author']))echo '<small>Por '.h($s['author']).'</small>';
 if(!empty($s['answer']))echo '<p><strong>'.h($s['answer']).'</strong></p>';
 if(!empty($s['toc'])){
  $links=[];
  $body=preg_replace_callback('~<(h[23])>(.*?)</\1>~s',function($m)use(&$links){
   $id='secao-'.(count($links)+1);
   $links[]='<li><a href="#'.$id.'">'.strip_tags($m[2]).'</a></li>';
   return '<'.$m[1].' id="'.$id.'">'.$m[2].'</'.$m[1].'>';
  },$body);
  if($links)echo '<nav><strong>Neste artigo</strong><ol>'.implode('',$links).'</ol></nav>';
 }
 echo $body;
 if(!empty($s['faq'])&&!empty($GLOBALS['showCampaigns']))echo '<!--ad:faq-->';
 if(!empty($s['faq']))echo '<h2>Perguntas frequentes</h2>';
 foreach($s['faq']??[] as [$question,$reply])echo '<details><summary>'.h($question).'</summary><p>'.h($reply).'</p></details>';
}
