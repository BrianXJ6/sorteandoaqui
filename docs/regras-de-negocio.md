# Regras de negócio do SorteandoAqui

Documento vivo com as decisões de produto/arquitetura tomadas antes da fase de
codificação. Cada tópico é discutido e fechado antes de virar código — ver
`docs/brrifas-legado.md` para o material de referência do sistema legado que
inspirou várias dessas regras (BRRIFAS), e `CLAUDE.md` para o contexto geral
do produto.

Convenção: cada tópico tem um resumo da decisão, o raciocínio por trás (pra
não perder o "porquê" depois), e pontos ainda abertos/adiados pra outro tópico.

## 1. Multi-tenancy e contas de organizador (fechado)

**Decisão:** multi-tenancy leve, do tipo *pooled* (banco e aplicação únicos,
isolamento por linha/dono) — não o padrão pesado do xpandeai (sem resolução
de tenant por subdomínio aplicada globalmente, sem `TenantScope` automático
em toda query).

**Por quê:** o histórico do BRRIFAS mostrou que o problema real nunca foi
"falta de branding" — era resolver branding fazendo **fork de todo o
código e subindo um servidor novo por cliente grande**, o que tornava o
controle de acesso (bloquear quem não pagou) manual e dependente do time de
infra entrar no servidor. A solução certa pra isso é centralizar dado e
controle, não multiplicar servidores.

**Modelo:**

- Sorteios pertencem a uma **empresa** (`companies`), não direto a um
  `user`. Uma empresa representa o negócio/influenciador; uma pessoa física
  que se cadastra é automaticamente sua própria empresa (1 registro em
  `companies`, 1 membro: ela mesma). Um usuário é uma pessoa que pode
  pertencer a uma ou mais empresas.
- Vínculo entre pessoa e empresa via tabela de membros (`company_members`:
  `company_id`, `user_id`, `role`). Dois papéis no MVP:
  - `owner` — dono da conta, único que fatura, convida/remove membros,
    exclui a conta.
  - `colaborador` — gerencia sorteios (cria, edita, acompanha vendas), sem
    acesso a cobrança nem a convites.
- Autorização via Policy padrão do Laravel: "o usuário autenticado é membro
  dessa conta e o papel dele permite essa ação" — não precisa de escopo
  automático global, é checagem direta por ação.
- **Domínio próprio por organizador** (white-label): feature adicional, não
  estrutural. Um middleware resolve "esse domínio pertence a qual conta" e
  serve a aplicação com a identidade daquela conta — mesma aplicação, mesmo
  banco, só muda o que é renderizado.
- **Controle administrativo central:** status da conta (`ativo` /
  `suspenso` / `bloqueado`), checado no mesmo middleware de autorização,
  independente do domínio usado pra acessar. Suspender é um update num
  campo — nunca mais depende de infra entrar em servidor.

**Detalhes fechados na implementação dos colaboradores (2026-12-29), todos provisórios:**
- **Convite.** O **dono** convida por **e-mail**, na tela "Equipe" do painel. A pessoa não precisa ter conta ainda. O link vale **7 dias** e
  **só para aquele e-mail**: quem abre precisa entrar com a conta desse e-mail, **confirmado**. Só o hash do token fica no banco, e o token
  vai só no e-mail. Convidar de novo um e-mail que já tem convite aberto troca o link (o antigo para de valer) e renova o prazo.
- **Quem pode o quê.** O colaborador **cria, edita e acompanha os sorteios e as vendas**, mas **não acessa as contas de recebimento, o perfil
  nem a equipe**. Só o dono convida, cancela convites e remove colaboradores. **O dono não pode ser removido**, e remover alguém não apaga
  nada do que a pessoa fez, porque os sorteios são da empresa.
- **Limite.** No máximo **5 pessoas** por empresa, contando o dono e os convites em aberto (convite vencido ou aceito não conta). Esse
  número é provisório e **substitui por enquanto o limite por plano** do gancho abaixo, que espera a mensalidade.
- **Várias empresas.** Quem aceita já pode ter a própria empresa: passa a pertencer às duas, e o seletor de empresas mostra as duas.
- **Reenviar convite (2026-12-29).** O dono reenvia um convite em aberto ou vencido com um clique: sai um **link novo** e o antigo para de
  valer, com o prazo renovado, no máximo 6 vezes por minuto. Um convite já aceito não se reenvia.
- **Sair sozinho (2026-12-29).** O colaborador sai da empresa pelo próprio painel, com confirmação, e vai para o painel de outra empresa dele
  (a pessoa sem nenhuma ganha uma pessoal). **O dono não sai**: precisa passar a titularidade antes. Nada que a pessoa fez é apagado.
  **Sair vale também de uma conta suspensa ou bloqueada** (2026-12-29, achado numa revisão): quem ficaria preso numa conta que não pode
  operar vê o botão na própria página de "conta indisponível", e a rota de sair é a única da área da empresa fora da checagem do status.
- **Passar a titularidade (2026-12-29).** O dono escolhe um **colaborador** da própria empresa, e os dois trocam de papel de uma vez, de modo
  que a empresa **sempre tem um dono só**. Quem recebe é avisado por e-mail, e quem passou vira colaborador, com a confirmação pedindo que
  ele saiba que perde a gestão de equipe, de contas de recebimento e do perfil. **Quem recebe não pode já ser dono do máximo de empresas**
  (o mesmo teto de 3 da criação, achado numa revisão: sem isso a passagem furaria o limite), e a recusa diz o motivo.
- **Criar uma segunda empresa (2026-12-29).** Qualquer pessoa cria outra empresa por `/empresas/nova` e é a dona dela. Cada pessoa é dona de
  **no máximo 3**, e as empresas em que só colabora não contam. O limite existe porque **os limites de um sorteio (como o do Grátis) são por
  empresa**, e sem teto bastaria criar empresas para multiplicá-los. É uma defesa simples e provisória, e não impede alguém de se cadastrar
  de novo com outro e-mail.
- **Aviso ao dono quando alguém entra (2026-12-29).** Quando um convite é aceito, o **dono** recebe um e-mail com o nome e o e-mail de quem
  entrou e o link da página da equipe, para remover a pessoa se não a reconhecer. Não avisa quem já era da empresa, nem quando o convite é
  recusado. **O e-mail não traz o nome** que a pessoa escolheu ao se cadastrar, só o endereço que o próprio dono digitou no convite: o nome é
  texto livre de outra pessoa, que poderia se passar por alguém que o dono conhece, e o endereço é o identificador em que ele pode confiar. (A
  primeira versão justificava isso dizendo que um endereço solto, como `www.exemplo.com`, viraria link no e-mail. Isso foi medido depois e **não
  acontece** neste conversor de Markdown; o que vira link ou imagem é a sintaxe `[texto](url)`, e isso é tratado em todos os e-mails de uma vez, ver
  `docs/arquitetura.md`.)
- **Fica de fora:** mudar o papel de alguém além da passagem de titularidade (hoje só existem dono e colaborador, então um papel novo
  depende de decidir o que ele pode fazer).

**Gancho pra outro tópico:** "colaboradores" vira um diferencial pago — conta
simples (free) não permite convidar colaboradores (evita o owner precisar
compartilhar login/senha); planos pagos liberam convidar até N pessoas. Nível
de detalhe (limite por tier) fica pro tópico de **Monetização**.

**Adiado:** o que exatamente um domínio próprio altera na experiência além de
branding (ex: SEO próprio, analytics próprio) — discutir se/quando a demanda
aparecer de verdade.

## 2. Criação do sorteio e modalidades (fechado)

**Duas modalidades** (já descritas em `CLAUDE.md`, mantidas aqui só como
referência rápida):

1. **Números fixos** — comprador escolhe número(s) específico(s) numa grade.
2. **Cotas aleatórias** — sistema atribui número(s) disponível(is) na compra,
   sem o comprador escolher. Obrigatório acima de **100 números/cotas**
   (reduzido do limiar de 1000 que o BRRIFAS usava — 1000 bolinhas na tela é
   ruim de UX e o BRRIFAS já forçava esse modo acima de 1000 por esse
   mesmo motivo de performance/renderização).
3. A rifa **Grátis** fica travada em números fixos (nunca passa de 10
   números, então nunca atinge o limiar). Básica e Avançada podem ser fixo
   ou aleatório, seguindo a regra do limiar acima.

**Numeração dos números (decidido, 2026-12-18):** os números vão de **0 até o total menos 1**, com
zeros à esquerda até a largura do último (00 a 99 para 100 números, 000 a 999 para 1.000). É o
formato que casa direto com os últimos dígitos da Loteria Federal, que é como o sorteio externo é
feito na prática, e é o mesmo do sistema legado.

**Nas cotas aleatórias, a reserva guarda só a quantidade (jornada do comprador):** os números
sorteados são atribuídos pelo sistema **na baixa do pagamento**, e o comprador só os vê depois de
pago. A disponibilidade é o total menos os números já atribuídos e menos as quantidades ainda
reservadas ou em validação.

**Sem tempo real na tela de compra (decidido pro MVP):** nem WebSocket nem
polling. O grid carrega o estado atual uma vez no load da página; a
validação de verdade acontece no momento do clique de reservar/comprar —
atribuição/reserva **atômica no servidor** (constraint única + transação),
nunca confiando em dado vindo do cliente para decidir o que está disponível
(bug crítico do BRRIFAS: o pool de números candidatos vinha do próprio
cliente). Se o número já foi reservado por outra pessoa, a resposta da API
volta com erro e a tela reage só àquele clique. Pra modalidade de cotas
aleatórias isso é ainda mais simples — não existe grade pra sincronizar, só
um contador de progresso que recarrega no load da página. WebSocket fica
como possível melhoria futura, não MVP.

**Expiração de reserva (resolve o bug do BRRIFAS de número preso pra
sempre):** configurável por rifa pelo próprio dono (ele decide quanto tempo
um número reservado fica garantido pro comprador antes de voltar a ficar
disponível). O valor é informado **em horas, uma unidade só** (o organizador
não precisa converter, por exemplo, 2 dias em minutos): **padrão de 1 hora,
mínimo de 1 hora e máximo de 48 horas** (decidido em 2026-11-17, trocando o
piso de 10 minutos por 1 hora). O teto de 48h funciona como válvula de escape
automática, nunca dependendo do dono configurar certo, e a validação é só
"inteiro de 1 a 48". Um job agendado roda periodicamente e libera reservas
vencidas com base nesse valor (que nunca passa de 48h). O limite de reservas
simultâneas por comprador e a liberação manual (seção 4) cobrem o caso de um
número ficar preso por quem não paga.

**As 3 modalidades de criação/ativação de rifa:**

| | Grátis | Básica | Avançada |
|---|---|---|---|
| Faturamento potencial | até R$ 1.000 | de R$ 1.000 até R$ 10.000 | acima de R$ 10.000 (sem teto) |
| Modalidade de números | só fixo (máx. 10 números) | fixo ou aleatório (acima de 100 números, força aleatório) | fixo ou aleatório (mesma regra do limiar) |
| Uso | máx. 1 rifa grátis **ativa** por vez, máx. 3 por mês-calendário (o contador zera no dia 1 de cada mês, no horário de Brasília, `America/Recife`) | sem limite de quantidade | sem limite de quantidade |

