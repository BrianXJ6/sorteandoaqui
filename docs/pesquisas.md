# Pesquisas e estudos de caso

Registro das dúvidas que ficaram para pesquisar depois: concorrentes, mercado e questões
jurídicas. Nada aqui bloqueia o planejamento nem o MVP. Cada item diz a pergunta, por que
ela importa e em que pé está, para ninguém esquecer de voltar a ela.

## Em aberto

> **Atualização de 2026-12-28:** o split e a comissão foram abandonados e o gateway passou a ser o Mercado Pago (ver a seção 5 de `regras-de-negocio.md`). Os itens abaixo sobre PagBank e Asaas deixam de ser urgentes e ficam como histórico.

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

### 4. Validar a lista curta de gateways (PagBank e Asaas) por escrito

A pesquisa de gateways (seção "Gateways com split via PIX" em "Concluídas") deixou **PagBank** e
**Asaas** na lista curta, e vários pontos que as páginas oficiais não respondem ou que não foram
lidos. Antes de integrar, é preciso resposta por escrito de cada um e a leitura dos documentos que
faltaram:

1. **Aceitam uma plataforma de tecnologia cujos clientes organizam sorteios?** O posicionamento do
   projeto é vender tecnologia, e o organizador responde pela legalidade do sorteio dele (seção 6 de
   `regras-de-negocio.md`). Isso vale para a nossa responsabilidade, mas as regras do gateway olham a
   atividade de quem recebe o dinheiro: o cadastro de conta do PagBank, por exemplo, exige uma categoria
   de negócio para cada vendedor (a lista lida não tem sorteio), e as regras gerais de vários provedores
   proíbem jogos de azar sem autorização. Perguntar à área de conformidade, **descrevendo o negócio como
   ele é**, e guardar a resposta por escrito.
2. **Pessoa física como organizador:** o PagBank (Connect) e o Asaas (subconta com titular CPF)
   permitem receber PIX com split? Limites e documentos para CPF.
3. **Onde o dinheiro cai primeiro:** na conta do organizador, com a plataforma recebendo só a
   comissão, ou na conta da plataforma? No PagBank, a página lida não diz quem é o recebedor primário
   quando o vendedor conectado cria o pedido.
4. **Tarifa por PIX recebido para valores de R$ 1 a R$ 50**, com e sem split, e quem a paga. O Asaas
   mostra R$ 1,08 ou R$ 2,15 fixos por PIX (a página não deixa claro qual vale).
5. **Estorno de PIX com split:** prazo, parcial, o que acontece se o organizador não tem saldo, e como
   o MED (devolução por fraude) afeta o saldo dele.
