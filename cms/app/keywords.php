<?php
function radarProfile(){
 return seoRead('dfs-profile')+['sector'=>'Inteligência artificial e automação comercial','audience'=>'Pequenas empresas, empresários, gestores comerciais','services'=>'CRM, automação de WhatsApp, agentes de IA, captação de clientes, marketing digital','goal'=>'leads','exclude'=>''];
}
function radarReturn($message,$report=''){
 global $mount;
 $_SESSION['flash']=$message;
 $page=val('op')==='dfs-profile'?'dataforseo':'keywords';
 header('Location: '.$mount.'/admin?page='.$page.($report?'&run='.$report:''),true,303);exit;
}
function radarPost(){
 $cfg=seoRead('dfs-profile');
 if(val('op')==='dfs-profile'){
  foreach(['sector','audience','services','exclude','goal'] as $k)$cfg[$k]=val($k);
  if(isset($_POST['removeDfs']))unset($cfg['auth']);
  elseif(val('loginDfs')||val('passwordDfs')){
   if(!val('loginDfs')||!val('passwordDfs')||str_contains(val('loginDfs'),':'))radarReturn('Preencha o login e a senha de API juntos.');
   try{$cfg['auth']=aiSeal(val('loginDfs').':'.val('passwordDfs'),aiSecret(true));}
   catch(AiConfigIssue $e){radarReturn($e->getMessage());}
  }
  seoWrite('dfs-profile',$cfg);audit('Perfil de pesquisa atualizado');radarReturn('Configurações salvas. Nenhuma pesquisa foi cobrada.');
 }
 if(!isset($_SESSION['dfsNonce'])||!hash_equals($_SESSION['dfsNonce'],val('nonce')))radarReturn('Pedido já enviado ou expirado. Abra o histórico antes de repetir.');
 unset($_SESSION['dfsNonce']);
 $seed=val('seed');$limit=(int)val('limit');
 if(!$seed||strlen($seed)>200||!in_array($limit,[25,50,100],true)||empty($cfg['auth'])||empty($cfg['sector'])||empty($_POST['confirmDfs']))radarReturn('Confira o perfil, o tema e a confirmação da consulta.');
 if(!function_exists('curl_init'))radarReturn('Ative cURL no PHP.');
 try{$auth=aiOpen($cfg['auth'],aiSecret());}catch(AiConfigIssue $e){radarReturn('Confira as credenciais da API e o arquivo privado de criptografia.');}
 $ch=curl_init('https://api.dataforseo.com/v3/dataforseo_labs/google/keyword_suggestions/live');
 curl_setopt_array($ch,[CURLOPT_USERPWD=>$auth,CURLOPT_HTTPAUTH=>CURLAUTH_BASIC,CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode([['keyword'=>$seed,'language_code'=>'pt','location_code'=>2076,'limit'=>$limit,'include_seed_keyword'=>true,'include_serp_info'=>true,'order_by'=>['keyword_info.search_volume,desc']]],JSON_THROW_ON_ERROR),CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>40,CURLOPT_CONNECTTIMEOUT=>8]);
 $reply=json_decode(curl_exec($ch)?:'{}',true);
 $http=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
 $task=$reply['tasks'][0]??[];
 $code=$task['status_code']??$reply['status_code']??0;
 if($http!==200||!in_array($code,[20000,40102])||!isset($task['status_code']))radarReturn("Consulta não concluída (HTTP $http, API $code). Confira credenciais, saldo e histórico do provedor antes de repetir.");
 $items=[];
 foreach($task['result']??[] as $result){
  foreach(array_merge([$result['seed_keyword_data']??null],$result['items']??[]) as $item){
   if(empty($item['keyword']))continue;
   $history=$item['keyword_info']['monthly_searches']??[];
   usort($history,fn($a,$b)=>[$b['year'],$b['month']]<=>[$a['year'],$a['month']]);
   $months=array_slice(array_column($history,'search_volume'),0,6);
   $trend=null;
   if(count($months)===6&&!in_array(null,$months,true)&&($prior=array_sum(array_slice($months,3)))>0)$trend=round(100*(array_sum(array_slice($months,0,3))/$prior-1));
   $items[$item['keyword']]=['word'=>$item['keyword'],'volume'=>$item['keyword_info']['search_volume']??null,'kd'=>$item['keyword_properties']['keyword_difficulty']??null,'intent'=>$item['search_intent_info']['main_intent']??'','trend'=>$trend];
  }
 }
 $id=date('YmdHis').bin2hex(random_bytes(4));
 seoWrite('dfs-run:'.$id,['seed'=>$seed,'at'=>nowLocal(),'cost'=>$task['cost']??$reply['cost']??null,'items'=>array_values($items)]);
 audit('Pesquisa manual DataForSEO');radarReturn($items?'Consulta salva no histórico.':'Consulta sem sugestões disponíveis.',$id);
}
function radarDiagnose($results,$cfg){
 $profile=keywordSet(implode(' ',array_intersect_key($cfg,array_flip(['sector','audience','services']))));
 $exclude=keywordSet($cfg['exclude']??'');
 $posts=[];
 foreach(publishedSeo() as $p)$posts[]=[$p['id'],$p['title'],keywordSet($p['title']),implode(' ',termsOf($p['info']['focus']??''))];
 foreach($results as &$r){
  $words=keywordSet($r['word']);$key=implode(' ',termsOf($r['word']));
  $hits=array_intersect($words,$profile);
  $fit=count($hits)/max(1,count($words));
  $blocked=array_intersect($words,$exclude);
  $vol=$r['volume'];$kd=$r['kd'];
  $r['match']=null;
  foreach($posts as [$id,$title,$tokens,$focus]){
   if(($key&&$key===$focus)||relatedScore($words,$tokens)>=.65){$r['match']=[$id,$title];break;}
  }
  $target=$cfg['goal']==='leads'?['commercial','transactional']:['informational'];
  $intent=in_array($r['intent'],$target,true);
  $r['score']=($vol===null||$kd===null)?null:round(40*$fit+25*min(1,log10(1+$vol)/4)+25*(1-$kd/100)+10*$intent);
  $r['decision']=match(true){
   (bool)$blocked||!$hits=>'Fora do foco',
   (bool)$r['match']=>'Revisar artigo',
   $r['score']===null=>'Validar dados',
   $vol<1||$fit<.4||$r['score']<50=>'Explorar depois',
   default=>'Criar pauta'
  };
  $r['reason']=$blocked?'Termos excluídos: '.implode(', ',$blocked):($hits?'Afinidade com '.implode(', ',$hits):'Sem termos em comum com o perfil');
  $r['reason'].=$intent?' · intenção alinhada ao objetivo':' · confira a intenção';
  if($kd!==null)$r['reason'].=$kd<=30?' · menor dificuldade estimada':($kd>60?' · competição orgânica alta':' · dificuldade intermediária');
 }
 unset($r);
 $order=['Criar pauta'=>0,'Revisar artigo'=>1,'Validar dados'=>2,'Explorar depois'=>3,'Fora do foco'=>4];
 usort($results,fn($a,$b)=>[$order[$a['decision']],-$a['score']]<=>[$order[$b['decision']],-$b['score']]);
 return $results;
}