- O teto de faturamento potencial é o que **classifica automaticamente** a
  rifa como Básica ou Avançada — não é uma escolha livre do dono, é
  derivado do valor por número × quantidade de números no momento da
  criação.
- **O Grátis exige as duas condições (decidido, 2026-12-17):** faturamento potencial até
  R$ 1.000 **e** até 10 números fixos. Um sorteio com faturamento até R$ 1.000 mas com mais de
  10 números (por exemplo, 200 cotas de R$ 2) é **Básica** e paga a primeira taxa da tabela
  (R$ 100). Assim o Grátis continua sendo só o tier de teste, e o sorteio de cotas, mesmo barato,
  paga a taxa.
- Faturamento potencial acima de R$ 10.000 **obriga** a rifa a ser Avançada
  (não é opcional) — motivo: acima desse valor, custodiar o dinheiro de
  vendas na nossa própria conta antes de repassar ao dono passa a ser um
  risco fiscal/operacional desproporcional; a Avançada resolve isso com
  split automático no ato do pagamento (ver tópico de Monetização).

**Pacotes de cotas: atalhos e promoções (decidido, 2026-11-18):** a decisão anterior de deixar
combos de cotas fora do escopo foi revista, porque promoção é comum no mercado e aumenta as
vendas. Atalhos de compra e promoções são **um conceito só**: o organizador cadastra **pacotes
de cotas**, e cada pacote vira um botão na página pública. Todo pacote tem uma quantidade e,
opcionalmente, um **valor total**. Sem valor total, vale quantidade vezes preço (é só um
atalho); com um valor menor, é uma promoção (por exemplo, 50 cotas por R$ 12,00 em vez de
R$ 12,50). Valem só para cotas aleatórias e, por serem regra de preço, travam na publicação.
Sem pacotes cadastrados, a página mostra +10, +50 e +100 pelo preço cheio (pacotes maiores
que o total do sorteio não aparecem). Entram no MVP, depois do núcleo. O faturamento potencial (tier e taxa) conta o **preço cheio**, decidido
na implementação.

**Detalhes fechados na implementação dos pacotes de cotas (2026-12-28), todos provisórios:**
- **Limites.** Até 8 pacotes por sorteio, cada um com **de 2 cotas até o total** do sorteio, e uma quantidade não se repete. O
  valor total do pacote pode ser **menor ou igual** ao preço cheio, **nunca maior**.
- **Quando o preço do pacote vale.** Só quando a compra tem **exatamente** a quantidade do pacote (50 cotas custam o pacote de 50,
  49 e 51 custam o preço cheio). Pacotes **não se combinam** (100 cotas não são dois pacotes de 50). O valor é calculado **no servidor**,
  na reserva, e fica guardado na compra, então a tela nunca decide quanto o comprador paga.
- **A página** lista os pacotes como botões, com "promoção, de R$ X" quando o valor é menor que o cheio, e sem pacotes mostra
  +10, +50 e +100 pelo preço cheio, sem os que passam do total.
- **O limite de reservas** do comprador nunca pode ficar menor que o maior pacote: o cadastro do pacote recusa e pede para aumentar
  o limite antes, e o passo das regras recusa baixá-lo abaixo do maior pacote.
- **Trava e mudança de números.** Os pacotes travam na publicação, por serem regra de preço. Se o organizador muda os números do
  rascunho, todos saem se o sorteio deixa de ser de cotas aleatórias, saem os maiores que o sorteio, e a promoção que passou a custar
  mais que o preço cheio vira um atalho comum.

## 3. Monetização (parcialmente fechado)

**Tabela única de taxa de ativação**, por faixa de faturamento potencial —
reaproveitada do BRRIFAS (valores antigos usados como base, ajustáveis
depois com dado real de mercado):

| Faturamento potencial até | Taxa de ativação | Tier |
|---|---|---|
| R$ 1.000 | grátis (sem taxa) | Grátis |
| R$ 5.000 | R$ 100 | Básica |
| R$ 10.000 | R$ 250 | Básica |
| R$ 50.000 | R$ 500 | Avançada |
| R$ 70.000 | R$ 750 | Avançada |
| R$ 100.000 | R$ 997 | Avançada |
| (catch-all, acima de R$ 100.000) | R$ 1.497 | Avançada |

- **Ativação é sempre avulsa, por rifa, sem bundling** — uma empresa com 3
  rifas Básicas paga 3 taxas (uma por rifa, pela faixa correspondente),
  independente de serem Básicas ou Avançadas misturadas. Não existe desconto
  por volume nem taxa única "por conta".
- **Retenção de percentual sobre vendas:** nas rifas **Grátis e Básica**, o
  dinheiro das vendas entra primeiro na conta/gateway da plataforma (não na
  conta do organizador), a plataforma retém uma % (valor exato **ainda não
  definido**, fica pro detalhamento futuro de Pagamentos) e repassa o
  líquido pro saldo do dono da rifa, que ele saca depois. **Nas rifas
  Avançadas isso não existe** — o Split do gateway já divide o pagamento
  entre plataforma e organizador no ato da transação, sem custódia nossa e
  com declaração fiscal mais exata pros dois lados.
- **Revisado no tópico de Pagamento (seção 5):** a ideia de que a
  custódia (e, portanto, a carteira com saldo sacável) seria obrigatória
  foi **abandonada** — o modelo final (split direto pra conta do próprio
  organizador, ou PIX manual pessoal) nunca deixa dinheiro de terceiro
  parado na nossa plataforma. SorteandoAqui **não precisa de carteira com
  saldo/saque** — no máximo, um resumo financeiro somente-leitura por rifa
  (vendas, comissão, líquido) como conveniência de dashboard, não como
  estrutura de custódia.

**Ideia em aberto, não decidida ainda:** créditos de ativação ("tokens")
para contas assinantes — um plano daria um pool de créditos (ex: 500
tokens) que o dono consome pra ativar rifas sem pagar a taxa da tabela em
dinheiro (ex: 500 tokens ativam uma rifa de até R$ 50.000, ou 2 rifas de até
R$ 10.000 cada, consumindo a mesma lógica da tabela de faixas). Créditos
nunca seriam sacáveis como dinheiro, só uso interno na plataforma. Detalhar
quando entrarmos no tópico de planos de assinatura.

**Comissão do split (decidido, 2026-11-17, SUBSTITUÍDA em 2026-12-28, ver a seção 5): 5%** sobre as vendas feitas por split
(o `marketplace_fee`), no mesmo valor para todos os tiers. É um valor baixo de
propósito, para captar os primeiros usuários; quando o uso e a facilidade da
plataforma forem o motivo de eles ficarem, a comissão é reajustada. Fica como
constante na classe dona da regra (seção 4 de `arquitetura.md`). A ideia antiga
de reter uma % em custódia foi abandonada (seção 5). A comparação com o que os
concorrentes cobram está registrada em `docs/pesquisas.md`.

**Cobrança da taxa de ativação (decidido, 2026-11-17):** o organizador paga a
taxa por **PIX gerado pela conta do Mercado Pago da plataforma**, via API (QR
code e "copia e cola"). O webhook só avisa: o sistema **reconsulta a API** do
Mercado Pago para confirmar o pagamento e ativa o sorteio automaticamente, de
forma idempotente (padrão da seção 3 de `arquitetura.md`). No MVP é só PIX;
cartão fica para depois. Fica descartada a chave PIX fixa com conferência
manual, o ponto frágil do BRRIFAS. É uma venda direta da plataforma, que não
passa pelo split, e por isso traz uma integração básica com o Mercado Pago
(cobrança PIX e webhook) para antes da etapa do split. No tier Grátis não há
cobrança: a publicação ativa direto.

**Detalhes fechados na implementação da taxa de ativação (2026-12-28), todos provisórios até haver um teste real:**
- **A tabela** está na classe `RaffleTier` (faixas de R$ 5.000, 10.000, 50.000, 70.000 e 100.000, e acima disso). Um faturamento
  exatamente no limite paga a faixa de baixo. O sorteio de até 10 números e até R$ 1.000 não paga.
- **A cobrança.** O organizador abre a tela da taxa a partir da revisão do sorteio, e o sistema pede ao Mercado Pago um PIX da conta
  da plataforma, com o valor da faixa **no momento**, guardado na cobrança. O PIX vale **24 horas**. Pedir de novo enquanto o PIX é
  válido e do mesmo valor devolve o mesmo PIX, e dois cliques ao mesmo tempo nunca criam dois. Se o valor mudou (os números ou o preço
  mudaram de faixa), o PIX antigo é cancelado e um novo é pedido; um PIX vencido é encerrado.
- **O que vai ao gateway:** só o valor, uma descrição genérica ("Taxa de ativação de sorteio"), a referência e o e-mail de quem
  clicou, que o Mercado Pago exige. Os logs não levam dado pessoal.
- **A confirmação.** O webhook só avisa: ele precisa de assinatura válida (sem segredo configurado nada é aceito), responde na hora e
  enfileira uma checagem que **pergunta ao Mercado Pago**; só vale se a referência e o valor forem os da cobrança. É idempotente, e
  duas checagens ao mesmo tempo pagam e publicam uma vez só. Como o Mercado Pago não manda notificação para credenciais de teste e
  uma real pode se perder, uma **conciliação a cada minuto** confere de novo as cobranças que ainda podem ser pagas, e a tela tem o
  botão "Já paguei, conferir agora".
- **Pagou, mas não publicou.** Se a taxa foi paga e o sorteio não pôde ser publicado (os números subiram para uma faixa maior ou a
  empresa ficou sem conta de recebimento), o pagamento fica guardado e o organizador publica depois, **sem pagar de novo**. Um
  pagamento só vale se cobrir a taxa do sorteio **como ele está agora**; pago a menos, é preciso pagar a faixa nova inteira (sem
  crédito do que foi pago), e isso é decisão provisória. Um pagamento que chega depois de a cobrança ser cancelada ainda vale.
- **Publicado por pagamento** não conta nos limites do Grátis. A taxa **não é devolvida** se o sorteio for cancelado (provisório).
- **Falta verificar com o Mercado Pago real:** se o PIX exige o CPF do pagador, o formato aceito para a data de validade, e a
  assinatura do webhook, que só foi lida no código do SDK oficial.

## 4. Reserva e compra de números (fechado)

**Compra rápida sem conta, mantida (decidido):** o comprador não precisa se
cadastrar — informa os dados e compra direto. Motivo: fricção de cadastro
mata venda por impulso, que é o perfil dominante de quem compra número de
sorteio.

**Falha do BRRIFAS identificada e corrigida:** lá, "Meus bilhetes" buscava
só por e-mail/telefone digitado e devolvia os dados na hora — qualquer
pessoa que soubesse o contato de outra conseguia ver os bilhetes dela. No
SorteandoAqui:

- **E-mail é obrigatório** na compra; telefone é **opcional**
  (complementar — útil pro organizador contatar o ganhador, e pronto pra
  quando a API do WhatsApp da Meta for integrada no futuro).
- Cada compra gera um **token único e não-adivinhável** (ligado ao grupo de
  bilhetes daquela transação).
- A tela de confirmação já mostra os bilhetes na hora (óbvio: quem está
  comprando é ela mesma, sem necessidade de prova nesse instante), e o
  link com o token é enviado por e-mail como comprovante/acesso futuro.
