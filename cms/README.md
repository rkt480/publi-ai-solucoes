# Publi Ai Soluções

## Instalação na Hostinger

1. Faça backup do site atual. Mantenha admin/, blog/ e cms/ lado a lado no destino Git solucoes, junto a crm/ e landing-page/. Preserve os arquivos ocultos. Só o conteúdo de blog deve ficar acessível pela web. Use HTTPS ativo e redirecionamento para HTTPS habilitado no painel.
2. Selecione PHP 8.2 ou superior com PDO MySQL, DOM, fileinfo, GD com JPEG e PNG, sessões e mail. Recomenda-se 256 MB de memória. Ajuste upload_max_filesize e post_max_size para comportar o limite do aplicativo e o restante do formulário. Dê ao PHP permissão de escrita em storage e seus subdiretórios e em blog/uploads.
3. No hPanel localize o banco MariaDB do domínio e abra o phpMyAdmin. Selecione o banco correto e confirme que o prefixo cms_ está livre. Para outro prefixo substitua cms_ em todo o SQL antes de importar e ajuste DB_PREFIX. Em Importar escolha database/install.sql, UTF-8 e formato SQL. Execute e confirme as sete tabelas. A migração 001 é a mesma instalação. Nas atualizações faça backup e importe apenas versões posteriores em ordem.
4. Copie .env.example para .env ao lado do README. Preencha DB_HOST, DB_DATABASE, DB_USERNAME e DB_PASSWORD com os dados do painel, usando aspas duplas nos valores. Defina SITE_URL com a URL completa do blog, por exemplo https://exemplo.com/solucoes/blog se solucoes estiver dentro de public_html ou https://exemplo.com/blog se solucoes for a raiz do domínio. Use sem barra final. Os caminhos abaixo são relativos ao blog. Deixe STORAGE_PATH vazio para usar storage ou indique caminho absoluto privado com cache, logs e backups. UPLOAD_MAX_SIZE usa bytes. Gere SETUP_KEY com pelo menos 32 caracteres aleatórios em um gerenciador de senhas.
5. Abra /compatibilidade com essa chave. Confira versão, extensões, diretórios, limites e resultados das tabelas. Imagick é informativo. O conversor usa GD. Abra /admin, informe a chave, e-mail e senha de 12 a 72 bytes. Após criar a conta, esvazie SETUP_KEY para desligar o diagnóstico. Faça login. O acesso salvo vence 30 dias após o login. Em dispositivos compartilhados, desmarque a opção para manter o limite de 30 minutos sem atividade. Sair revoga o acesso neste navegador. Alterar ou redefinir a senha invalida os acessos anteriores em todos os dispositivos.
6. Em Cron Jobs do hPanel crie uma tarefa personalizada no menor intervalo permitido pelo plano, idealmente a cada minuto. Adapte o executável PHP e o caminho à conta.

    /usr/bin/php /home/USUARIO/domains/DOMINIO/public_html/solucoes/cms/cron/run.php

Se usar o modo PHP do painel, informe apenas o caminho do script conforme solicitado. A versão CLI deve ser 8.2 ou superior. A rotina publica, encerra, limpa cache e tokens e envia links de recuperação por mail. Confira a entrega na caixa de entrada. O link mais recente vale 30 minutos. A precisão dos horários depende do intervalo do cron.

## Operação

Administrador gerencia nome, usuários e conteúdo. Editor publica. Redator edita os próprios rascunhos. Analista consulta títulos, estados e contagens. Para retirar uma publicação selecione encerrado. Use endereços curtos únicos. Para programar selecione agendado e informe início no fuso configurado. Banners aparecem na capa. Use caminhos começando por / nos botões internos. Imagens JPEG, PNG ou WebP conforme GD, até 12 megapixels e altura máxima de quatro vezes a largura. A mídia enviada fica pública inclusive em rascunhos.

## API REST

GET /api/p devolve um array JSON de artigos e páginas publicados em ordem decrescente de início. GET /api/p/meu-artigo devolve um objeto com id, kind, title, slug, summary, body em HTML, cta, url, starts, path e alt. Caminhos de imagem são relativos à raiz e podem ser nulos. Sucesso 200, recurso ausente 404 e método incompatível 405. Erros em texto. A escrita é feita pelos formulários autenticados do painel. As contagens representam requisições GET à página individual, incluindo repetições e robôs.

