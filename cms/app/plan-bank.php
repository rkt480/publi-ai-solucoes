<?php
$stages=['Identificada','Planejada','Em produção','Agendada','Publicada','Encerrada','Inativa','Lixeira'];
$filter=in_array($_GET['stage']??'',$stages,true)?$_GET['stage']:'';
echo '<h2>Banco de pautas</h2><form method="get"><input type="hidden" name="page" value="keywords"><input type="hidden" name="bank" value="1"><label>Etapa<select name="stage"><option value="">Todas</option>';
foreach($stages as $stage)echo '<option '.($filter===$stage?'selected':'').'>'.$stage.'</option>';
echo '</select></label><button>Filtrar</button></form>';
$count=0;
foreach(q("SELECT s.slot,s.payload,p.id,p.title,p.status FROM @seo s LEFT JOIN @posts p ON p.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(s.payload,'$.post')) AS UNSIGNED) WHERE s.slot LIKE 'plan:%' ORDER BY JSON_UNQUOTE(JSON_EXTRACT(s.payload,'$.date')) DESC") as $row){
 $plan=json_decode($row['payload'],true);$key=substr($row['slot'],5);
 $stage=planStage($row['status'],$plan);
 if($filter&&$filter!==$stage)continue;
 $count++;$item=$plan['item'];
 echo '<section class="plan-card" id="plan-'.$key.'"><small>'.$stage.'</small><h2>'.h($item['word']).'</h2><p>'.h($item['volume']??'—').' buscas/mês · Dificuldade '.h($item['kd']??'—').' · <a href="?page=keywords&run='.h($plan['run']).'">Pesquisa de '.h($plan['date']).'</a></p>';
 if($stage==='Lixeira')echo '<a href="?page=posts&trash=1">Ver na lixeira</a>';
 elseif($row['id'])echo '<a class="btn" href="?edit='.(int)$row['id'].'">Editar · '.h($row['title']).'</a>';
 elseif(!$plan['ideas'])planActions($key);
 else{
  echo '<p>Escolha uma abordagem para o artigo. As palavras secundárias são sugestões da IA, sem volume confirmado.</p>';
  $start=count($plan['ideas'])-3;
  $older=array_slice($plan['ideas'],0,$start,true);
  $latest=array_slice($plan['ideas'],$start,null,true);
  foreach($latest+array_reverse($older,true) as $index=>$idea){
   if($index===$start-1)echo '<details '.(($plan['choice']??$start)<$start?'open':'').'><summary>Abordagens anteriores ('.$start.')</summary>';
   $chosen=($plan['choice']??null)===$index;
   echo '<details '.($chosen||(!isset($plan['choice'])&&$index===$start)?'open':'').'><summary>'.($chosen?'Selecionada · ':'').h($idea['title']).'</summary><p><b>Intenção</b> · '.h($idea['intent']).'</p><p><b>Oportunidade</b> · '.h($idea['gap']).'</p><p><b>Secundárias sugeridas</b> · '.h(implode(', ',$idea['secondary'])).'</p><ul>';
   foreach($idea['outline'] as $heading)echo '<li>'.h($heading).'</li>';
   echo '</ul>';
   foreach(planLinks($idea) as $link)echo '<p>Link interno · <a target="_blank" rel="noopener" href="'.h($mount.'/p/'.$link['slug']).'">'.h($link['title']).'</a></p>';
   if(!$chosen){
    form('planning');field('','plan','hidden',$key);field('','choice','hidden',$index);
    echo '<button name="action" value="choose">Selecionar pauta</button></form>';
   }
   echo '</details>';
  }
  if($start)echo '</details>';
  form('planning');
  field('','plan','hidden',$key);
  field('','previous','hidden',count($plan['ideas']));
  echo '<label>Qual abordagem você prefere? (opcional)<input name="direction" maxlength="400" placeholder="Ex. Foque em vendas pelo WhatsApp, sem comparar ferramentas"></label>
  <div class="plan-actions"><button name="action" value="generate">Gerar 3 novas pautas com IA</button></div></form>';
  if(isset($plan['choice']))echo '<a class="btn" href="?new&plan='.$key.'">Criar artigo</a>';
 }
 echo '</section>';
}
if(!$count)echo '<p>Nenhuma pauta nesta etapa. <a href="?page=keywords">Ver pesquisas e escolher uma palavra-chave</a>.</p>';
