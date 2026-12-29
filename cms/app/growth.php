<?php
require_once ROOT.'/app/performance.php';
$rows=editorialRows();
$range=in_array((int)($_GET['days']??28),[7,28,90])?(int)$_GET['days']:28;
$since=date('Y-m-d',strtotime('-'.($range-1).' days'));
if($page==='growth'){
 echo '<div class="filters">';
 foreach([7,28,90] as $days)echo '<a class="btn" href="?page=growth&days='.$days.'">'.$days.' dias</a>';
 echo '</div><p>Desde '.date('d/m/Y',strtotime($since)).' · acessos locais, incluindo repetições e robôs.</p>';
 $hits=[];$series=[];
 foreach(q("SELECT post_id,day,hits FROM @performance WHERE day>=? AND metric='views'",$since) as $point){
  $hits[$point['post_id']]=($hits[$point['post_id']]??0)+$point['hits'];
  $series[$point['day']]=($series[$point['day']]??0)+$point['hits'];
 }
 $eligible=count(array_filter($rows,fn($r)=>$r['indexable']));
 echo '<div class="pair"><section><small>Visualizações do período</small><h2>'.number_format(array_sum($hits),0,',','.').'</h2></section><section><small>No sitemap</small><h2>'.$eligible.' de '.count($rows).'</h2></section></div>';
 if($series){
  $max=max($series);
  echo '<div style="display:flex;height:110px;gap:2px;align-items:end" aria-label="Visualizações por dia">';
  for($i=$range-1;$i>=0;$i--){
   $date=date('Y-m-d',strtotime("-$i days"));$n=$series[$date]??0;
   echo '<span title="'.$date.' · '.$n.'" style="flex:1;background:#366afa;height:'.(100*$n/$max).'%"></span>';
  }
  echo '</div>';
 }else echo '<p>A coleta começa após a ativação. Não há histórico anterior de visitas diárias.</p>';
 echo '<h2>Desempenho por página</h2>';
 arsort($hits);
 foreach($hits as $id=>$count)echo '<div class="entry"><strong>'.h($id?($rows[$id]['title']??'Arquivado'):'Página inicial').'</strong>'.$count.'</div>';
 speedReport($rows,$since);
 $search=seoRead('search-summary');
 if(($search['base']??'')===$base){
  echo '<h2>Buscas no Google</h2><p>Última consulta de 28 dias · '.h($search['at']).' · até 25 termos.</p>';
  foreach($search['queries'] as $query){
   $tip=$query['position']>10&&$query['position']<=20?'Avaliar aprofundamento':($query['impressions']>=50&&$query['ctr']<.02?'Revisar título e descrição':'');
   echo '<section class="entry"><div><strong>'.h($query['keys'][0]).'</strong><div class="sub">'.$query['clicks'].' cliques · '.$query['impressions'].' impressões · CTR '.round(100*$query['ctr'],1).'% · posição '.round($query['position'],1).'</div></div>'.h($tip).'</section>';
  }
 }else echo '<p>Para incluir dados do Google, consulte Principais buscas na Central de SEO após vincular a conta.</p>';
 echo '<h2>Relatório e oportunidades</h2>';
 foreach($rows as $r){
  $notes=$r['notes'];
  if(empty($hits[$r['id']])&&$series)$notes[]='Sem acessos registrados no período';
  if($notes)echo '<p><a href="?edit='.$r['id'].'"><strong>'.h($r['title']).'</strong></a> · '.h(implode(' · ',$notes)).'</p>';
 }
 echo '<a class="btn" href="?page=growth&days='.$range.'&download=1">Exportar CSV</a><a class="btn" href="?page=central">Google Search Console</a>';
}elseif($page==='quality'){
 echo '<h2>Originalidade e canibalização</h2><p>Compara sequências de seis palavras com o texto menor. A partir de 25% de sobreposição ou termos semelhantes, revise se os artigos respondem à mesma pergunta.</p>';
 $pairs=compareEditorial($rows);
 if(!$pairs)echo count($rows)<2?'São necessárias duas publicações.':'Sem conflitos detectados pelos critérios locais.';
 foreach($pairs as [$a,$b,$why]){
  echo '<details><summary>'.h($why).'</summary>';
  foreach([$a,$b] as $id)echo '<p><a href="?edit='.$id.'">'.h($rows[$id]['title']).' ↗</a></p>';
  echo '</details>';
 }
 echo '<h2>Auditoria por conteúdo</h2>';
 foreach($rows as $r){
  echo '<details><summary>'.h($r['title']).' · '.count($r['notes']).' observações</summary>';
  foreach($r['notes'] as $note)echo '<p>'.h($note).'</p>';
  echo '<a href="?edit='.$r['id'].'" class="btn">Revisar no editor</a></details>';
 }
 echo '<a href="?page=central" class="btn">Ver links quebrados, 404 e indexação</a>';
}else{
 echo '<p>Envie até 60 títulos publicados à OpenAI para sugerir pautas complementares. Cada pedido usa a API configurada.</p>';
 form('ideas');submitForm('Sugerir pautas com IA');
 echo '<div id="ideas" role="status"></div>';
}