## Domínio e migração

Aponte o domínio para o plano pelo hPanel usando os registros indicados para a conta. Ative o SSL. Para migrar, faça backup, pause edições e cron, copie a estrutura para a pasta do novo domínio e atualize SITE_URL, caminhos absolutos e cron. Limpe os HTML de storage/cache. Confira mídia, links externos, sitemap e acesso administrativo. No domínio antigo mantenha DNS e SSL ativos e habilite as duas linhas comentadas de blog/.htaccess substituindo os domínios e escapando pontos na expressão regular. O redirecionamento preserva caminho e consulta. Não aplique a regra ao novo domínio.

## Backup e restauração

Pause gravações e cron. Exporte todas as tabelas do prefixo em SQL pelo phpMyAdmin com estrutura e dados. Copie uploads, código, arquivos ocultos e configuração. Guarde o conjunto datado e criptografado fora da raiz pública. Para restaurar importe a exportação em um banco vazio, recoloque arquivos e permissões, ajuste .env e esvazie cache. Confira acesso e conteúdo antes de reativar cron e tráfego. Preserve o conjunto anterior para reversão.

## Deploy pelo Git

Use main e o destino solucoes. Mantenha o bloqueio de cms/.htaccess. O endereço admin/ na pasta do projeto redireciona a blog/admin. Preserve cms/.env, cms/storage e blog/uploads a cada deploy. Não substitua o .htaccess da raiz pelo do blog.

## Compilação opcional dentro de cms/

    npm ci
    ./node_modules/.bin/esbuild resources/editor.js --bundle --minify --outfile=../blog/assets/editor.js
    ./node_modules/.bin/tailwindcss -i resources/site.css -o ../blog/assets/site.css --content './app/*.php,../blog/*.php' --minify

## Atualização de SEO

Após o deploy, entre como administrador em /blog/admin. O primeiro acesso autenticado cria a tabela adicional de SEO. Se a conta do banco não puder criar tabelas, importe apenas cms/database/migrations/002.sql no phpMyAdmin após ajustar o prefixo. Inclua a tabela seo nos backups.

Em Criar conteúdo, o título do artigo gera o H1. Use H2 para seções e H3 para subseções. Selecione texto para adicionar um link ou CTA. As imagens enviadas ficam públicas imediatamente. A nota local atribui dez pontos por critério. A densidade mede ocorrências da expressão por cem palavras. A leitura usa a média de palavras por frase. A prévia é ilustrativa. Campos SEO vazios usam os valores do artigo. Noindex não restringe acesso. O sumário e as perguntas aparecem no artigo publicado.

Em SEO, Analytics e redirecionamentos, cole somente o valor content da meta de verificação da propriedade de prefixo de URL do Search Console e confirme a verificação no Google. Envie o sitemap em https://solucoes.publiai.com.br/blog/sitemap.xml. O robots.txt na raiz do subdomínio é administrado separadamente. O campo de medição recebe um ID G- do GA4 ou GTM- de um contêiner web com a tag do Google configurada e publicada. O blog carrega a tag automaticamente, sem diálogo. O GA4 usa a configuração padrão de cookies do Google, sem declarar consentimento em nome do visitante. Recusas anteriores para o ID configurado impedem o carregamento. Limpar os campos desativa as integrações. Não há importação de relatórios do Google.

Para redirecionar /blog/p/antigo para /blog/p/novo, publique novo, retire antigo da listagem e insira uma linha com antigo novo. Remova a linha para desativar a regra. Revise destinos antes de salvar, pois navegadores podem guardar respostas 301. Na migração de domínio, revise URLs personalizadas, links editoriais, propriedades do Google e o caminho do blog.

## Assistente de conteúdo

No painel administrativo, abra OpenAI e salve uma chave de projeto. O modelo inicial é gpt-4.1-mini. Use um modelo compatível com Responses e JSON Schema estrito. Para atualizar apenas as instruções editoriais, deixe o campo da chave vazio. O painel informa se há chave salva. A validação pela API acontece na primeira geração.

A integração usa cURL, HTTPS e Sodium ou OpenSSL com AES-256-GCM. A credencial fica cifrada em cms_seo, registro openai. Preserve o arquivo privado .openai.key no diretório STORAGE_PATH (por padrão cms/storage) entre deploys e mantenha backup protegido separado do banco. Em migrações, restaure ambos ou cadastre outra chave. Remover no painel apaga a credencial do CMS. Para revogá-la, use a conta da OpenAI.

