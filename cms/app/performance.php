<?php
function recordMetric(){
 global $base;
 if($_SERVER['REQUEST_METHOD']!=='POST'||($_SERVER['HTTP_ORIGIN']??'')!=='https://'.parse_url($base,PHP_URL_HOST))fail();
 $metric=$_POST['name']??'';
 $value=$_POST['value']??null;
 if(!in_array($metric,['LCP','CLS','INP','TTFB'],true)||!is_numeric($value)||$value<0)fail();
 $step=['CLS'=>0.01,'LCP'=>100,'INP'=>20,'TTFB'=>50][$metric];
 $bucket=(int)min(500,ceil($value/$step));
 $post=(int)($_POST['post']??-1);
 if($post!==0&&!q("SELECT id FROM @posts WHERE id=? AND status='publicado' AND kind!='banner'",$post)->fetchColumn())fail();
 q('INSERT INTO @performance(day,post_id,metric,bucket) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE hits=hits+1',date('Y-m-d'),$post,$metric,$bucket);
 http_response_code(204);exit;
}
function speedReport($rows,$since){
 $titles=[0=>'Página inicial'];
 foreach($rows as $row)$titles[$row['id']]=$row['title'];
 $sets=[];
 foreach(q('SELECT post_id,metric,bucket,SUM(hits) n FROM @performance WHERE day>=? GROUP BY post_id,metric,bucket ORDER BY bucket',$since) as $r)$sets[$r['post_id']][$r['metric']][$r['bucket']]=$r['n'];
 echo '<h2>Velocidade e estabilidade</h2><p>Percentil 75 aproximado por página. LCP e TTFB medem carregamento, INP mede resposta e CLS mede deslocamentos visuais.</p>';
 if(!$sets)echo '<p>Aguardando visitas com medições compatíveis.</p>';
 foreach($sets as $id=>$metrics){
  echo '<h3>'.h($titles[$id]??'Conteúdo arquivado').'</h3>';
  foreach($metrics as $key=>$hist){
   $total=array_sum($hist);$sum=0;
   foreach($hist as $b=>$n){$sum+=$n;if($sum>=$total*.75)break;}
   $value=$b*['CLS'=>0.01,'LCP'=>100,'INP'=>20,'TTFB'=>50][$key];
   $ok=$value<=['CLS'=>.1,'LCP'=>2500,'INP'=>200,'TTFB'=>800][$key];
   echo '<div class="entry"><strong>'.$key.'</strong><span>'.($b===500?'≥ ':'').$value.($key==='CLS'?'':' ms').' · '.$total.' amostras</span><span class="badge '.($ok?'publicado':'agendado').'">'.($ok?'Bom':'Revisar').'</span></div>';
  }
 }
}