- Recuperação posterior ("reenviar meus bilhetes") nunca devolve dados
  direto na tela — só dispara um novo link de acesso pro e-mail informado
  (padrão "esqueci minha senha"). Sabendo só o e-mail de alguém não dá mais
  acesso aos bilhetes dela.
- Esse fluxo é só por e-mail no MVP (sem WhatsApp) — não existe estado
  intermediário capenga pra quem só tem telefone, porque telefone não é
  canal de recuperação de bilhete, só dado de contato complementar.

**Limite de reserva simultânea (não é limite de compra total):** o
problema real não é alguém comprar muito — isso é bom pra receita. O
problema é **sabotagem entre concorrência**: no BRRIFAS, o dono de uma
rifa concorrente conseguia chegar em outra rifa e reservar todos os
números, travando novos compradores de fecharem a compra. A combinação de
duas regras resolve isso:

- **Expiração de reserva** (seção 2, já fechada) limita **por quanto
  tempo** um número fica travado sem pagamento (máx. 48h).
- **Limite de reserva simultânea**, configurável pelo dono da rifa de **1 até o
  total** de números/cotas do sorteio (decidido em 2026-11-17, trocando a faixa
  fixa de 1 a 100 do BRRIFAS), com **padrão de 10** (ou o total, se o sorteio
  tiver menos de 10 números). Nas cotas aleatórias, o padrão é o tamanho do **maior pacote
  de cotas** (seção 3), e o limite nunca pode ficar menor que o maior pacote: se o
  organizador cadastrar um pacote maior que o limite, o sistema avisa e pede para aumentá-lo. Quem tem 20.000 cotas pode permitir reservar as
  20.000 se quiser, e o campo mostra uma mensagem orientando que valores altos
  não são boa prática, por causa do risco de sabotagem, mas a decisão é do
  organizador. O limite restringe **quantos** números/cotas
  a mesma identificação (e-mail, e telefone se informado) pode manter em
  status "reservado" ao mesmo tempo, **naquela rifa**. Uma vez pago, o
  número sai de "reservado" e vira "vendido" — não conta mais pro limite,
  então um comprador legítimo pode comprar em várias rodadas sem travar em
  nada. Vale pras duas modalidades (número fixo e cota aleatória).

**Pagamento informado e status `under_review` (decidido, 2026-11-18):** no PIX manual, o
comprador tem um botão "Já paguei" simples, sem formulário e sem comprovante anexado. O
clique marca a compra como **em validação** (`under_review`), um status próprio, diferente
de `reserved`:

- O job que libera reservas **ignora** esse status, para nunca reabrir um número que o
  comprador já pagou. Não há vencimento, porque o organizador pode ficar dias fora do ar, e
  reabrir o número geraria compra duplicada.
- O limite de reservas do comprador conta **tudo que ainda não foi pago**: `reserved` e
  `under_review`. Sem isso, bastaria reservar até o limite e clicar "Já paguei" para
  congelar o estoque. A checagem acontece ao criar a reserva, antes de qualquer QR code, e a
  mensagem diz quantas cotas estão reservadas e quantas em validação, e quanto ainda pode
  reservar.
- O organizador vê no painel um contador "para conferir" e escolhe entre **marcar como pago**
  (com a confirmação "você conferiu no extrato?") e **"não encontrei"**, que libera os
  números e avisa o comprador. Não há tempo real nem e-mail a cada clique.
- Compras paradas em validação geram **lembretes por e-mail ao organizador**, depois de 24
  horas e a cada 72 horas enquanto houver pendência.
- Na página pública, o número aparece como "em validação", indisponível.
- **Risco aceito:** quem usa vários e-mails descartáveis ainda consegue congelar números
  até o organizador rejeitar. Validar o e-mail de todo comprador estragaria a compra rápida,
  então não se faz.

**Detalhes fechados na implementação das reservas (2026-12-18):**
- **Compra e bilhete.** A compra agrupa o que um comprador segura (quantidade, valor, status, token e
  prazo), e o bilhete é um número seguro por uma compra. Número livre é número sem bilhete, então
  liberar uma reserva é apagar os bilhetes dela. O banco recusa o mesmo número duas vezes no
  mesmo sorteio, como última barreira.
- **Números fixos** gravam os números escolhidos na reserva. **Cotas aleatórias** gravam só a
  quantidade, e os números sorteados são atribuídos na baixa do pagamento, entre os que ninguém segura.
  A disponibilidade das cotas é o total, menos os números já atribuídos, menos as quantidades
  reservadas ou em validação.
- **Limite por comprador.** Conta `reservada` e `em validação` do mesmo e-mail **ou** telefone naquele
  sorteio (e-mail em minúsculas, telefone só com dígitos; quem não informa telefone é reconhecido pelo
  e-mail). É checado antes da disponibilidade, e a mensagem diz quanto está reservado, quanto está em
  validação e quanto ainda pode reservar.
- **"Já paguei" e baixa** são aceitos mesmo quando o prazo da reserva já passou, desde que a tarefa de
  expiração ainda não a tenha liberado, porque o comprador pode ter pago nesse intervalo.
- **Expiração.** Uma tarefa agendada a cada minuto libera só as reservas vencidas. `Em validação` e
  `paga` nunca expiram.
- **Em aberto, achado na revisão de segurança (2026-12-29), para você decidir:** "Já paguei" tira o prazo da compra, e a reserva é anônima. Quem
  quiser pode, com e-mails inventados (o limite é por e-mail ou telefone, e há só 10 pedidos por minuto por IP), reservar e clicar "Já paguei" até
  prender todos os números de um sorteio de 100 números em cerca de 10 pedidos, até o organizador recusar uma por uma; e usar o e-mail ou o telefone de
  outra pessoa gasta o limite dela naquele sorteio. Saídas possíveis, cada uma com custo: (a) um captcha (Turnstile ou similar) na reserva, que é um
  serviço externo novo; (b) um prazo máximo para a compra "em validação" (por exemplo, voltar a liberar depois de N dias sem o organizador agir), que muda
  a regra de que só o organizador decide; (c) um limite de reservas por sorteio e por minuto, que também barra compradores de verdade num lançamento
  grande. Fora isso, a mensagem do limite diz quantos números aquele e-mail ou telefone tem, o que ajuda quem comprou e também revela a quem digita o
  e-mail de outra pessoa; tirar a contagem custa clareza para o comprador.
- **Em aberto:** quando o pagamento chega **depois** de a reserva ser liberada, o sistema recusa a baixa,
  porque os números podem já ser de outra pessoa. Por ora esse caso se resolve fora do sistema
  (devolver o valor ou o comprador reservar de novo). Vale decidir um tratamento melhor com o uso real.

**Detalhes fechados na implementação da página pública (2026-12-21):**
- **Endereço.** `/sorteio/{slug}`, onde o slug é o prêmio escrito como slug mais um sufixo aleatório de seis
  caracteres (`cesta-de-cafe-k3x9ab`). O sufixo torna o endereço difícil de adivinhar e separa sorteios do mesmo
  prêmio. O slug nasce com o rascunho e **nunca muda**, mesmo que o texto do prêmio seja editado, para os
  links já compartilhados continuarem valendo. O id numérico nunca é usado na rua.
- **Quem vê.** Só sorteio **no ar** é público. Rascunho não existe para o público (404), e o organizador o
  vê na pré-visualização.
- **Andamento.** A barra conta só o que foi **vendido (pago)**. O que está reservado ou em validação aparece
  à parte, porque ainda pode voltar.
- **Privacidade.** A página nunca diz quem comprou ou segura um número, nem mostra a conta de recebimento do
  organizador. A grade só informa o estado de cada número: livre, reservado, em validação ou vendido.
- **Pré-visualização.** É a mesma página, montada pelos mesmos dados, com a faixa "Pré-visualização", e vale
  para qualquer membro da empresa assim que quantidade e valor estão preenchidos. Depois de publicar, a
  revisão mostra o link para compartilhar.
- **Cotas.** Sem pacotes cadastrados, a página oferece +10, +50 e +100 pelo preço cheio, sem os que passam
  do total do sorteio.

**Detalhes fechados na implementação da compra sem login (2026-12-21):**
- **Fluxo.** O comprador reserva pela página pública (nome, e-mail e, se quiser, telefone com DDD) e cai na
  página da compra, aberta por um link com token. Nela vê o estado, a contagem regressiva, os números e, enquanto
  a compra está **reservada**, o PIX (QR e copia e cola) e o botão "Já paguei". Em validação, paga ou vencida, o bloco
  do PIX some. Nas cotas, os números só aparecem depois de paga.
- **PIX.** O valor é o exato da compra, o dinheiro vai para a conta de recebimento do sorteio, e o identificador
  (`txid`) é `SA` mais o número da compra com zeros (`SA00000042`), que o organizador acha no extrato. Nunca é o
  token. O QR é desenhado no servidor com `bacon/bacon-qr-code`.
- **O link da compra** é o único acesso: não há conta nem senha. Por isso a página não é indexada por buscadores,
  não envia seu endereço a outros sites e nunca mostra e-mail, telefone ou dados de outros compradores.
- **E-mails** (em fila, só depois de gravar): um ao reservar, com o link e o prazo, e outro quando o organizador
  confirma o pagamento, com os números. Falhar a reserva não envia nada, e confirmar duas vezes avisa uma só vez.
- **"Reenviar meus bilhetes".** O comprador informa o e-mail e recebe um e-mail com o link de cada compra (até as
  10 mais novas, sem as reservas liberadas). A resposta da tela é **sempre a mesma**, exista ou não compra naquele
  e-mail, e nunca mostra dados na tela.
- **Limites de tentativas** (por visitante): 10 reservas por minuto, 60 aberturas de link por minuto e, na
  recuperação, 5 pedidos por minuto e **3 por hora para o mesmo e-mail** (exista ou não compra), para o formulário
  não servir para lotar a caixa de entrada de outra pessoa.

**Detalhes fechados na implementação do resultado declarado (2026-12-22):**
- **Quem e quando.** Qualquer membro da empresa (dono ou colaborador) registra o resultado, pela tela de vendas,
  enquanto o sorteio está no ar, porque a decisão de encerrar é do organizador. Um rascunho não tem número vendido,
  então não há resultado a registrar. O organizador informa o **número sorteado** e, se quiser, **como foi sorteado**
  (até 500 caracteres), e o navegador pergunta antes, porque não há volta.
- **O número tem de ter sido vendido e pago.** Cada recusa explica o motivo no próprio campo: o número não existe
  (e diz a faixa válida), ninguém o comprou (e lembra que a regra para número não vendido, como "vale o próximo", é
  aplicada pelo organizador por fora), ou está reservado com o pagamento ainda não confirmado (e pede para dar baixa nas
  vendas e tentar de novo). A plataforma nunca escolhe o vencedor.
- **O resultado vale uma vez só e não muda.** É dado estruturado no sorteio (número, compra vencedora, momento e
  anotação), gravado com o sorteio travado para dois pedidos não registrarem resultados diferentes. Corrigir um
  resultado errado depois fica **em aberto** e, se vier, será uma ação do Suporte, com auditoria.