O uso da API é opcional e pode gerar cobrança na conta vinculada. Só administradores têm acesso inicialmente. Ao habilitar a equipe, editores e redatores podem gerar conteúdo. Há um limite local de 20 pedidos por usuário por hora. As instruções gerais da marca são visíveis para os autores. Não coloque credenciais nelas.

Em Criar conteúdo, descreva o tema para gerar artigo e SEO ou cole o artigo no editor e clique em Preencher SEO. A segunda opção envia também o título e texto do editor. A requisição usa store=false. Para trabalhar sem a API use o prompt copiável, cole o JSON de volta e revise. Aplicar não grava nem publica. O modo SEO preserva o corpo. O endereço de artigos existentes permanece igual. Confira fatos, autoria, canonical, links, imagens, texto alternativo e destino do botão antes de publicar. Ao editar conteúdo já publicado, Salvar mantém o estado escolhido.

## Banners em artigos

Na primeira instalação da atualização, abra Banners como administrador. O painel cria a tabela banners com o prefixo configurado. Se faltar permissão, importe apenas cms/database/migrations/003.sql com o prefixo correto. Inclua a tabela nos backups.

Administradores e editores podem cadastrar campanhas. A imagem principal também atende celulares se não houver alternativa para telas de até 680 px. Para WhatsApp, informe apenas os dígitos com código do país e DDD. Para exibição manual, selecione a posição manual, salve e escolha o anúncio na seção Texto do artigo. Um marcador [banner:ID] em parágrafo próprio é substituído na página pública. Remova esse parágrafo para retirar o espaço. A geração de um novo corpo com IA substitui marcadores existentes.

O início e o fim usam o fuso do CMS e são verificados em cada acesso, inclusive com cache de artigo. O sorteio é por espaço automático e evita repetir o último anúncio quando há alternativa. Só contam parágrafos de texto fora de tabelas, citações e listas. Se não houver a seção ou o parágrafo escolhido, o espaço não aparece. A posição manual fixa o anúncio selecionado.

A contagem depende de JavaScript e registra uma impressão por ocorrência quando pelo menos metade da imagem entra na área visível ou há um clique. CTR representa cliques divididos por impressões. Não há identificação de usuários únicos nem filtragem de tráfego automatizado. O total é acumulado por cadastro, inclusive após edição. Para separar relatórios, crie outro cadastro.

## Central de SEO

O deploy inclui .htaccess e robots.php na raiz do subdomínio, além das pastas blog e cms. Acesse /robots.txt, /blog/sitemap.xml e /blog/images.xml. Os arquivos são dinâmicos e usam SITE_URL. O sitemap de imagens considera capas e uploads inseridos pelo editor. As datas refletem publicação e salvamentos posteriores, não acessos. Links de categorias antigas sem pesquisa recebem 301. As páginas de resultados internos permanecem noindex.

Em SEO e Analytics, informe apenas o conteúdo das metatags de verificação Google e Bing para a propriedade de prefixo https://solucoes.publiai.com.br/blog/. Alternativamente use DNS. Confirme a propriedade nas plataformas e envie os dois sitemaps. A verificação não concede autorização de leitura de métricas.

Em Central de SEO, ative IndexNow para que o cron existente notifique o serviço sobre mudanças em artigos e páginas. O primeiro ciclo envia as URLs públicas elegíveis. A chave pública de verificação é gerada no painel. Em caso de erro, a rotina tenta novamente após uma hora.

Para ler dados no painel, habilite Search Console API no projeto Google, crie uma conta de serviço, conceda ao seu e-mail acesso à propriedade e coloque o JSON privado no servidor em cms/config/search-console.json, protegido pelo bloqueio de cms/.htaccess. Nunca envie ao Git ou ao chat. Para uma propriedade diferente, defina GSC_PROPERTY no .env com o identificador exato, por exemplo sc-domain:publiai.com.br. As consultas são manuais e somente leitura. A janela de 28 dias termina três dias antes da data atual.

