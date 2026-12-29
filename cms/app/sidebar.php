<?php
function icon($id){return '<i aria-hidden="true" data-lucide="'.$id.'"></i>';}
$writing=isset($_GET['new'])||isset($_GET['edit']);
$page=$writing?'write':($_GET['page']??'posts');
$groups=['Publicação'=>['posts'=>['file-text','Conteúdos'],'schedule'=>['calendar-days','Agendados']],
'Desempenho'=>['metrics'=>['eye','Visualizações']],
'Administração'=>['account'=>['user-round','Minha conta']]];
if($write)$groups['Publicação']['write']=['square-pen','Criar conteúdo'];
if($publish)$groups['Publicação']['banners']=['image','Banners'];
if($admin&&$page==='ideas'){ $page='keywords';$_GET['bank']=1; }
if($admin){
 $groups['Desempenho']['keywords']=['search','Palavras-chave'];
 $groups['Desempenho']['growth']=['layout-dashboard','Painel e relatórios'];
 $groups['Desempenho']['quality']=['clipboard-check','Auditoria editorial'];
 $groups['Desempenho']['central']=['target','Central de SEO'];
 $groups['Administração']['migration']=['globe','Migração de domínio'];
 $groups['Desempenho']['seo']=['chart-no-axes-combined','SEO e Analytics'];
 $groups['Administração']=['ai'=>['sparkles','OpenAI'],'dataforseo'=>['database','DataForSEO'],'users'=>['users','Usuários'],'history'=>['history','Atividade'],'settings'=>['settings','Ajustes']]+$groups['Administração'];
}
$pages=array_merge(...array_values($groups));
if(!isset($pages[$page]))fail();
if($page==='write'&&!$writing)go();
echo '<button id="toggle" aria-label="Menu" aria-controls="sidebar" aria-expanded="false">'.icon('menu').'</button><button id="shade" aria-label="Fechar menu"></button>
<aside id="sidebar"><a class="brand" href="?page=posts">Publi <span>AI</span></a><small>Gestão de conteúdo</small>
<a class="visit" href="'.h($mount).'/" target="_blank" rel="noopener">'.icon('globe').' Ver blog</a><nav>';
foreach($groups as $group=>$items){
 echo '<small>'.$group.'</small>';
 foreach($items as $key=>[$glyph,$label]){
  echo '<a href="'.($key==='write'?'?new':'?page='.$key).'" '.($page===$key?'aria-current="page"':'').'>'.icon($glyph).$label.'</a>';
 }
}
echo '</nav><footer><a href="?page=account">'.h($user['email']).'</a>';
form('logout');echo '<button aria-label="Sair" title="Sair">'.icon('log-out').'</button></form></footer></aside>';
$descriptions=[
 'dataforseo'=>'Configure a integração e o perfil usado nas pesquisas. Salvar não gera cobranças.',
 'keywords'=>'Descubra oportunidades para o seu segmento. As consultas são manuais e o diagnóstico fica salvo.',
 'growth'=>'Visitas, velocidade e oportunidades de melhoria.',
 'quality'=>'Compare publicações e identifique prioridades de revisão.',
 'banners'=>'Gerencie anúncios dentro dos artigos e acompanhe o desempenho de cada campanha.',
 'posts'=>'Encontre e organize os artigos, páginas e banners do blog.',
 'schedule'=>'Confira os próximos conteúdos em ordem de publicação.',
 'metrics'=>'Acessos acumulados às páginas e aos artigos, incluindo visitas repetidas.',
 'seo'=>'Configure a medição do blog e os redirecionamentos de artigos.',
 'ai'=>'Defina como o assistente gera textos e sugestões de SEO.',
 'users'=>'Consulte a equipe e cadastre novos usuários.',
 'history'=>'Últimas 30 ações registradas no painel.',
 'settings'=>'Personalize o nome exibido no blog.',
 'account'=>$role.' · '.$user['email']
];
echo '<main class="'.$page.'"><small>'.($writing?'Publicação':h(array_key_first(array_filter($groups,fn($items)=>isset($items[$page]))))).'</small>';
echo '<h1>'.($writing&&isset($_GET['edit'])?'Editar conteúdo':$pages[$page][1]).'</h1>';
if(isset($descriptions[$page]))echo '<p class="lead">'.h($descriptions[$page]).'</p>';
if(isset($_SESSION['flash'])){echo '<p role="status" class="success">'.h($_SESSION['flash']).'</p>';unset($_SESSION['flash']);}

if($admin&&isset($_SESSION['dfsAlert'])){
 [$message,$verify]=$_SESSION['dfsAlert'];
 unset($_SESSION['dfsAlert']);
 echo '<p role="alert" class="success" style="background:#fff0e5;color:#853408">'.h($message);
 if($verify)echo ' <a style="color:inherit;text-decoration:underline" href="https://app.dataforseo.com/" target="_blank" rel="noopener noreferrer">Abrir DataForSEO ↗</a>';
 echo '</p>';
}