- **O que acontece ao encerrar.** O sorteio passa a **Encerrado** e deixa de aceitar reservas (quem estava com a página
  aberta recebe a mensagem "Este sorteio não está no ar"). As reservas ainda não pagas são **liberadas** sem avisar
  ninguém, como na liberação manual. As compras em validação **continuam**, e o organizador ainda pode confirmá-las
  ou dizer "não encontrei". Os números pagos não mudam.
- **Quem vê o quê.** A **página pública** continua no mesmo endereço e mostra "Sorteio encerrado", o número sorteado,
  a data em que o resultado foi registrado, como foi sorteado e o ganhador abreviado (primeiro nome e inicial do último,
  como "Maria S."). A **página de cada compra** mostra o mesmo, e quem ganhou é parabenizado. Só a **tela de vendas**
  mostra o ganhador completo (nome, e-mail e telefone), que é o que o organizador precisa para entregar o prêmio.
- **E-mail.** Só o comprador do número sorteado é avisado, em fila, com o número, o nome do organizador e o link da
  compra. Os outros compradores veem o resultado ao abrir a página, sem e-mail.
- **Conta de recebimento.** Como o sorteio no ar, o encerrado impede a exclusão da conta de recebimento que ele usa.

**Detalhes fechados na implementação do acompanhamento do organizador (2026-12-21):**
- **Tela de vendas do sorteio** (`/empresas/{empresa}/sorteios/{sorteio}/vendas`), para qualquer membro da empresa:
  **Compartilhar** (link e QR code), **Andamento** (vendidos, reservados, livres, valor arrecadado e quantos
  pagamentos estão "para conferir") e **Vendas** (as compras, da mais nova para a mais antiga, com nome, e-mail e
  telefone do comprador, filtro "para conferir" e páginas de 25). O organizador vê o contato do comprador, mas
  **nunca** o token do link da compra.
- **Marcar como pago** serve para reserva ou compra em validação e pergunta "você conferiu no extrato?" no
  navegador. Confirma o pagamento, sorteia os números das cotas e avisa o comprador por e-mail.
- **"Não encontrei"** vale só para compra em validação: libera os números, passa a compra para o novo status
  **Liberada** e avisa o comprador por e-mail para ele falar com o organizador se pagou.
- **"Liberar"** vale só para reserva ainda não paga, e **não** avisa o comprador. Uma compra em validação não
  pode ser liberada por aqui (tem alguém dizendo que pagou), e uma compra paga não se desfaz por nenhum dos dois.
  Repetir a ação numa compra já liberada não faz nada e não manda segundo e-mail.
- **Lembretes.** De hora em hora, uma tarefa procura empresas com algum pagamento avisado há mais de 24 horas
  e não lembrado nas últimas 72 horas. Cada uma recebe **um** e-mail, para todos os seus membros, com a contagem de
  pagamentos em cada sorteio (inclusive os mais novos) e o link da tela de vendas já filtrada. Todos os listados
  passam a contar como lembrados, e o aviso se repete a cada 72 horas enquanto houver pendência.
- **Painel.** Cada sorteio da lista mostra quantos pagamentos esperam conferência e leva à tela de vendas.

**Liberação manual de reserva:** o dono da rifa ou um `colaborador` da
conta (papéis definidos no tópico de multi-tenancy) pode ver as reservas
ativas de uma rifa e liberar manualmente uma reserva antes do job
automático de 48h agir — cobre casos que o job periódico não resolve a
tempo (cancelamento a pedido do comprador, suspeita de fraude, etc.).

## 5. Pagamento (fechado)

**Mudança de rumo importante:** o desenho original (custódia nossa pra
Grátis/Básica, retendo % e repassando líquido pro organizador) foi
**abandonado**. Motivo: dinheiro passando pela nossa própria conta antes
do repasse nos colocaria, na prática, como vendedores do bilhete —
gerando obrigação de emitir nota fiscal por transação e cancelá-la em caso
de estorno, em potencialmente milhares de vendas pequenas (ex: cotas de
R$0,05). Isso é um risco fiscal desproporcional, identificado pelo próprio
usuário durante a discussão.

**Decisão final: duas formas de recebimento disponíveis pro organizador,
não travado em uma só — maleável por design.**

**1. PIX manual** — o organizador usa a própria chave PIX pessoal, fora de
qualquer integração nossa. **Esforço nosso é zero**: não verificamos
comprovante, não mediamos duplicidade, estorno ou qualquer disputa — ele
mesmo marca a cota como paga no próprio painel (um toggle simples, não um
fluxo de aprovação administrado por nós, ao contrário do BRRIFAS, onde
admins conferiam comprovante manualmente). **Não trava a ativação da
rifa** — a taxa de ativação é sempre cobrada e a rifa sempre ativa,
independente do modo escolhido. Em troca de não conectar gateway, o
organizador perde acesso às ferramentas de gestão financeira/estorno do
nosso dashboard (só disponíveis a quem usa split) — isso já funciona como
incentivo natural pra migrar, sem precisarmos forçar nada.

Decisão de 2026-11-18: o PIX manual **não ganha ferramentas extras** (nada de formulário de
pagamento, comprovante anexado ou conferência assistida), porque a plataforma não ganha nada
com ele e o objetivo é levar o organizador ao split. O painel mostra um convite discreto: "Com
o split, o pagamento é confirmado sozinho e você não confere um por um". O desconforto fica
no lado do organizador; o fluxo do comprador segue claro, com QR code e "copia e cola" com o
valor exato.

**Como o comprador paga no PIX manual (decidido, 2026-11-17):** o organizador informa só a
chave PIX, o nome e a cidade. O sistema gera o QR code e o "copia e cola" com o valor exato
de cada compra, e o dinheiro vai direto para a conta dele. Não há upload de QR code, porque
um QR estático não carrega o valor e o comprador teria que digitá-lo. A empresa pode ter
várias contas de recebimento, com uma padrão, e cada sorteio pode usar outra conta.

Detalhes fechados na implementação (2026-12-15): a pessoa escolhe o **tipo da chave** (CPF, CNPJ,
celular, e-mail ou chave aleatória) e o sistema valida a chave pelo tipo; o QR de cada compra leva
o código da compra como identificador da transação (`txid`), para o organizador achar o pagamento
no extrato; só o dono da empresa mexe nas contas (o colaborador não acessa cobrança); a primeira
conta vira a padrão, e apagar a padrão promove a mais antiga.

**Decisão de 2026-12-23 sobre o gateway e os meios de pagamento:** o Mercado Pago **deixa de ser o
candidato principal** do split. A pesquisa técnica (`docs/pesquisas.md`) não encontrou na documentação
oficial a confirmação de que o PIX funciona com a comissão (ela é silenciosa), e o dono decidiu que
não vale integrar um gateway que talvez não cubra 100% do modelo. O gateway será escolhido numa nova
pesquisa, e os critérios já fechados são: **o split tem de funcionar no PIX** e **não haverá cartão de
crédito**, porque o chargeback já prejudicou muito um negócio anterior do dono. Pedir o CPF do comprador
é aceitável. A decisão vale tanto para o split quanto para a taxa de ativação, que deve usar o mesmo
gateway, para haver uma integração só.

**Decisão de 2026-12-28 (substitui as de split e de comissão):** o dono decidiu **abandonar o split e a
comissão sobre as vendas**. O motivo é de posicionamento: depois da pesquisa jurídica (seção 6) e da
discussão de custódia, a plataforma não quer participar do resultado financeiro dos sorteios, e uma
porcentagem sobre as vendas é o jeito mais direto de criar esse vínculo. O que muda:
- **Sem comissão e sem split.** Some o `marketplace_fee` de 5%. Quem conecta a conta do gateway (OAuth)
  recebe o dinheiro direto na conta dele, e a plataforma só cria a cobrança em nome dele, sem cobrar nada
  por venda. Nunca há custódia nem repasse.
- **Gateway: o Mercado Pago**, por ser o mais usado e básico (cobrança PIX, webhook, estorno e OAuth já
  estão documentados na pesquisa de 2026-12-22). Sem split, o que travou o Mercado Pago deixa de existir.
  PagBank e Asaas saem da lista, e a pergunta enviada ao PagBank perde a urgência. A taxa de ativação usa o
  mesmo gateway, pela conta da própria plataforma.
