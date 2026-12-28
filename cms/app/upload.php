<?php
function uploadImage($field='image'){
 global $c;
$f=$_FILES[$field]??null;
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
 return [q('SELECT LAST_INSERT_ID()')->fetchColumn(),$path];
}
return [null,null];
}
