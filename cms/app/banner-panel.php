<?php
if(!campaignsReady()){
 if(!$admin)fail('Peça a um administrador para abrir Banners pela primeira vez.',503);
 try{q(str_replace('cms_banners','@banners',file_get_contents(ROOT.'/database/migrations/003.sql')));}
 catch(PDOException $e){fail('Importe cms/database/migrations/003.sql no phpMyAdmin com o prefixo da instalação.',503);}
}
if(!isset($_GET['campaign'])){
 echo '<a class="btn" href="?page=banners&campaign=0">+ Novo banner</a><p>Quando campanhas disputam a mesma posição, uma delas é sorteada a cada acesso.</p>';
 $rows=q('SELECT * FROM @banners ORDER BY id DESC')->fetchAll();
 if(!$rows)echo '<h2>Nenhum banner em artigos</h2><p>Os banners da página inicial continuam em Conteúdos.</p>';
 foreach($rows as $r){
  $a=json_decode($r['creative'],true);$id=(int)$r['id'];
  $state=!$r['enabled']?'Pausado':($r['starts']>nowLocal()?'Agendado':($r['ends']&&$r['ends']<=nowLocal()?'Encerrado':'Ativo'));
  $ctr=$r['impressions']?100*$r['clicks']/$r['impressions']:0;
  echo '<section class="campaign"><img src="'.h($mount.$a['desktop']).'" alt="'.h($a['alt']).'"><div><span class="badge">'.$state.'</span><h2>'.h($r['advertiser']).'</h2>'.PLACES[$a['place']].($a['place']==='every'?' · N = '.$a['step']:'').' · '.($a['posts']?count($a['posts']).' artigo(s)':'Todos os artigos');
  if($a['place']==='manual')echo ' · <code>[banner:'.$id.']</code>';
  echo '<p>'.$r['impressions'].' visualizações · '.$r['clicks'].' cliques · '.number_format($ctr,2,',','.').'% CTR</p></div><div><a class="btn" href="?page=banners&campaign='.$id.'">Editar</a>';
  form('toggle');field('','campaign','hidden',$id);submitForm($r['enabled']?'Pausar':'Ativar');echo '</div></section>';
 }
 return;
}
$id=(int)$_GET['campaign'];
$r=$id?q('SELECT * FROM @banners WHERE id=?',$id)->fetch():[];
if($id&&!$r)fail('Banner não encontrado.',404);
$a=json_decode($r['creative']??'{}',true);
form('campaign');field('','campaign','hidden',$id);
echo '<h2>'.($id?'Editar banner':'Novo banner').'</h2>';
echo '<label>Anunciante ou campanha *<input required name="advertiser" maxlength="160" placeholder="Ex. Atendimento com IA" value="'.h($r['advertiser']??'').'"></label>';
echo '<label>Destino do banner *<input required name="destination" placeholder="https://… ou +55 (11) 99999-9999" value="'.h($a['url']??'').'"></label>';
echo '<p>Use um link HTTPS, caminho interno ou WhatsApp com DDI e DDD.</p>';
echo '<label class="check"><input type="checkbox" name="blank" '.(($a['blank']??true)?'checked':'').'> Abrir em nova aba</label><div class="pair">';
foreach(['desktop'=>'Imagem principal','mobile'=>'Imagem para celular (opcional)'] as $key=>$label){
 echo '<div>';
 if(!empty($a[$key]))echo '<img src="'.h($mount.$a[$key]).'" alt="'.h($label).'">';
 $size=$key==='desktop'?'1600 × 400 px':'800 × 400 px';
 field($label.($key==='desktop'&&!$id?' *':'').' <span style="display:inline-block;font-size:12px;color:#56647e">· Recomendado '.$size.'</span>',$key,'file');
 if($key==='mobile'&&!empty($a[$key]))echo '<label class="check"><input type="checkbox" name="clearMobile"> Usar imagem principal no celular</label>';
 echo '</div>';
}
echo '</div>';
echo '<label>Texto alternativo da imagem *<input required name="alt" placeholder="Ex. Conheça os agentes de IA para atendimento pelo WhatsApp" value="'.h($a['alt']??'').'"></label>';
echo '<label>Posição<select name="place" id="place">';
foreach(PLACES as $k=>$label)echo '<option value="'.$k.'" '.(($a['place']??'third')===$k?'selected':'').'>'.$label.'</option>';
echo '</select></label><div id="interval">';
field('Intervalo em parágrafos (1 a 100)','step','number',$a['step']??3);
echo '</div><p id="placementHelp"></p><label>Exibir em<select name="scope" id="scope"><option value="all">Todos os artigos, inclusive futuros</option><option value="selected" '.(!empty($a['posts'])?'selected':'').'>Artigos selecionados</option></select></label><div id="targets">';
foreach(q("SELECT id,title,status FROM @posts WHERE kind='artigo' ORDER BY title") as $post){
 echo '<label class="check"><input type="checkbox" name="posts[]" value="'.$post['id'].'" '.(in_array($post['id'],$a['posts']??[])?'checked':'').'> '.h($post['title']).' · '.h($post['status']).'</label>';
}
echo '</div><div class="pair">';
foreach(['starts'=>'Início (vazio para agora)','ends'=>'Fim (opcional)'] as $key=>$label)field($label,$key,'datetime-local',empty($r[$key])?'':date('Y-m-d\TH:i',strtotime($r[$key])));
echo '</div><label class="check"><input type="checkbox" name="enabled" '.(($r['enabled']??1)?'checked':'').'> Habilitar durante o período definido</label><a href="?page=banners">Cancelar</a> ';
submitForm('Salvar banner');