- **Mensalidade pela automação (nova, a detalhar).** A plataforma cobra uma assinatura pelo que ela
  economiza de tempo e esforço ao organizador: confirmação automática do pagamento e estorno automático
  pelo gateway. Quem não paga continua usando o sistema no **modo manual** (PIX próprio, "marcar como
  pago", "não encontrei", liberar reservas, cancelar), nunca perde o sorteio e **nenhum comprador é
  prejudicado**: as reservas e as compras pagas continuam valendo, e só muda quem executa a baixa e o
  estorno (o organizador, à mão). Em aberto: o valor, como cobrar (PIX mensal, já que cartão está fora), se
  a assinatura vale por sorteio ou por conta, a regra de fidelidade enquanto há sorteio no ar, um sorteio
  ativo por vez, o que acontece com cobranças automáticas pendentes quando vence, e o seu encaixe com o
  Grátis.
- **Taxa de ativação: igual**, com as mesmas faixas e regras. O critério da faixa é o faturamento
  potencial. O dono justifica a cobrança proporcional pelo esforço (volume, servidor, chamadas ao
  gateway), e a pergunta "faixa por faturamento ou por quantidade de números" fica para o advogado.
- **A faixa Avançada** deixa de ser obrigatória por causa do split: acima de R$ 10.000 ela é só uma
  faixa de taxa maior.
- **Marcar como estornado** não existe (o cancelamento mantém as compras pagas e não registra quem foi
  reembolsado). Continua como o item "reembolso individual" do roteiro.
- **Contexto.** A plataforma não será comercializada: é um projeto de portfólio conduzido como se fosse
  real. Os pontos jurídicos e contábeis (custódia, enquadramento, Lei 5.768) continuam sem parecer
  profissional, e os documentos de hoje não os resolvem.

**2. Split (SUBSTITUÍDO em 2026-12-28; mantido como histórico) (recomendado, habilitado automaticamente a quem conectar
gateway)** — **cada organizador precisa de sua própria conta no gateway**
(Mercado Pago, candidato principal — confiança do público BR, já é
referência no mercado de rifas), **conectada via OAuth** à aplicação da
SorteandoAqui. Não é uma sub-conta criada por nós "por debaixo" da nossa
conta — é a conta própria do organizador, só autorizada a receber
cobranças criadas pela nossa aplicação em nome dele. Se o organizador já
está dispondo a conectar qualquer conta de gateway, não existe razão pra
oferecer um modo "conectado mas sem split" — conectar já habilita split
automaticamente (não custa nada extra a ele, e nós ganhamos comissão).

- Na cobrança (PIX ou outro meio), o gateway já nasce com a regra de split
  configurada: o valor líquido vai direto pra conta MP do organizador, e
  nossa comissão (`marketplace_fee`) vai direto pra conta MP da
  plataforma. **O dinheiro nunca passa pela nossa conta antes do
  organizador receber a parte dele.**
- Comissão justificada pela tecnologia fornecida (confirmação automática,
  dashboard financeiro, fluxo de estorno gerenciável por nós) — não por
  "sermos o intermediário financeiro" no sentido regulatório. Isso importa
  além do fiscal: existe diferença entre ajudar pagamentos a acontecerem e
  ser classificado como **Instituição de Pagamento** perante o Banco
  Central (regime regulatório pesado). Usando o split de um gateway já
  licenciado para isso (MP), a SorteandoAqui nunca precisa desse registro
  — somos só o integrador tecnológico por cima da instituição licenciada.
- **Estorno:** reversão **proporcional** entre as partes é o padrão
  adotado (se o organizador ficou com 90% e nós com 10%, o estorno tira
  90/10 dos dois saldos) — decisão de negócio nossa, não imposição técnica
  (a maioria dos gateways permite configurar diferente). Risco operacional
  conhecido: se o organizador já sacou antes do estorno, não há de onde
  tirar automaticamente. **Isso não é resolvido com carteira/retenção
  nossa** (nunca temos custódia do saldo dele) — a mitigação precisa vir
  de uma capacidade do próprio gateway (ex: repasse programado/com atraso
  em vez de liberação instantânea pro organizador) — validar se o gateway
  escolhido oferece isso.
- **Quem emite nota fiscal da venda do bilhete é o organizador** (a venda
  é dele, o dinheiro cai na conta dele) — não é responsabilidade da
  SorteandoAqui. Nossa própria nota fiscal é **sempre de serviço
  tecnológico** (comissão de intermediação), e pode ser **consolidada
  periodicamente** (por rifa encerrada ou por período, não por
  transação) — desenho nosso, evita o problema de "100 cotas vendidas +
  estorno = 100 interações fiscais" também do nosso lado.
- **Posicionamento legal da SorteandoAqui, travado (frase-âncora da
  decisão):** "não somos responsáveis pela rifa, e não somos
  intermediador de pagamento" — a plataforma fornece **apenas
  tecnologia**, cobrada via comissão (split) ou taxa de ativação (ambos os
  modos). Não é responsável pela legalidade do sorteio, veracidade do
  prêmio, nem por qualquer regularização fiscal ou regulatória da rifa
  (histórico no Brasil inclui exigências específicas pra rifas/sorteios,
  ex: autorizações ligadas à Caixa Econômica Federal em certos casos). E
  não é classificada como **Instituição de Pagamento** perante o Banco
  Central — quem desempenha esse papel regulado é o gateway (MP), nós só
  integramos por cima. Isso precisa estar **formalizado em contrato**
  (Termo de Uso/Contrato do Organizador, com aceite explícito no cadastro
  ou na criação da rifa) — não é só um princípio verbal, é o que sustenta
  essa posição se for questionada.

**Fricção de onboarding (organizador leigo sem conta de gateway):** não é
mais um problema a "resolver" — o modo PIX manual já é o fallback
sempre disponível, sem bloquear a ativação da rifa e sem nenhum esforço
nosso. O que fazemos é **incentivar a migração pro split** (que é
estritamente melhor pros dois lados: ele ganha ferramentas de gestão
financeira/estorno, nós ganhamos comissão) via tutorial guiado de conexão
da conta MP dentro do próprio app, e oferta de consultoria/suporte
assistido pra quem travar nesse passo — nunca via obrigação.

**Itens jurídicos, contábeis e de gateway conhecidos (sem sessão jurídica
dedicada; os dois últimos são verificações técnicas da fase de pagamento):**
- Enquadramento tributário exato da SorteandoAqui (CNAE como
  tecnologia/intermediação de pagamentos).
- Redação do Termo de Uso/Contrato do Organizador (responsabilidade
  fiscal/regulatória, veracidade do prêmio).
- Prazo legal de emissão de NF-e/NFS-e (varia por tipo e município) —
  aplicável à nota de comissão da plataforma.
- Se existe exigência regulatória específica pra rifas/sorteios no Brasil
  além do fiscal comum.
- Se o gateway escolhido suporta repasse programado/com atraso pro
  organizador (mitigação de risco de estorno sem saldo), e como configurar.
  **Pesquisado em 2026-12-22 (`docs/pesquisas.md`): a API do Mercado Pago não
  oferece.** O prazo de liberação é do vendedor, e a mitigação precisa ser outra.
- Mecânica exata de split/estorno via PIX no gateway escolhido (validar
  contra documentação oficial, não assumir). **Pesquisado em 2026-12-22: o
  estorno com split é proporcional e a documentação não confirma PIX com split.**
  Falta a confirmação do Mercado Pago e um teste real (item 3 de "Em aberto" em
  `docs/pesquisas.md`).

**Necessidade futura registrada (não implementar agora):** um **segundo
gateway de pagamento como fallback** — a regra de negócio é não perder
venda se o Mercado Pago sair do ar. Cuidado de desenho a lembrar: o split
depende de cada organizador ter uma conta conectada via OAuth *naquele*
gateway, então um failover de split exige que o organizador também conecte
uma conta no segundo gateway. O PIX manual não é afetado.

## 6. Sorteio e resultado (fechado, com risco jurídico aceito)

**Mecanismo do sorteio:** sempre **externo e declarado pelo organizador**
(Loteria Federal, live, qualquer método por fora) — **não** construir um
botão de "sortear pela nossa própria plataforma" (RNG nosso). Decisão
embasada em pesquisa jurídica (ver alerta abaixo): concorrentes reais do
mercado brasileiro (Plataforma Rifa, RifaUp, 123Rifas, Sortify) adotam
essa mesma postura deliberadamente, e a Plataforma Rifa declara
textualmente "não realizamos sorteios" mesmo ao conferir automaticamente
contra a Loteria Federal. **Verificação automática contra API da Loteria
Federal também fica fora do MVP** — mesmo isso já é tratado com cautela
pelo mercado, e a variabilidade de regras (3 primeiros dígitos, 3 últimos,
etc., conforme cada rifa define) adicionaria complexidade desproporcional
ao valor. Resultado fica **declarado/confiado**, como no BRRIFAS, mas como
**dado estruturado** (`winning_number`/`winner_id`/`drawn_at` reais, nunca
texto solto sobrescrevendo um campo — correção técnica óbvia, sem
discussão de negócio necessária).

**Múltiplos prêmios por rifa, desde o MVP** — modelo com 3 tipos de prêmio
por rifa, não excludentes entre si:
1. **Sorteio principal** — resolvido pelo mecanismo acima, define o(s)
   colocado(s) (1º, e opcionalmente 2º/3º).
2. **Cota premiada** — número(s) específico(s) definido(s) pelo
   organizador na criação (ex: 1234, 9999, 5050), que premia(m)
   automaticamente quem comprar aquele número, independente do sorteio
   principal.
3. **Ranking de compradores** — prêmio pra quem mais comprou cotas (1º,
   2º lugar em volume).

**Quem pode usar os prêmios extras (decidido, 2026-11-17):** a cota premiada e o
ranking de compradores existem nos sorteios **Básica e Avançada**. O **Grátis**, com no
máximo 10 números fixos, só tem o sorteio principal, e o bloco de prêmios extras não
aparece na criação. Não há trava só para a Avançada, porque o tier é classificado
automaticamente pelo faturamento e não é um plano que se compra.

**Detalhes fechados na implementação da cota premiada e do ranking (2026-12-28), todos provisórios:**
- **Limites:** até 20 cotas premiadas e 3 colocações no ranking por sorteio, e o nome de cada prêmio com até 120 caracteres. Cada
  cota premiada é um número que existe no sorteio, do primeiro ao último, e não se repete. O organizador digita o número como o
  comprador o vê (`07`), e linhas em branco do formulário são ignoradas.
- **Trava e mudança de números.** Os prêmios extras são editados só no rascunho e travam na publicação. Se o organizador muda os
  números do rascunho, o que deixa de fazer sentido some: tudo, e a revelação volta ao padrão, se o sorteio virou Grátis, e só as
  cotas premiadas que ficaram além do último número nos outros casos.
- **Revelação imediata:** uma cota premiada aparece na página pública quando o número é **vendido e pago** (reservado ou em
  validação não revela nada) e mostra o ganhador pelo nome abreviado. **Revelação no encerramento:** nada aparece até o
  encerramento, e então aparecem todas. A página diz quantas ainda estão escondidas, e a cota que ninguém comprou aparece como
  "não foi vendido". As colocações do ranking são sempre listadas, e os ganhadores só depois do encerramento e se a conta puder operar.
- **Apuração no encerramento,** na mesma transação do resultado e depois de soltar as reservas não pagas, gravada no prêmio para o
  resultado nunca mudar. A **cota premiada** é de quem tem o número numa compra **paga**. O **ranking** conta números pagos por
  pessoa, somando as compras do mesmo e-mail (sem diferenciar maiúsculas), e o **empate vai para quem pagou primeiro**. Cada
  colocação vai para uma pessoa diferente, a colocação sem ninguém fica sem ganhador, e a mesma pessoa pode ganhar cota premiada e
  colocação. O ranking conta **quantidade de números**, não dinheiro. O sorteio cancelado não apura nada.
- **Avisos.** Cada ganhador recebe **um e-mail só**, com todos os prêmios extras dele, além do e-mail de quem ganhou o principal. A
  página da compra mostra os prêmios extras da compra que ganhou: a da cota premiada é a compra do número, e a do ranking é a
  compra **mais antiga e paga** da pessoa. O organizador vê todos os ganhadores por inteiro (nome, e-mail e telefone) na tela de
  vendas. A entrega dos prêmios extras, como a do principal, é do organizador.

**Revelação da cota premiada é configurável pelo organizador** — ele
escolhe entre revelar **imediatamente** (assim que o número é vendido) ou
só **no encerramento**, junto do resultado principal. Padrão (decidido em
2026-11-17): imediato (é o que o mercado já faz — funciona como gatilho de continuidade
de compra), mas a escolha é sempre do organizador.

**Data prevista de sorteio é opcional.** Se vazia, mostrar aviso
transparente ("Esse sorteio não tem data prevista de sorteio") — não é
responsabilidade nossa quando/como o sorteio ocorre, mas isso precisa ser
visível pro comprador. **Teto de 6 meses** pra rifas sem sorteio realizado
(recurso finito, não pode ficar "pendurada" pra sempre): aviso automático
~30 dias antes do limite notificando o organizador; se não agir, a rifa é
**cancelada automaticamente** no limite, acionando o fluxo de estorno
abaixo.

**Cancelamento de rifa (abandono no meio do caminho):** estorno de todos
os compradores que já pagaram.
- **Split**: estorno **automatizável via job** chamando a API do gateway
  — por isso cada compra precisa guardar a referência da transação no
  gateway (`payment_id` ou equivalente), não é necessário duplicar CPF ou
  outro dado fiscal do comprador (o gateway já guarda o que precisa do
  lado dele). O nome/e-mail/telefone já coletados no fluxo de compra
  (seção 4) já bastam pra identificar quem reembolsar.
- **PIX manual**: 100% manual, sem job nenhum nosso — o organizador lida
  com isso usando os contatos que ele mesmo coletou. Consistente com o
  princípio de "esforço zero nosso" desse modo (seção 5).

**Campos travados depois de publicar (decidido, 2026-11-17, de partida e
revisável):** enquanto o sorteio é rascunho, tudo é editável. A trava acontece
**na publicação (ativação)**, e não na primeira venda, porque a taxa de
ativação depende do valor por número e da quantidade: se esses campos ficassem
editáveis depois de pagar a taxa, daria para pagar a faixa barata e aumentar a
quantidade depois.

| Trava na publicação | Continua editável |
|---|---|
| Valor por número e quantidade total | Descrição e imagens |
| Modalidade (fixo ou cotas) e tier | Data prevista do sorteio |
| Estrutura de premiação (prêmios, cotas premiadas, ranking) | Tempo de expiração da reserva e limite de reservas (valem só para as reservas novas) |

Se for preciso corrigir um campo travado por erro, o Suporte faz isso com
registro de auditoria (seção 7).

**Detalhes fechados na implementação do sorteio (2026-12-17):**
- O **nome do prêmio principal trava na publicação** (faz parte da estrutura de premiação), e a
  descrição continua editável. A conta de recebimento do sorteio só muda enquanto ele é rascunho.
- Limites técnicos, ajustáveis: de 2 a 100.000 números, de R$ 0,01 a R$ 10.000,00 por número e
  descrição de até 2.000 caracteres.
- O limite de 3 Grátis por mês conta os sorteios **publicados** no mês-calendário (fuso de Recife).
  Na publicação, o limite mensal é checado antes do "1 no ar por vez", porque encerrar o ativo
  não ajudaria quando o mensal já foi atingido.
- Dono e colaborador gerenciam os sorteios; só o dono mexe nas contas de recebimento. O sorteio
  nasce com a conta padrão da empresa e a troca fica na tela de revisão.
- Uma conta que recebe o dinheiro de um sorteio no ar não pode ser apagada. Os rascunhos que a
  usavam ficam sem conta e passam a usar a padrão na publicação.
- Enquanto não existe a taxa de ativação, só o Grátis publica. Os sorteios Básica e Avançada
  ficam em rascunho, com uma mensagem que explica o motivo.

**⚠️ ALERTA JURÍDICO DE ALTA PRIORIDADE — modelo de negócio, não só essa
feature:** pesquisa jurídica (2026-11-13, duas rodadas) encontrou que a
base legal de rifas no Brasil (Lei 5.768/1971, hoje sob a Secretaria de
Prêmios e Apostas/Ministério da Fazenda) **só autoriza rifas de entidades
filantrópicas/sem fins lucrativos** — não haveria caminho legal de
autorização pra rifa comercial de pessoa física/empresa com fins de
lucro, independente de quem realiza o sorteio. Caso real: um influenciador
foi condenado em 2026 por promover rifa comercial sem
autorização (escalou a estelionato/lavagem por fraude comprovada, mas a
raiz foi "loteria não autorizada").

Duas teses levantadas pelo usuário pra contornar isso foram pesquisadas e
**nenhuma das duas se sustentou**:

- **"Sorteio" é juridicamente diferente/mais permitido que "rifa"** —
  **refutada pelo próprio texto da lei.** O Art. 1º da Lei 5.768/1971 usa
  "sorteio" como o nome do mecanismo regulado; o critério real não é a
  palavra usada, é se a participação é **gratuita** (vinculada a
  propaganda/compra de outra coisa) ou **paga** (comprar o número/cota é
  o próprio produto — o modelo da SorteandoAqui). Renomear a marca não
  muda o enquadramento.
- **Plataforma como "ferramenta neutra"** (analogia do caderno: quem
  vende a ferramenta não responde pelo uso que o comprador faz dela) —
  **não confirmada, fica em aberto.** Não há precedente específico sobre
  plataforma de rifa protegida (ou responsabilizada) por fornecer a
  infraestrutura funcional (números, premiação, pagamento). O art. 19 do
  Marco Civil protege conteúdo gerado por terceiro (post/comentário) —
  categoria diferente de fornecer a ferramenta que roda o mecanismo de
  uma atividade regulada. Na prática, plataformas reais de rifa só se
  protegem via cláusula própria de Termos de Uso (interesse próprio, não
  validação jurídica independente), e há disputas reais registradas onde
  essas plataformas são puxadas pra brigas sobre repasse de prêmio/valor
  mesmo assim. É um argumento de defesa plausível, não uma proteção
  estabelecida.

**Conclusão: nenhuma das duas teses abre caminho legal novo.** A decisão
de nunca realizar o sorteio pela nossa própria plataforma fica reforçada.

**Terceira rodada de pesquisa (factual: já penalizaram alguma
plataforma?):** não foi encontrado nenhum caso de plataforma de
tecnologia de rifa (RifaUp, 123Rifas, Plataforma Rifa, Sortify etc.)
penalizada, multada, bloqueada ou processada no Brasil — todo enforcement
encontrado (influenciadores condenados, Operação Rifa do MP-RS, outros) tem como alvo o
**organizador/influenciador individual**, nunca a empresa de tecnologia
por trás. Pontos de contexto que pesam contra ler isso como "plataforma
está segura": (1) o relatório de agenda regulatória 2025 da SPA já
**planeja** classificar fornecedores de tecnologia por nível de risco e
contribuição técnica pro dano — ainda não decidido a favor da plataforma,
só sinaliza que a pergunta está em elaboração; (2) no mercado adjacente de
apostas (mesmo órgão, SPA), já houve notificação de 33 instituições de
pagamento e multa direta a uma empresa operadora (R$2,3 milhões) — não
é a mesma lei de rifa, é só postura regulatória análoga do mesmo órgão;
(3) o Ministério da Fazenda já declarou publicamente que o modelo de rifa
paga usado por influenciadores não tem forma de legalização — a lacuna de
enforcement contra plataforma parece refletir fiscalização ainda não ter
chegado lá, não uma posição de isenção.

**Decisão final deste alerta: risco aceito por ora, não um bloqueio.**
Avaliado o conjunto das 3 pesquisas e a réplica do usuário (correta em
separar "jogo de azar" de "loteria não autorizada", e em tratar "SPA
regular fornecedores de tecnologia" como política futura ainda não
definida, não presente), a decisão é seguir construindo e tratar isso
como risco monitorado, com gatilhos explícitos de revisão (não um "ficar
de olho" vago):
- A SPA publicar norma específica sobre rifas (não só apostas).
- Qualquer ação de fiscalização/judicial contra uma **plataforma** de
  rifa (não organizador individual) aparecer.
- O negócio atingir volume que justifique, na visão do próprio usuário,
  pagar por validação jurídica formal.

Sem isso, não se bloqueia planejamento/arquitetura nem lançamento por
conta desse alerta — mas ele fica registrado como decisão consciente de
risco aceito, não como problema resolvido.

## 7. Papéis internos e painel administrativo (fechado)

**Diferente dos papéis `owner`/`colaborador`** (seção 1 — esses existem
**dentro da conta de um organizador**). Este tópico é sobre quem trabalha
**na própria SorteandoAqui**.

**3 papéis internos, simples, sem matriz de permissão granular por
agora:**

- **Admin** — acesso total: financeiro, configuração, edição de
  qualquer coisa.
- **Suporte** — só atendimento ao cliente. Pode editar campos "travados"
  de uma rifa (trava anti-fraude definida na seção 6) **quando identificar
  que é correção legítima**, não tentativa de manipular o sorteio —
  critério de julgamento do próprio suporte, não automatizado. **Sem
  acesso a nenhum dado financeiro/monetário da empresa.**
- **Vendedor** — acompanha o próprio progresso de vendas: leads de
  usuários que se cadastraram mas não ativaram nenhuma rifa, contatados
  via WhatsApp pra conversão. Mesmo conceito do "Seller" do BRRIFAS
  (telesales/CRM interno, nunca um programa de afiliados de criador) —
  já validado como padrão reaproveitável. Detalhe de atribuição/tracking
  de leads fica pra refinar depois.

**Pacotes técnicos já escolhidos** (registrado aqui porque já é decisão,
não só sugestão):
- **`spatie/laravel-permission`** pros papéis/grupos de acesso — cresce
  de "só papel simples" pra permissão granular sem troca de ferramenta,
  se um dia for preciso refinar.
- **`owen-it/laravel-auditing`** pra trilha de auditoria — toda edição do
  Suporte em campo travado de rifa precisa ficar registrada (quem, quando,
  o que mudou), senão a trava anti-fraude da seção 6 fica inútil assim que
  alguém no Suporte pode contornar sem rastro.

**Painel administrativo interno:** sem spec fechado agora, por decisão
explícita — "constrói organicamente conforme a aplicação crescer". Único
mínimo necessário: Admin vê financeiro/configuração geral, Suporte vê
dados de atendimento + edição de rifa (auditada), Vendedor vê os próprios
leads.

**Detalhes fechados na implementação do Admin mínimo (2026-12-23):**
- **Status da conta.** A conta (a empresa) está `ativa`, `suspensa` ou `bloqueada`, e o Admin muda isso por uma tela (`/admin/empresas`),
  com um **motivo obrigatório** ao suspender ou bloquear (até 500 caracteres), que o organizador lê. Reativar limpa o motivo. A mudança
  vale na hora, e quem pede o mesmo status e motivo que a conta já tem não muda nada.
- **O que a suspensão faz (decisão provisória, para revisão).** Suspensa e bloqueada se comportam **igual** por enquanto: o organizador
  e os colaboradores veem só uma página com o status e o motivo no lugar de qualquer tela da área da empresa; o link público dos sorteios
  continua abrindo, mas diz "indisponível", sem formulário e sem resultado; uma nova reserva é recusada com "este sorteio não está no ar";
  uma reserva já feita deixa de mostrar a chave e o QR do PIX e avisa o comprador para não pagar; uma compra já paga mantém os números; e
  os lembretes de pagamento para conferir pulam a conta. A diferença entre suspender e bloquear fica só como registro, para quando houver
  uma regra (por exemplo, o Suporte poder reativar uma suspensão, mas não um bloqueio).
- **Quem pode.** Só o papel **Admin**. Ser dono da conta não dá esse direito, e o Suporte e o Vendedor também não o têm. A área do Admin
  responde 404 para quem não é Admin, para nem revelar que existe. Os três papéis internos existem como nomes (`admin`, `support`,
  `seller`), mas só o Admin tem tela por enquanto. O primeiro Admin sai de um comando, já que ninguém pode dar o papel pela aplicação antes
  de existir um: `php artisan user:grant-role <e-mail> [admin|support|seller]`.
- **Auditoria.** Cada mudança de status grava quem fez, quando, o status de antes e o de depois e o motivo, usando o `laravel-auditing`.
  Só o status e o motivo são auditados, e uma auditoria sem nenhuma mudança deixou de ser gravada. Mudanças feitas pelo console (Artisan,
  Tinker) **não** são auditadas, porque o pacote não audita o console por padrão.
- **Em aberto.** (1) ~~O organizador não recebe e-mail quando a conta é suspensa~~: desde 2026-12-29 **todas as pessoas da empresa** recebem um e-mail a cada mudança de status (suspensa, bloqueada ou reativada), com o motivo informado, o que isso muda nas vendas e o link da empresa; quem muda só o motivo também avisa de novo, e pedir o que a conta já tem não avisa ninguém. (2) Os compradores de uma
  conta suspensa que já disseram "já paguei" ficam esperando uma conferência que o organizador não consegue fazer. (3) O seletor de várias
  empresas ainda não existe, então a regra de mostrá-las desabilitadas, com o motivo, espera por ele.

**Detalhes fechados na implementação do painel do Suporte (2026-12-23):**
- **Quem entra.** O Suporte e o Admin, em `/suporte/sorteios`. Para qualquer outra pessoa, inclusive o dono do sorteio e o Vendedor, a área
  responde 404. O Vendedor continua sem tela (os leads ficam para depois).
- **O que o Suporte vê.** Uma lista de sorteios, do mais novo para o mais antigo, com a conta dona e o status dela, a faixa, a modalidade,
  a quantidade e o valor por número. Dá para buscar pelo prêmio, pelo endereço ou pelo nome da conta, e filtrar por status. **Nenhum dado
  financeiro**: sem vendas, sem valor arrecadado, sem compradores e sem conta de recebimento, e um teste fixa os campos exatos de cada linha
  para ninguém acrescentar um por descuido. O valor por número aparece porque é um dos campos que ele corrige.
- **O que o Suporte corrige (decisão provisória, para revisão).** Os campos travados na publicação: **o nome do prêmio, a quantidade de números
  e o valor por número**, e só em sorteio **no ar** (o rascunho o organizador edita, e o encerrado não muda mais). As regras que protegem a
  taxa de ativação valem para ele também: a correção **não pode mudar a faixa** (Grátis, Básica ou Avançada) **nem tornar a modalidade
  impossível**, e a quantidade **não pode ficar abaixo do que já está em uso** (o maior número com bilhete mais um, e o que está vendido ou
  reservado nas cotas). As compras já feitas **mantêm o valor**, o limite de reservas por comprador desce junto se ficar maior que a
  quantidade, e o **endereço do sorteio não muda**. A modalidade e a faixa não são corrigíveis pelo Suporte.
- **Motivo e auditoria.** Todo pedido de correção exige um **motivo** (até 500 caracteres). Cada correção grava um evento próprio
  (`support_correction`) com **quem fez, quando, os valores de antes e de depois e o motivo**, e a tela de correção lista as últimas dez do
  sorteio. As edições do rascunho **não** são auditadas, e pedir os valores que o sorteio já tem não muda nem grava nada.
- **Em aberto.** (1) ~~Não existe ainda uma tela de auditoria geral~~: existe desde 2026-12-29, só para o Admin (ver abaixo). (2) O Suporte não suspende conta: ele
  escala para o Admin, como as regras dizem, e a denúncia que o dispara existe desde 2026-12-29 (seção 8). (3) Se a faixa pudesse mudar numa correção, a
  diferença da taxa de ativação teria de ser cobrada, e isso espera a taxa de ativação.

**Detalhes fechados na implementação do seletor de empresas (2026-12-23):**
- **Para onde o login leva.** Para a **última empresa usada** que ainda pode operar. Se ela foi suspensa ou bloqueada, vai para a primeira
  que entrou (pela ordem de vínculo) e pode operar, para a pessoa não começar numa página que a recusa. Se nenhuma pode operar, vai para a
  última usada, ou para a primeira, e lá lê o motivo. Quem tem uma só empresa continua entrando direto nela, e quem nunca usou nenhuma abre a
  primeira.
- **O que conta como "usada".** Abrir qualquer tela da área de uma empresa **que pode operar**. A empresa suspensa nunca vira a última usada,
  e se a última usada for apagada o sistema a esquece.
- **O seletor (provisório).** Aparece só para quem tem duas ou mais empresas, no painel e na página que recusa uma empresa suspensa, como uma
  lista simples: a atual em destaque, as outras como link, e a que não pode operar desabilitada, com o status e o motivo. Quem está numa
  empresa suspensa consegue assim trocar para uma que funciona, em vez de ficar preso. A barra lateral e o logo da empresa esperam o design.
- **Em aberto.** Uma pessoa passa a ter mais de uma empresa **sendo convidada como colaboradora** (desde 2026-12-29, ver a seção 1), e o
  seletor mostra todas. **Criar uma segunda empresa por conta própria** (uma agência, por exemplo) continua sem existir.

**Vitrine pública: REMOVIDA em 2026-12-29.** O dono decidiu que a plataforma **não divulga nem promove sorteios**: cada sorteio só é achado
pelo **link** que o organizador compartilha, e a plataforma tem a landing page e a página do sorteio, nada além disso. A página `/sorteios`, o
cartão, a opção "não listado" (a coluna `is_listed` foi apagada) e os testes saíram do código. O motivo é a mesma cautela da seção 6, de a
plataforma não aparecer como quem anuncia sorteios. Isso **substitui** a "descoberta pública" da seção 8 e o texto abaixo, mantido só como
histórico. **Indexação (decidido em 2026-12-29):** as páginas dos sorteios **não** pedem aos buscadores que fiquem de fora. Aparecer numa busca é o
funcionamento natural da web e não é divulgação feita pela plataforma. O que a plataforma **não faz** é investir em divulgação: anúncios, vitrine,
destaque, e-mail ou rede social promovendo sorteios. Se algum dia isso mudar, é decisão nova, e vale levar ao advogado.

**Detalhes que valiam para a vitrine pública (2026-12-23, HISTÓRICO, revogado):**
- **A página.** `/sorteios`, aberta a qualquer pessoa, com os sorteios que estão **no ar**, do publicado mais recentemente para o mais antigo,
  12 por página. Cada cartão mostra o prêmio, o organizador, o valor por número, a modalidade, quanto já foi vendido, quantos números estão
  livres, a data prevista e o link do sorteio. **Nada sobre compradores nem sobre como pagar o organizador**, e um teste fixa os campos exatos do
  cartão para ninguém acrescentar um por descuido.
- **O que aparece.** Só o sorteio **no ar**, **listado** e de uma conta **que pode operar**. Rascunho, encerrado, "não listado" e sorteio de conta
  suspensa ou bloqueada ficam de fora, e voltam sozinhos quando a condição deixa de valer.
- **Não listado.** É uma escolha do organizador na etapa de regras (padrão: listado), que **pode ser mudada a qualquer momento**, inclusive
  depois de publicar, porque não está entre os campos travados. O sorteio não listado continua abrindo pelo link.
- **Em aberto.** Não há busca, filtro nem categorias, e o sorteio encerrado não aparece (mostrar resultados passados reforçaria a confiança).
  A página inicial do kit ainda não leva à vitrine, porque ela espera o design, e o que ajuda o SEO (mapa do site, dados estruturados, endereço
  canônico das páginas) não foi feito.

**Detalhes fechados na implementação do cancelamento do sorteio (2026-12-23):**
- **Quem e quando.** Qualquer membro da empresa pode cancelar um sorteio que está **no ar**, pela tela de vendas, depois de confirmar com o nome da
  empresa. Rascunho e sorteio encerrado não se cancelam. Cancelar de novo não muda nada nem avisa ninguém outra vez.
- **O que acontece (PIX manual).** As vendas param para sempre, as reservas ainda não pagas são **liberadas** e as compras **pagas** e as **em
  validação** continuam como estão, porque a devolução é "100% manual" entre o organizador e o comprador, como as regras já diziam. A plataforma não
  devolve dinheiro nem tem job para isso.
- **Quem é avisado (decisão provisória).** Por e-mail, em fila, **uma vez por compra**, quem estava com compra paga, em validação ou com reserva
  ainda aberta (esse último pode ter pago sem apertar "já paguei"). O e-mail diz que o organizador cancelou, que o dinheiro volta **dele** e não da
  plataforma, e leva ao link da compra. Quem já tinha a reserva vencida ou liberada não recebe nada.
- **Como as telas mostram.** O link do sorteio continua abrindo e diz "cancelado", sem formulário, a página da compra explica e manda falar com o
  organizador, a vitrine tira o sorteio, e a tela de vendas mostra o aviso com a data e o filtro **Pagas**, que é a lista de quem devolver, com os
  contatos. O sorteio Grátis cancelado libera a vaga de "um no ar por vez", e o limite de três por mês continua contando os publicados.
- **Em aberto.** (1) ~~Não existe ainda como o organizador marcar quem já foi reembolsado~~: passou a existir em 2026-12-28 (ver o reembolso individual na seção 8). (2) O **cancelamento
  automático** depois do teto de seis meses e o aviso antes dele não existem. (3) O **estorno via gateway** e o **reembolso individual** dependem do
  gateway. (4) Um e-mail por compra pode ser muito para quem fez várias, e ficaria melhor um por pessoa.

**Detalhes fechados na implementação do teto de seis meses (2026-12-23):**
- **O limite.** Seis **meses de calendário** depois da publicação (31/08 mais seis meses é 28/02, sem estourar para março), para o sorteio que continua
  **no ar** sem resultado. Rascunho, encerrado e cancelado não entram. A contagem é a mesma no aviso, no e-mail e no cancelamento.
- **Quando roda.** Um job diário, às 3h (fuso de Recife). Ele primeiro **avisa** e depois **cancela**, e é único para uma execução lenta não se repetir.
- **O aviso.** Uma **única vez**, nos últimos **30 dias** antes do limite, por e-mail para todos os membros da empresa: quantos dias faltam, a data, o
  que acontece (cancelamento automático, compradores avisados, devolução entre organizador e comprador) e o que fazer antes (registrar o resultado ou
  cancelar). A conta suspensa ou bloqueada **não** recebe o aviso, porque ninguém ali pode agir, mas o sorteio dela **é cancelado** no limite do mesmo
  jeito, porque nenhum sorteio pode ficar pendurado.
- **O cancelamento.** É o mesmo do organizador (ver o cancelamento do sorteio), então os compradores são avisados e a devolução fica com o organizador.
  Um sorteio que não puder ser cancelado por uma corrida não impede os outros.
- **O que o organizador pode fazer.** Registrar o resultado ou cancelar por conta própria. **Não existe pedido de prorrogação** (decisão provisória).
  Sorteios que já estejam perto do limite quando a regra entrar no ar recebem o aviso, ou são cancelados, na primeira execução.

**Detalhes fechados na implementação da auditoria geral (2026-12-29), todos provisórios:**
- **Quem vê.** Só o **Admin**, em `/admin/auditoria`, linkada da tela das contas. O Suporte e o organizador recebem 404, como em qualquer
  área interna. O Suporte continua vendo só as correções do sorteio que ele mesmo abre.
- **O que mostra.** A trilha de **tudo o que hoje é auditado**: as mudanças de status das contas e as correções de sorteio feitas pelo
  Suporte. Da mais nova para a mais antiga, 30 por página, com filtro "só contas" ou "só sorteios". Cada linha diz quando, quem, o que foi
  feito, em quê (o sorteio aparece com o nome da empresa), o que havia antes, o que ficou e o motivo, quando existe.
- **O que nunca mostra.** O endereço IP e o navegador de quem agiu, mesmo gravados na trilha. O item que foi apagado aparece como
  "(removido)", e a ação sem uma pessoa por trás aparece como "sistema".
- **Exportar (2026-12-29, provisório).** A tela baixa **a busca que está na tela** em CSV (separador `;`, UTF-8 com marca de ordem de bytes para o Excel
  em português ler os acentos), da mais nova para a mais antiga, **até 10.000 linhas** por arquivo, no máximo 6 downloads por minuto, e **cada download deixa uma linha no log** (quem baixou, quantas linhas, assunto e período, e só se
  houve busca por pessoa, nunca o texto dela). Leva o
  mesmo que a tela (quando, quem, assunto, o que foi feito, item, detalhe, antes, depois e motivo) e **nunca** o endereço, o navegador nem
  quem comprou. Como os nomes foram digitados por outras pessoas, **toda célula que começa com `=`, `+`, `-`, `@`, tabulação ou retorno de
  carro recebe um apóstrofo na frente**, para a planilha mostrar como texto e nunca executar como fórmula.
- **Fica de fora:** auditar ações que não mexem em dinheiro nem em quem recebe.

**Detalhes fechados na ampliação da auditoria (2026-12-29), todos provisórios:**
- **Busca por pessoa e por período.** A tela filtra pelo assunto (contas, sorteios, compras ou contas de recebimento), por uma parte do
  **nome ou do e-mail de quem agiu** e por um período de **dias** (de/até, os dois dias inclusos, no fuso de Recife). Um período invertido, uma data fora do
  formato ou um assunto que não existe são recusados com a mensagem no campo, e os filtros acompanham a troca de página. As ações do sistema
  (sem pessoa) só aparecem sem o filtro de pessoa.
- **O que passa a ser auditado** (cada uma com quem fez, quando e os valores de antes e de depois): **confirmar o pagamento** de uma compra, marcar que o
  **pagamento não foi encontrado**, **liberar uma reserva**, **registrar um estorno**, **cadastrar**, **remover** e **tornar padrão** uma conta de
  recebimento e **trocar a conta de recebimento de um sorteio**. Isso responde, sem ninguém precisar lembrar, quem mexeu no dinheiro e em
  quem recebe. A confirmação automática pelo Mercado Pago (que não tem uma pessoa) ficou **de fora**, porque o gateway já guarda o registro dele.
- **Só o que muda.** Confirmar o que já estava confirmado, estornar de novo ou tornar padrão a conta que já era a padrão **não grava nada**, e uma ação
  recusada (por exemplo, remover uma conta em uso) também não.
- **A compra nunca é descrita pelo comprador.** A tela diz "Compra nº N", o prêmio e a empresa, e nunca o nome ou o e-mail de quem comprou. A chave PIX
  aparece na trilha da conta de recebimento porque é justamente o que o Admin precisa conferir em caso de fraude.

## 8. Descoberta de rifas, confiança e reembolso individual (fechado)

**Descoberta pública (REVOGADA em 2026-12-29: não há vitrine, só o link do sorteio):** as duas abordagens convivem, não são excludentes
— toda rifa tem uma página própria com link direto (compartilhável pelo
organizador pra audiência dele), **e** existe uma vitrine/catálogo
público na plataforma pra descoberta orgânica. Organizador pode marcar
uma rifa como "não listada" (só acessível por link) se preferir não
aparecer na vitrine — padrão sugerido é listado, pra ajudar organizador
novo/pequeno a ser descoberto e reforçar SEO da plataforma.

**Confiança e combate a golpe do organizador:** mesmo com a posição
jurídica de "não somos responsáveis pela rifa" (seção 5-6), na prática um
comprador lesado reclama com a gente de qualquer jeito — é questão de
reputação, não só jurídica. Mecanismo de **denúncia visível na página da
rifa** pro comprador reportar problema; denúncia é analisada por Suporte,
que escala pra Admin decidir suspensão/bloqueio de conta (mecanismo já
existente, definido na seção 1). Não é prioridade alta no volume esperado
(usuário observa que raramente alguém compra de completo desconhecido —
geralmente é alguém próximo ou influenciador já acompanhado), mas o
mecanismo precisa existir.

**Reembolso individual antes do sorteio (comprador individual, não a
rifa inteira):** **não permitido por regra padrão** — comprador não tem
direito automático de reembolso só porque mudou de ideia. Mas o painel
do organizador tem uma ação de **exceção manual** ("estornar essa
compra específica"), à critério exclusivo dele, pra casos esporádicos
(ex: comprador pediu por razão pessoal e o organizador decidiu atender).
Mesma mecânica de estorno já definida: via API do gateway se for split,
manual entre organizador e comprador se for PIX manual — não é regra
nova, só mais um gatilho pra mecânica que já existe.

**Detalhes fechados na implementação do reembolso individual manual (2026-12-28), todos provisórios:**
- **O que é.** Uma ação do organizador na tela de vendas, "Marcar como estornada", que **só registra** que ele devolveu o dinheiro
  de uma compra paga: a plataforma não move dinheiro no PIX manual. A compra passa a **Estornada**, com a data, o comprador recebe um
  e-mail dizendo que o organizador registrou o estorno e que, se o dinheiro não chegou, deve falar com ele, e a tela pede uma
  confirmação lembrando de fazer a devolução por PIX antes. Registrar duas vezes não muda nada e não avisa de novo.
- **Quando vale.** Só para compra **paga**, com o sorteio **no ar** (a exceção do organizador) ou **cancelado** (para saber quem já
  recebeu de volta). **Nunca depois do resultado**, porque os prêmios já foram decididos, nem em rascunho. No sorteio no ar, os
  números **voltam a ser vendidos**; no cancelado, ficam na compra como registro.
- **O que muda nas contas.** A compra estornada **não conta** como vendida nem no valor arrecadado, e as outras ações da tela
  (confirmar, "não encontrei", liberar) e o "Já paguei" do comprador a recusam, dizendo que o estorno já foi registrado.
- **Fica de fora:** o estorno **automático** pelo gateway, que depende da conexão da conta do organizador com o Mercado Pago.

**Detalhes fechados na implementação da denúncia (2026-12-29), todos provisórios:**
- **Quem denuncia.** Qualquer visitante, **sem conta**, pelo formulário "Denunciar este sorteio" no fim da página pública (não aparece na
  pré-visualização). Escolhe o motivo (prêmio não entregue, suspeita de golpe, informação enganosa ou outro), conta o que aconteceu (de
  10 a 1.000 caracteres) e pode deixar o e-mail, que só o Suporte vê. Limite de **5 envios por hora por endereço**, contando também os que falham na validação, para ninguém inundar a fila. Sorteio em rascunho
  não tem página e não recebe denúncia.
- **Quem analisa.** O Suporte e o Admin, numa fila em `/suporte/denuncias`, da mais antiga para a mais nova, com filtro por status. Cada
  denúncia é analisada **uma vez**, com uma decisão e um **motivo obrigatório** (até 500 caracteres): **arquivar** (sem procedência) ou
  **escalar ao Admin**. Ficam registrados quem decidiu, quando e por quê.
- **O que acontece depois.** Escalar não suspende nada sozinho: o Admin lê a nota e decide a suspensão pela tela das empresas, que já
  existe. A lista de sorteios do Suporte mostra quantas denúncias abertas cada sorteio tem.
- **Avisar o organizador (2026-12-29).** Quando um sorteio é denunciado, **todas as pessoas da empresa** recebem um e-mail com **só o motivo
  escolhido**, nunca o texto do visitante nem o e-mail dele, dizendo que o Suporte vai analisar e sugerindo conferir as vendas e falar com os
  compradores. No máximo **um aviso por dia por sorteio**, e a empresa suspensa ou bloqueada não recebe. Isso pode alertar um organizador de
  má-fé, e a escolha foi priorizar a chance de o organizador responder aos compradores.
- **Avisar o denunciante (2026-12-29).** Quem deixou e-mail recebe, depois da análise, o desfecho **em termos gerais**: arquivada ("não
  encontramos motivo para agir") ou encaminhada à administração. **A nota do Suporte nunca vai**, nem o que será feito com a conta. Como o e-mail do denunciante **não é confirmado**,
  alguém pode ter usado o endereço de outra pessoa, então a mensagem diz que, se não foi ela, basta ignorar.
- **Juntar denúncias parecidas (2026-12-29).** A fila mostra quantas denúncias abertas o mesmo sorteio tem, e quem analisa pode marcar
  **"aplicar a todas as denúncias abertas deste sorteio"**: a mesma decisão e a mesma nota fecham todas de uma vez, sem mexer nas já
  analisadas nem nas de outros sorteios, e cada e-mail de denunciante é avisado **uma vez só**.
- **Do escalado à conta (2026-12-29).** O Admin já abre a fila de `/suporte/denuncias` e vê as encaminhadas pelo filtro. Em cada uma, **só o Admin**
  vê o atalho "Abrir a conta no Admin", que leva à tela das empresas já filtrada pela empresa do sorteio, onde ele decide a suspensão.
- **Fica de fora:** um marcador de "escalada já tratada" (hoje a escalada é um estado final, sem controle do que o Admin fez depois) e juntar
  denúncias de sorteios diferentes do mesmo organizador.

**Detalhes fechados na implementação das fotos do prêmio (2026-12-29), todos provisórios:**
- **Limites.** Até **5 fotos** por sorteio, só **JPEG, PNG ou WebP**, de até **3 MB**, conferidas pelo tipo real do arquivo e não pela
  extensão. **SVG nunca**, porque pode carregar script. A primeira enviada é a **capa**. Não há redimensionamento nem miniatura: a imagem
  vai como foi enviada.
- **Quando.** As fotos são **editáveis** (enviar e remover) com o sorteio em **rascunho ou no ar**, como a tabela de campos travados já
  dizia ("descrição e imagens"). Sorteio encerrado ou cancelado não recebe nem perde fotos pela tela.
- **Onde ficam.** No armazenamento padrão (o MinIO no desenvolvimento), numa pasta do sorteio, com um **nome gerado pelo sistema**, nunca o
  do arquivo enviado. O endereço é público, porque a página pública mostra a foto. Quem remove a foto remove também o arquivo.
- **Onde aparecem.** Na página pública (todas, com a primeira como capa). Enviar e remover ficam no passo 1 do sorteio. (A vitrine, que mostrava a capa, foi removida.)
- **Ordem e capa (2026-12-29).** O organizador **sobe e desce** cada foto e pode **tornar uma foto a capa**, com o sorteio em rascunho ou no ar;
  depois de encerrado ou cancelado, não. A foto nova entra por último, e a primeira da ordem é sempre a capa.
- **Fica de fora:** recortar, apagar os arquivos quando o sorteio inteiro é apagado (hoje nenhum sorteio é apagado) e a foto do organizador.
- **Em aberto, achado na revisão de segurança (2026-12-29):** as fotos são guardadas como foram enviadas, **com os metadados EXIF, inclusive a
  localização (GPS)**, e ficam públicas. Tirar isso reencodando exige ler a orientação da foto (senão as de celular ficam deitadas), e o contêiner só tem
  `gd` (sem a extensão `exif`, e o `imagick` só existe na imagem de desenvolvimento): precisa decidir qual extensão entra na imagem de produção.

## Itens jurídicos e de conformidade (fora do planejamento atual)

**Decisão (2026-11-17): não há sessão jurídica dedicada, e os itens jurídicos
deixaram de ser pendência de planejamento.** O foco é o fluxo do MVP. O risco
regulatório das rifas segue como **risco aceito e monitorado**, com gatilhos de
revisão definidos na seção 6.

O que fica como contexto, e que só vira trabalho quando o fluxo do MVP chegar
nele:

- **Aceite de termos no cadastro** (Termo de Uso/Contrato do Organizador, com
  a posição "não somos responsáveis pela rifa", seção 5).
- **LGPD** nas telas e fluxos: aviso de cookies, política de privacidade e
  consentimento na coleta de dados de compradores e organizadores.
- **Fiscal**: enquadramento (CNAE) e nota de serviço da comissão, conforme
  seção 5.
