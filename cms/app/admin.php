<?php
require ROOT.'/app/ai.php';
require ROOT.'/app/planning.php';
require ROOT.'/app/guide-ai.php';
require ROOT.'/app/versions.php';
require ROOT.'/app/analysis.php';
require ROOT.'/app/campaigns.php';
header('Cache-Control: private, no-store');
ini_set('session.use_strict_mode','1');
session_name('PUBLI_CMS');
session_start(['cookie_secure'=>true,'cookie_httponly'=>true,'cookie_samesite'=>'Lax']);
require ROOT.'/app/remember.php';
$user=browserUser();
$_SESSION['at']=time();
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
$uid=$user['id']??null;
$role=$user['role']??'';
$admin=$role==='Administrador';
$publish=$admin||$role==='Editor';
$write=$publish||$role==='Redator';
$first=!q('SELECT 1 FROM @users LIMIT 1')->fetchColumn();
function val($k){return trim($_POST[$k]??'');}
function go(){
 global $mount,$op;
 $dest=['person'=>'central','discovery'=>'central','report'=>'central','campaign'=>'banners','toggle'=>'banners','ai-config'=>'ai','name'=>'settings','add'=>'users','seo'=>'seo','save'=>'posts'];
 $url=$mount.'/admin';
 if(isset($dest[$op])){
  if($op!=='report')$_SESSION['flash']=match($op){'save'=>'Conteúdo salvo.','add'=>'Usuário cadastrado.',default=>'Configurações salvas.'};
  $url.='?page='.$dest[$op];
 }
 header('Location: '.$url,true,303);exit;
}
function audit($a){global $uid;q('INSERT INTO @events(actor,action) VALUES(?,?)',$uid,$a);}
function passwordNew(){
 $p=$_POST['password']??'';
 if(strlen($p)<12||strlen($p)>72)fail('Use de 12 a 72 bytes na senha.',422);
 return password_hash($p,PASSWORD_DEFAULT);
}
function form($op){
 global $csrf;
 echo '<form '.($op==='save'?'id="writing"':'').' method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="'.$csrf.'"><input type="hidden" name="op" value="'.$op.'">';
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
if($admin&&empty(seoRead('growth')['ready']))installGrowth();
$growthReady=!empty(seoRead('growth')['ready']);
if($growthReady&&$admin&&($_GET['page']??'')==='growth'&&isset($_GET['download']))require ROOT.'/app/export.php';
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
 session_regenerate_id(true);$_SESSION=['id'=>$uid=$u['id'],'v'=>$u['version'],'at'=>time()];forgetBrowser();
 if(isset($_POST['remember'])&&seoInstalled())rememberBrowser($u);
 audit('Entrada');go();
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
 if($admin&&in_array($op,['dfs-profile','dfs-run'],true)){require ROOT.'/app/keywords.php';radarPost();}
 if($admin&&$op==='content-state')require ROOT.'/app/content-state.php';
 if($op==='guide')require ROOT.'/app/guide.php';
 if($write&&in_array($op,['draft','forget'],true))draftAction();
 if($write&&$op==='review')editorReview();
 if($admin&&$op==='planning'){require ROOT.'/app/keywords.php';planPost();}
 if($admin&&in_array($op,['person','discovery'],true)){
  require ROOT.'/app/central.php';centralSave();
 }
 if($admin&&$op==='report'){
  require ROOT.'/app/search-api.php';
  $_SESSION['report']=googleReport(val('slug'));go();
 }
 if($admin&&in_array($op,['simulate','migrate'],true)&&($_GET['page']??'')==='migration'){
  // Render the administrator's preview below after CSRF validation.
 }else{

 if($admin&&$op==='ai-config')aiConfigure();
 if($write&&$op==='ai-cover')aiGenerate(true);
 if($write&&$op==='ai-generate')aiGenerate();
 if($admin&&$op==='seo'){saveOptions();audit('Configuração SEO');go();}
 if($write&&$op==='inline'){
  require ROOT.'/app/upload.php';
  [$mid,$src]=uploadImage();
  if(!$mid)fail('Selecione uma imagem.',422);
  audit('Imagem no editor');header('Content-Type: application/json');exit(json_encode(['src'=>$mount.$src]));
 }
 if($publish&&in_array($op,['toggle','campaign'],true))campaignSave();
 if($op==='logout'){audit('Saída');forgetBrowser();session_destroy();go();}
 if($op==='password'&&password_verify($_POST['old'],$user['password'])){
 q('UPDATE @users SET password=?,version=version+1,token=NULL WHERE id=?',passwordNew(),$uid);
 forgetBrowser();
 }elseif($admin&&$op==='add'&&in_array(val('role'),$roles,true)){
 q('INSERT INTO @users(email,password,role) VALUES(?,?,?)',$email,passwordNew(),val('role'));
 }elseif($admin&&$op==='name'){
 q('UPDATE @settings SET name=?,revision=revision+1',val('name'));
 }elseif($write&&$op==='save'){
 require ROOT.'/app/save.php';
 }else fail();
 audit($op);go();
 }
}
echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Painel · '.h($name).'</title><link rel="stylesheet" href="'.h($mount).'/assets/site.css?v=3"><link rel="stylesheet" href="'.h($mount).'/assets/panel.css?v=8"><script defer src="'.h($mount).'/assets/panel.js?v=9"></script>';
if(isset($_GET['new'])||isset($_GET['edit']))echo '<script defer src="'.h($mount).'/assets/editor.js?v=7"></script>';
echo '</head><body>';
if(!$user){
 echo '<article class="login"><div class="brand">Publi <span>AI</span></div><small>Gestão de conteúdo</small><h1>'.($first?'Primeiro acesso':'Entrar').'</h1>';
 if(isset($_GET['reset'])){
 form('reset');field('','token','hidden',$_GET['reset']);field('Nova senha','password','password');submitForm('Redefinir senha');exit;
 }
 form($first?'setup':'login');
 if($first)field('Chave de instalação','key','password');
 field('E-mail','email','email');field('Senha','password','password');
 if(!$first)echo '<label class="check"><input type="checkbox" name="remember" checked> Manter acesso por 30 dias neste navegador</label>';
 submitForm($first?'Criar administrador':'Entrar');
 if(!$first){echo '<details><summary>Esqueci minha senha</summary>';form('recover');field('E-mail','email','email');submitForm('Enviar link');}
 exit;
}
require ROOT.'/app/sidebar.php';
if($admin&&$page==='keywords'){require ROOT.'/app/keywords.php';require ROOT.'/app/radar.php';}
$greeting=(int)date('G')<12?'Bom dia':((int)date('G')<18?'Boa tarde':'Boa noite');
$smart=guideEnabled(seoRead('openai'));
echo '<div id="guide" data-smart="'.(int)$smart.'" data-profile="'.h($role).'" style="--guide-bottom:'.($writing?'98px':'22px').'" data-greeting="'.h($greeting).'" data-admin="'.(int)$admin.'" data-screen="'.h($page).'" data-user="'.(int)$uid.'" data-base="'.h($mount).'"></div><script defer src="'.h($mount).'/assets/guide.js?v=2"></script>';
if($admin&&!$growthReady)echo '<p role="alert">Para ativar versões e métricas, importe cms/database/migrations/004.sql com o prefixo do banco. O restante do painel segue disponível.</p>';
if($page==='growth'&&!$growthReady)exit;
if(in_array($page,['growth','quality'],true))require ROOT.'/app/growth.php';
if($admin&&$page==='central'){require ROOT.'/app/central.php';centralPanel();}
if($admin&&$page==='migration'){require ROOT.'/app/migration.php';migrationPanel();}
if($publish&&$page==='banners')require ROOT.'/app/banner-panel.php';
if($write&&(isset($_GET['edit'])||isset($_GET['new']))){
 $id=(int)($_GET['edit']??0);
 $p=$id?q('SELECT * FROM @posts WHERE id=?',$id)->fetch():[];
 if($id&&(!$p||$p['status']==='lixeira'||(!$publish&&($p['author']!=$uid||$p['status']!=='rascunho'))))fail();
 $revision=null;
 if($growthReady&&$id&&isset($_GET['version'])){
  $revision=editVersion($id,(int)$_GET['version']);
  $p=array_replace($p,array_intersect_key($revision['post'],array_flip(['title','slug','body','url','summary','cta','media'])));
  echo '<p class="success">Versão anterior em revisão. Ao salvar, o estado e as datas escolhidos abaixo serão usados.</p>';
 }
 $editorPlan=null;
 if(!$id&&$admin&&is_string($_GET['plan']??null)){
  require_once ROOT.'/app/keywords.php';
  $editorPlan=planRead($_GET['plan']);
  $token=$_GET['idea']??(string)($editorPlan['choice']??'main');
  if(!is_string($token))fail();
  $editorPlan['originalChoice']=$editorPlan['choice']??'main';
  $editorPlan['choice']=planTarget($editorPlan,$token);
  $planRef=$_GET['plan'].':'.$token;
  $p['title']=$editorPlan['ideas'][$editorPlan['choice']??-1]['title']??$editorPlan['item']['word'];
  echo '<p><a href="?page=keywords&bank=1#plan-'.h($_GET['plan']).'">← Banco de pautas</a></p>';
 }
 form('save');
 if($editorPlan)field('','plan','hidden',$planRef);
 editorHistory($id,$planRef??'');
 if($revision)field('','restore','hidden',(int)$_GET['version']);
 field('','id','hidden',$id);aiPanel($editorPlan?planBrief($editorPlan):'');echo '<h2>Publicação</h2><div class="pair">';
 foreach(['kind'=>($publish?['artigo','pagina','banner']:['artigo']),'status'=>($publish?['rascunho','publicado','agendado','encerrado','inativo']:['rascunho'])] as $k=>$opts){
 echo '<label>'.($k==='kind'?'Tipo':'Situação').'<select name="'.$k.'">';
 foreach($opts as $o)echo '<option '.(($p[$k]??'')===$o?'selected':'').'>'.$o.'</option>';
 echo '</select></label>';
 }
 echo '</div>';
 foreach(['title'=>'Título','slug'=>'Endereço curto (letras minúsculas, números e hífens)','summary'=>'Resumo para busca'] as $k=>$label)field($label,$k,'text',$p[$k]??'');
 echo '<h2>Texto</h2>';
 if(campaignsReady()){
  echo '<label>Inserir banner manual no cursor<select id="manualBanner"><option value="">Escolher banner…</option>';
  foreach(q('SELECT id,advertiser,creative FROM @banners ORDER BY advertiser') as $banner){
   $cfg=json_decode($banner['creative'],true);
   if($cfg['place']==='manual'&&(!$cfg['posts']||in_array($id,$cfg['posts'])))echo '<option value="'.$banner['id'].'">'.h($banner['advertiser']).' #'.$banner['id'].'</option>';
  }
  echo '</select></label>';
 }
 echo '<textarea name="body">'.h(restoreMedia($p['body']??'')).'</textarea>';
 echo '<h2>Imagem de capa</h2>';
 $aiCover=seoRead('openai');
 if(!empty($aiCover['box'])&&($admin||!empty($aiCover['team']))){
  echo '<button type="button" id="generateCover">Gerar capa pelo título</button>
  <p>1600 × 900 px · Cada geração usa a API de imagens e pode gerar cobrança. Revise a descrição antes de salvar.</p>
  <section id="coverReview"><p role="status"></p><canvas width="1600" height="900" hidden style="width:100%;height:auto;border-radius:12px"></canvas>
  <button type="button" hidden id="useCover">Usar esta capa</button>
  <button type="button" hidden id="dropCover">Descartar imagem</button></section>';
 }
 echo '<div class="pair">';
 field('Imagem','image','file');field('Descrição da nova imagem','alt');
 echo '</div><details '.($id?'open':'').'><summary>Botão e período de publicação</summary><div class="pair">';
 foreach(['cta'=>'Texto do botão','url'=>'Destino (/caminho ou https)','starts'=>'Início','ends'=>'Fim'] as $k=>$label){
  $date=in_array($k,['starts','ends']);
  $value=$p[$k]??'';
  field($label,$k,$date?'datetime-local':'text',$date&&$value?date('Y-m-d\TH:i',strtotime($value)):$value);
 }
 echo '</div></details>';
 require ROOT.'/app/fields.php';
 echo '<details open><summary>Revisão antes de publicar</summary><button type="button" id="reviewLocal">Verificar canibalização e sugerir links</button><div id="localResult" role="status"></div></details>';
 echo '<div class="save"><a href="?page=posts">Cancelar</a><button id="save">Salvar</button></div></form>';exit;
}
if(in_array($page,['posts','metrics','schedule']))require ROOT.'/app/library.php';
if($page==='account'){
 echo '<h2>Alterar senha</h2>';form('password');field('Senha atual','old','password');field('Nova senha','password','password');submitForm('Alterar senha');
}
if($admin&&$page==='ai')aiPreferences();
if($admin&&$page==='dataforseo')require ROOT.'/app/dataforseo.php';
if($admin&&$page==='seo'){
 form('seo');
 field('Bing Webmaster Tools · token da meta tag','bing','text',$options['bing']??'');
 field('Link de inscrição na newsletter (opcional)','newsletter','text',$options['newsletter']??'');
 field('Google Search Console · token da meta tag','verify','text',$options['verify']??'');
 echo '<label>Google Analytics 4 ou Google Tag Manager<input type="text" name="ga" value="'.h($options['ga']??'').'" pattern="([Gg]|[Gg][Tt][Mm])-[a-zA-Z0-9]+" placeholder="G-XXXXXXXXXX ou GTM-XXXXXXX" title="Informe um único ID G- ou GTM-"></label>';
 echo '<p>Use um único ID. Com GTM-, publique a tag do GA4 no contêiner. A medição começa automaticamente, com os cookies padrão do GA4 quando permitidos pelo navegador. Recusas anteriores são respeitadas.</p>';
 echo '<label>Redirecionamentos 301 de artigos · um par por linha<textarea name="routes" placeholder="slug-antigo slug-novo">';
 foreach($options['routes']??[] as $from=>$to)echo h("$from $to")."\n";
 echo '</textarea></label>';
 submitForm('Salvar configurações SEO');
}
if($admin&&$page==='settings'){
 form('name');field('Nome do site','name','text',$name);submitForm('Atualizar');
}
if($admin&&$page==='users'){
 foreach(q('SELECT email,role FROM @users ORDER BY email') as $member)echo '<section class="entry"><strong>'.h($member['email']).'</strong><span>'.h($member['role']).'</span></section>';
 echo '<details><summary>Adicionar usuário</summary>';form('add');field('E-mail','email','email');field('Senha inicial','password','password');echo '<select name="role"><option>'.implode('</option><option>',$roles).'</option></select>';submitForm('Cadastrar');echo '</details>';
}
if($admin&&$page==='history'){
 $labels=['add'=>'Cadastro de usuário','name'=>'Nome atualizado','password'=>'Alteração de senha','save'=>'Conteúdo salvo'];
 foreach(q('SELECT created,email,action FROM @events e LEFT JOIN @users u ON e.actor=u.id ORDER BY e.id DESC LIMIT 30') as $e){
  echo '<section class="entry"><div><strong>'.h($labels[$e['action']]??$e['action']).'</strong><div class="sub">'.h($e['email']??'Sistema').'</div></div><time>'.date('d/m/Y H:i',strtotime($e['created'])).'</time></section>';
 }
}
echo '</main></body></html>';
