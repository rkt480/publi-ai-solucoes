<?php
const LOGIN_COOKIE='__Secure-PUBLI_LOGIN';
function loginCookie($value,$expires){
 global $mount;
 setcookie(LOGIN_COOKIE,$value,['expires'=>$expires,'path'=>$mount.'/admin','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
}
function loginSlot($value){
 return 'login:'.hash('sha256',$value);
}
function forgetBrowser(){
 $token=$_COOKIE[LOGIN_COOKIE]??'';
 if(!is_string($token)||$token==='')return;
 q('DELETE FROM @seo WHERE slot=?',loginSlot($token));
 loginCookie('',1);
 unset($_COOKIE[LOGIN_COOKIE]);
}
function rememberBrowser($u){
 $token=bin2hex(random_bytes(32));
 $expires=time()+30*86400;
 $slot=loginSlot($token);
 $record=['id'=>$u['id'],'v'=>$u['version'],'expires'=>$expires,'csrf'=>bin2hex(random_bytes(32))];
 q("DELETE FROM @seo WHERE slot LIKE 'login:%' AND CAST(JSON_UNQUOTE(JSON_EXTRACT(payload,'$.expires')) AS UNSIGNED)<=?",time());
 seoWrite($slot,$record);
 loginCookie($token,$expires);
 $_SESSION['remember']=$slot;
 $_SESSION['csrf']=$record['csrf'];
}
function browserUser(){
 $token=$_COOKIE[LOGIN_COOKIE]??'';
 $slot=is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token)?loginSlot($token):'';
 if(isset($_SESSION['remember'])&&$_SESSION['remember']!==$slot)$_SESSION=[];
 if($slot!==''){
  $record=seoRead($slot);
  $user=($record['expires']??0)>time()?q('SELECT * FROM @users WHERE id=? AND version=?',$record['id'],$record['v'])->fetch():false;
  if(!$user){
   $_SESSION=[];
   forgetBrowser();
   return false;
  }
  if(($_SESSION['remember']??'')!==$slot){
   session_regenerate_id(true);
   $_SESSION=['id'=>$user['id'],'v'=>$user['version'],'remember'=>$slot,'csrf'=>$record['csrf']];
  }
  return $user;
 }
 if(time()-($_SESSION['at']??0)>1800)$_SESSION=[];
 return q('SELECT * FROM @users WHERE id=? AND version=?',$_SESSION['id']??0,$_SESSION['v']??0)->fetch();
}
