<?php
$stages=['Identificada','Planejada','Em produção','Agendada','Publicada','Encerrada','Inativa','Lixeira'];
$filter=in_array($_GET['stage']??'',$stages,true)?$_GET['stage']:'';
echo '<h2>Banco de pautas</h2><form method="get"><input type="hidden" name="page" value="keywords"><input type="hidden" name="bank" value="1"><label>Etapa<select name="stage"><option value="">Todas</option>';
foreach($stages as $stage)echo '<option '.($filter===$stage?'selected':'').'>'.$stage.'</option>';
echo '</select></label><button>Filtrar</button></form>';
echo '<details><summary>Como avaliar a canibalização</summary><p>Comparamos termos principais, títulos e palavras da intenção com títulos e resumos dos artigos. Rascunhos e agendados ajudam a prevenir sobreposição. O alerta é uma estimativa editorial. Para investigar concorrência real, confira no Search Console as páginas que recebem impressões para a mesma consulta.</p></details>';
$catalog=[];
foreach(q("SELECT p.id,p.title,p.slug,p.status,p.summary,s.payload FROM @posts p LEFT JOIN @seo s ON s.slot=CONCAT('post:',p.id) WHERE p.kind='artigo'") as $article){
 $article['focus']=json_decode($article['payload']??'{}',true)['focus']??'';
 unset($article['payload']);
 $article['focusTerms']=planTerms($article['focus']);
 $article['headline']=planTerms($article['title']);
 $article['context']=planTerms($article['title'].' '.$article['summary']);
 $catalog[$article['id']]=$article;
}
$count=0;
foreach(q("SELECT slot,payload FROM @seo WHERE slot LIKE 'plan:%' ORDER BY JSON_UNQUOTE(JSON_EXTRACT(payload,'$.date')) DESC") as $row){
 $plan=json_decode($row['payload'],true);$key=substr($row['slot'],5);
 $used=planArticles($plan);
 $linked=array_intersect_key($catalog,array_flip($used));
 foreach($used as $ideaId=>$articleId){
  if(isset($linked[$articleId],$plan['ideas'][$ideaId])){
   $intent=$plan['ideas'][$ideaId]['intent'];
   $linked[$articleId]['intent']=$intent;
   $catalog[$articleId]['context']=planTerms($linked[$articleId]['title'].' '.$linked[$articleId]['summary'].' '.$intent);
  }
 }
 $stagesHere=array_unique(array_map(fn($p)=>planStage($p['status'],$plan),$linked))?:[planStage(null,$plan)];
 if($filter&&!in_array($filter,$stagesHere,true))continue;
 $stage=implode(' · ',$stagesHere);
 $count++;$item=$plan['item'];
 echo '<section class="plan-card" id="plan-'.$key.'"><small>'.$stage.'</small><h2>'.h($item['word']).'</h2><p>'.h($item['volume']??'—').' buscas/mês · Dificuldade '.h($item['kd']??'—').' · <a href="?page=keywords&run='.h($plan['run']).'">Pesquisa de '.h($plan['date']).'</a></p>';
 if($linked){
  echo '<h3>Artigos relacionados ('.count($linked).')</h3>';
  foreach($linked as $article){
   $postId=(int)$article['id'];
   echo '<p><strong>'.h($article['title']).'</strong> · '.h($article['status']).'</p>';
   if($article['status']==='lixeira'){echo '<a href="?page=posts&trash=1">Ver na lixeira</a>';continue;}
   echo '<a class="btn" href="?edit='.$postId.'">Editar artigo</a> ';
   if($article['status']==='publicado')echo '<a href="'.h($mount.'/p/'.$article['slug']).'" target="_blank" rel="noopener">Ver no blog ↗</a>';
   if(!in_array($article['status'],['inativo','encerrado'],true))planWarning($article['focus']?:$item['word'],$article['title'],$article['intent']??$article['summary'],$catalog,$postId);
  }
  echo '<h3>Abordagens do tema</h3>';
 }
 if(!$plan['ideas']&&!$used)planActions($key);
 else{
  if($plan['ideas']){
  echo '<p>Escolha uma abordagem para o artigo. As palavras secundárias são sugestões da IA, sem volume confirmado.</p>';
  $start=count($plan['ideas'])-3;
  $older=array_slice($plan['ideas'],0,$start,true);
  $latest=array_slice($plan['ideas'],$start,null,true);
  foreach($latest+array_reverse($older,true) as $index=>$idea){
   if($index===$start-1)echo '<details '.(($plan['choice']??$start)<$start?'open':'').'><summary>Abordagens anteriores ('.$start.')</summary>';
   $chosen=!$used&&($plan['choice']??null)===$index;
   echo '<details '.($chosen||(!isset($plan['choice'])&&$index===$start)?'open':'').'><summary>'.(isset($used[$index])?'Usada · ':($chosen?'Selecionada · ':'')).h($idea['title']).'</summary><p><b>Intenção</b> · '.h($idea['intent']).'</p><p><b>Oportunidade</b> · '.h($idea['gap']).'</p><p><b>Secundárias sugeridas</b> · '.h(implode(', ',$idea['secondary'])).'</p><ul>';
   foreach($idea['outline'] as $heading)echo '<li>'.h($heading).'</li>';
   echo '</ul>';
   foreach(planLinks($idea) as $link)echo '<p>Link interno · <a target="_blank" rel="noopener" href="'.h($mount.'/p/'.$link['slug']).'">'.h($link['title']).'</a></p>';
   if(!isset($used[$index]))planWarning($item['word'],$idea['title'],$idea['intent'],$catalog);
   if(isset($used[$index])){
    echo '<p>Esta pauta já foi usada em um artigo vinculado.</p>';
   }elseif($used){
    echo '<a class="btn" href="?new&plan='.$key.'&idea='.$index.'">Criar artigo complementar</a>';
   }elseif(!$chosen){
    form('planning');field('','plan','hidden',$key);field('','choice','hidden',$index);
    echo '<button name="action" value="choose">Selecionar pauta</button></form>';
   }
   echo '</details>';
  }
  if($start)echo '</details>';
  }
  form('planning');
  field('','plan','hidden',$key);
  field('','previous','hidden',count($plan['ideas']));
  echo '<label>Qual abordagem você prefere? (opcional)<input name="direction" maxlength="400" placeholder="Ex. Foque em vendas pelo WhatsApp, sem comparar ferramentas"></label>
  <div class="plan-actions"><button name="action" value="generate">Gerar 3 novas pautas com IA</button></div></form>';
  if(!$used&&isset($plan['choice']))echo '<a class="btn" href="?new&plan='.$key.'&idea='.(int)$plan['choice'].'">Criar artigo</a>';
 }
 echo '</section>';
}
if(!$count)echo '<p>Nenhuma pauta nesta etapa. <a href="?page=keywords">Ver pesquisas e escolher uma palavra-chave</a>.</p>';
