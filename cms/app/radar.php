<?php
$cfg=seoRead('dfs-profile')+['sector'=>'Inteligência artificial e automação comercial','audience'=>'Pequenas empresas, empresários, gestores comerciais','services'=>'CRM, automação de WhatsApp, agentes de IA, captação de clientes, marketing digital','goal'=>'leads','exclude'=>''];
$ready=!empty($cfg['auth']);
echo '<details '.(!$ready?'open':'').'><summary>Perfil do negócio e DataForSEO · '.($ready?'credenciais salvas':'configurar').'</summary>';
form('dfs-profile');
foreach(['sector'=>'Segmento','audience'=>'Clientes que você quer atrair','services'=>'Serviços e temas, separados por vírgulas','exclude'=>'Palavras a evitar'] as $k=>$label)field($label,$k,'text',$cfg[$k]);
echo '<label>Objetivo<select name="goal"><option value="leads">Atrair potenciais clientes</option><option value="traffic" '.($cfg['goal']==='traffic'?'selected':'').'>Aumentar audiência</option></select></label>';
echo '<p>Use as credenciais de API do DataForSEO. Deixe ambos os campos vazios para manter as credenciais salvas.</p>';
field('Login da API','loginDfs');
echo '<label>Senha da API<input name="passwordDfs" type="password" autocomplete="new-password"></label><label class="check"><input type="checkbox" name="removeDfs"> Remover credenciais</label>';
submitForm('Salvar perfil sem pesquisar');echo '</details>';
$search=seoRead('search-summary');
$queries=[];
if(($search['base']??'')===$base)foreach($search['queries']??[] as $r)$queries[implode(' ',termsOf($r['keys'][0]))]=$r;
$previous=[];
foreach(q("SELECT payload FROM @seo WHERE slot LIKE 'gsc:%' ORDER BY slot DESC LIMIT 90") as $log){
 $snapshot=json_decode($log['payload'],true);
 if(($snapshot['base']??'')!==$base||strtotime($snapshot['at'])>strtotime(($search['at']??'now').' -28 days'))continue;
 foreach($snapshot['queries'] as $qrow)$previous[implode(' ',termsOf($qrow['keys'][0]))]=$qrow;
 $lastDate=$snapshot['at'];break;
}
$seeds=array_map('trim',explode(',',$cfg['services']));
foreach(publishedSeo() as $r)if(!empty($r['info']['focus']))$seeds[]=$r['info']['focus'];
foreach($queries as $r)$seeds[]=$r['keys'][0];
$segments=array_filter(array_map('trim',explode(',',$cfg['audience'])));
$audience=reset($segments);
if($audience)foreach(array_slice($seeds,0,3) as $service)if($service)$seeds[]=$service.' para '.$audience;
$seeds=array_unique(array_filter($seeds));
echo '<h2>Por onde começar</h2><p>Escolha um tema do seu perfil ou do acervo. Estes pontos de partida ainda não foram validados por volume.</p>';
foreach(array_slice($seeds,0,12) as $seed)echo '<a class="btn" href="?page=keywords&seed='.rawurlencode($seed).'#research">'.h($seed).'</a>';
echo '<section id="research"><h2>Nova pesquisa · Brasil / Português</h2>';
form('dfs-run');
$_SESSION['dfsNonce']??=bin2hex(random_bytes(16));
field('','nonce','hidden',$_SESSION['dfsNonce']);
field('Tema inicial','seed','text',is_string($_GET['seed']??null)?($_GET['seed']??''):reset($seeds));
echo '<label>Variações e custo estimado<select name="limit">';
foreach([25,50,100] as $n)echo '<option value="'.$n.'">Até '.$n.' · US$ '.number_format(.012+.00012*($n+1),5,',','.').' estimados com o termo inicial</option>';
echo '</select></label><p>A tarifa pode mudar. O histórico não gera novas cobranças.</p>';
if($ready){
 echo '<label class="check"><input type="checkbox" name="confirmDfs" required> Autorizo esta consulta paga ao DataForSEO</label>';
 submitForm('Pesquisar agora');
}else echo '<p>Salve as credenciais acima para liberar a pesquisa.</p></form>';
echo '</section>';
$run=is_string($_GET['run']??null)?($_GET['run']??''):'';
$history=q("SELECT slot,JSON_UNQUOTE(JSON_EXTRACT(payload,'$.seed')) term,JSON_UNQUOTE(JSON_EXTRACT(payload,'$.at')) moment FROM @seo WHERE slot LIKE 'dfs-run:%' ORDER BY slot DESC")->fetchAll();
if(!$history)return;
echo '<form method="get"><input type="hidden" name="page" value="keywords"><label>Pesquisas salvas<select name="run">';
if(!$run)$run=substr($history[0]['slot'],8);
foreach($history as $record){
 $key=substr($record['slot'],8);
 echo '<option value="'.h($key).'" '.($key===$run?'selected':'').'>'.h($record['moment'].' · '.$record['term']).'</option>';
}
echo '</select></label><button>Abrir diagnóstico salvo</button></form>';
if(!preg_match('/^[0-9a-f]{22}$/D',$run))return;
$report=seoRead('dfs-run:'.$run);
if(!$report)return;
$items=radarDiagnose($report['items'],$cfg);
echo '<h2>'.h($report['seed']).'</h2><p>'.h($report['at']).' · '.count($items).' termos · custo informado: '.(isset($report['cost'])?'US$ '.h($report['cost']):'indisponível').'</p>';
echo '<details><summary>Como interpretar o diagnóstico</summary><p>A nota editorial usa até 40 pontos de termos em comum com o perfil, 25 de volume em escala logarítmica, 25 de facilidade orgânica e 10 de intenção alinhada. Não representa chance de posição no Google. A tendência compara os três meses mais recentes com os três anteriores. O diagnóstico considera seu perfil e acervo atuais.</p><p>Revise temas parecidos antes de publicar. O Search Console mostra a última amostra importada de até 25 consultas. Ausência na amostra não indica tráfego zero.</p></details>';
if($queries)echo '<p>Search Console · coleta em '.h($search['at']).'</p>';
echo '<a href="?page=central">Atualizar dados do Google na Central de SEO ↗</a>';
$intents=['commercial'=>'Comercial','informational'=>'Informativa','transactional'=>'Transacional','navigational'=>'Navegação'];
foreach($items as $i=>$r){
 $word=$r['word'];$google=$queries[implode(' ',termsOf($word))]??null;
 $volume=isset($r['volume'])?number_format($r['volume'],0,',','.'):'—';
 echo '<details '.($i<3?'open':'').'><summary>'.h($word).' · '.$r['decision'].' · '.(isset($r['score'])?$r['score'].'/100':'dados parciais').'</summary>';
 echo '<p><b>'.$volume.'</b> buscas/mês estimadas · Dificuldade '.($r['kd']??'—').' / 100 · '.($intents[$r['intent']]??'Intenção desconhecida').' · Tendência '.(isset($r['trend'])?$r['trend'].'%':'—').'</p><p>'.h($r['reason']).'</p>';
 if($google)echo '<p>Seu blog · '.$google['impressions'].' impressões · '.$google['clicks'].' cliques · posição média '.round($google['position'],1).'</p>';
 $before=$previous[implode(' ',termsOf($word))]??null;
 if($google&&$before)echo '<p>Comparação com '.h($lastDate).' · cliques '.sprintf('%+d',$google['clicks']-$before['clicks']).' · impressões '.sprintf('%+d',$google['impressions']-$before['impressions']).' · posição anterior '.round($before['position'],1).'</p>';
 if($r['match'])echo '<p>Possível sobreposição · <a href="?edit='.$r['match'][0].'">'.h($r['match'][1]).' ↗</a></p>';
 $prompt='Tema: '.$word.'. Público: '.$cfg['audience'].'. Segmento: '.$cfg['sector'].'. Objetivo: '.($cfg['goal']==='leads'?'atrair clientes':'informar o leitor').'. Responda à intenção de busca sem inventar dados.';
 echo '<a class="btn" href="?new&pauta='.rawurlencode($prompt).'&focus='.rawurlencode($word).'">Usar no editor</a> <a class="btn" href="?page=keywords&seed='.rawurlencode($word).'#research">Explorar variações</a></details>';
}
