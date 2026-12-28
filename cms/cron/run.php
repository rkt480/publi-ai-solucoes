<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config/init.php';
$lock=fopen($store.'/cron.lock','c');
if(!flock($lock,LOCK_EX|LOCK_NB))exit;
schedule();
foreach(glob($store.'/cache/*') as $file)if(is_file($file)&&filemtime($file)<time()-600)unlink($file);
q('DELETE FROM @limits WHERE created<NOW()-INTERVAL 1 DAY');
q('DELETE FROM @jobs WHERE created<NOW()-INTERVAL 1 HOUR OR tries>=3');
q('UPDATE @users SET token=NULL WHERE expires<NOW() AND token IS NOT NULL');
foreach(q('SELECT * FROM @jobs ORDER BY id LIMIT 10') as $job){
 $token=bin2hex(random_bytes(32));
 q('UPDATE @jobs SET tries=tries+1 WHERE id=?',$job['id']);
 q('UPDATE @users SET token=?,expires=NOW()+INTERVAL 30 MINUTE WHERE email=?',hash('sha256',$token),$job['email']);
 if(mail($job['email'],'Redefinir senha',"Link valido por 30 minutos: $base/admin?reset=$token"))q('DELETE FROM @jobs WHERE id=?',$job['id']);
}

require ROOT.'/app/seo.php';
require ROOT.'/app/search-api.php';
notifyIndex();
