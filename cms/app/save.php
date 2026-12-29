<?php
$id=(int)val('id');
$kind=val('kind');$status=val('status');
if(!in_array($kind,['artigo','pagina','banner'])||!in_array($status,['publicado','agendado','rascunho','encerrado','inativo'])||(!$publish&&($kind!='artigo'||$status!='rascunho')))fail();
if(!val('title')||!preg_match('/^[a-z0-9-]{1,180}$/D',val('slug')))fail('Informe título e endereço curto.',422);
$url=val('url');
if($url&&!preg_match('~^(?:/(?!/)|https://[^/]+)[^\s\\\\]*$~D',$url))fail('Confira o destino.',422);
if(str_starts_with($url,$base.'/'))$url=substr($url,strlen($base)-strlen($mount));
function cleanNode($n){
 if($n instanceof DOMText)return h($n->textContent);
 $s='';
 foreach($n->childNodes as $child)$s.=cleanNode($child);
 $t=$n->nodeName;
 if($t==='a'&&validUrl($href=$n->getAttribute('href'))){
  $cta=$n->getAttribute('title')==='CTA'?' class="btn" title="CTA"':'';
  return '<a href="'.h($href).'"'.$cta.'>'.$s.'</a>';
 }
 if($t==='img'){
  $src=$n->getAttribute('src');$alt=trim($n->getAttribute('alt'));
  if(!$alt||!preg_match('~^'.preg_quote($GLOBALS['mount'],'~').'/uploads/[0-9]{4}/[0-9]{2}/[a-f0-9]{32}\.(jpg|webp)$~D',$src))fail('Insira imagens pelo botão Imagem e informe a descrição.',422);
  $src='cms-media:'.substr($src,strlen($GLOBALS['mount']));
  return '<img loading="lazy" src="'.h($src).'" alt="'.h($alt).'">';
 }
 return $t==='br'?'<br>':(in_array($t,['p','h2','h3','strong','em','ul','ol','li','blockquote','code','pre','s','table','thead','tbody','tr','td','th'])?"<$t>$s</$t>":$s);
}
$d=new DOMDocument();
$d->loadHTML('<meta charset="utf-8"><body>'.val('body'),LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
$body=cleanNode($d);
$start=val('starts')?:nowLocal();$end=val('ends')?:null;
if(!strtotime($start)||($end&&strtotime($end)<=strtotime($start)))fail('Confira as datas.',422);
if($status==='publicado'&&strtotime($start)>time())$status='agendado';
q('START TRANSACTION');
if(val('plan')){
 if(!$admin||$id||$kind!=='artigo')fail('A pauta deve ser vinculada a um novo artigo.',422);
 [$planKey,$token]=array_pad(explode(':',val('plan'),2),2,null);
 $linkedPlan=planRead($planKey,true);
 $token??=(string)($linkedPlan['choice']??'main');
 planTarget($linkedPlan,$token);
}
$p=$id?q('SELECT * FROM @posts WHERE id=? FOR UPDATE',$id)->fetch():[];
if($id&&(!$p||$p['status']==='lixeira'||(!$publish&&($p['author']!=$uid||$p['status']!='rascunho'))))fail();
$media=$p['media']??null;
if($id&&$growthReady){
 keepVersion($p,seoRead('post:'.$id));
 if(val('restore'))$media=editVersion($id,(int)val('restore'))['post']['media']??null;
}
require ROOT.'/app/upload.php';
[$newMedia]=uploadImage();
$media=$newMedia??$media;
$args=[$media,$kind,val('title'),val('slug'),val('summary'),$body,val('cta'),$url,$status,$start,$end,$id?:$uid];
q(($id?'UPDATE @posts':'INSERT INTO @posts').' SET media=?,kind=?,title=?,slug=?,summary=?,body=?,cta=?,url=?,status=?,starts=?,ends=?'.($id?' WHERE id=?':',author=?'),...$args);
$postId=$id?:q('SELECT LAST_INSERT_ID()')->fetchColumn();
if(isset($linkedPlan)){
 planAttach($linkedPlan,$token,$postId);
 seoWrite('plan:'.$planKey,$linkedPlan);
}
if(isset($_POST['seoTitle']))seoWrite('post:'.$postId,seoInput());
q('DELETE FROM @seo WHERE slot=?',draftSlot($id,val('plan')));
refreshSite();q('COMMIT');
