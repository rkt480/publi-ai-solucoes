<?php
function planKey($word){return hash('sha256',strtolower(trim($word)));}
function planRead($key,$lock=false){
 if(!preg_match('/^[a-f0-9]{64}$/D',$key))fail();
 $raw=q('SELECT payload FROM @seo WHERE slot=?'.($lock?' FOR UPDATE':''),'plan:'.$key)->fetchColumn();
 if(!$raw)fail('Pauta não encontrada.',404);
 return json_decode($raw,true,512,JSON_THROW_ON_ERROR);
}
function planStage($status,$plan){
 return match($status){
  'publicado'=>'Publicada','agendado'=>'Agendada','rascunho'=>'Em produção','encerrado'=>'Encerrada','inativo'=>'Inativa','lixeira'=>'Lixeira',
  default=>!empty($plan['planned'])?'Planejada':'Identificada'
 };
}
function planActions($key,$run=''){
 form('planning');
 field('','plan','hidden',$key);
 field('','run','hidden',$run);
 echo '<div class="plan-actions"><button name="action" value="generate">Gerar pautas com IA</button>
 <button name="action" value="create">Criar artigo</button>';
 if($run)echo '<button name="action" value="save">Salvar para depois</button>';
 else echo '<button name="action" value="schedule">Planejar</button>';
 echo '</div></form>';
}
function planPost(){
 global $mount;
 $key=val('plan');$run=val('run');$action=val('action');
 if(!in_array($action,['generate','save','create','schedule','choose'],true))fail();
 if($run!==''){
  if(!preg_match('/^[0-9a-f]{22}$/D',$run))fail();
  $report=seoRead('dfs-run:'.$run);
  foreach($report['items']??[] as $item)if(planKey($item['word'])===$key){$found=$item;break;}
  if(!isset($found))fail();
  $initial=['item'=>$found,'run'=>$run,'date'=>$report['at'],'ideas'=>[]];
  q('INSERT INTO @seo(slot,payload) VALUES(?,?) ON DUPLICATE KEY UPDATE slot=slot','plan:'.$key,json_encode($initial,JSON_THROW_ON_ERROR));
 }
 $url=$mount.'/admin?page=keywords&bank=1#plan-'.$key;
 q('START TRANSACTION');
 $plan=planRead($key,true);
 if(!empty($plan['post'])&&$action!=='generate')$url=$mount.'/admin?edit='.(int)$plan['post'];
 elseif($action==='generate'){
  $expected=count($plan['ideas']);
  if((int)val('previous')!==$expected)fail('Esta ficha mudou. Atualize a página para ver as pautas salvas.',409);
  if(strlen(val('direction'))>1600)fail('Reduza a orientação para até 400 caracteres.',422);
  if(val('confirmed')!=='1')fail('Confirme o uso da OpenAI.',422);
  if(($plan['pending']??0)>time())fail('Geração em andamento. Aguarde e reabra o banco de pautas.',409);
  $plan['pending']=time()+125;
  seoWrite('plan:'.$key,$plan);q('COMMIT');
  register_shutdown_function(function()use($key,$plan){
   if(empty(seoRead('plan:'.$key)['pending']))return;
   q('START TRANSACTION');
   $latest=planRead($key,true);
   if(($latest['pending']??null)===$plan['pending']){
    unset($latest['pending']);
    seoWrite('plan:'.$key,$latest);
   }
   q('COMMIT');
  });
  $plan['direction']=val('direction');
  aiGenerate(false,$plan);
  $url=str_replace('#plan-', '&generated='.bin2hex(random_bytes(6)).'#plan-', $url);
  header('Content-Type: application/json');exit(json_encode(['url'=>$url]));
 }elseif(in_array($action,['choose','schedule','create'],true)){
  if($action==='choose'){
   $index=(int)val('choice');
   if(!isset($plan['ideas'][$index]))fail();
   $plan['choice']=$index;
  }
  $plan['planned']=true;
  seoWrite('plan:'.$key,$plan);
  if($action==='create')$url=$mount.'/admin?new&plan='.$key;
 }
 q('COMMIT');
 if($action==='generate'){header('Content-Type: application/json');exit(json_encode(['url'=>$url]));}
 header('Location: '.$url,true,303);exit;
}
function planInput($plan){
 $profile=radarProfile();
 $data=['pesquisa'=>$plan['item'],'perfil'=>array_intersect_key($profile,array_flip(['sector','services','audience','goal','exclude']))];
 $data['acervo']=q("SELECT id,title FROM @posts WHERE kind='artigo' AND status='publicado' ORDER BY starts DESC LIMIT 60")->fetchAll();
 $data['abordagensAnteriores']=array_slice(array_column($plan['ideas'],'title'),-30);
 $data['orientacaoEditorial']=$plan['direction']??'';
 $data['artigosDoTema']=[];
 $published=[];
 foreach(planPosts($plan) as $post){
  if($post['status']==='lixeira')continue;
  $data['artigosDoTema'][]=$post['title'];
  if($post['status']==='publicado')$published[]=['id'=>$post['id'],'title'=>$post['title']];
 }
 $data['acervo']=array_slice(array_values(array_column(array_merge($published,$data['acervo']),null,'id')),0,60);
 $data['outrasPautas']=[];
 foreach(q("SELECT payload FROM @seo WHERE slot LIKE 'plan:%' ORDER BY slot LIMIT 60") as $r){
  $other=json_decode($r['payload'],true);
  if($other['item']['word']!==$plan['item']['word'])$data['outrasPautas'][]=$other['item']['word'];
 }
 return $data;
}
function planSchema(){
 $fields=['title'=>['type'=>'string'],'intent'=>['type'=>'string'],'gap'=>['type'=>'string'],
  'secondary'=>['type'=>'array','items'=>['type'=>'string']],'outline'=>['type'=>'array','items'=>['type'=>'string']],
  'links'=>['type'=>'array','items'=>['type'=>'integer']]];
 $idea=['type'=>'object','properties'=>$fields,'required'=>array_keys($fields),'additionalProperties'=>false];
 return ['type'=>'object','properties'=>['ideas'=>['type'=>'array','items'=>$idea]],'required'=>['ideas'],'additionalProperties'=>false];
}
function planResult($text,$data){
 $ideas=json_decode($text,true)['ideas']??[];
 if(count($ideas)!==3)fail('A resposta não trouxe as três pautas. Confira o banco antes de repetir.',502);
 foreach($ideas as &$idea){
  $idea['links']=array_values(array_unique(array_intersect($idea['links'],array_column($data['acervo'],'id'))));
 }
 $key=planKey($data['pesquisa']['word']);
 q('START TRANSACTION');
 $plan=planRead($key,true);
 $normalize=fn($title)=>implode(' ',termsOf($title));
 $seen=array_fill_keys(array_map($normalize,array_merge(array_column($plan['ideas'],'title'),$data['artigosDoTema']??[])),true);
 foreach($ideas as $proposal){
  $title=$normalize($proposal['title']);
  if($title===''||isset($seen[$title])){
   q('ROLLBACK');
   fail('A IA repetiu um título. As pautas anteriores foram mantidas. Tente indicar outro foco antes de gerar novamente.',422);
  }
  $seen[$title]=true;
 }
 $plan['ideas']=array_merge($plan['ideas'],$ideas);
 unset($plan['pending']);
 seoWrite('plan:'.$key,$plan);q('COMMIT');
}
function planLinks($idea){
 $links=[];
 foreach(array_slice($idea['links']??[],0,3) as $id){
  $p=q("SELECT title,slug FROM @posts WHERE id=? AND status='publicado' AND kind='artigo'",$id)->fetch();
  if($p)$links[]=$p;
 }
 return $links;
}
function planBrief($plan){
 $cfg=radarProfile();$word=$plan['item']['word'];
 $text="Palavra-chave principal: $word. Segmento: ".$cfg['sector'].". Público: ".$cfg['audience'].'. Objetivo: '.($cfg['goal']==='leads'?'atrair clientes':'informar o leitor').'.';
 if(isset($plan['choice'])){
  $idea=$plan['ideas'][$plan['choice']];
  $text.="\nTítulo: ".$idea['title']."\nIntenção: ".$idea['intent']."\nOportunidade: ".$idea['gap']."\nSecundárias: ".implode(', ',$idea['secondary'])."\n".implode("\n",$idea['outline']);
  foreach(planLinks($idea) as $link)$text.="\nReferência interna: ".$link['title'];
 }
 $existing=array_column(planPosts($plan),'title');
 if($existing)$text.="\nEscreva um artigo complementar com intenção própria. Evite repetir os assuntos destes artigos: ".implode(' | ',$existing);
 return $text;
}