6. **Retenção:** a custódia do PagBank (documentos "pedido com custódia" e "liberar divisão com
   custódia", não lidos) e a Conta Escrow do Asaas (até 45 dias) servem de colchão para estornos?
7. **Produção:** o Asaas exige que a subconta seja gerida em modelo BaaS habilitado pelo gerente de
   conta depois do período de avaliação (10 subcontas, R$ 2.000 por subconta, 60 dias). O PagBank
   exige contrato ou aprovação para o split?
8. **Documentos que faltam:** termos do Asaas (a página redirecionou para o login), "Regras de Uso" do
   PagBank (PDF recusado pela ferramenta de leitura), termos de uso e de atividades proibidas do
   Pagar.me, contrato de API PIX da Efí, e a assinatura dos webhooks do PagBank.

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

### Gateways com split via PIX (concluída em 2026-12-23)

Documentação oficial de dez provedores, em duas rodadas de leitura. Onde a página só veio em resumo
de leitura, ou não foi lida, está dito. Critérios do dono: **split no PIX**, **sem cartão de crédito**
(chargeback) e CPF do comprador aceitável. Critérios acrescentados por esta pesquisa: o dinheiro do
organizador não passar por conta da plataforma, o organizador poder ser **pessoa física**, estorno
com split, custo em valores baixos (cotas de centavos) e política de **sorteios e rifas**.

| Provedor | PIX com split | Onde o dinheiro cai primeiro | Pessoa física | Estorno com split | Custo do PIX recebido | Veredito |
|---|---|---|---|---|---|---|
| **PagBank** | Sim, `splits` no pedido (exemplo com valor fixo) | Não dito | Conta `SELLER` com CPF existe; Connect com PF não dito | Proporcional ou personalizado; **só quem criou cancela e todos precisam ter saldo** | Não dito (0,99% de uma oferta de link) | **Lista curta** |
| **Asaas** | Sim, `walletId` com valor fixo ou percentual, no ato do pagamento | Quem emite a cobrança; com a **subconta emissora**, na conta do organizador | Titular CPF aparece no cadastro; receber split não confirmado | **Reverte os repasses automaticamente** | **R$ 1,08 ou R$ 2,15 fixos** | **Lista curta** |
| Efí | Sim, entre contas Efí, por cobrança | A plataforma emite e repassa | Conta PF existe; split com PF não dito | **Não é possível estornar cobrança com split** | 1,19% pela API | Descartada |
| Woovi | Sim, parceiro e subconta virtual | Saldo na conta principal da plataforma | **Termos vedam uso por pessoa física** | Não dito | 0,80% com mínimo de R$ 0,50 ou R$ 0,85 fixos | Descartada para PF |
| Pagar.me | Sim, só para clientes PSP | Recebedor dentro da conta da plataforma | Sim, com dados e KYC | Não dito | Não dito | Reserva (contrato) |
| Transfeera | Sim, no QR, por chave PIX, até agendável | Conta da plataforma primeiro | Chave CPF vale, sem conta | Devolução parcial; com split não dito | "Consulte" | Reserva (custódia) |
| Iugu | PIX com split não confirmado | A conta mestre recebe primeiro | Sim, com KYC | **PIX só total** e até 90 dias | Não dito | Reserva |
| Stripe | PIX com Connect não confirmado | Saldo da plataforma | Não dito | Não dito | Não dito | **Descartada: proíbe sorteios** |
| Cielo / Braspag | "Em breve", só para quem usa o gateway deles | Não dito | Não dito | Não dito | Não dito | Descartada |
| Mercado Pago | Não confirmado (ver seção anterior) | Conta do vendedor (OAuth) | Sim | Proporcional | Não lido | Suspensa pelo dono |

**Por que PagBank e Asaas na lista curta:**
- **PagBank** é o único, além do Mercado Pago, com **Connect (OAuth)** em que o vendedor conecta a
  conta que **já tem** (`https://connect.pagbank.com.br/oauth2/authorize`, escopos `payments.create`,
  `payments.refund` e outros, código de 10 minutos, `refresh_token` que muda a cada renovação) **e** um
  pedido com split no PIX. É o que mais se aproxima do desenho original (conta própria do organizador,
  sem subconta nossa). Falta saber quem é o recebedor primário quando o vendedor conectado cria o
  pedido, a tarifa, o PIX com split em porcentagem, o prazo de estorno e o contrato.
- **Asaas** tem a documentação mais completa: o split sai no ato da confirmação, a cobrança pode ser
  criada **com a chave de API da subconta do organizador** (o dinheiro cai na conta dele e a
  plataforma recebe só a comissão), a **Conta Escrow** retém até 45 dias (só vale para cobranças
  criadas pela própria subconta emissora) e o estorno **reverte os repasses**. O custo é que a
  subconta é **criada pela plataforma** (o modelo que o projeto quis evitar, embora o titular seja o
  organizador, com login e documentos dele), a conta-pai precisa ser **CNPJ**, a gestão das chaves de
  API depois do período de avaliação exige o modelo BaaS habilitado pelo Asaas, e a **tarifa fixa** por
  PIX (R$ 1,08 ou R$ 2,15) torna cobranças de R$ 1,00 inviáveis e pesa nas pequenas.

**Por que os outros ficaram de fora:**
- **Efí:** a documentação do PIX diz que não é possível estornar cobrança repassada por split, o que
  quebra o cancelamento com estorno automático. As duas páginas também discordam sobre o limite de
  contas (20 ou sem limite).
- **Woovi:** só vende para empresas, e o saldo das subcontas fica na conta principal da plataforma.
- **Stripe:** a lista de negócios proibidos inclui "sorteios e concursos" e "loterias".
- **Cielo/Braspag:** o PIX com split ainda é anunciado como "em breve".

**Achados que valem para qualquer escolha:**
- **Duas arquiteturas de conta.** (1) O organizador emite a cobrança e a plataforma recebe só a
  comissão: Asaas com subconta emissora, e as conexões por OAuth (PagBank, Mercado Pago). (2) A
  plataforma emite e repassa: Efí, Transfeera, Pagar.me, Iugu e Woovi, em que o valor passa por
  conta ou saldo em nome da plataforma, o que conflita com o princípio de não custodiar. Se isso
  caracteriza intermediação financeira é **questão para o advogado**, não técnica.
- **Tarifa fixa por PIX** pesa nas cotas baratas (Asaas R$ 1,08 ou R$ 2,15, Woovi mínimo de R$ 0,50),
  enquanto as percentuais pesam pouco (Efí 1,19%). O desenho do pacote de cotas e do valor mínimo de
  compra deve levar isso em conta.
- **Sorteios, a atividade dos organizadores.** Stripe proíbe. A Iugu proíbe "jogos de azar e loterias
  sem autorização federal" (cláusula lida só em resumo) e a Woovi proíbe jogos de azar sem autorização.
  Nos outros, nada foi encontrado nas páginas lidas, mas **os termos do Asaas, do Pagar.me e o PDF do
  PagBank não foram lidos**. O gateway pode encerrar a conta e reter saldo por violar os termos (a Efí
  diz isso), o que travaria o dinheiro de todos os organizadores de uma vez. Por isso "não mencionam"
  não basta: a plataforma precisa da aceitação por escrito, com o negócio descrito corretamente.
- **PIX não tem chargeback**, mas tem o **MED** (devolução por fraude ou golpe), que pode bloquear o
  saldo do organizador por um tempo (termos da Woovi). O risco é bem menor que o do cartão, e o
  desenho do estorno e da retenção deve prevê-lo.
- **Retenção como colchão de estorno** existe no Asaas (Escrow) e, ao que parece, no PagBank
  (custódia, não lida), o que responde à preocupação com organizador sem saldo, em vez do repasse com
  atraso que o Mercado Pago não oferece.