No editor, informe o nome público do autor, categoria, fontes verificadas e assuntos. A Central permite complementar perfis após publicar. Sem nome individual, a organização assume a autoria. A auditoria local confere destinos de artigos do blog, sem acessar URLs externas. O relatório de 404 cobre as rotas públicas de artigos, autores e categorias, com limite de 1 MB por mês.

## Mudança de domínio

Simule em Migração de domínio. Faça backup integral e pause edições e cron antes de copiar o site e banco para o destino. Preserve os arquivos privados, os uploads e o bloqueio de cms. Atualize SITE_URL no destino e repita a simulação com as duas URLs completas. Revise os registros. A aplicação só é liberada quando o novo endereço coincide com SITE_URL e a prévia permanece atual. Uma cópia JSON dos registros afetados é gravada em storage/backups antes das alterações. Para reversão integral, restaure o backup de banco e arquivos. O assistente trata links HTML, botões, canonicals, imagem social, fontes, newsletter e URLs de campanhas. Confira manualmente textos livres e URLs fora do prefixo antigo.

Se o blog passar à raiz, configure a raiz pública para blog/, mantendo cms/ como pasta irmã privada. Mantenha o domínio antigo com SSL e aplique a regra gerada antes das regras antigas da raiz. Revise a abrangência antes da publicação, especialmente em domínios compartilhados. Reconfigure cron, verificações e sitemaps, confira redirecionamentos e mantenha a cópia anterior até concluir a transição.

## Auditoria, versões e desempenho

Abra o painel como administrador após o deploy. A migração 004 cria versions e performance. Se houver restrição, importe apenas 004.sql no banco com o prefixo da instalação. Inclua essas tabelas no backup. Não é preciso criar cron adicional.

No editor, alterações de texto e campos geram uma cópia privada por usuário e artigo após cerca de 2,4 segundos de pausa. Existe uma vaga para conteúdo ainda sem ID por usuário. Evite editar dois novos conteúdos simultaneamente. Ao reabrir, recupere ou descarte a cópia para retomar o salvamento automático. Anexos de capa e configurações de publicação não são restaurados pela cópia. O botão Salvar continua necessário. Cada alteração manual de um artigo existente arquiva os valores anteriores. O histórico oferece as últimas 40 versões para revisão e mantém as datas e o estado atuais ao carregar. Revise o slug e o estado antes de confirmar.

Compare o texto na seção final do editor. Selecione palavras para transformá-las em link ou posicione o cursor para inserir o título sugerido. A auditoria compara os textos publicados do próprio site. A sobreposição mede os grupos de seis palavras em comum divididos pelos grupos distintos do texto menor. Para disputa de palavras-chave, compara o termo principal e a proporção de palavras comuns entre títulos e termos. São heurísticas editoriais, não confirmação de plágio nem de concorrência na busca. Verifique os alertas de links e indexação na Central de SEO. O limite de peso de 500 KB e a revisão após 180 dias são sugestões internas.

Em Desempenho → Palavras-chave, administradores podem salvar uma oportunidade, criar um artigo diretamente ou confirmar a geração de três alternativas de pauta. A OpenAI recebe dados do termo, o perfil editorial, até 60 títulos com IDs e até 60 outros temas salvos. As sugestões de termos secundários não têm volume validado. Os resultados ficam em plan: no banco de SEO. Cada termo tem uma ficha com a pesquisa de origem e uma pauta selecionável. Gerar 3 novas pautas com IA mantém as anteriores e a seleção. Cada nova rodada pede confirmação de uso da OpenAI e reutiliza a pesquisa salva. A seleção preenche o editor. O primeiro salvamento vincula o artigo e o banco passa a acompanhar a situação dele. Reabrir a ficha ou o editor não consome APIs.

Em Painel e relatórios, os períodos de 7, 28 e 90 dias incluem hoje. O CSV registra publicações atuais e visualizações locais. A velocidade agrega amostras por dia e página sem identificador de visitante. Os percentis são aproximados, com intervalos de 100 ms para LCP, 20 ms para INP, 50 ms para TTFB e 0,01 para CLS. Inclua a medição na descrição de privacidade do site. Os dados locais não equivalem aos dados do Chrome UX Report. A seção Google é independente do período local e mostra a última consulta manual de Principais buscas na Central de SEO. O painel recomenda revisar consultas com pelo menos 50 impressões e CTR abaixo de 2%, ou posição média entre 10 e 20.

