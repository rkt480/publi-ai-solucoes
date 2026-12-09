# Demonstração imobiliária da Moron

A página `demo-imoveis/` começa com os três imóveis da amostra e uma foto de cada anúncio. Abra pelo endereço local para cadastrar ou editar fichas. Em hospedagem remota, configure `DEMO_IMOVEIS_EDIT_IPS` com os IPs autorizados a editar, separados por vírgula. A visualização e o GET são públicos. As edições e fotos enviadas ficam em `crm/data`, que precisa ser gravável pelo PHP e protegido do acesso HTTP direto.

Para conectar o agente, abra **Configurações → Webhook → GET — Consultar dados pela IA**, cole a URL completa de `demo-imoveis/consulta.php` e salve. O POST de entrada de leads continua disponível no mesmo cartão. Se a URL nunca foi salva pela tela, o agente ainda aceita a variável `CRM_DEMO_CATALOG_URL` do servidor. Salvar o campo vazio desativa a consulta. O catálogo pode ser inspecionado com `GET consulta.php?tipo=Apartamento&bairro=Centro&quartos=3&valor_max=1000000`. O agente carrega a amostra por GET e usa o contexto da conversa para escolher a ficha. O envio usa a mesma conexão Pilot Status do agente.

Na demonstração, envie de um número de teste “Procuro um apartamento de 3 quartos no Centro até R$ 1 milhão”. Confira se a resposta do agente chega com a foto do Merano como anexo, preço anunciado e link da ficha. Para testar uma segunda opção, peça um apartamento de 3 quartos no Jardim Carvalho até R$ 1,1 milhão. Confirme preços e disponibilidade com a imobiliária antes de apresentar.

## Reutilizar o agente em outro nicho

Troque o texto em **Instruções do agente** e a URL em **Webhook → GET — Consultar dados pela IA**. O webhook pode devolver qualquer objeto ou lista JSON para consulta. Para permitir o envio de imagens pelo CRM, use uma lista `items` com `id` e `images` em cada item, por exemplo:

```json
{"items":[{"id":"produto-1","nome":"Produto 1","images":["https://cdn.example.com/produto-1.jpg"]}]}
```

As imagens precisam estar em URLs públicas HTTPS. O catálogo imobiliário existente continua funcionando no formato original. A escolha do que oferecer, das condições para enviar imagens e do texto que vem depois delas fica nas instruções do agente.
