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
 if(!empty($plan['post']))$url=$mount.'/admin?edit='.(int)$plan['post'];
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
 $seen=array_fill_keys(array_map($normalize,array_column($plan['ideas'],'title')),true);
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
 return $text;
}
