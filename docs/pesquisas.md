# Pesquisas e estudos de caso

Registro das dúvidas que ficaram para pesquisar depois: concorrentes, mercado e questões
jurídicas. Nada aqui bloqueia o planejamento nem o MVP. Cada item diz a pergunta, por que
ela importa e em que pé está, para ninguém esquecer de voltar a ela.

## Em aberto

### 1. Como os concorrentes cobram

- **Pergunta:** quanto cobram plataformas como RifaUp, 123Rifas, Plataforma Rifa e Sortify
  (comissão sobre vendas, taxa fixa por sorteio, assinatura), e como tratam PIX manual e
  split?
- **Por que importa:** ancorar em dado real a comissão de 5% do split e a tabela de taxa de
  ativação, e embasar o reajuste futuro da comissão.
- **Estado:** não iniciada. A comissão de 5% foi escolhida sem esse dado, como ponto de
  partida para captar usuários.

### 2. Questões jurídicas e de conformidade

- **Pergunta:** enquadramento tributário da empresa (CNAE como tecnologia), redação do Termo
  de Uso e do contrato do organizador, prazo de emissão da nota de serviço da comissão,
  regulação de rifas e responsabilidade de plataforma, e LGPD (cookies, política de
  privacidade, consentimento), além de quando pedir o CPF ou CNPJ do organizador (a nota de
  serviço da taxa e da comissão provavelmente exige em sorteios pagos).
- **Por que importa:** reduzir risco antes de o volume crescer.
- **Estado:** sem prazo e sem sessão dedicada. É o antigo "dia para as dúvidas jurídicas",
  que saiu das pendências do planejamento e fica registrado aqui para não se perder. Os
  gatilhos de revisão do risco aceito estão na seção 6 de `regras-de-negocio.md`.

### 3. Validação com o Mercado Pago: PIX com split, API de cobrança e prazos

> **Suspenso em 2026-12-23.** O dono decidiu não construir sobre um gateway que talvez não cubra o
> split no PIX, e a escolha do gateway passa para a pesquisa de alternativas (item 4). Estas perguntas
> só voltam a valer se o Mercado Pago for retomado como opção.

A pesquisa técnica (seção "Mercado Pago" em "Concluídas") deixou pontos que a documentação oficial
**não resolve** e que decidem o desenho do split. Antes de escrever qualquer código de split, é
preciso uma resposta por escrito do Mercado Pago (suporte ou contato comercial) e um teste real
com valor baixo, usando **duas contas diferentes** (plataforma e vendedor). Com a mesma conta nos
dois lados, a comissão parece funcionar sem transferir nada.

1. **PIX funciona com `application_fee`?** O PIX pago por qualquer banco entra no split? A
   documentação do Split 1:1 não cita PIX e traz uma frase ambígua (ver a seção concluída). É o
   ponto mais importante: a comissão de 5% e a confirmação automática dependem dele.
2. **Qual API usar para o split?** O split está documentado só na API de pagamentos (`/v1/payments`,
   campo `application_fee`), e o menu da API de ordens (`/v1/orders`) chama a de pagamentos de
   "legacy". Não se sabe se a de ordens aceita comissão de marketplace nem se há data para
   descontinuar a antiga.
3. **Unidade do `application_fee`:** os exemplos usam valor absoluto (pagamento de 25 com comissão de
   10), mas o título da seção fala em "porcentagem".
4. **CPF do pagador:** o exemplo de cobrança PIX envia tipo e número do documento do pagador, e a
   página não diz se é obrigatório. A compra sem conta do projeto não coleta CPF.
5. **Repasse com atraso:** existe algum meio, por API ou contrato, de adiar a liberação do dinheiro
   do organizador? A documentação só manda falar com o executivo comercial (carteira assessorada).
6. **Prazo de estorno do PIX:** 180 dias (página de estornos da API) ou 90 dias (termos de uso do
   Mercado Pago, segundo o resultado de uma busca, não lido por inteiro)?
7. **Teste:** como validar o split sem produção, já que relatos da comunidade dizem que o OAuth só
   emite credenciais de produção e que a conta de teste falha com "Invalid users involved".
8. **Tarifa e valor mínimo do PIX** para cobranças muito baratas (cotas de centavos), e como a tarifa
   e a comissão se combinam (a documentação diz que a tarifa sai primeiro e a comissão incide sobre o
   restante).