function planArticles($plan){
 $links=$plan['related']??[];
 if(isset($plan['post']))$links[$plan['originalChoice']??$plan['choice']??'main']=(int)$plan['post'];
 return $links;
}
function planTarget($plan,$token){
 if($token==='main'){
  if(isset($plan['post']))fail('O artigo principal já foi criado. Escolha outra abordagem no banco de pautas.',409);
  return null;
 }
 if(!preg_match('/^(0|[1-9][0-9]{0,7})$/D',$token)||!isset($plan['ideas'][$token]))fail('Pauta inválida.',422);
 if(isset(planArticles($plan)[$token]))fail('Esta abordagem já tem um artigo. Abra o banco de pautas.',409);
 return (int)$token;
}
function planAttach(&$plan,$token,$id){
 $index=planTarget($plan,$token);
 if(isset($plan['post']))$plan['related'][$index]=(int)$id;
 else{
  $plan['post']=(int)$id;
  if($index===null)unset($plan['choice']);
  else $plan['choice']=$index;
 }
}
function planPosts($plan){
 $ids=array_values(planArticles($plan));
 if(!$ids)return [];
 $marks=implode(',',array_fill(0,count($ids),'?'));
 return q("SELECT id,title,slug,status FROM @posts WHERE id IN ($marks) ORDER BY id",...$ids)->fetchAll();
}

