<?php
// Consultas fixas, só de leitura. O texto da pergunta nunca é executado.
function guideAnswer($text,$intent='posts',$days=30,$suggest=[]){
 global $admin,$write,$publish;
 $allowed=['posts','schedule','metrics','account'];
 if($write)$allowed[]='write';
 if($publish)$allowed[]='banners';
 if($admin)$allowed=array_merge($allowed,['dataforseo','keywords','growth','quality','central','migration','seo','ai','users','history','settings']);
 $mode='Local';$warning='';
 if(val('smart')==='1'){
  try{
   [$reply,$warning]=smartGuide(val('question'),$allowed,$days,$text);
   if($reply){
    $text=$reply['answer'];$mode='OpenAI';
    $intent=in_array($reply['page'],$allowed,true)?$reply['page']:'';
    $suggest=!empty($reply['follow'])?[$reply['follow']]:[];
   }
  }catch(Throwable $e){$warning='IA indisponível. Confira a integração OpenAI no painel.';}
 }
 $page=in_array($intent,$allowed,true)?$intent:'';
 $url=$page==='write'?'?new':($page?'?page='.$page:'');
 if($page==='growth'&&in_array($days,[7,28,90]))$url.='&days='.$days;
 header('Content-Type: application/json; charset=utf-8');
 echo json_encode(compact('text','intent','days','suggest','url','mode','warning'),JSON_UNESCAPED_UNICODE);
 exit;
}
$question=val('question');
if(preg_match('~sk-[a-z0-9_-]{12,}~i',$question))fail('Não envie credenciais.',422);
if(strlen($question)>2000)fail('Pergunta longa demais.',422);
$ask=' '.implode(' ',termsOf($question)).' ';
$page=val('screen');
$prev=val('previous');
$days=max(1,min(90,(int)val('days')?:30));
if(preg_match('/\b(\d{1,3}) dias?\b/',$ask,$match))$days=max(1,min(90,(int)$match[1]));
if(str_contains($ask,'hoje'))$days=1;
if(str_contains($ask,'esta semana'))$days=(int)date('N');
elseif(str_contains($ask,'semana'))$days=7;
if(preg_match('/\b(este|nesse|neste) mes\b/',$ask))$days=(int)date('j');
$from=date('Y-m-d',strtotime('-'.($days-1).' days'));
$help=[
 'dataforseo'=>'Em Administração → DataForSEO, salve o login e a senha da API e revise o perfil do negócio. Nunca envie credenciais pelo chat.',
 'keywords'=>'Em Desempenho → Palavras-chave, marque até 12 temas ou separe os temas por vírgulas ou linhas. Confira o custo total antes de autorizar uma consulta por tema. As sugestões vêm do perfil, conteúdos publicados e buscas importadas do Search Console. Abrir o histórico não gera custo. Use Salvar para depois ou Gerar pautas com IA (OpenAI paga). Para mudar o foco, use Gerar 3 novas pautas com IA e informe a abordagem desejada. No Banco de pautas, escolha uma proposta para criar o artigo. Depois, abra uma abordagem ainda não usada e clique em Criar artigo complementar. Confira o risco de canibalização na ficha e na revisão do editor.',
 'posts'=>'Conteúdos reúne artigos, páginas e banners da capa. Busque pelo título ou endereço e escolha um estado no filtro. O lápis abre o editor quando seu perfil permite.',
 'write'=>'Em Criar conteúdo, informe título e endereço curto. Escreva no editor ou use o assistente de conteúdo. Revise o SEO, selecione a situação e salve. A cópia automática não publica nem guarda o arquivo da capa.',
 'schedule'=>'Escolha Agendado no editor, defina o início em Botão e período de publicação e salve. O cron publica depois desse horário. Se houver atraso, confira o cron da Hostinger.',
 'banners'=>'Em Banners, escolha Novo banner, envie a imagem principal de 1600 × 400 px e, se quiser, a de celular de 800 × 400 px. Defina destino, posição, artigos e período. Para posição manual, insira o marcador na seção Texto do editor.',
 'metrics'=>'Visualizações mostra o total acumulado de acessos por artigo e página. Visitas repetidas e robôs podem entrar na contagem.',
 'growth'=>'Painel e relatórios reúne visitas locais, velocidade e oportunidades. Selecione o período e use Exportar CSV. O Search Console fornece os dados de busca separadamente.',
 'quality'=>'Auditoria editorial compara sequências de seis palavras e termos principais. Um alerta indica o que revisar, sem provar plágio ou competição no Google.',

 'central'=>'A Central de SEO mostra pendências locais, links internos ausentes e erros 404. O sitemap lista páginas elegíveis. Para confirmar a indexação, use Consultar Google com o Search Console conectado.',
 'seo'=>'SEO e Analytics guarda os tokens de verificação do Google e Bing, o ID G- do GA4 ou GTM- do Tag Manager e as regras 301. Para redirecionar, informe um par de slugs por linha, antigo e novo, separados por espaço.',
 'migration'=>'A migração identifica links antigos e prepara a regra 301. Simular não altera dados. A aplicação ocorre na cópia de destino, depois do backup e do ajuste de SITE_URL. Ela não transfere arquivos nem configura DNS.',
 'ai'=>'Em OpenAI, salve a chave no campo protegido e escolha os modelos. Marque a opção de equipe para liberar editores e redatores. Nunca cole a chave nesta conversa.',
 'history'=>'Atividade lista as últimas 30 ações administrativas. Para recuperar o texto de um artigo, abra o editor e procure Histórico de versões.',
 'users'=>'Em Usuários, confira os perfis da equipe ou abra Adicionar usuário para cadastrar uma pessoa.',
 'settings'=>'Ajustes permite alterar o nome do site. A identidade visual do portal fica nos arquivos do tema.',
 'account'=>'Minha conta mostra seu perfil e permite trocar a senha. Informe a atual e a nova senha de pelo menos 12 caracteres.'
];
$matches=fn($re)=>preg_match('~\b('.$re.')\b~',$ask);
$intent='';
foreach([
 'dataforseo'=>'dataforseo','keywords'=>'canibal\w*|pautas?|ideias|pesquisar palavras|volume de buscas','migration'=>'migr\w*|dominio|dns','banners'=>'banners?|anuncios?|publicidade|ctr dos banners','schedule'=>'agenda\w*|programad\w*|cron|atrasad\w*',
 'account'=>'senha|minha conta|meu perfil','users'=>'usuarios?|equipe|perfis','history'=>'atividade\w*|historico de acesso',
 'ai'=>'openai|chave|api|modelo','quality'=>'plagio|origina\w*|duplicad\w*|auditoria',
 'seo'=>'redirecion\w*|301|analytics|ga4|bing','central'=>'seo|google|index\w*|sitemap|404|links? quebrados?|discover|schema',
 'growth'=>'velocidade|lcp|inp|cls|ttfb|desempenho|relatorios?|resum\w*|numeros?|visitas?|acessos?|trafego',
 'metrics'=>'mais lid\w*|ranking|visualiz\w*|populares?','write'=>'escrever|editor|publicar|criar|capa|versoes|recuperar|rascunho automatico',
 'settings'=>'ajustes|nome do site','posts'=>'artigos?|conteudos?|publicad\w*|rascunhos?|paginas?'
] as $key=>$re)if($matches($re)){$intent=$key;break;}
if($matches('tela|aqui|essa pagina|isso|esta secao')&&!$intent)$intent=$page;
if(!$intent&&$matches('dias?|semana|mes|hoje|por que|como|mais'))$intent=$prev;
if(!$intent&&$matches('dias?|semana|mes|hoje'))$intent='growth';
$tips=['Quais são os artigos mais lidos?','O que está agendado?','Como usar esta tela?'];
if($admin)array_unshift($tips,'Resuma os últimos 30 dias');
if($matches('crm|leads?|funil|contatos?|negocios|metas?|vendas'))guideAnswer('Tenho acesso ao blog. Os dados comerciais do CRM não estão conectados a esta assistente.','',$days,$tips);
if($matches('destaques?|ultimas publicacoes'))guideAnswer('A capa usa o artigo mais recente como manchete. Do segundo ao quarto aparecem em destaque. Últimas publicações começa no quinto artigo. Páginas, banners e artigos ocultos não entram nessa sequência.','posts',$days);
if($matches('versoes|recuperar artigo|salvamento automatico'))guideAnswer('Abra um artigo em Conteúdos. No histórico, escolha Revisar e confira o texto antes de salvar. A versão anterior não substitui o artigo até você salvar.','posts',$days);
if($matches('capa')&&$write)guideAnswer('Na seção Imagem de capa, escolha um arquivo ou clique em Gerar capa pelo título. O tamanho sugerido é 1600 × 900 px. Revise o texto alternativo. A geração de imagem usa créditos da OpenAI.','write',$days);
if($matches('sair|apagar|excluir|publique|delete|mude|altere|desative|ative'))guideAnswer('Posso consultar e explicar. Não executo alterações pelo chat. '.($help[$intent]??''),$intent,$days);
if($matches('como usar esta tela'))$intent=$page;
if(!isset($help[$intent]))guideAnswer('Posso explicar as telas do blog e consultar artigos, agenda e indicadores disponíveis para seu perfil. Experimente uma destas perguntas.','',$days,$tips);
if((in_array($intent,['dataforseo','keywords','growth','quality','users','history','seo','central','ai','settings','migration'])&&!$admin)||($intent==='banners'&&!$publish)||($intent==='write'&&!$write))guideAnswer('Essa consulta exige outro perfil de acesso.','account',$days,$tips);
if($matches('como|onde|porque|por que|serve|explique|usar|significa|funciona|esta tela|aqui|isso'))guideAnswer($help[$intent],$intent,$days,$tips);
$where=$write&&!$publish?'author='.(int)$uid:'1=1';
if($intent==='schedule'){
 $rows=q("SELECT title,starts FROM @posts WHERE $where AND status='agendado' ORDER BY starts LIMIT 6")->fetchAll();
 $text=$rows?'Próximas publicações, até seis por vez:':'Nenhuma publicação agendada no momento.';
 foreach($rows as $r)$text.="\n• ".date('d/m H:i',strtotime($r['starts'])).' — '.$r['title'].($r['starts']<nowLocal()?' (verifique o cron)':'');
 guideAnswer($text,$intent,$days,['Como agendar um artigo?']);
}
if($intent==='posts'){
 $counts=q("SELECT status,COUNT(*) FROM @posts WHERE $where AND kind='artigo' GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
 $text='Artigos visíveis no seu perfil';
 foreach(['publicado','rascunho','agendado','encerrado'] as $status)$text.="\n".ucfirst($status).' · '.($counts[$status]??0);
 if($matches('rascunhos?'))foreach(q("SELECT title FROM @posts WHERE $where AND kind='artigo' AND status='rascunho' ORDER BY id DESC LIMIT 5") as $r)$text.="\n• ".$r['title'];
 guideAnswer($text,$intent,$days,$tips);
}
if($intent==='metrics'||$intent==='growth'){
 if($matches('velocidade|lcp|ttfb|inp|cls'))guideAnswer($help['growth'].' LCP mede a exibição do conteúdo principal, INP a resposta a interações e CLS o deslocamento visual.','growth',$days);
 $period=$growthReady&&($intent==='growth'||$matches('dias?|semana|mes|hoje'));
 if($period){
  $rows=q("SELECT p.title,SUM(m.hits) total FROM @performance m JOIN @posts p ON p.id=m.post_id WHERE $where AND m.day>=? AND m.metric='views' AND p.kind='artigo' AND p.status='publicado' GROUP BY p.id,p.title ORDER BY total DESC LIMIT 5",$from)->fetchAll();
  $text='Desde '.date('d/m/Y',strtotime($from)).' · dados locais disponíveis.';
  if($admin)$text.="\nVisitas à capa e conteúdos: ".(int)q("SELECT SUM(hits) FROM @performance WHERE day>=? AND metric='views'",$from)->fetchColumn();
 }else{
  $rows=q("SELECT title,views AS total FROM @posts WHERE $where AND kind='artigo' AND status='publicado' ORDER BY views DESC LIMIT 5")->fetchAll();
  $text='Acessos acumulados desde a publicação.';
 }
 foreach($rows as $r)$text.="\n• ".$r['total'].' — '.$r['title'];
 guideAnswer($text.(!$rows?"\nSem artigos com dados para exibir.":''),$intent,$days,['E nos últimos 7 dias?','O que está agendado?']);
}
if($intent==='central'||$intent==='quality'){
 $rows=editorialRows();$text=count($rows).' conteúdos publicados · '.count(array_filter($rows,fn($r)=>$r['indexable'])).' elegíveis no sitemap. A indexação no Google depende de consulta ao Search Console.';
 foreach(array_slice($rows,0,4) as $r)$text.="\n• ".$r['title'].' — '.(implode(', ',array_slice($r['notes'],0,3))?:'sem alertas locais');
 guideAnswer($text,$intent,$days,['Como funciona a auditoria?']);
}
if($intent==='banners'&&campaignsReady()){
 $text='Campanhas ativas com mais impressões (total acumulado):';
 $rows=q('SELECT advertiser,impressions,clicks FROM @banners WHERE enabled=1 AND starts<=? AND (ends IS NULL OR ends>?) ORDER BY impressions DESC LIMIT 5',nowLocal(),nowLocal())->fetchAll();
 foreach($rows as $r)$text.="\n• ".$r['advertiser'].' — '.$r['impressions'].' impressões, '.$r['clicks'].' cliques, CTR '.round(100*$r['clicks']/max(1,$r['impressions']),2).'%';
 guideAnswer($rows?$text:'Nenhuma campanha ativa.',$intent,$days,['Como configurar banners?']);
}
if($intent==='users'){
 $text='Equipe por perfil:';
 foreach(q('SELECT role,COUNT(*) AS n FROM @users GROUP BY role') as $r)$text.="\n".$r['role'].' · '.$r['n'];
 guideAnswer($text,'users',$days);
}
guideAnswer($help[$intent],$intent,$days,$tips);
