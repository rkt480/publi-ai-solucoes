<?php
require_once ROOT.'/app/keywords.php';
$cfg=radarProfile();
$ready=!empty($cfg['auth']);
echo '<h2>Credenciais da API</h2><p>'.($ready?'Credenciais salvas.':'Nenhuma credencial salva.').'</p>';
form('dfs-profile');
echo '<p>Use as credenciais de API do DataForSEO. Deixe ambos os campos vazios para manter as credenciais salvas.</p>';
field('Login da API','loginDfs');
echo '<label>Senha da API<input name="passwordDfs" type="password" autocomplete="new-password"></label><label class="check"><input type="checkbox" name="removeDfs"> Remover credenciais</label>';
echo '<h2>Perfil do negócio</h2><p>Estes dados orientam as sugestões e o diagnóstico de palavras-chave.</p>';
foreach(['sector'=>'Segmento','audience'=>'Clientes que você quer atrair','services'=>'Serviços e temas, separados por vírgulas','exclude'=>'Palavras a evitar'] as $k=>$label)field($label,$k,'text',$cfg[$k]);
echo '<label>Objetivo<select name="goal"><option value="leads">Atrair potenciais clientes</option><option value="traffic" '.($cfg['goal']==='traffic'?'selected':'').'>Aumentar audiência</option></select></label>';
submitForm('Salvar configurações');
echo '<a href="?page=keywords">Ir para Palavras-chave</a>';
