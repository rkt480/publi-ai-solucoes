<?php
$id=(int)val('id');
$action=val('change');
q('START TRANSACTION');
$post=q('SELECT * FROM @posts WHERE id=? FOR UPDATE',$id)->fetch();
if(!$post||$post['status']!==val('expected'))fail('A situação mudou. Atualize a lista de conteúdos.',409);
$state=$post['status'];
$next=match($action){
 'pause'=>in_array($state,['publicado','agendado'],true)?'inativo':null,
 'trash'=>$state!=='lixeira'?'lixeira':null,
 'restore'=>$state==='lixeira'?'rascunho':null,
 'resume'=>$state==='inativo'?(strtotime($post['starts'])>time()?'agendado':'publicado'):null,
 default=>null
};
if(!$next)fail();
if($action==='resume'&&$post['ends']&&strtotime($post['ends'])<=time())fail('O período terminou. Edite a data final antes de reativar.',422);
if($growthReady)keepVersion($post,seoRead('post:'.$id));
q('UPDATE @posts SET status=? WHERE id=?',$next,$id);
audit('Conteúdo #'.$id.' · '.$next);
refreshSite();
q('COMMIT');
$_SESSION['flash']=match($next){
 'lixeira'=>'Conteúdo movido para a lixeira.',
 'rascunho'=>'Conteúdo restaurado como rascunho.',
 'inativo'=>'Conteúdo inativado. Ele está fora do ar.',
 'agendado'=>'Agendamento reativado.',
 'publicado'=>'Conteúdo publicado novamente.'
};
header('Location: '.$mount.'/admin?page=posts',true,303);exit;