Para recompilar o monitor dentro de cms, use ./node_modules/.bin/esbuild resources/speed.js --bundle --minify --outfile=../blog/assets/speed.js após npm ci.

## Assistente do painel

O balão abre por clique após o login. Pergunte sobre a tela atual, artigos publicados, rascunhos, agenda, acessos, campanhas e SEO. As respostas usam regras e consultas fixas, limitadas pelo perfil. O modo local não chama a OpenAI. Ambos os modos são somente leitura para o conteúdo. Dados do CRM não são consultados. Os períodos de visitas usam os dados locais disponíveis desde a ativação das métricas. O histórico fica no sessionStorage da aba, com até oito conversas e vinte perguntas por conversa, e é limpo ao sair pelo botão do painel.

O microfone usa reconhecimento de fala do navegador em português brasileiro, que pode depender de processamento externo do próprio navegador. O CMS recebe apenas o texto após envio. Não há upload nem reprodução de mensagens de voz. Para recompilar dentro de cms, use ./node_modules/.bin/esbuild resources/guide.js --bundle --minify --outfile=../blog/assets/guide.js.

## Suporte inteligente no balão

Com chave cadastrada, o administrador pode alternar entre OpenAI e modo local no chat. A preferência vale na aba. Em OpenAI, configure o modelo com suporte à API Responses e JSON Schema, o limite diário individual e o acesso da equipe. Editores e redatores precisam das duas permissões de equipe. Analistas usam apenas as regras locais.

O modo inteligente envia à OpenAI a pergunta, até cinco pares de mensagens inteligentes, nomes autorizados de telas e campos, instruções de uso, a resposta local e um resumo de dados permitidos pelo perfil. Pode incluir títulos publicados, contagens, datas, nomes de campanhas, termos de busca e metadados salvos do conteúdo aberto. Não inclua informações confidenciais nas perguntas. A solicitação usa store=false. As mensagens não são gravadas pelo CMS no banco. O chat contabiliza tentativas diárias e tokens informados pela API na tabela SEO. O limite padrão é 30 tentativas por usuário por dia no fuso do site, independente da geração editorial.

Falhas da API exibem a resposta local identificada. A assistente não acessa o CRM, não faz busca externa nem altera o site. As orientações da IA podem conter erros. Recompile com o comando do balão acima.

## Palavras-chave e diagnóstico manual

Somente administradores. Em Administração → DataForSEO, revise o segmento, o objetivo e os serviços. A pesquisa e o histórico ficam em Desempenho → Palavras-chave. Use login e senha da API DataForSEO, diferentes da chave OpenAI. Salvar o perfil cifra as credenciais com o arquivo privado do CMS. Preserve storage/.openai.key. Não há cron de pesquisa. Cada busca manual aceita até 12 temas únicos, com limite de variações por tema. O painel envia uma consulta por tema via cURL multi e reúne os termos repetidos com suas origens. Em caso de falha parcial, confira o histórico do provedor antes de refazer apenas os temas pendentes. Selecionar tema, reabrir diagnóstico ou clicar em Explorar variações não envia consultas. Somente a confirmação seguida de Pesquisar agora chama Keyword Suggestions para Brasil e português. Confira a tarifa atual do provedor. A estimativa básica considera uma tarefa, o limite escolhido e um termo inicial. A resposta pode ter campos ausentes.

Cada consulta é guardada no banco. O diagnóstico é recalculado com as preferências atuais e os textos publicados. A nota usa 40% de afinidade lexical, 25% de volume logarítmico, 25% de facilidade orgânica e 10% de intenção. A semelhança com um título ou termo principal indica revisão antes de criar outra página. As sugestões não estimam probabilidade de ranking. A comparação do Search Console usa termos correspondentes na amostra manual de até 25 consultas, uma coleta por dia, comparando com outra de pelo menos 28 dias antes. Para obter uma nova amostra, use Principais buscas na Central de SEO.

### Artigos complementares
O Banco de pautas mantém o artigo original e aceita um artigo por abordagem. A geração de novas sugestões é manual e considera os títulos vinculados, inclusive rascunhos, exceto lixeira. Só links publicados são sugeridos. A comparação local de palavras-chave, títulos e termos da intenção alerta sobre possíveis sobreposições. Para investigar concorrência real, compare páginas da mesma consulta no Search Console. A revisão do editor considera apenas conteúdos publicados indexáveis.
