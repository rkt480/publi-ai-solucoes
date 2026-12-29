<?php
function installGrowth(){
 global $c;
 $tables=q('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (?,?)',$c['DB_PREFIX'].'versions',$c['DB_PREFIX'].'performance')->fetchColumn();
 if($tables<2){
  try{
   foreach(explode(';',file_get_contents(ROOT.'/database/migrations/004.sql')) as $sql)if(trim($sql))q(str_replace('cms_','@',$sql));
  }catch(Throwable $e){return;}
 }
 if(empty(seoRead('growth')['ready'])){seoWrite('growth',['ready'=>true]);refreshSite();}
}
function keepVersion($row,$seo){
 global $uid;
 q('INSERT INTO @versions(post_id,actor,saved,content) VALUES(?,?,?,?)',$row['id'],$uid,nowLocal(),json_encode(['post'=>$row,'seo'=>$seo],JSON_THROW_ON_ERROR));
}
function editVersion($id,$version){
 $raw=q('SELECT content FROM @versions WHERE id=? AND post_id=?',$version,$id)->fetchColumn();
 if(!$raw)fail('Versão indisponível.',404);
 return json_decode($raw,true,512,JSON_THROW_ON_ERROR);
}
function draftSlot($id,$plan){
 global $uid,$admin;
 if(!$id&&$admin&&preg_match('/^[a-f0-9]{64}(?::(?:main|[0-9]{1,8}))?$/D',$plan))return "draft:$uid:plan:$plan";
 return "draft:$uid:$id";
}
function editorHistory($id,$plan=''){
 $draft=seoRead(draftSlot($id,$plan));
 if(!$draft&&$plan&&str_contains($plan,':')){
  [$legacyKey,$index]=explode(':',$plan);
  $legacy=seoRead('plan:'.$legacyKey);
  if(!isset($legacy['post'])&&(string)($legacy['choice']??'main')===$index){
   q('UPDATE IGNORE @seo SET slot=? WHERE slot=?',draftSlot($id,$plan),draftSlot($id,$legacyKey));
   $draft=seoRead(draftSlot($id,$plan));
  }
 }
 echo '<div id="draftInfo" role="status">Cópia automática privada · arquivos de capa exigem salvamento manual.</div>';
 if($draft){
  echo '<details open><summary>Cópia automática de '.h($draft['time']).'</summary><button type="button" id="resumeDraft" data-draft="'.h(json_encode($draft['fields'])).'">Recuperar no editor</button> <button type="button" id="forgetDraft">Descartar cópia</button></details>';
 }
 if(!$id||empty(seoRead('growth')['ready']))return;
 $history=q('SELECT v.id,v.saved,u.email FROM @versions v LEFT JOIN @users u ON v.actor=u.id WHERE post_id=? ORDER BY v.id DESC LIMIT 40',$id)->fetchAll();
 if(!$history)return;
 echo '<details><summary>Histórico de versões</summary><p>Abra uma cópia para revisar. O artigo só muda ao salvar.</p>';
 foreach($history as $row)echo '<p><a class="btn" href="?edit='.$id.'&version='.$row['id'].'">Revisar #'.$row['id'].'</a> '.h($row['saved'].' · '.$row['email']).'</p>';
 echo '</details>';
}
function draftAction(){
 global $uid,$publish;
 $id=(int)val('id');
 if($id){
  $post=q('SELECT author,status FROM @posts WHERE id=?',$id)->fetch();
  if(!$post||(!$publish&&($post['author']!=$uid||$post['status']!=='rascunho')))fail();
 }
 $slot=draftSlot($id,val('plan'));
 if(val('op')==='forget')q('DELETE FROM @seo WHERE slot=?',$slot);
 else{
  $data=val('fields');
  if(strlen($data)>1500000)fail('Texto muito grande para cópia automática.',413);
  $fields=json_decode($data,true);
  if(!is_array($fields))fail();
  seoWrite($slot,['fields'=>$fields,'time'=>nowLocal()]);
 }
 header('Content-Type: application/json');exit('{"saved":true}');
}
