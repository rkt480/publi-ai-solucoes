<?php
$s=$revision['seo']??seoRead('post:'.$id);
if(!$id&&is_string($_GET['focus']??null))$s['focus']=$_GET['focus'];
if($editorPlan){
 $s['focus']=$editorPlan['item']['word'];
 $s['secondary']=implode(', ',$editorPlan['ideas'][$editorPlan['choice']??-1]['secondary']??[]);
}
echo '<label>Categoria do artigo<select name="topic">';
foreach([''=>'Geral']+TOPICS as $key=>$label)echo '<option value="'.$key.'" '.(($s['topic']??'')===$key?'selected':'').'>'.$label.'</option>';
echo '</select></label>';
echo '<section class="seo" data-base="'.h($base).'" data-name="'.h($name).'"><h2>Busca e descoberta</h2><div class="columns"><div>';
foreach(['focus'=>'Palavra-chave principal','secondary'=>'Secundárias, separadas por vírgula','seoTitle'=>'Título SEO','description'=>'Meta description'] as $k=>$label)field($label,$k,'text',$s[$k]??'');
echo '</div><div><small>PRÉVIA DE BUSCA</small><div id="preview"><small></small><div></div><p></p></div><output id="counts"></output><h3 id="score"></h3><small>Indicador editorial estimado</small><p id="metrics"></p><ul id="tips"></ul></div></div>';
foreach(['toc'=>'Gerar sumário com os títulos H2 e H3','noindex'=>'Excluir dos resultados de busca e do sitemap'] as $key=>$label)echo '<label class="check"><input type="checkbox" name="'.$key.'" '.(!empty($s[$key])?'checked':'').'> '.$label.'</label>';
echo '<details><summary>Indexação e redes sociais</summary>';
foreach(['canonical'=>'Canonical personalizada (opcional)','socialTitle'=>'Título para redes sociais','socialText'=>'Descrição para redes sociais','socialImage'=>'Endereço da imagem de compartilhamento'] as $key=>$label)field($label,$key,'text',$s[$key]??'');
echo '</details><details open><summary>Dados estruturados e perguntas frequentes</summary><label>Tipo de conteúdo<select name="schema">';
foreach([''=>'Automático','Article'=>'Artigo','BlogPosting'=>'Post de blog','NewsArticle'=>'Notícia','WebPage'=>'Página'] as $key=>$label)echo '<option value="'.$key.'" '.(($s['schema']??'')===$key?'selected':'').'>'.$label.'</option>';
echo '</select></label>';
foreach(['author'=>'Autor público','entities'=>'Entidades ou assuntos, separados por vírgula','answer'=>'Resposta curta exibida no início'] as $key=>$label)field($label,$key,'text',$s[$key]??'');
echo '<div id="faq">';
foreach($s['faq']??[['','']] as [$question,$reply]){
 field('Pergunta','question[]','text',$question);field('Resposta','reply[]','text',$reply);
}
echo '</div><button type="button" id="more">Adicionar pergunta</button><p>Para remover um par, esvazie os dois campos.</p></details></section>';

echo '<label>Fontes consultadas (uma URL HTTPS por linha)<textarea name="sources">'.h($s['sources']??'').'</textarea></label>';
