<?php
function migrationPanel(){
 global $base,$store,$mount;
 echo '<p>Endereço atual · '.h($base).'</p><p>Simule aqui. Aplique somente na cópia de destino, depois de configurar SITE_URL e restaurar o banco. A aplicação atualiza as referências e invalida o cache.</p>';
 form('simulate');field('URL antiga do blog','oldBase','url',val('oldBase')?:$base);field('URL nova do blog','newBase','url',val('newBase'));submitForm('Simular migração');
 if(!in_array(val('op'),['simulate','migrate'],true)||$_SERVER['REQUEST_METHOD']!=='POST')return;
 $old=rtrim(val('oldBase'),'/');$new=rtrim(val('newBase'),'/');
 foreach([$old,$new] as $url)if(!preg_match('~^https://[a-z0-9.-]+(?:/[a-z0-9_-]+)*$~D',$url))fail('Use HTTPS e um caminho simples.',422);
 if(parse_url($old,PHP_URL_HOST)===parse_url($new,PHP_URL_HOST))fail('Informe dois domínios diferentes.',422);
 $source=parse_url($old,PHP_URL_PATH)??'';$target=parse_url($new,PHP_URL_PATH)??'';
 $rule="RewriteEngine On\nRewriteCond %{HTTP_HOST} ^".str_replace('.','\.',parse_url($old,PHP_URL_HOST))."$ [NC]\nRewriteRule ^".ltrim($source,'/').($source?'(?:/|$)':'')."(.*)$ ".$new."/$1 [R=301,L]";
 echo '<h2>Regra para a raiz do domínio antigo</h2><pre style="white-space:pre-wrap">'.h($rule).'</pre>';
 $apply=val('op')==='migrate';
 if($apply&&($new!==$base||!isset($_POST['confirm'])))fail();
 $replace=function($url)use($old,$new,$source,$target){
  foreach([[$old,$new],[$source,$target]] as [$from,$to]){
   if(!$from)continue;
   if($url===$from||str_starts_with($url,$from.'/')||str_starts_with($url,$from.'?')||str_starts_with($url,$from.'#')){
    $value=$to.substr($url,strlen($from));
    if($value==='')return '/';
    if(!validUrl($value))return $url;
    return $value;
   }
  }
  return $url;
 };
 $changes=[];$lock=$apply?' FOR UPDATE':'';
 if($apply)q('START TRANSACTION');
 foreach(q('SELECT id,body,url FROM @posts'.$lock) as $r){
  $body=preg_replace_callback('~href="([^"]+)"~',fn($m)=>'href="'.h($replace(html_entity_decode($m[1],ENT_QUOTES|ENT_HTML5,'UTF-8'))).'"',$r['body']);
  $url=$replace($r['url']??'');
  if($body!==$r['body']||$url!==($r['url']??''))$changes[]=['posts',$r,[$body,$url]];
 }
 foreach(q("SELECT slot,payload FROM @seo WHERE slot LIKE 'post:%' OR slot='options'".$lock) as $r){
  $data=$before=json_decode($r['payload'],true,512,JSON_THROW_ON_ERROR);
  foreach(['canonical','socialImage','newsletter'] as $k)if(!empty($data[$k]))$data[$k]=$replace($data[$k]);
  if(!empty($data['sources']))$data['sources']=implode("\n",array_map($replace,explode("\n",$data['sources'])));
  if($data!==$before)$changes[]=['seo',$r,$data];
 }
 if(campaignsReady())foreach(q('SELECT id,creative FROM @banners'.$lock) as $r){
  $ad=json_decode($r['creative'],true);
  if($ad['url']!==$replace($ad['url'])){
   $ad['url']=$replace($ad['url']);$changes[]=['banners',$r,$ad];
  }
 }
 $json=json_encode($changes,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 $digest=hash('sha256',$old.'|'.$new.'|'.$json);
 echo '<h2>'.count($changes).' registros afetados</h2>';
 foreach($changes as [$table,$r,$next])echo '<p>'.h($table.' · '.($r['id']??$r['slot'])).'</p>';
 if(!$apply){
  if($new===$base&&$changes){
   form('migrate');foreach(['oldBase'=>$old,'newBase'=>$new,'digest'=>$digest] as $k=>$v)field('',$k,'hidden',$v);
   echo '<label class="check"><input type="checkbox" name="confirm" required> Revisei o relatório e tenho backup completo</label>';submitForm('Criar cópia dos registros e aplicar');
  }
  return;
 }
 if(!hash_equals($digest,val('digest')))fail('O conteúdo mudou. Simule novamente.',409);
 $file='migration-'.bin2hex(random_bytes(12)).'.json';
 if(file_put_contents($store.'/backups/'.$file,$json,LOCK_EX)!==strlen($json))fail('Backup incompleto. Operação cancelada.',503);
 foreach($changes as [$table,$r,$next]){
  if($table==='posts')q('UPDATE @posts SET body=?,url=? WHERE id=?',$next[0],$next[1],$r['id']);
  elseif($table==='seo')seoWrite($r['slot'],$next);
  else q('UPDATE @banners SET creative=? WHERE id=?',json_encode($next,JSON_THROW_ON_ERROR),$r['id']);
 }
 refreshSite();audit('Migração de URLs');q('COMMIT');
 echo '<p>Alterações aplicadas. Backup privado em backups/'.h($file).'.</p>';
}
