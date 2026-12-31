<?php
$bank=isset($_GET['bank']);
echo '<nav class="plan-actions" aria-label="Pesquisa e planejamento"><a class="btn" href="?page=keywords" '.(!$bank?'aria-current="page"':'').'>Pesquisa</a><a class="btn" href="?page=keywords&bank=1" '.($bank?'aria-current="page"':'').'>Banco de pautas</a></nav>';
if($bank){require ROOT.'/app/plan-bank.php';return;}
$plans=q("SELECT slot FROM @seo WHERE slot LIKE 'plan:%'")->fetchAll(PDO::FETCH_COLUMN);
$cfg=radarProfile();
$ready=!empty($cfg['auth'])&&!empty($cfg['sector']);
unset($cfg['auth']);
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
$services=array_values(array_filter(array_map('trim',explode(',',$cfg['services']))));
$groups=['Serviços do perfil'=>$services,'Palavras-chave de conteúdos publicados'=>[],'Buscas do Search Console'=>[],'Serviço + público do perfil'=>[]];
foreach(publishedSeo() as $r)if(!empty($r['info']['focus']))$groups['Palavras-chave de conteúdos publicados'][]=$r['info']['focus'];
foreach($queries as $r)$groups['Buscas do Search Console'][]=$r['keys'][0];
$audience=trim(explode(',',$cfg['audience'])[0]);
if($audience!=='')foreach(array_slice($services,0,3) as $service)$groups['Serviço + público do perfil'][]=$service.' para '.$audience;
echo '<section id="research"><h2>Por onde começar</h2><p>Marque até 12 temas. As sugestões são automáticas e gratuitas. O volume será consultado apenas ao pesquisar.</p>';
form('dfs-run');
$_SESSION['dfsNonce']??=bin2hex(random_bytes(16));
field('','nonce','hidden',$_SESSION['dfsNonce']);
$custom=is_string($_GET['seed']??null)?trim($_GET['seed']):'';
$seen=[];
foreach($groups as $source=>$words){
 $buttons='';
 foreach(array_slice(array_unique($words),0,12) as $word){
  $key=strtolower(trim($word));
  if($key===''||isset($seen[$key]))continue;
  $seen[$key]=true;
  $buttons.='<label><input type="checkbox" name="topics[]" value="'.h($word).'">'.h($word).'</label>';
 }
 if($buttons)echo '<fieldset class="seed-list"><legend>'.h($source).'</legend>'.$buttons.'</fieldset>';
}
echo '<h2>Nova pesquisa · Brasil / Português</h2><label>Outros temas (separe por vírgula, ponto e vírgula ou quebra de linha)<textarea rows="2" name="seed">'.h($custom).'</textarea></label>';
echo '<label>Variações por tema<select name="limit">';
foreach([25,50,100] as $n)echo '<option value="'.$n.'" data-price="'.(1200+12*($n+1)).'">Até '.$n.' por tema</option>';
echo '</select></label><input type="hidden" name="seedCount"><ul id="dfsPreview"></ul><p id="dfsTotal" role="status"></p><p>Cada tema gera uma consulta. A tarifa pode mudar. Abrir o histórico é gratuito.</p>';
if($ready){
 echo '<label class="check"><input type="checkbox" name="confirmDfs" required> Autorizo as consultas pagas dos temas selecionados</label><noscript>Ative o JavaScript para conferir a estimativa.</noscript><button disabled>Pesquisar agora</button></form>';
}else echo '<p>Para liberar a pesquisa, configure a integração em <a href="?page=dataforseo">Administração → DataForSEO</a>.</p></form>';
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
if(!empty($report['failed']))echo '<p role="alert">Resultado parcial. Sem confirmação para '.h(implode(', ',$report['failed'])).'. Confira o histórico do provedor antes de repetir. O custo informado pode estar incompleto.</p>';
echo '<details><summary>Como interpretar o diagnóstico</summary><p>A nota editorial usa até 40 pontos de termos em comum com o perfil, 25 de volume em escala logarítmica, 25 de facilidade orgânica e 10 de intenção alinhada. Não representa chance de posição no Google. A tendência compara os três meses mais recentes com os três anteriores. O diagnóstico considera seu perfil e acervo atuais.</p><p>Revise temas parecidos antes de publicar. O Search Console mostra a última amostra importada de até 25 consultas. Ausência na amostra não indica tráfego zero.</p></details>';
if($queries)echo '<p>Search Console · coleta em '.h($search['at']).'</p>';
echo '<a href="?page=central">Atualizar dados do Google na Central de SEO ↗</a>';
$intents=['commercial'=>'Comercial','informational'=>'Informativa','transactional'=>'Transacional','navigational'=>'Navegação'];
foreach($items as $i=>$r){
 $word=$r['word'];$google=$queries[implode(' ',termsOf($word))]??null;
 $volume=isset($r['volume'])?number_format($r['volume'],0,',','.'):'—';
 echo '<details '.($i<3?'open':'').'><summary>'.h($word).' · '.$r['decision'].' · '.(isset($r['score'])?$r['score'].'/100':'dados parciais').'</summary>';
 echo '<p><b>'.$volume.'</b> buscas/mês estimadas · Dificuldade '.($r['kd']??'—').' / 100 · '.($intents[$r['intent']]??'Intenção desconhecida').' · Tendência '.(isset($r['trend'])?$r['trend'].'%':'—').'</p><p>'.h($r['reason']).'</p>';
 if(count($report['seeds']??[])>1)echo '<p>Origem · '.h(implode(', ',$r['sources'])).'</p>';
 if($google)echo '<p>Seu blog · '.$google['impressions'].' impressões · '.$google['clicks'].' cliques · posição média '.round($google['position'],1).'</p>';
 $before=$previous[implode(' ',termsOf($word))]??null;
 if($google&&$before)echo '<p>Comparação com '.h($lastDate).' · cliques '.sprintf('%+d',$google['clicks']-$before['clicks']).' · impressões '.sprintf('%+d',$google['impressions']-$before['impressions']).' · posição anterior '.round($before['position'],1).'</p>';
 if($r['match'])echo '<p>Possível sobreposição · <a href="?edit='.$r['match'][0].'">'.h($r['match'][1]).' ↗</a></p>';
 $key=planKey($word);
 if(in_array('plan:'.$key,$plans,true))echo '<a class="btn" href="?page=keywords&bank=1#plan-'.$key.'">Ver no banco de pautas</a> ';
 else planActions($key,$run);
 echo '<a class="btn" href="?page=keywords&seed='.rawurlencode($word).'#research">Explorar variações</a></details>';
}
