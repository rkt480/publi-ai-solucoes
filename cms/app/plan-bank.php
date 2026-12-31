<?php
$stages=['Identificada','Planejada','Em produção','Agendada','Publicada','Encerrada','Inativa','Lixeira'];
$filter=in_array($_GET['stage']??'',$stages,true)?$_GET['stage']:'';
echo '<section id="bank"><h2>Banco de pautas</h2><p>Abra um tema para revisar artigos, comparar abordagens ou gerar novas pautas.</p><form class="bank-tools" method="get"><label hidden>Buscar<input type="search" placeholder="Palavra-chave ou título" id="bank-search" name="term" value="'.h(is_string($_GET['term']??null)?$_GET['term']:'').'"></label><input type="hidden" name="page" value="keywords"><input type="hidden" name="bank" value="1"><label>Etapa<select name="stage"><option value="">Todas as etapas</option>';
foreach($stages as $stage)echo '<option '.($filter===$stage?'selected':'').'>'.$stage.'</option>';
echo '</select></label><button>Filtrar</button></form><p id="bank-count" role="status"></p>';
echo '<details class="bank-help"><summary>Como interpretar os alertas</summary><p>O resumo mostra o maior risco entre os artigos analisados de cada tema. “Sem análise” indica que não há artigo ativo para comparar. Comparamos termos principais, títulos e palavras da intenção com títulos e resumos dos artigos. Rascunhos e agendados ajudam a prevenir sobreposição. O alerta é uma estimativa editorial. Para investigar concorrência real, confira no Search Console as páginas que recebem impressões para a mesma consulta.</p></details>';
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
 $checks=[];
 $risk=-1;
 foreach($linked as $article){
  if(in_array($article['status'],['inativo','encerrado','lixeira'],true))continue;
  $hits=planRisk($article['focus']?:$item['word'],$article['title'],$article['intent']??$article['summary'],$catalog,$article['id']);
  $checks[$article['id']]=$hits;
  $risk=max($risk,$hits[0][0]??0);
 }
 $available=count(array_diff_key($plan['ideas'],$used));
 $status=[-1=>'Sem análise',0=>'Sem conflito detectado',1=>'Revisar intenção',2=>'Risco alto'][$risk];
 echo '<details class="plan-card" id="plan-'.h($key).'"><summary><span class="bank-topic"><b>'.h($item['word']).'</b><span>'.count($linked).' '.(count($linked)===1?'artigo':'artigos').' · '.$available.' '.($available===1?'pauta disponível':'pautas disponíveis').'</span></span><span class="bank-stage">'.h($stage).'</span><span class="bank-risk" data-level="'.$risk.'">'.$status.'</span></summary>';
 echo '<div class="bank-meta"><span>Buscas/mês <b>'.h($item['volume']??'—').'</b></span><span>Dificuldade <b>'.h($item['kd']??'—').'</b></span><a href="?page=keywords&amp;run='.h($plan['run']).'">Pesquisa de '.h($plan['date']).' ↗</a></div>';
 if($linked){
  echo '<details class="bank-posts" '.($risk>0?'open':'').'><summary>Artigos e canibalização ('.count($linked).')</summary>';
  foreach($linked as $article){
   $postId=(int)$article['id'];
   echo '<article><p><strong>'.h($article['title']).'</strong> · '.h($article['status']).'</p>';
   if($article['status']==='lixeira'){echo '<a href="?page=posts&trash=1">Ver na lixeira</a></article>';continue;}
   echo '<a class="btn" href="?edit='.$postId.'">Editar artigo</a> ';
   if($article['status']==='publicado')echo '<a href="'.h($mount.'/p/'.$article['slug']).'" target="_blank" rel="noopener">Ver no blog ↗</a>';
   if(isset($checks[$postId]))planRenderWarning($checks[$postId],$catalog);
   echo '</article>';
  }
  echo '</details>';
 }
 echo '<h3>Abordagens do tema</h3>';
 if(!$plan['ideas']&&!$used)planActions($key);
 else{
  if($plan['ideas']){
  echo '<p>Escolha uma abordagem para o artigo. As palavras secundárias são sugestões da IA, sem volume confirmado.</p>';
  $start=count($plan['ideas'])-3;
  $older=array_slice($plan['ideas'],0,$start,true);
  $latest=array_slice($plan['ideas'],$start,null,true);
  foreach($latest+array_reverse($older,true) as $index=>$idea){
   if($index===$start-1)echo '<details '.(!$used&&($plan['choice']??$start)<$start?'open':'').'><summary>Abordagens anteriores ('.$start.')</summary>';
   $chosen=!$used&&($plan['choice']??null)===$index;
   echo '<details '.($chosen?'open':'').'><summary>'.(isset($used[$index])?'Usada · ':($chosen?'Selecionada · ':'')).h($idea['title']).'</summary><p><b>Intenção</b> · '.h($idea['intent']).'</p><p><b>Oportunidade</b> · '.h($idea['gap']).'</p><p><b>Secundárias sugeridas</b> · '.h(implode(', ',$idea['secondary'])).'</p><ul>';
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
 echo '</details>';
}
if(!$count)echo '<p>Nenhuma pauta nesta etapa. <a href="?page=keywords">Ver pesquisas e escolher uma palavra-chave</a>.</p>';
echo '</section>';
