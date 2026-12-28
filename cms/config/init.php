<?php
ini_set('display_errors','0');
const ROOT=__DIR__.'/..';
set_exception_handler(function(Throwable $e){
 error_log(get_class($e).' '.$e->getCode().' line '.$e->getLine());
 http_response_code(500); exit('Serviço indisponível. Confira a instalação.');
});
$env=ROOT.'/.env';
if(!is_readable($env)){
 http_response_code(503);
 exit('Instalação pendente. Configure o arquivo privado do CMS e importe as tabelas no phpMyAdmin.');
}
$c=parse_ini_file($env,false,INI_SCANNER_RAW);
date_default_timezone_set($c['APP_TIMEZONE']);
$base=rtrim($c['SITE_URL'],'/');
$mount=rtrim(parse_url($base,PHP_URL_PATH)??'','/');
$store=$c['STORAGE_PATH']?:ROOT.'/storage';
function q($sql,...$args){
 global $c;
 static $db;
 if(!preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D',$c['DB_PREFIX'])) throw new Exception;
 $db??=new PDO("mysql:host={$c['DB_HOST']};port={$c['DB_PORT']};dbname={$c['DB_DATABASE']};charset=utf8mb4",$c['DB_USERNAME'],$c['DB_PASSWORD'],[PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 $s=$db->prepare(str_replace('@',$c['DB_PREFIX'],$sql));
 $s->execute($args);return $s;
}
function nowLocal(){return date('Y-m-d H:i:s');}
function refreshSite(){q('UPDATE @settings SET revision=revision+1');}
function schedule(){
 $now=nowLocal();
 q('START TRANSACTION');
 $n=q("UPDATE @posts SET status='publicado' WHERE status='agendado' AND starts<=?",$now)->rowCount();
 $n+=q("UPDATE @posts SET status='encerrado' WHERE status='publicado' AND ends<=?",$now)->rowCount();
 if($n)refreshSite();
 q('COMMIT');
}