function planTerms($text){
 $words=array_values(keywordSet($text));
 sort($words);
 return $words;
}
function planRisk($word,$title,$intent,$catalog,$skip=0){
 $topic=planTerms($word);$headline=planTerms($title);
 $angle=array_diff($headline,$topic);
 $purpose=array_diff(planTerms($intent),$topic);
 $hits=[];
 foreach($catalog as $id=>$other){
  if($id==$skip||!in_array($other['status'],['publicado','agendado','rascunho'],true))continue;
  $same=$topic&&$topic===$other['focusTerms'];
  $similar=$topic&&count($topic)>=2&&relatedScore($topic,$other['focusTerms'])>=.65;
  $inTitle=$topic&&!array_diff($topic,$other['headline']);
  $equal=$headline&&$headline===$other['headline'];
  if(!$same&&!$similar&&!$inTitle&&!$equal)continue;
  $overlap=array_diff($other['headline'],$topic);
  $shared=array_intersect($angle,$overlap);
  $strong=$shared&&relatedScore($angle,$overlap)>=.5;
  $purposeMatch=array_intersect($purpose,$other['context']);
  $level=($equal||$strong)?2:1;
  $reason=$equal?'Praticamente o mesmo título':($same?'Mesma palavra-chave principal':($similar?'Palavras-chave semelhantes':'Tema presente no título'));
  if($shared)$reason.=' · foco em comum: '.implode(', ',array_slice($shared,0,4));
  if(count($purposeMatch)>=2){
   $reason.=' · termos da intenção no conteúdo: '.implode(', ',array_slice($purposeMatch,0,4));
   if($shared)$level=2;
  }
  $hits[]=[$level,$id,$reason];
 }
 usort($hits,fn($a,$b)=>$b[0]<=>$a[0]);
 return $hits;
}
function planWarning($word,$title,$intent,$catalog,$skip=0){
 $hits=planRisk($word,$title,$intent,$catalog,$skip);
 planRenderWarning($hits,$catalog);
}
function planRenderWarning($hits,$catalog){
 $high=($hits[0][0]??0)===2;
 echo '<div class="overlap-check" data-level="'.($hits[0][0]??0).'"><b>Canibalização · '.(!$hits?'sem coincidência detectada':($high?'risco alto':'revisar intenção')).'</b>';
 foreach(array_slice($hits,0,3) as [,$id,$why]){
  $p=$catalog[$id];
  echo '<p><a href="?edit='.(int)$id.'">'.h($p['title']).'</a> ('.h($p['status']).')<br>'.h($why).'</p>';
 }
 if($hits)echo '<p>'.($high?'Se a pergunta já foi respondida, atualize o conteúdo existente.':'Escolha uma pergunta diferente e uma palavra-chave mais específica para o artigo complementar.').'</p>';
 echo '</div>';
}
