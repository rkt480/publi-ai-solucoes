<?php
function searchPost($url,$body,$token=''){
 $ch=curl_init($url);
 curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>12,
 CURLOPT_HTTPHEADER=>is_string($body)?['Content-Type: application/x-www-form-urlencoded']:array_filter(['Content-Type: application/json',$token?'Authorization: Bearer '.$token:'']),
 CURLOPT_POSTFIELDS=>is_string($body)?$body:json_encode($body)]);
 $out=curl_exec($ch);
 return [curl_getinfo($ch,CURLINFO_RESPONSE_CODE),json_decode($out?:'{}',true)];
}
function notifyIndex(){
 global $base,$options;
 if(empty($options['indexKey'])||!function_exists('curl_init'))return;
 $state=seoRead('index-state');
 if(($state['retry']??0)>time())return;
 $revision=$base.'|'.q('SELECT revision FROM @settings WHERE id=1')->fetchColumn();
 if(($state['revision']??'')===$revision)return;
 $prior=$state['urls']??[];$now=[];
 foreach(publishedSeo() as $row)if($row['indexable'])$now[$row['loc']]=$row['updated'];
 $batch=array_slice(array_keys(array_diff_assoc($now,$prior)+array_diff_key($prior,$now)),0,100);
 $batch=array_values(array_filter($batch,fn($url)=>str_starts_with($url,$base.'/')));
 $prior=array_filter($prior,fn($url)=>str_starts_with($url,$base.'/'),ARRAY_FILTER_USE_KEY);
 if(!$batch){seoWrite('index-state',['urls'=>$prior,'revision'=>$revision,'result'=>$state['result']??'Nenhuma alteração']);return;}
 $key=$options['indexKey'];
 [$code]=searchPost('https://api.indexnow.org/indexnow',['host'=>parse_url($base,PHP_URL_HOST),'key'=>$key,'keyLocation'=>$base.'/'.$key.'.txt','urlList'=>$batch]);
 $ok=in_array($code,[200,202]);
 if($ok)foreach($batch as $url){
  if(isset($now[$url]))$prior[$url]=$now[$url];else unset($prior[$url]);
 }
 seoWrite('index-state',['urls'=>$prior,'retry'=>$ok?0:time()+3600,'result'=>nowLocal().' · HTTP '.$code.' · '.count($batch).' URL(s)']);
}
function googleReport($slug){
 global $base,$c;
 $file=ROOT.'/config/search-console.json';
 if(!is_readable($file)||!function_exists('openssl_sign')||!function_exists('curl_init'))fail('Configure a conta de serviço do Search Console, OpenSSL e cURL.',422);
 $key=json_decode(file_get_contents($file),true);
 $enc=fn($s)=>rtrim(strtr(base64_encode($s),'+/','-_'),'=');
 $jwt=$enc(json_encode(['alg'=>'RS256','typ'=>'JWT'])).'.'.$enc(json_encode(['iss'=>$key['client_email'],'scope'=>'https://www.googleapis.com/auth/webmasters.readonly','aud'=>'https://oauth2.googleapis.com/token','iat'=>time(),'exp'=>time()+900]));
 if(!openssl_sign($jwt,$sig,$key['private_key'],OPENSSL_ALGO_SHA256))fail('Confira a credencial da conta de serviço.');
 [$code,$auth]=searchPost('https://oauth2.googleapis.com/token',http_build_query(['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$jwt.'.'.$enc($sig)]));
 if($code!==200)fail('Google não autorizou o acesso. Confira a conta de serviço.');
 $property=($c['GSC_PROPERTY']??'')?:$base.'/';
 $token=$auth['access_token'];
 if($slug){
  if(!preg_match('/^[a-z0-9-]+$/D',$slug))fail();
  [$code,$data]=searchPost('https://searchconsole.googleapis.com/v1/urlInspection/index:inspect',['siteUrl'=>$property,'inspectionUrl'=>$base.'/p/'.$slug,'languageCode'=>'pt-BR'],$token);
  $result=$data['inspectionResult']['indexStatusResult']??[];
  if($code!==200)fail('Confira as permissões do Search Console para esta propriedade.');
  return [$slug.': '.($result['coverageState']??'Sem informação').' · '.($result['lastCrawlTime']??'Sem data de rastreamento')];
 }
 [$code,$data]=searchPost('https://www.googleapis.com/webmasters/v3/sites/'.rawurlencode($property).'/searchAnalytics/query',['startDate'=>date('Y-m-d',strtotime('-30 days')),'endDate'=>date('Y-m-d',strtotime('-3 days')),'dimensions'=>['query'],'rowLimit'=>25,'dimensionFilterGroups'=>[['filters'=>[['dimension'=>'page','operator'=>'contains','expression'=>$base.'/']]]]],$token);
 if($code!==200)fail('Confira a API e o acesso à propriedade no Search Console.');
 seoWrite('gsc:'.date('Ymd'),['at'=>nowLocal(),'base'=>$base,'queries'=>$data['rows']??[]]);
 seoWrite('search-summary',['at'=>nowLocal(),'base'=>$base,'queries'=>$data['rows']??[]]);
 return array_map(fn($r)=>$r['keys'][0].' · '.$r['clicks'].' cliques · '.$r['impressions'].' impressões · posição média '.round($r['position'],1),$data['rows']??[])?:['Sem dados no período.'];
}
