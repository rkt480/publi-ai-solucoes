<?php
function robotsText(){
 global $base,$mount;
 header('Content-Type: text/plain; charset=utf-8');
 echo "User-agent: *\nDisallow: /cms/\nDisallow: /admin/\nDisallow: $mount/admin\nDisallow: $mount/compatibilidade\nDisallow: $mount/api/\n\nSitemap: $base/sitemap.xml\nSitemap: $base/images.xml\n";exit;
}
function personSlug($author){
 return substr(hash('sha256',trim($author)),0,16);
}
function authorInfo($author){
 global $base,$options;
 $key=personSlug($author);
 $profile=$options['people'][$key]??[];
 $info=['@type'=>'Person','name'=>$author,'url'=>$base.'/autor/'.$key];
 if(!empty($profile['bio']))$info['description']=$profile['bio'];
 if(!empty($profile['photo']))$info['image']=$base.$profile['photo'];
 return $info;
}
function publishedSeo(){
 global $base,$options;
 $join=seoInstalled();
 $sql="SELECT p.id,p.kind,p.title,p.slug,p.body,p.url,p.starts,p.summary,m.path,m.alt,".($join?'s.payload':'NULL AS payload')." FROM @posts p LEFT JOIN @media m ON m.id=p.media ".($join?"LEFT JOIN @seo s ON s.slot=CONCAT('post:',p.id) ":'')."WHERE p.status='publicado' AND p.kind!='banner'";
 foreach(q($sql) as $row){
  $data=json_decode($row['payload']??'{}',true)?:[];
  $loc=$base.'/p/'.$row['slug'];
  $row['indexable']=empty($data['noindex'])&&!isset($options['routes'][$row['slug']])&&(empty($data['canonical'])||absoluteUrl($data['canonical'])===$loc);
  $row['info']=$data;$row['loc']=$loc;
  $row['updated']=date(DATE_ATOM,max(strtotime($row['starts']),strtotime($data['modified']??'')?:0));
  yield $row;
 }
}
function siteMap($images){
 global $base;
 header('Content-Type: application/xml; charset=utf-8');
 echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">';
 $extra=['/'=>true];
 foreach(publishedSeo() as $row){
  if(!$row['indexable'])continue;
  $d=$row['info'];
  if(!empty($d['author']))$extra['/autor/'.personSlug($d['author'])]=true;
  if($row['kind']==='artigo'&&isset(TOPICS[$d['topic']??'']))$extra['/categoria/'.$d['topic']]=true;
  $tags='';
  if($images){
   preg_match_all('~src="cms-media:(/uploads/[^"]+)"~',$row['body'],$m);
   foreach(array_unique(array_filter([$row['path'],...$m[1]])) as $src)$tags.='<image:image><image:loc>'.h($base.$src).'</image:loc></image:image>';
   if(!$tags)continue;
  }
  echo '<url><loc>'.h($row['loc']).'</loc><lastmod>'.$row['updated'].'</lastmod>'.$tags.'</url>';
 }
 if(!$images)foreach($extra as $suffix=>$_)echo '<url><loc>'.h($base.$suffix).'</loc></url>';
 exit('</urlset>');
}
function missingPage(){
 global $path,$store;
 if(preg_match('~^/(p|autor|categoria)/[a-zA-Z0-9_-]{1,180}$~D',$path)){
  $file=$store.'/logs/404-'.date('Y-m').'.log';
  if(!is_file($file)||filesize($file)<1048576)file_put_contents($file,$path."\n",FILE_APPEND|LOCK_EX);
 }
 fail('Página não encontrada',404);
}
function archiveRoute($path){
 $info=['topic'=>'','author'=>'','title'=>'','description'=>''];
 foreach(publishedSeo() as $row){
  if(!empty($row['info']['noindex'])||isset($GLOBALS['options']['routes'][$row['slug']]))continue;
  $d=$row['info'];$topic=$d['topic']??'';
  if($row['kind']==='artigo'&&isset(TOPICS[$topic])&&$path==='/categoria/'.$topic){
   $info['topic']=$topic;$info['title']=TOPICS[$topic];$info['description']='Artigos e guias sobre '.TOPICS[$topic].'.';return $info;
  }
  if(!empty($d['author'])&&$path==='/autor/'.personSlug($d['author'])){
   $info['author']=$info['title']=$d['author'];
   $info['description']=authorInfo($info['author'])['description']??'Publicações de '.$info['author'];
   return $info;
  }
 }
 missingPage();
}
