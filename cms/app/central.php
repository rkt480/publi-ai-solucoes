<?php
function centralSave(){
 global $options;
 if(val('op')==='person'){
  $person=val('person');$key=personSlug($person);
  require_once ROOT.'/app/upload.php';
  $_POST['alt']=$person;
  [,$photo]=uploadImage();
  $options['people'][$key]=['bio'=>val('bio'),'photo'=>$photo?:($options['people'][$key]['photo']??'')];
 }else{
  if(isset($_POST['indexNow']))$options['indexKey']=$options['indexKey']??bin2hex(random_bytes(16));
  else unset($options['indexKey']);
 }
 q('START TRANSACTION');seoWrite('options',$options);refreshSite();audit('Central de SEO');q('COMMIT');go();
}
function centralPanel(){
 global $base,$store,$options,$mount;
 $rows=iterator_to_array(publishedSeo());
 $indexed=count(array_filter($rows,fn($r)=>$r['indexable']));
 echo '<p>'.count($rows).' conteúdos publicados · '.$indexed.' incluídos no sitemap</p>';
 foreach(['/sitemap.xml'=>'Sitemap','/images.xml'=>'Imagens','/robots.txt'=>'Robôs do blog'] as $path=>$label)echo '<a class="btn" href="'.h($base.$path).'" target="_blank">'.$label.'</a>';
 echo '<a class="btn" href="/robots.txt" target="_blank">Robôs do domínio</a>';
 echo '<h2>Diagnóstico editorial</h2><p>As verificações locais não confirmam a indexação no Google.</p>';
 $slugs=array_column($rows,'slug');$people=[];
 $google=is_readable(ROOT.'/config/search-console.json');
 foreach($rows as $row){
  $s=$row['info'];$issues=[];
  if(!$row['indexable'])$issues[]='fora do sitemap';
  if(empty($s['description'])&&!$row['summary'])$issues[]='falta descrição';
  if(empty($s['author']))$issues[]='autoria institucional';
  else $people[$s['author']]=true;
  if(!$row['path'])$issues[]='sem capa';
  if(empty($s['answer']))$issues[]='sem resposta curta';
  if(empty($s['sources']))$issues[]='revisar fontes';
  if(empty($s['topic']))$issues[]='sem categoria';
  if(!empty($s['author'])&&empty(authorInfo($s['author'])['description']))$issues[]='perfil sem biografia';
  if(!empty($s['canonical'])&&absoluteUrl($s['canonical'])!==$row['loc'])$issues[]='canonical alternativa';
  if(!empty($s['noindex']))$issues[]='noindex';
  if($row['kind']==='artigo'&&($s['schema']??'')==='WebPage')$issues[]='revisar tipo Schema';
  if(empty($s['entities']))$issues[]='sem entidades';
  preg_match_all('~href="([^"]+)"~',$row['body'],$m);
  foreach([...$m[1],$row['url']] as $url){
   if(!$url)continue;
   $abs=absoluteUrl($url);
   if(str_starts_with($abs,$base.'/p/')){
    $slug=basename(parse_url($abs,PHP_URL_PATH));
    if(!in_array($slug,$slugs,true)&&!isset($options['routes'][$slug]))$issues[]='destino ausente: '.$slug;
   }
  }
  echo '<section class="entry"><div><a href="?edit='.$row['id'].'"><strong>'.h($row['title']).'</strong></a><div class="sub">'.h(implode(' · ',$issues)?:'Sem pendências locais').'</div><a target="_blank" rel="noopener" href="https://search.google.com/test/rich-results?url='.rawurlencode($row['loc']).'">Validar dados estruturados ↗</a></div>';
  if($google){form('report');field('','slug','hidden',$row['slug']);submitForm('Consultar Google');}
  echo '</section>';
 }
 echo '<h2>Perfis de autor</h2>';
 if(!$people)echo 'Preencha Autor público em um artigo publicado para editar o perfil aqui.';
 foreach(array_keys($people) as $person){
  $info=authorInfo($person);
  echo '<details><summary>'.h($person).'</summary>';form('person');field('','person','hidden',$person);
  echo '<label>Biografia<textarea name="bio">'.h($info['description']??'').'</textarea></label>';
  field('Fotografia','image','file');submitForm('Salvar perfil');echo '</details>';
 }
 echo '<h2>Erros 404 deste mês</h2>';
 $log=$store.'/logs/404-'.date('Y-m').'.log';
 $hits=is_file($log)?array_count_values(file($log,FILE_IGNORE_NEW_LINES)):[];
 arsort($hits);
 if(!$hits)echo 'Sem registros nas rotas de artigos, autores e categorias.';
 foreach(array_slice($hits,0,30,true) as $path=>$count)echo '<p>'.h($path).' · '.$count.'</p>';
 echo '<h2>IndexNow</h2><p>O cron envia URLs públicas novas, modificadas ou removidas aos buscadores participantes. O envio não confirma indexação.</p>';
 form('discovery');
 echo '<label class="check"><input type="checkbox" name="indexNow" '.(!empty($options['indexKey'])?'checked':'').'> Ativar envio pelo cron</label>';
 submitForm('Salvar preferência');
 echo h(seoRead('index-state')['result']??'Sem envios registrados.');
 echo '<h2>Google Search Console</h2>';
 if($google){form('report');submitForm('Principais buscas · 28 dias');}
 else echo '<p>Para consultar indexação e desempenho, vincule uma conta de serviço conforme o manual do CMS.</p>';
 foreach($_SESSION['report']??[] as $line)echo '<p>'.h($line).'</p>';
 unset($_SESSION['report']);
}
