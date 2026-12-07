# Demonstração imobiliária da Moron

A página `demo-imoveis/` começa com os três imóveis da amostra e uma foto de cada anúncio. Abra pelo endereço local para cadastrar ou editar fichas. Em hospedagem remota, configure `DEMO_IMOVEIS_EDIT_IPS` com os IPs autorizados a editar, separados por vírgula. A visualização e o GET são públicos. As edições e fotos enviadas ficam em `crm/data`, que precisa ser gravável pelo PHP e protegido do acesso HTTP direto.

Para conectar o agente, configure `CRM_DEMO_CATALOG_URL` com a URL completa de `demo-imoveis/consulta.php` no ambiente PHP que processa o webhook e no cron do agente. Sem essa configuração a integração fica desativada. O catálogo pode ser inspecionado com `GET consulta.php?tipo=Apartamento&bairro=Centro&quartos=3&valor_max=1000000`. O agente carrega a amostra por GET e usa o contexto da conversa para escolher a ficha. O envio usa a mesma conexão Pilot Status do agente.

Na demonstração, envie de um número de teste “Procuro um apartamento de 3 quartos no Centro até R$ 1 milhão”. Confira se a resposta do agente chega com a foto do Merano como anexo, preço anunciado e link da ficha. Para testar uma segunda opção, peça um apartamento de 3 quartos no Jardim Carvalho até R$ 1,1 milhão. Confirme preços e disponibilidade com a imobiliária antes de apresentar.
