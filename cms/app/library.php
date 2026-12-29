<?php
$trash=$admin&&$page==='posts'&&isset($_GET['trash']);
if($admin&&$page==='posts'){
 echo $trash?'<p><a href="?page=posts">← Voltar aos conteúdos</a></p><h2>Lixeira</h2><p>Restaurar devolve o conteúdo à lista como rascunho.</p>':'<a class="action" href="?page=posts&trash=1">'.icon('trash-2').' Lixeira</a>';
}
$where=match($page){
 'schedule'=>"status='agendado'",
 'metrics'=>"kind!='banner'",
 default=>'1=1'
};
$where.=$trash?" AND status='lixeira'":" AND status!='lixeira'";
$order=match($page){'schedule'=>'starts ASC','metrics'=>'views DESC',default=>'id DESC'};
$args=[];
if($write&&!$publish){$where.=' AND author=?';$args[]=$uid;}
$rows=q("SELECT id,kind,title,slug,status,views,starts FROM @posts WHERE $where ORDER BY $order",...$args)->fetchAll();
echo '<div class="filters"><label>'.icon('search').'<input id="filter" type="search" aria-label="Buscar conteúdo" placeholder="Buscar por título ou endereço"></label>';
if(!$trash&&$page!=='schedule')echo '<select id="status" aria-label="Filtrar por situação"><option value="">Todos os estados</option><option value="rascunho">Rascunhos</option><option value="publicado">Publicados</option><option value="agendado">Agendados</option><option value="inativo">Inativos</option><option value="encerrado">Encerrados</option></select>';
echo '</div>';
if($page==='metrics')$max=max([1,...array_column($rows,'views')]);
foreach($rows as $row){
 $state=$row['status'];
 echo '<section class="entry" data-post="'.h($row['title'].' '.$row['slug'].' '.$row['kind']).'" data-state="'.h($state).'"><div><strong>'.h($row['title']).'</strong><div class="sub">'.($row['kind']==='pagina'?'Página':ucfirst($row['kind'])).' · '.($row['kind']==='banner'?'Banner da capa':'/p/'.h($row['slug'])).'</div></div>';
 if($page==='metrics')echo '<meter min="0" max="'.$max.'" value="'.$row['views'].'"></meter><b>'.number_format($row['views'],0,',','.').'</b>';
 elseif($page==='schedule')echo '<time>'.date('d/m/Y H:i',strtotime($row['starts'])).'</time>';
 else echo '<span class="badge '.$state.'">'.ucfirst($state).'</span>';
 if($state==='publicado')echo '<a class="action" title="Abrir no blog" aria-label="Abrir no blog" target="_blank" rel="noopener" href="'.h($mount.'/'.($row['kind']==='banner'?'':'p/'.$row['slug'])).'">'.icon('arrow-up-right').'</a>';
 if(!$trash&&($publish||($write&&$state==='rascunho')))echo '<a class="action" title="Editar" aria-label="Editar '.h($row['title']).'" href="?edit='.$row['id'].'">'.icon('square-pen').'</a>';
 if($admin&&$page==='posts'){
  form('content-state');
  field('','id','hidden',$row['id']);field('','expected','hidden',$state);
  $actions=$trash?['restore'=>['Restaurar como rascunho','rotate-ccw']]:[];
  if(in_array($state,['publicado','agendado'],true))$actions['pause']=['Inativar','pause'];
  if($state==='inativo')$actions['resume']=[strtotime($row['starts'])>time()?'Reativar agendamento':'Republicar','play'];
  if(!$trash)$actions['trash']=['Excluir e mover para a lixeira','trash-2'];
  foreach($actions as $value=>[$label,$glyph]){
   echo '<button type="submit" class="action" name="change" value="'.$value.'" title="'.$label.'" aria-label="'.h($label.' · '.$row['title']).'">'.icon($glyph).'</button>';
  }
  echo '</form>';
 }
 echo '</section>';
}
echo '<div id="empty" hidden>'.icon('notebook-pen').'<h2>'.($rows?'Nenhum resultado':($page==='schedule'?'Nenhuma publicação agendada':'Nenhum conteúdo ainda')).'</h2>';
if($rows)echo 'Experimente outro título ou filtro.';
elseif(!$trash&&$write)echo '<a class="btn" href="?new">Criar conteúdo</a>';
echo '</div>';
