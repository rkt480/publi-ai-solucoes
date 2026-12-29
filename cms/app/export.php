<?php
$days=in_array((int)($_GET['days']??28),[7,28,90])?(int)$_GET['days']:28;
$since=date('Y-m-d',strtotime('-'.($days-1).' days'));
$hits=q("SELECT post_id,SUM(hits) FROM @performance WHERE day>=? AND metric='views' GROUP BY post_id",$since)->fetchAll(PDO::FETCH_KEY_PAIR);
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="seo-'.$since.'.csv"');
$out=fopen('php://output','w');fwrite($out,chr(239).chr(187).chr(191));
fputcsv($out,['Desde','Título','URL','Visitas locais','Termo principal','Sitemap','Revisar'],';','"','');
foreach(editorialRows() as $r){
 $line=[$since,$r['title'],$r['loc'],$hits[$r['id']]??0,$r['key'],$r['indexable']?'Sim':'Não',implode(' | ',$r['notes'])];
 fputcsv($out,array_map(fn($v)=>preg_match('/^\s*[=+@-]/',$v)?"'".$v:$v,$line),';','"','');
}
exit;
