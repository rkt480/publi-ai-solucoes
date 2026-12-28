<?php
require ROOT.'/app/ai.php';
header('Cache-Control: private, no-store');
ini_set('session.use_strict_mode','1');
session_name('PUBLI_CMS');
session_start(['cookie_secure'=>true,'cookie_httponly'=>true,'cookie_samesite'=>'Lax']);
if(time()-($_SESSION['at']??0)>1800)$_SESSION=[];
$_SESSION['at']=time();
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
$user=q('SELECT * FROM @users WHERE id=? AND version=?',$_SESSION['id']??0,$_SESSION['v']??0)->fetch();
$uid=$user['id']??null;
$role=$user['role']??'';
$admin=$role==='Administrador';
$publish=$admin||$role==='Editor';
$write=$publish||$role==='Redator';
$first=!q('SELECT 1 FROM @users LIMIT 1')->fetchColumn();
function val($k){return trim($_POST[$k]??'');}
function go(){global $mount;header('Location: '.$mount.'/admin',true,303);exit;}
function audit($a){global $uid;q('INSERT INTO @events(actor,action) VALUES(?,?)',$uid,$a);}
function passwordNew(){
 $p=$_POST['password']??'';
 if(strlen($p)<12||strlen($p)>72)fail('Use de 12 a 72 bytes na senha.',422);
 return password_hash($p,PASSWORD_DEFAULT);
}
function form($op){
 global $csrf;
 echo '<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="'.$csrf.'"><input type="hidden" name="op" value="'.$op.'">';
}
function field($label,$k,$type='text',$value=''){
 echo '<label>'.$label.'<input type="'.$type.'" name="'.$k.'" value="'.h($value).'"></label>';
}
function submitForm($text){echo '<button>'.h($text).'</button></form>';}
$roles=['Administrador','Editor','Redator','Analista'];
if($user&&!seoInstalled()){
 if(!$admin)fail('Peça a um administrador para abrir o painel e ativar o módulo SEO.',503);
 try{q(str_replace('cms_seo','@seo',file_get_contents(ROOT.'/database/migrations/002.sql')));}
 catch(PDOException $e){fail('Importe cms/database/migrations/002.sql no phpMyAdmin com o prefixo da instalação.',503);}
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($csrf,val('csrf')))fail('Sessão expirada. Reabra o painel.');
 $op=val('op');$email=strtolower(val('email'));
 if(in_array($op,['login','setup','recover','add'])){
 if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>190)fail('Confira o e-mail.',422);
 foreach([$_SERVER['REMOTE_ADDR'],$email] as $key){
 $bucket=hash('sha256',$op.$key.floor(time()/900));
 q('INSERT INTO @limits VALUES(?,1,NOW()) ON DUPLICATE KEY UPDATE hits=hits+1',$bucket);
 if(q('SELECT hits FROM @limits WHERE bucket=?',$bucket)->fetchColumn()>10)fail('Tente novamente em 15 minutos.',429);
 }
 }
 if($op==='login'){
 $u=q('SELECT * FROM @users WHERE email=?',$email)->fetch();
 if(!$u||!password_verify($_POST['password'],$u['password']))fail('E-mail ou senha inválidos.');
 session_regenerate_id(true);$_SESSION=['id'=>$uid=$u['id'],'v'=>$u['version'],'at'=>time()];audit('Entrada');go();
 }
 if($op==='recover'){
 q('INSERT INTO @jobs(email,created) SELECT email,NOW() FROM @users WHERE email=?',$email);
 exit('Se houver cadastro, o link será enviado por e-mail.');
 }
 if($op==='reset'){
 if(!q('UPDATE @users SET password=?,version=version+1,token=NULL WHERE token=? AND expires>NOW()',passwordNew(),hash('sha256',val('token')))->rowCount())fail('Link inválido ou expirado.');
 audit('Senha recuperada');go();
 }
 if($op==='setup'&&$first&&!empty($c['SETUP_KEY'])&&hash_equals($c['SETUP_KEY'],val('key'))){
 q("INSERT INTO @users(id,email,password,role) VALUES(1,?,?,'Administrador')",$email,passwordNew());audit('Instalação');go();
 }
 if(!$user)fail();
 if($admin&&$op==='ai-config')aiConfigure();
 if($write&&$op==='ai-generate')aiGenerate();
 if($admin&&$op==='seo'){saveOptions();audit('Configuração SEO');go();}
 if($write&&$op==='inline'){
  require ROOT.'/app/upload.php';
  [$mid,$src]=uploadImage();
  if(!$mid)fail('Selecione uma imagem.',422);
  audit('Imagem no editor');header('Content-Type: application/json');exit(json_encode(['src'=>$mount.$src]));
 }
 if($op==='logout'){audit('Saída');session_destroy();go();}
 if($op==='password'&&password_verify($_POST['old'],$user['password'])){
 q('UPDATE @users SET password=?,version=version+1,token=NULL WHERE id=?',passwordNew(),$uid);
 }elseif($admin&&$op==='add'&&in_array(val('role'),$roles,true)){
 q('INSERT INTO @users(email,password,role) VALUES(?,?,?)',$email,passwordNew(),val('role'));
 }elseif($admin&&$op==='name'){
 q('UPDATE @settings SET name=?,revision=revision+1',val('name'));
 }elseif($write&&$op==='save'){
 require ROOT.'/app/save.php';
 }else fail();
 audit($op);go();
}
headPage('Painel','<script defer src="'.h($mount).'/assets/editor.js?v=3"></script>');
if(!$user){
 echo '<article><h1>'.($first?'Primeiro acesso':'Entrar').'</h1>';
 if(isset($_GET['reset'])){
 form('reset');field('','token','hidden',$_GET['reset']);field('Nova senha','password','password');submitForm('Redefinir senha');exit;
 }
 form($first?'setup':'login');
 if($first)field('Chave de instalação','key','password');
 field('E-mail','email','email');field('Senha','password','password');submitForm($first?'Criar administrador':'Entrar');
 if(!$first){echo '<details><summary>Esqueci minha senha</summary>';form('recover');field('E-mail','email','email');submitForm('Enviar link');}
 exit;
}
echo '<nav class="flex justify-between items-center">'.h($role);
form('logout');submitForm('Sair');echo '</nav>';
if($write&&(isset($_GET['edit'])||isset($_GET['new']))){
 $id=(int)($_GET['edit']??0);
 $p=$id?q('SELECT * FROM @posts WHERE id=?',$id)->fetch():[];
 if($id&&(!$p||(!$publish&&($p['author']!=$uid||$p['status']!=='rascunho'))))fail();
 echo '<h1>'.($id?'Editar':'Novo conteúdo').'</h1>';form('save');
 field('','id','hidden',$id);aiPanel();
 foreach(['kind'=>($publish?['artigo','pagina','banner']:['artigo']),'status'=>($publish?['rascunho','publicado','agendado','encerrado']:['rascunho'])] as $k=>$opts){
 echo '<select name="'.$k.'">';
 foreach($opts as $o)echo '<option '.(($p[$k]??'')===$o?'selected':'').'>'.$o.'</option>';
 echo '</select>';
 }
 foreach(['title'=>'Título','slug'=>'Endereço curto (letras minúsculas, números e hífens)','summary'=>'Resumo para busca','cta'=>'Texto do botão','url'=>'Destino do botão (/caminho ou https)','starts'=>'Início','ends'=>'Fim'] as $k=>$label)field($label,$k,in_array($k,['starts','ends'])?'datetime-local':'text',$p[$k]??'');
 field('Imagem','image','file');field('Descrição da nova imagem','alt');
 echo '<textarea name="body">'.h(restoreMedia($p['body']??'')).'</textarea>';require ROOT.'/app/fields.php';submitForm('Salvar');exit;
}
echo '<h1>Conteúdo</h1>';
if($write)echo '<a class="btn" href="?new">+ Criar conteúdo</a>';
foreach(q('SELECT id,title,status,author,views FROM @posts ORDER BY id DESC') as $p){
 if(!$publish&&$write&&$p['author']!=$uid)continue;
 echo '<div class="row"><strong>'.h($p['title']).'</strong> '.h($p['status']).' · '.$p['views'].' visualizações ';
 if($publish||($write&&$p['status']==='rascunho'))echo '<a href="?edit='.$p['id'].'">Editar ↗</a>';
 echo '</div>';
}
echo '<details><summary>Alterar senha</summary>';form('password');field('Senha atual','old','password');field('Nova senha','password','password');submitForm('Alterar');echo '</details>';
if($admin){
 aiPreferences();
 echo '<details><summary>SEO, Analytics e redirecionamentos</summary>';
 form('seo');
 field('Google Search Console · token da meta tag','verify','text',$options['verify']??'');
 field('Google Analytics 4 · ID G-…','ga','text',$options['ga']??'');
 echo '<label>Redirecionamentos 301 de artigos · um par por linha<textarea name="routes" placeholder="slug-antigo slug-novo">';
 foreach($options['routes']??[] as $from=>$to)echo h("$from $to")."\n";
 echo '</textarea></label>';
 submitForm('Salvar configurações SEO');echo '</details>';
 form('name');field('Nome do site','name','text',$name);submitForm('Atualizar');
 echo '<details><summary>Adicionar usuário</summary>';form('add');field('E-mail','email','email');field('Senha inicial','password','password');echo '<select name="role"><option>'.implode('</option><option>',$roles).'</option></select>';submitForm('Cadastrar');echo '</details><h2>Atividade recente</h2>';
 foreach(q('SELECT created,email,action FROM @events LEFT JOIN @users ON actor=@users.id ORDER BY created DESC LIMIT 30') as $e)echo '<p>'.h(implode(' · ',$e)).'</p>';
}
