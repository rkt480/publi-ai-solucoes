<?php
function termsOf($text){
 $plain=html_entity_decode(strip_tags(str_replace('<',' <',$text)),ENT_QUOTES|ENT_HTML5,'UTF-8');
 $plain=strtolower(function_exists('iconv')?(iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$plain)?:$plain):$plain);
 return preg_split('/[^a-z0-9]+/',$plain,-1,PREG_SPLIT_NO_EMPTY);
}
function fingerprints($text){
 $tokens=termsOf($text);$hash=[];
 for($i=0,$n=count($tokens)-5;$i<$n;$i++){
  $hash[hash('xxh64',implode(' ',array_slice($tokens,$i,6)))]=1;
 }
 return $hash;
}
function keywordSet($text){
 return array_diff(array_unique(termsOf($text)),explode(' ','o de a os as e em para como que no na nos nas um uma do dos das da ao por ou com seu sua se mais sobre'));
}
function relatedScore($a,$b){
 return count(array_intersect($a,$b))/max(1,count(array_unique(array_merge($a,$b))));
}
function editorialRows(){
 $items=[];$destinations=[];$duplicates=[];
 foreach(publishedSeo() as $r){
  $id=$r['id'];$s=$r['info'];
  $r['key']=implode(' ',termsOf($s['focus']??''));
  $r['terms']=keywordSet($r['title'].' '.$r['key'].' '.($s['secondary']??''));
  preg_match_all('~href="([^"]+)"~',$r['body'],$m);
  $r['links']=array_map(fn($url)=>explode('?',explode('#',absoluteUrl($url))[0])[0],$m[1]);
  foreach($r['links'] as $url)if($url!==$r['loc'])$destinations[$url]=true;
  $notes=[];
  $desc=($s['description']??'')?:$r['summary'];
  foreach(['título'=>($s['seoTitle']??'')?:$r['title'],'descrição'=>$desc] as $kind=>$text){
   if(!$text)$notes[]='Falta '.$kind;
   else $duplicates[$kind][implode(' ',termsOf($text))][]=$id;
  }
  if(!$r['indexable'])$notes[]='Fora do sitemap';
  if(!$r['key'])$notes[]='Defina o termo principal';
  if(empty($s['author']))$notes[]='Revisar autoria institucional';
  if(empty($s['sources']))$notes[]='Conferir fontes';
  if(!str_contains($r['body'],'<h2>'))$notes[]='Avaliar divisões H2';
  if(preg_match('~<h3>~',explode('<h2>',$r['body'])[0]))$notes[]='H3 antes do primeiro H2';
  if(strtotime($r['updated'])<strtotime('-180 days'))$notes[]='Revisar atualização';
  $cover=ROOT.'/../blog'.($r['path']??'');
  $dim=$r['path']&&is_file($cover)?getimagesize($cover):false;
  if($dim&&empty($r['alt']))$notes[]='Descreva a capa';
  if(!$dim||$dim[0]<1200||$dim[0]*$dim[1]<300000)$notes[]='Discover: revisar capa de alta resolução';
  if($dim&&filesize($cover)>512000)$notes[]='Capa acima de 500 KB';
  if($dim&&abs($dim[0]/max(1,$dim[1])-16/9)>.2)$notes[]='Revisar recorte 16:9';
  $r['notes']=$notes;$items[$id]=$r;
 }
 foreach($duplicates as $label=>$groups)foreach($groups as $ids)if(count($ids)>1)foreach($ids as $id)$items[$id]['notes'][]=ucfirst($label).' repetido';
 foreach($items as $id=>$r)if(empty($destinations[$r['loc']]))$items[$id]['notes'][]='Sem links recebidos no corpo de outros textos';
 return $items;
}
function compareEditorial($rows){
 $pairs=[];$counts=[];$lookup=[];
 foreach($rows as $id=>$row){
  $hashes=fingerprints($row['body']);$counts[$id]=count($hashes);$matches=[];
  foreach($hashes as $hash=>$_){
   foreach($lookup[$hash]??[] as $other)$matches[$other]=($matches[$other]??0)+1;
   $lookup[$hash][]=$id;
  }
  foreach($rows as $other=>$candidate){
   if($id<=$other)continue;
   $percent=round(100*($matches[$other]??0)/max(1,min($counts[$id],$counts[$other])));
   $same=$row['key']!==''&&$row['key']===$candidate['key'];
   $near=count($row['terms'])>=3&&relatedScore($row['terms'],$candidate['terms'])>=.65;
   $warn=[];
   if($percent>=25)$warn[]=$percent.'% de sobreposição';
   if($same||$near)$warn[]=$same?'Mesmo termo principal':'Possível disputa por intenção';
   if($warn)$pairs[]=[$id,$other,implode(' · ',$warn)];
  }
 }
 return $pairs;
}
function editorReview(){
 $text=val('text');$title=val('heading');$focus=val('focus');
 $hashes=fingerprints($text);$topics=keywordSet($title.' '.$focus);
 $tips=[];$links=[];
 foreach(publishedSeo() as $row){
  if($row['id']==(int)val('id')||!$row['indexable'])continue;
  $other=$row['info']['focus']??'';
  $candidate=['status'=>'publicado','focusTerms'=>planTerms($other),'headline'=>planTerms($row['title']),'context'=>planTerms($row['title'].' '.$row['summary'])];
  $risk=planRisk($focus,$title,'',[$row['id']=>$candidate]);
  if($risk)$tips[]='Canibalização · '.($risk[0][0]===2?'risco alto':'revisar intenção').' em “'.$row['title'].'”. '.$risk[0][2];
  $set=fingerprints($row['body']);
  $percent=round(100*count(array_intersect_key($hashes,$set))/max(1,min(count($hashes),count($set))));
  if($percent>=25)$tips[]=$percent.'% de sobreposição com '.$row['title'];
  $score=relatedScore($topics,keywordSet($row['title'].' '.$other));
  if($other&&stripos($text,$other)!==false)$score+=1;
  if($score>0&&!str_contains($text,'/p/'.$row['slug']))$links[]=['score'=>$score,'title'=>$row['title'],'url'=>parse_url($row['loc'],PHP_URL_PATH)];
 }
 usort($links,fn($a,$b)=>$b['score']<=>$a['score']);
 header('Content-Type: application/json');exit(json_encode(['tips'=>$tips,'links'=>array_slice($links,0,5)]));
}