### 4. Gateways que ofereçam split via PIX

Pesquisa de mercado de gateways brasileiros em que a comissão da plataforma seja dividida **no ato do
pagamento por PIX**, sem custódia do dinheiro pela plataforma e **sem cartão de crédito** (chargeback).
Critérios, resultado e recomendação ficam registrados aqui quando a pesquisa for feita.

## Concluídas

### Formato do BR Code do PIX manual (concluída em 2026-12-15)

- **Pergunta:** qual é o formato exato do "copia e cola" e do QR code do PIX com valor, que o
  sistema gera para cada compra no PIX manual (decisão de 2026-11-17 em `regras-de-negocio.md`)?
- **Fontes oficiais lidas:** [Manual de Padrões para Iniciação do Pix, versão
  2.10.0](https://www.bcb.gov.br/content/estabilidadefinanceira/pix/Regulamento_Pix/II_ManualdePadroesparaIniciacaodoPix.pdf)
  (seções 2.5, 2.6, 5.3.2 e 6.1) e [Manual do BR
  Code, versão 2.0.1](https://www.bcb.gov.br/content/estabilidadefinanceira/spb_docs/ManualBRCode.pdf)
  (tabela 1), ambos do Banco Central.
- **Resultado:** o caso de uso do sistema tem nome no manual, "QR Code estático gerado no ato
  da compra" (6.1.3), em que cada QR leva um identificador de transação (`txid`) único, e a
  conciliação é feita pelo recebedor. O que o gerador monta:

  | Id | Campo | Regra |
  |---|---|---|
  | 00 | Formato do payload | `01` |
  | 26 | Dados da conta | GUI `br.gov.bcb.pix` (id 00) e chave Pix (id 01, de 1 a 77 caracteres) |
  | 52 | Categoria do recebedor | `0000` |
  | 53 | Moeda | `986` |
  | 54 | Valor | decimal com ponto e duas casas, de 1 a 13 caracteres (`123.45`) |
  | 58 | País | `BR` |
  | 59 | Nome do recebedor | de 1 a 25 caracteres |
  | 60 | Cidade | de 1 a 15 caracteres |
  | 62 | Campos adicionais | `txid` no id 05, até 25 caracteres entre `a-z`, `A-Z` e `0-9`; `***` quando não há |
  | 63 | CRC16 | polinômio `0x1021`, valor inicial `0xFFFF`, 4 dígitos hexadecimais maiúsculos |

- **Pontos que costumam dar erro:** o CRC cobre todo o texto anterior **incluindo o `6304`**
  (o id e o tamanho do próprio CRC), e a ordem dos campos altera o resultado. O exemplo
  oficial do manual (chave aleatória, sem valor, `txid` `***`, CRC `1D3D`) foi recalculado
  de forma independente e confere, e serve de vetor de teste.
- **Decisões que isso fecha:**
  - O `txid` de cada QR é o código da compra, único, para o organizador achar o pagamento no
    extrato ou na API do banco dele. O manual diz que repetir o `txid` em QR gerado no ato da
    compra deve ser evitado.
  - O id 01 (iniciação do QR) fica de fora, como no exemplo oficial. O valor `12` ("uso único")
    existe, mas não há garantia de que os bancos o respeitem em QR estático.
  - O nome do recebedor é ignorado pelo app do pagador, que mostra o nome vindo do diretório
    de chaves do Banco Central. Por isso o nome e a cidade só precisam respeitar os limites.
  - Formato das chaves: CPF só com dígitos, CNPJ com 14 caracteres (já com o formato
    alfanumérico, como em `12ABC34501DE35`), celular como `+5561912345678` e chave aleatória
    com hífens. O e-mail vai como foi cadastrado.
- **Não confirmado nos manuais:** o conjunto de caracteres permitido no nome e na cidade (o
  exemplo oficial usa maiúsculas e minúsculas) e se o e-mail da chave diferencia maiúsculas.
  Por segurança o gerador envia nome e cidade só em ASCII, sem acento, e o formulário não
  altera o e-mail. O Manual Operacional do DICT, que define as chaves, não foi lido.

### Mercado Pago: cobrança PIX, webhook, split, repasse e estorno (concluída em 2026-12-22)

Leitura da documentação oficial em português (`mercadopago.com.br/developers/pt/docs`) e do código do
SDK oficial em Node (`mercadopago` 3.7.0, do npm). Algumas páginas vieram truncadas na leitura, e
isso está marcado onde importa. **Confirmado** quer dizer que está em página oficial lida; **não
declarado** quer dizer que a página não diz; **relato** é fonte não oficial.

**1. Cobrança PIX (API de pagamentos).** É o que a taxa de ativação usa, e não depende do split.
- `POST https://api.mercadopago.com/v1/payments` com `Authorization: Bearer <token>` e o cabeçalho
  `X-Idempotency-Key`, **obrigatório**; o formato não é fixado. Corpo do exemplo:
  `transaction_amount`, `description`, `payment_method_id: "pix"` e `payer` (e-mail, nome, documento).
  Se o CPF é obrigatório, a página não diz (ponto 4 de "Em aberto").
- O "copia e cola" vem em `point_of_interaction.transaction_data.qr_code`, a imagem em `qr_code_base64`,
  e há `ticket_url` com uma página pronta. O QR deve ser usado **uma vez**.
- Estados: `pending` com `pending_waiting_transfer` enquanto espera, e `approved` com `accredited`
  depois de pago.
- **Expiração:** padrão de 24 horas; o campo `date_of_expiration` aceita de **30 minutos a 30 dias** a
  partir da emissão. O formato do texto da data não é dito.
- A API de ordens (`POST /v1/orders`) faz o mesmo com outro corpo (`total_amount`,
  `external_reference`, `processing_mode`). O menu dela chama a API de pagamentos de "legacy" e traz um
  guia de migração, sem aviso de descontinuação nas páginas lidas.

**2. Webhook.**
- Configurado por aplicação (em "Suas integrações") ou por pagamento, e a URL do pagamento tem
  prioridade. Tópicos: `payment` (criação e atualização) e `mp-connect` (vendedor que **conecta ou
  desconecta** a conta por OAuth).
- Responder **200 ou 201 em até 22 segundos**. Sem resposta, reenvia a cada **15 minutos**, e depois da
  terceira tentativa o prazo aumenta, mas os envios continuam. Duplicidade e ordem de chegada: não
  declarado, então o tratamento idempotente do projeto continua necessário.
- A notificação traz `action`, `data.id`, `type`, `live_mode` e `user_id`. O estado do pagamento vem de
  `GET /v1/payments/{id}`, e a página não diz com qual token consultar.
- **Assinatura** (cabeçalho `x-signature`, no formato `ts=...,v1=...`): as páginas lidas não mostraram o
  algoritmo, mas o **SDK oficial** o implementa. A mensagem assinada é
  `id:{data.id};request-id:{x-request-id};ts:{ts};`, **sem** o par cujo valor falta, o hash é
  **HMAC-SHA256 em hexadecimal** com o segredo da aplicação, e a comparação é em tempo constante. O
  `data.id` vem da query string. O SDK permite recusar `ts` antigo, mas os exemplos da documentação
  misturam segundos e milissegundos, então não vale impor tolerância sem testar.
- Notificações de QR Code não são assinadas. Segundo um resumo da página, pagamentos criados com
  credenciais de teste não enviam notificação.
- Para identificar o vendedor, as páginas citam `?client=` numa e `?cliente=` noutra, e não explicam o
  `user_id`. Não declarado.

**3. Split 1:1 (marketplace).**
- A documentação apresenta o Split 1:1 como o modelo atual. O 1:N é só para carteiras assessoradas.
- **Vendedor:** conta Mercado Pago com identificação nível KYC 6. **Marketplace:** aplicação criada em
  "Suas integrações" com o modelo "Marketplace".
- **OAuth:** o vendedor abre `https://auth.mercadopago.com.br/authorization?client_id=...&response_type=code&platform_id=mp&redirect_uri=...`
  e volta com um `code` de **10 minutos**. A troca é `POST https://api.mercadopago.com/oauth/token`
  (`grant_type=authorization_code`) e devolve `access_token`, `refresh_token`, `user_id` (igual ao
  `collector_id`) e `expires_in` de 15552000 s, ou seja, **180 dias**, com escopo
  `offline_access payments write`. A renovação usa `grant_type=refresh_token` e **troca também o
  `refresh_token`**. Passados 6 meses sem renovar, a autorização inteira é refeita. Revogar a
  autorização apaga todos os tokens e dispara `mp-connect`.
- **Cobrança:** o `Authorization` leva o token **do vendedor**, e a comissão vai no campo
  `application_fee` de `/v1/payments` (Checkout Transparente) ou `marketplace_fee` na preferência
  (Checkout Pro). Os exemplos usam **valor absoluto**.
- **Tarifas:** a tarifa do Mercado Pago sai do vendedor primeiro, e a comissão do marketplace incide
  sobre o restante.
- **PIX com split: não declarado.** Nenhuma das 7 páginas do Split 1:1 cita PIX, e o exemplo é de
  cartão. Uma frase de fechamento diz que o split permite "pagamentos com saldo disponível entre
  contas Mercado Pago" e que "não são permitidas transferências de instituições financeiras externas".
  Pode excluir o PIX pago em outro banco, mas isso é inferência. O resumo de uma busca atribuiu a
  páginas de marketing do Mercado Pago a afirmação de que o split aceita PIX, mas **o texto dessas
  páginas não foi lido**, e relatos da comunidade se contradizem. **Não tratar como confirmado.**

**4. Repasse com atraso: a API não oferece.** Nenhuma página do Split 1:1 trata de prazo de liberação
nem de `money_release_days`. O prazo é configurado pelo vendedor na conta dele, e para a comissão do
marketplace a documentação manda procurar o executivo comercial. Assim, a mitigação "repasse com atraso"
imaginada nas regras de negócio **não está disponível** hoje, e o risco de estorno sem saldo precisa ser
tratado de outro modo.

**5. Estorno.**
- `POST https://api.mercadopago.com/v1/payments/{id}/refunds`, com `X-Idempotency-Key` obrigatório.
  Parcial se enviar `amount`, total se omitir. Prazo geral de **180 dias** da aprovação. A conta precisa
  ter saldo.
- **Split:** o estorno é **proporcional**, subtraído da conta do vendedor e da do marketplace. No 1:1, se
  o vendedor não tem saldo, o marketplace só devolve a **sua parte**, e o resto é responsabilidade do
  vendedor. Isso limita o que a plataforma pode perder, mas o comprador pode não receber tudo.
- **PIX:** o dinheiro volta para a conta do pagador, e o estorno pode ficar `in_process` por contingência
  (o cabeçalho `X-Render-In-Process-Refunds: true` devolve 201 em vez de erro). Prazo específico do
  PIX, múltiplos estornos e estorno parcial de PIX: não declarado (ponto 6 de "Em aberto").
- Contestação (chargeback) é descrita só para cartão.

**Decisões que isso fecha ou muda:**
- **A taxa de ativação pode avançar sozinha**, porque é PIX pela conta da própria plataforma e usa só a
  cobrança, o webhook e a reconsulta.
- **Expiração da cobrança = expiração da reserva.** Com `date_of_expiration` igual ao prazo da reserva
  (o piso é 30 minutos), um PIX gerado pelo gateway **não pode ser pago depois de a reserva vencer**, o
  que fecha, para o split, o caso em aberto de pagamento chegando após a liberação. O PIX manual
  continua com esse caso aberto.
- **Webhook:** validar a assinatura pela mensagem acima, responder 200 logo e deixar um job reconsultar
  `GET /v1/payments/{id}`, de forma idempotente, como já decidido na seção 3 de `arquitetura.md`.
- **Conexão do organizador:** guardar `user_id`, `access_token`, `refresh_token` e a validade
  **criptografados**, renovar antes dos 180 dias com trava (cada renovação troca o `refresh_token`) e
  tratar `mp-connect` marcando a conta como desconectada, o que devolve o organizador ao PIX manual.
- **Comissão:** como o campo é valor absoluto, os 5% viram um valor em reais arredondado ao centavo,
  calculado na classe dona da regra.
- **Estorno com split:** desenhar o cancelamento prevendo que o organizador pode não ter saldo e que o
  comprador pode receber só parte, e dizer isso nos termos de uso.
- **Teste:** só com transações reais de valor baixo e duas contas distintas, já que o ambiente de teste
  não cobre o split (relato de comunidade).

**Decisão do dono (2026-12-23):** como a documentação não confirma o PIX com split, o Mercado Pago não será
adotado para o split, e o gateway será escolhido na pesquisa do item 4 de "Em aberto". Cartão de crédito
fica fora, por causa do chargeback, e pedir o CPF do comprador é aceitável. Isso não apaga o que foi
apurado acima, que serve de base de comparação para os outros gateways.
