<?php
$mode=isset($_GET['reset'])?'reset':($first?'setup':(isset($_GET['recover'])?'recover':'login'));
[$heading,$hint,$submit]=match($mode){
 'setup'=>['Primeiro acesso','Cadastre o administrador do blog.','Criar administrador'],
 'reset'=>['Redefina sua senha.','Use pelo menos 12 caracteres.','Redefinir senha'],
 'recover'=>['Esqueceu a senha?','Informe seu e-mail para receber o link de recuperação.','Enviar link'],
 default=>['Entre na sua conta.','Use o e-mail e a senha que você cadastrou.','Entrar']
};
echo '<article class="login"><div class="brand">Publi <span>AI</span></div><small>Gestão de conteúdo</small>
<h1>'.$heading.'</h1><p>'.$hint.'</p>';
if(isset($_SESSION['loginNotice'])){
 echo '<p role="status" class="success">'.h($_SESSION['loginNotice']).'</p>';
 unset($_SESSION['loginNotice']);
}
form($mode);
if($mode==='setup')field('Chave de instalação','key','password');
if($mode==='reset')field('','token','hidden',$_GET['reset']);
else echo '<label for="email">E-mail de trabalho</label>
<div class="login-input"><i data-lucide="mail" aria-hidden="true"></i><input required type="email" id="email" name="email" autocomplete="username" autocapitalize="none"></div>';
if($mode!=='recover'){
 echo '<div class="login-row"><label for="password">'.($mode==='reset'?'Nova senha':'Senha').'</label>';
 if($mode==='login')echo '<a href="?recover">Esqueceu a senha?</a>';
 echo '</div><div class="login-input"><i data-lucide="lock" aria-hidden="true"></i><input required type="password" name="password" id="password" autocomplete="'.($mode==='login'?'current-password':'new-password').'"><button type="button" id="showPass" aria-controls="password">Mostrar</button></div>';
}
if($mode==='login')echo '<label class="check"><input type="checkbox" name="remember" checked> Manter acesso por 30 dias neste navegador</label>';
submitForm($submit);
if(in_array($mode,['reset','recover'],true))echo '<a class="login-back" href="?">Voltar para entrar</a>';
echo '</article></body></html>';
