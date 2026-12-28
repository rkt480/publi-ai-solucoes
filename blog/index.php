<?php
require __DIR__.'/../cms/config/init.php';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
$path=explode('?',$_SERVER['REQUEST_URI'])[0];
if($path===$mount)$path='/';
elseif(str_starts_with($path,$mount.'/'))$path=substr($path,strlen($mount));
else fail('Confira o endereço do blog em SITE_URL.',404);
function h($v){return htmlspecialchars($v??'',ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function fail($msg='Acesso negado', $code=403){http_response_code($code);exit(h($msg));}
function headPage($title,$meta='',$exact=false){
 global $name,$mount;
 echo '<!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($title).($exact?'':' · '.h($name)).'</title><link rel="stylesheet" href="'.h($mount).'/assets/site.css?v=3">'.$meta.'<body><header class="flex justify-between items-center"><a href="'.h($mount).'/">✳ '.h($name).'</a><a href="'.h($mount).'/admin">Painel</a></header><main>';
}
if($path==='/compatibilidade'){
 header('Cache-Control: no-store');
 if(empty($c['SETUP_KEY'])||!hash_equals($c['SETUP_KEY'],$_POST['key']??''))exit('<form method="post"><input type="password" name="key"><button>Verificar</button></form>');
 header('Content-Type: text/plain; charset=utf-8');
 echo PHP_VERSION," (mínimo 8.2)\n",implode(', ',get_loaded_extensions());
 foreach(['pdo_mysql','gd','imagick','dom','fileinfo','curl','sodium'] as $ext)echo "\n$ext ".(extension_loaded($ext)?'OK':'ausente');
 foreach(['upload_max_filesize','post_max_size','memory_limit'] as $k)echo "\n$k ".ini_get($k);
 foreach([$store.'/cache',$store.'/logs',$store.'/backups',__DIR__.'/uploads'] as $dir)echo "\n".basename($dir).' '.(is_writable($dir)?'OK':'sem escrita');
 $version=q('SELECT VERSION()')->fetchColumn();
 echo "\nBanco ".$version;
 $tables=q("SELECT TABLE_NAME,ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()")->fetchAll(PDO::FETCH_UNIQUE);
 foreach(['users','posts','limits','events','jobs','media','settings'] as $table){
 $info=$tables[$c['DB_PREFIX'].$table]??[];
 echo "\n$table ".(($info['ENGINE']??'')==='InnoDB'&&str_starts_with($info['TABLE_COLLATION'],'utf8mb4_')?'OK':'revisar instalação');
 }
 
 q('SELECT revision FROM @settings');exit(' · estrutura acessível');
}
$settings=q('SELECT * FROM @settings WHERE id=1')->fetch();
$name=$settings['name']?:$c['APP_NAME'];
require ROOT.'/app/seo.php';
require ROOT.($path==='/admin'?'/app/admin.php':'/app/site.php');
