<?php

function portalUrl($p){return h($GLOBALS['mount'].'/p/'.$p['slug']);}
function portalCover($p,$primary=false){
 global $mount;
 if(empty($p['path'])){
  echo '<canvas aria-hidden="true" class="art" data-i="'.($primary?0:1+$p['id']%8).'"></canvas>';return;
 }
 $src=h($mount.$p['path']);
 echo '<img class="art" '.($primary?'fetchpriority="high"':'loading="lazy"').' src="'.$src.'" srcset="'.str_replace('.','-sm.',$src).' 640w, '.$src.' 1600w" sizes="(max-width:760px) 92vw,'.($primary?'960':'400').'px" alt="'.h($p['alt']).'">';
}
function portalTag($p){
 return '<span class="tag">'.h(TOPICS[$p['topic']]??($p['kind']==='pagina'?'Página':'Artigo')).'</span>';
}
function portalDate($p){
 $minutes=max(1,ceil(str_word_count(strip_tags($p['body']))/220));
 return '<div class="meta">'.date('d/m/Y',strtotime($p['starts'])).' <i></i> '.$minutes.' min de leitura</div>';
}
function portalCard($p,$style='card'){
 echo '<a class="'.$style.'" href="'.portalUrl($p).'">';
 portalCover($p);
 echo '<div>'.portalTag($p).'<h3>'.h($p['title']).'</h3>';
 if($style==='card')echo '<p class="sub">'.h($p['summary']).'</p>';
 echo portalDate($p).'</div></a>';
}
function portalCards($heading,$rows){
 if(!$rows)return;
 echo '<section class="section"><h2>'.h($heading).'</h2><div class="cards">';
 foreach($rows as $p)portalCard($p);
 echo '</div></section>';
}
$topics=[];$authors=[];$excluded=[];
if(seoInstalled()){
 foreach(q("SELECT slot,payload FROM @seo WHERE slot LIKE 'post:%'") as $entry){
  $data=json_decode($entry['payload'],true);
  if(!empty($data['noindex']))$excluded[substr($entry['slot'],5)]=true;
  $authors[substr($entry['slot'],5)]=json_decode($entry['payload'],true)['author']??'';
  $topics[substr($entry['slot'],5)]=json_decode($entry['payload'],true)['topic']??'';
 }
}
$posts=[];$pages=[];
foreach(q(str_replace('p.id,','p.id,p.views,',$list)) as $row){
 if(isset($options['routes'][$row['slug']])||isset($excluded[$row['id']]))continue;
 $row['topic']=$topics[$row['id']]??'';
 if($row['kind']==='pagina')$pages[]=$row;else $posts[]=$row;
}
$popular=array_filter($posts,fn($post)=>$post['views']>0&&$post['id']!=($item['id']??0));
usort($popular,fn($a,$b)=>$b['views']<=>$a['views']);
$popular=array_slice($popular,0,4);
$home=h($mount).'/';
$news=$options['newsletter']??'';
echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($seoTitle).'</title><link rel="stylesheet" href="'.$home.'assets/portal.css?v=2"><script defer src="'.$home.'assets/portal.js"></script>'.$meta.'</head><body><header><div class="wrap bar"><a class="brand" href="'.$home.'"><img src="'.$home.'assets/publi.png" alt="'.h($name).'"></a><nav><a href="'.$home.'" '.(!$item&&!$filtered?'class="active"':'').'>Início</a>';
foreach(TOPICS as $key=>$label){
 if(!in_array($key,array_column($posts,'topic'),true))continue;
 echo '<a href="'.$home.'categoria/'.$key.'" '.(($topic?:($topics[$item['id']??0]??''))===$key?'class="active"':'').'>'.$label.'</a>';
}
echo '</nav><div class="actions"><a href="'.$home.'?busca=" aria-label="Buscar"><svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="10" cy="10" r="7.5"/><path d="M16 16L22 22"/></svg></a>';
if($news)echo '<a class="btn" href="#newsletter">Newsletter ↗</a>';
echo '</div></div></header><main class="wrap">';
if($item){
 $item['topic']=$topics[$item['id']]??'';
 echo '<article class="reader"><div class="crumb"><a href="'.$home.'">Início</a> / '.h($title).'</div>'.portalTag($item).'<h1>'.h($title).'</h1><p class="sub">'.h($item['summary']).'</p><div class="between"><b>'.(empty($s['author'])?h($name):'<a href="'.$home.'autor/'.personSlug($s['author']).'">'.h($s['author']).'</a>').'</b>'.portalDate($item).'</div>';
 if(!empty($s['modified'])&&strtotime($s['modified'])>strtotime($item['starts']))echo '<p class="meta">Atualizado em '.date('d/m/Y',strtotime($s['modified'])).'</p>';
 if($showCampaigns||$item['path'])portalCover($item,true);
 echo '<div class="readgrid'.($popular&&$showCampaigns?'':' solo').'"><div class="copy">';
 if($showCampaigns)echo '<!--ad:before-->';
 articleContent($showCampaigns?campaignSlots($item['body']):$item['body'],$s);
 actionLink($item);
 if($showCampaigns)echo '<!--ad:end-->';
 echo '</div>';
 if($popular&&$showCampaigns){
  echo '<aside><h2>Mais lidos</h2>';
  foreach($popular as $p)echo '<a href="'.portalUrl($p).'">'.h($p['title']).' ↗</a>';
  echo '</aside>';
 }
 echo '</div></article>';
 $related=array_filter($posts,fn($p)=>$p['id']!=$item['id']);
 if($item['topic'])usort($related,fn($a,$b)=>($b['topic']===$item['topic'])<=>($a['topic']===$item['topic']));
 portalCards('Continue lendo',array_slice($related,0,3));
}elseif($filtered){
 if(!empty($archive['author'])){
  $person=authorInfo($archive['author']);
  echo '<section class="section"><h1>'.h($person['name']).'</h1>';
  if(isset($person['image']))echo '<img width="140" alt="'.h($person['name']).'" src="'.h($person['image']).'">';
  echo '<p>'.h($archive['description']).'</p></section>';
  portalCards('Publicações',array_filter(array_merge($posts,$pages),fn($r)=>($authors[$r['id']]??'')===$person['name']));
 }else{
 echo '<section class="section"><h1>'.h(TOPICS[$topic]??'Buscar no portal').'</h1><form action="'.$home.'">';
 if($topic)echo '<input type="hidden" name="categoria" value="'.h($topic).'">';
 echo '<input class="search" name="busca" type="search" aria-label="Buscar" placeholder="Digite um tema" value="'.h($term).'"><button class="btn">Buscar</button></form></section>';
 $found=array_filter(array_merge($posts,$pages),fn($p)=>(!$topic||$p['topic']===$topic)&&(!$term||preg_match('~'.preg_quote($term,'~').'~iu',$p['title'].' '.$p['summary'].' '.strip_tags($p['body']))));
 if(!$found)echo '<p class="empty">Nenhum conteúdo encontrado. <a href="'.$home.'">Voltar ao início</a></p>';
 portalCards('Resultados',$found);
 }
}else{
 if($posts){
  $lead=$posts[0];
  echo '<section class="hero'.(count($posts)===1?' solo':'').'"><a class="feature" href="'.portalUrl($lead).'">';
  portalCover($lead,true);
  echo '<div>'.portalTag($lead).'<h1>'.h($lead['title']).'</h1>'.portalDate($lead).'</div></a>';
  if(count($posts)>1){
   echo '<div class="side"><h2>Em destaque</h2>';
   foreach(array_slice($posts,1,3) as $p)portalCard($p,'story');
   echo '</div>';
  }
  echo '</section>';
  if($popular){
   echo '<section class="popular"><h2>Mais lidos</h2><div class="rank">';
   foreach($popular as $i=>$p)echo '<a href="'.portalUrl($p).'"><span class="num">0'.($i+1).'</span><h3>'.h($p['title']).'</h3></a>';
   echo '</div></section>';
  }
 }else echo '<section class="section"><h1>Publicações</h1><p>Novos artigos em breve.</p></section>';
 portalCards('Últimas publicações',array_slice($posts,4,3));
 foreach(q($select." AND kind='banner'") as $p){
  echo '<aside class="ad"><small>Publicidade</small>';
  picture($p);echo '<h3>'.h($p['title']).'</h3>'.restoreMedia($p['body']);actionLink($p);echo '</aside>';
 }
 portalCards('Mais artigos',array_slice($posts,7));
 portalCards('Páginas',$pages);
}
if($news)echo '<section id="newsletter" class="mail between"><div><h2>Receba a newsletter</h2><p>Acompanhe as novidades da Publi AI.</p></div><a class="btn" href="'.h($news).'">Inscrever-se ↗</a></section>';
echo '</main><footer><div class="wrap between"><b>'.h($name).'</b>';
foreach($pages as $p)echo '<a href="'.portalUrl($p).'">'.h($p['title']).'</a>';
echo '<a href="'.$home.'">Início ↑</a></div></footer></body></html>';
