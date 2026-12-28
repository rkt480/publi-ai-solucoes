<?php
$id=(int)val('id');
$kind=val('kind');$status=val('status');
if(!in_array($kind,['artigo','pagina','banner'])||!in_array($status,['publicado','agendado','rascunho','encerrado'])||(!$publish&&($kind!='artigo'||$status!='rascunho')))fail();
if(!val('title')||!preg_match('/^[a-z0-9-]{1,180}$/D',val('slug')))fail('Informe título e endereço curto.',422);
$url=val('url');
if($url&&!preg_match('~^(?:/(?!/)|https://[^/]+)[^\s\\\\]*$~D',$url))fail('Confira o destino.',422);
if(str_starts_with($url,$base.'/'))$url=substr($url,strlen($base)-strlen($mount));
function cleanNode($n){
 if($n instanceof DOMText)return h($n->textContent);
 $s='';
 foreach($n->childNodes as $child)$s.=cleanNode($child);
 $t=$n->nodeName;
 return $t==='br'?'<br>':(in_array($t,['p','h2','h3','strong','em','ul','ol','li','blockquote','code','pre','s'])?"<$t>$s</$t>":$s);
}
$d=new DOMDocument();
$d->loadHTML('<meta charset="utf-8"><body>'.val('body'),LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
$body=cleanNode($d);
$start=val('starts')?:nowLocal();$end=val('ends')?:null;
if(!strtotime($start)||($end&&strtotime($end)<=strtotime($start)))fail('Confira as datas.',422);
if($status==='publicado'&&strtotime($start)>time())$status='agendado';
q('START TRANSACTION');
$p=$id?q('SELECT * FROM @posts WHERE id=? FOR UPDATE',$id)->fetch():[];
if($id&&(!$p||(!$publish&&($p['author']!=$uid||$p['status']!='rascunho'))))fail();
$media=$p['media']??null;
$f=$_FILES['image']??null;
if($f&&$f['error']!==UPLOAD_ERR_NO_FILE){
 if($f['error']||$f['size']>$c['UPLOAD_MAX_SIZE']||!val('alt'))fail('Confira o tamanho e descreva a imagem.',422);
 $file=$f['tmp_name'];$mime=mime_content_type($file);
 $types=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'];
 $dim=getimagesize($file);
 if(!$dim||$dim[1]>4*$dim[0]||$dim[0]*$dim[1]>12000000||($types[strtolower(pathinfo($f['name'],PATHINFO_EXTENSION))]??null)!==$mime||$dim['mime']!==$mime)fail('Imagem inválida.',422);
 $img=imagecreatefromstring(file_get_contents($file));
 $dir='/uploads/'.date('Y/m');$root=ROOT.'/../blog';
 if(!is_dir($root.$dir))mkdir($root.$dir,0755,true);
 $stem=$dir.'/'.bin2hex(random_bytes(16));
 $web=function_exists('imagewebp');
 foreach(['-sm'=>640,''=>1600] as $suffix=>$width){
 $out=imagescale($img,$width);
 $path=$stem.$suffix.($web?'.webp':'.jpg');
 if(!($web?imagewebp($out,$root.$path,82):imagejpeg($out,$root.$path,84)))fail('Falha ao gravar imagem.');
 unset($out);
 }
 q('INSERT INTO @media(path,alt) VALUES(?,?)',$path,val('alt'));
 $media=q('SELECT LAST_INSERT_ID()')->fetchColumn();
}
$args=[$media,$kind,val('title'),val('slug'),val('summary'),$body,val('cta'),$url,$status,$start,$end,$id?:$uid];
q(($id?'UPDATE @posts':'INSERT INTO @posts').' SET media=?,kind=?,title=?,slug=?,summary=?,body=?,cta=?,url=?,status=?,starts=?,ends=?'.($id?' WHERE id=?':',author=?'),...$args);
refreshSite();q('COMMIT');
