# Fluxo e escopo do MVP do SorteandoAqui

Documento vivo, no mesmo formato de `docs/regras-de-negocio.md` e
`docs/arquitetura.md`: um tópico por vez, fechado com decisão explícita. As
regras de produto estão em `regras-de-negocio.md`; aqui fica o recorte do que
entra no MVP e em que ordem.

## Roteiro e andamento (fonte única)

**Fase 0 — Base e planejamento (concluída)**

- [x] Ambiente: Laravel 13, React/Inertia, Docker (MySQL, Redis, MinIO, Mailpit, Horizon)
- [x] Pesquisa do sistema legado (`brrifas-legado.md`)
- [x] Regras de negócio, 8 tópicos (`regras-de-negocio.md`)
- [x] Arquitetura, 7 seções (`arquitetura.md`)
- [x] Base técnica: Pint, defaults do provider, docblocks, Permission, Auditing, Data, testes em MySQL
- [x] GitHub: repositório, README, commits só com a identidade do autor e regra para qualquer IA
- [x] Corte de escopo do MVP (tópico 1 abaixo)

**Fase 1 — Planejamento do MVP (concluída)**

- [x] Tópico 1: corte de escopo
- [x] Decisões que travam fatias:
  - [x] Campos do sorteio travados após publicar (trava na publicação, ver seção 6 de
        `regras-de-negocio.md`)
  - [x] Percentual da comissão do split (`marketplace_fee`): 5%, a reajustar depois
  - [x] Valores padrão:
    - [x] Expiração da reserva: input em horas, padrão de 1 hora, de 1 a 48
    - [x] Limite de reservas por comprador: padrão 10, de 1 até o total do sorteio
    - [x] Contador do Grátis: mês-calendário, zera no dia 1 de cada mês (no fuso `America/Recife`)
    - [x] Revelação da cota premiada: padrão imediato, o organizador pode trocar
  - [x] Cobrança da taxa de ativação: PIX gerado pela conta Mercado Pago da plataforma, com
        ativação automática por webhook (sem conferência manual)
- [x] Tópico 2: jornadas ponta a ponta
  - [x] Jornada do organizador
  - [x] Jornada do comprador
- [x] Tópico 3: ordem das fatias de implementação (lista da Fase 2)

**Fase 2 — Implementação por fatias (em andamento)**

Ordem definida, pensada para o fluxo do Grátis funcionar de ponta a ponta o quanto antes. Cada
fatia vira commits pequenos, com testes e Pint verdes:

*Núcleo*

- [x] Empresas e membros (pessoa física como própria empresa). A entrada é pela primeira empresa do
      usuário; a última usada vem com o seletor de várias empresas.
- [x] Contas de recebimento (PIX manual e geração do QR code) e cadastro mínimo. Gera o texto do
      BR Code (o "copia e cola"); desenhar a imagem do QR fica para a página de compra. Foto e
      descrição da empresa ficam para a página pública.
- [x] Sorteio: criação em 3 passos, rascunho, tiers, regras do Grátis e publicação do Grátis. Ficam
      de fora, para as fatias deles: fotos do prêmio, taxa de ativação (o sorteio pago fica em
      rascunho), prêmios extras, pacotes de cotas, link público e pré-visualização real.
- [x] Números e reservas: reserva atômica, limite, expiração e status `under_review`. Só o domínio,
      coberto por testes e validado com processos paralelos no banco real; as telas e os e-mails vêm
      com a página pública e a compra sem login. A baixa do pagamento já existe como Action, mas a
      tela do organizador, o "não encontrei" e os lembretes ficam na fatia dele.
- [x] Página pública do sorteio (dois layouts) e pré-visualização da revisão. Só mostra: o botão
      "Participar", a identificação do comprador e o PIX são da fatia de compra. As fotos do prêmio e do
      organizador ficam para depois, e a vitrine é uma fatia à parte.
- [x] Compra sem login: identificação, PIX, "Já paguei", página de acesso aos bilhetes e
      e-mails em fila. Inclui o "Reenviar meus bilhetes". A tela do organizador para dar baixa, o
      "não encontrei" e os lembretes são da fatia seguinte.
- [x] Acompanhamento do organizador: baixa, "não encontrei" e lembretes. Com a tela de vendas (compartilhar,
      andamento e lista), a liberação manual de reservas e o contador "para conferir" no painel.
- [x] Resultado declarado e prêmio principal (aqui o Grátis já funciona de ponta a ponta). Com o botão
      "Registrar resultado" na tela de vendas, o encerramento, o e-mail ao ganhador e o resultado na página pública e
      na página de cada compra. A cota premiada e o ranking ficam para as suas fatias.
- [x] Pesquisa técnica do Mercado Pago (documentação oficial: cobrança PIX, webhook, split,
      repasse programado, estorno). Resultado em `docs/pesquisas.md`: a documentação não confirma PIX com
      split, e o dono decidiu (2026-12-23) não adotar o Mercado Pago para o split.
- [x] Pesquisa de gateways com split via PIX (sem cartão de crédito). Lista curta: **PagBank** e
      **Asaas**. Falta a confirmação por escrito de cada um, principalmente quanto a sorteios, pessoa
      física e tarifa (item 4 de "Em aberto" em `docs/pesquisas.md`). O gateway da taxa de ativação e do
      split sai daí.
- [x] Taxa de ativação (PIX pelo **Mercado Pago**, gateway decidido em 2026-12-28, ativação automática por webhook),
      que libera os sorteios pagos. Feita com o cliente do Mercado Pago, a cobrança, a confirmação por webhook assinado com
      conciliação a cada minuto e a tela de pagamento. Validada de ponta a ponta contra um Mercado Pago simulado; **falta o
      teste com credenciais de teste reais** (ver as regras provisórias em `regras-de-negocio.md`).
- [x] Admin mínimo (suspender conta). Com o status da conta (ativa, suspensa, bloqueada) e o motivo, a tela do Admin, o papel
      Admin e a trilha de auditoria. A suspensão vale para o organizador e para o público (as regras provisórias estão em
      `regras-de-negocio.md`).

*Depois do núcleo, ainda no MVP*

- [x] Cota premiada e ranking de compradores. Com a tela de prêmios extras no rascunho (só Básica e Avançada), a revelação
      imediata ou no encerramento, a apuração no encerramento, os avisos por e-mail e a exibição na página pública, na da compra e na
      tela de vendas. As regras provisórias estão em `regras-de-negocio.md`.
- [x] Pacotes de cotas e promoções. Com a tela de pacotes no rascunho (só cotas aleatórias), o preço da compra calculado no servidor e os
      botões com promoção na página pública. As regras provisórias estão em `regras-de-negocio.md`.
- [x] Cancelamento do sorteio no PIX manual: as vendas param, as reservas são soltas, os compradores são avisados e o organizador
      tem a lista de quem pagou para devolver.
- [x] Teto de seis meses: aviso 30 dias antes e cancelamento automático (job diário), usando o cancelamento do organizador.
- [x] Reembolso individual manual ("marcar como estornada"): só no PIX manual, registra a devolução, avisa o comprador, devolve os
      números à venda e fica de fora depois do resultado. As regras provisórias estão em `regras-de-negocio.md`.
- [ ] Estorno automático via gateway (depende da conexão da conta do organizador com o Mercado Pago)
- [x] Painel interno do Suporte e auditoria. Com a área `/suporte`, a lista de sorteios sem dados financeiros, a correção dos campos
      travados com motivo e a trilha de auditoria por sorteio. A tela de auditoria geral e o painel do Vendedor ficam para depois.
- [x] Auditoria geral para o Admin (`/admin/auditoria`): contas e correções de sorteio, com quem, quando, antes, depois e motivo, e
      aviso por e-mail às pessoas da empresa quando o status muda. As regras provisórias estão em `regras-de-negocio.md`.
- [x] Auditoria ampliada: busca por pessoa e por período, e as ações que mexem em dinheiro (confirmar pagamento, "não encontrei", liberar reserva,
      estorno) e em quem recebe (cadastrar, remover e tornar padrão a conta de recebimento, e trocar a do sorteio), e o download da busca em CSV.
- [x] Pequenos avisos e atalhos: o dono é avisado por e-mail quando alguém aceita o convite, e o Admin abre a conta direto da denúncia escalada.
- [x] Mais sobre as equipes: reenviar convite, o colaborador sair, passar a titularidade e criar outras empresas (até 3 como dono).
- [x] Colaboradores: o dono convida por e-mail (link de 7 dias, só para aquele e-mail), o colaborador cuida dos sorteios sem acessar contas de
      recebimento nem a equipe, e quem aceita passa a ter mais de uma empresa. As regras provisórias estão em `regras-de-negocio.md`.
- [x] Fotos do prêmio: até 5 por sorteio (JPEG, PNG ou WebP, até 3 MB), a primeira é a capa, editáveis com o sorteio no ar. As regras provisórias
      estão em `regras-de-negocio.md`.
- [x] Denúncia na página do sorteio, com fila de análise no Suporte: arquivar ou escalar ao Admin, com motivo obrigatório e registro de quem
      decidiu. As regras provisórias estão em `regras-de-negocio.md`.
- [x] Seletor de várias empresas. O login abre a última empresa usada que pode operar, e um seletor simples mostra as empresas da pessoa,
      com a suspensa desabilitada e o motivo. Falta um jeito de a pessoa ter mais de uma empresa (ver as regras).
- [x] ~~Vitrine pública~~ **Removida em 2026-12-29**: a plataforma não divulga sorteios, e cada um só é achado pelo link. A página `/sorteios` e a
      opção "não listado" saíram do código.
- [ ] ~~Split no gateway~~ **Abandonado em 2026-12-28** (sem comissão e sem split). No lugar:
- [ ] Conexão da conta do Mercado Pago do organizador (OAuth), cobrança PIX em nome dele e confirmação por webhook
- [ ] Mensalidade pela automação (confirmação e estorno automáticos); sem pagar, o modo manual continua (detalhes em aberto nas regras)

**Pós-MVP:** colaboradores, assinatura e créditos, domínio próprio, segundo gateway, Vendedor e
leads, denúncia de sorteio.

## 1. Corte de escopo (fechado)

**Decisões do corte:**

- **PIX manual primeiro, split do Mercado Pago por último.** O split entra na
  primeira entrega do MVP, mas é a última fatia, para concentrar toda a
  energia nele.
- ~~**A vitrine pública entra no MVP**~~ **(revogado em 2026-12-29: a vitrine foi removida)**, que era para os usuários
  perceberem a movimentação da plataforma.
- **A cobrança da taxa de ativação começa já no primeiro lançamento.** O tier
  Grátis (até 10 números fixos, com as regras de uso da seção 2 de
  `regras-de-negocio.md`) é **sempre grátis** e serve para o usuário testar o
  sistema.

**Recorte:**

| Núcleo do MVP | Ainda no MVP, depois do núcleo | Pós-MVP |
|---|---|---|
| Cadastro e login; pessoa física como própria empresa | Cota premiada e ranking de compradores | Colaboradores, assinatura e créditos de ativação |
| Criar sorteio: 3 tiers, números fixos e cotas, data opcional, expiração de reserva | Cancelamento do sorteio com estorno em massa | Domínio próprio por empresa |
| Taxa de ativação por faixa | Reembolso individual (exceção do organizador) | Segundo gateway de fallback |
| Página pública do sorteio com link direto | Painel interno: Suporte e auditoria | Papel de Vendedor e leads |
| Compra sem login: reserva atômica, limite de reservas, link por e-mail | Seletor de várias empresas por usuário | Denúncia de sorteio |
| Pagamento por **PIX manual** | ~~Vitrine pública~~ (removida em 2026-12-29) | |
| Resultado declarado e prêmio principal | Pagamento por **split no gateway escolhido**, com webhook (última fatia) | |
| Suspender conta (Admin mínimo) e e-mails em fila | Promoções por quantidade (pacotes de cotas) | |

**Conformidade:** aceite de termos no cadastro e os avisos de LGPD entram
quando o fluxo chegar neles (ver "Itens jurídicos e de conformidade" em
`regras-de-negocio.md`).

## 2. Jornadas ponta a ponta (em construção)

### Jornada do organizador

Passos já decididos, na ordem em que acontecem:

1. **Cadastro e login.** Já existe no starter kit (Fortify). A pessoa física que se cadastra
   vira a própria empresa (seção 1 de `regras-de-negocio.md`).
2. **O painel é a porta de entrada.** Depois de entrar, a pessoa cai no painel da empresa.
   Quando ela ainda não tem nenhum sorteio, o painel mostra um estado vazio ("Você ainda
   não possui nenhum sorteio ativo") e **induz a criar o primeiro sorteio grátis**, com uma
   chamada em destaque, já que o Grátis existe para o usuário testar o sistema. Quem já tem
   sorteios vê a lista deles no lugar desse convite.
3. **Criação em 3 passos curtos**, para o formulário não assustar quem só quer testar (no
   BRRIFAS isso já era uma dificuldade mapeada). O indicador mostra "Passo 1 de 3" desde o
   início, voltar não perde o que foi digitado e cada passo salva o rascunho:
   1. **O sorteio:** nome do prêmio, descrição e fotos.
   2. **Números e valor:** quantidade de números e valor por número, com o tier e a taxa de
      ativação calculados ao vivo. A modalidade segue as regras (o Grátis só tem números
      fixos, e acima de 100 números vira cotas). Logo abaixo fica um bloco opcional e
      recolhido de **prêmios extras** (cota premiada e ranking de compradores, só na Básica e na
      Avançada; no Grátis o bloco não aparece), porque a
      cota premiada depende do total de números. Quem só quer testar não precisa abri-lo.
   3. **Regras:** expiração da reserva (padrão de 1 hora), limite de reservas (padrão de 10) e
      data prevista (opcional).
4. **Tela de revisão com pré-visualização.** A revisão não é um passo, é uma tela: mostra o
   sorteio exatamente como o comprador vai vê-lo, com a mesma página pública e uma faixa de
   "Pré-visualização". Traz o aviso de que, depois de publicar, valor, quantidade, modalidade e
   prêmios travam. A pessoa volta para editar qualquer passo ou confirma clicando em criar. Essa
   pré-visualização era uma feature que o time de UX do BRRIFAS queria e nunca entrou.

5. **Depois do "criar".**
   - No **Grátis**, o sorteio publica na hora e mostra "Seu sorteio está no ar", com o link para
     compartilhar.
   - Nos **pagos**, abre a tela de pagamento da taxa: valor, tier, QR code e "copia e cola" do PIX.
     A tela se atualiza sozinha quando o pagamento é confirmado e mostra "Seu sorteio está no ar",
     com o link.
   - Se a pessoa sair no meio, o sorteio fica no painel como "Aguardando pagamento", com um botão
     para pagar. Continua rascunho, ou seja, editável, até a ativação.
   - Se o PIX vencer, o botão gera um novo. No BRRIFAS a cobrança não podia ser regerada depois de
     expirar, e aqui isso não acontece.

6. **Forma de recebimento.** Sem isso o comprador não tem para onde pagar, então é uma peça
   central da jornada:
   - A empresa cadastra uma ou mais **contas de recebimento** e marca uma como **padrão**. Cada
     sorteio usa a conta padrão, a menos que a pessoa escolha outra conta para aquele sorteio.
     Para a pessoa física, a empresa é ela mesma.
   - Tipos de conta: **PIX manual** (o organizador informa a chave PIX, o nome e a cidade) e
     **Mercado Pago** (conexão da conta, para o split, última etapa do MVP).
   - No PIX manual **não há upload de QR code**: o sistema gera o QR code e o "copia e cola"
     com o valor exato de cada compra, e o dinheiro vai direto para a conta do organizador. A
     baixa do pagamento segue manual, pelo organizador. O formato do PIX (BR Code) foi confirmado
     nos manuais do Banco Central (ver `pesquisas.md`).
   - Um passo chamado **Recebimento** entra na criação só quando a empresa ainda não tem conta
     de recebimento, ou seja, no primeiro sorteio (4 passos no total). Nos seguintes a conta
     padrão já vem escolhida, e a tela de revisão mostra "Recebendo em: conta X, trocar". O
     nome evita "Faturamento", que já é usado em "faturamento potencial" do tier.

7. **Cadastro mínimo, sem onboarding obrigatório.** O painel continua sendo a porta de entrada,
   sem wizard antes dele, para não afastar quem só quer testar. O mínimo é pedido na hora de
   publicar: o **nome de exibição** da empresa (já vem preenchido com o nome da pessoa) e a
   **conta de recebimento** (passo Recebimento). Foto e descrição curta são opcionais e dão
   confiança à página pública. O painel mostra um cartão discreto "Complete seu perfil" com o
   que falta, em vez de uma trava. O CPF ou CNPJ, que a nota de serviço da taxa e da comissão
   provavelmente exige em sorteios pagos, ficou como pesquisa (`pesquisas.md`).

8. **Acompanhamento do sorteio no ar.** Uma tela única do sorteio, com três áreas:
   - **Compartilhar:** o link do sorteio, com botão de copiar e o QR code.
   - **Andamento:** números vendidos, reservados e livres, e o valor arrecadado.
   - **Vendas:** a lista das compras com o status de cada uma. No PIX manual traz o botão
     "Marcar como pago", e nas reservas ativas o botão "Liberar".
   A tela começa simples e melhora com o feedback de quem usa.

9. **Encerramento e registro do resultado.**
   - A tela do sorteio tem o botão "Registrar resultado", disponível a qualquer momento, porque
     a decisão de encerrar é do organizador.
   - Ele informa o **número sorteado** e, opcionalmente, **como foi sorteado** (link da live,
     concurso da Loteria Federal etc.).
   - Só é aceito um número vendido e pago. Senão, uma mensagem explica o motivo: o número não
     existe no sorteio (com a faixa válida), não foi vendido, ou está reservado com o pagamento
     ainda não confirmado (o organizador dá baixa nas vendas e volta). Se o sorteio tem uma
     regra para número não vendido, como "vale o próximo", o organizador a aplica por fora e
     informa o número vencedor, porque o sorteio é sempre externo e a plataforma não decide o
     vencedor.
   - Só o organizador vê o ganhador completo (nome e contato), e o ganhador é avisado por
     e-mail.
   - A página pública mostra "Sorteio encerrado", o número sorteado e o nome do ganhador
     abreviado (primeiro nome e inicial). A cota premiada e o ranking aparecem juntos,
     calculados no encerramento.

Fora do caminho principal, com regras já fechadas: cancelamento com estorno e reembolso
individual (seções 4 e 6 de `regras-de-negocio.md`).

Nota para a ordem das etapas (Tópico 3): a pré-visualização reusa a página pública do sorteio,
então a tela de revisão depende dessa página.

### Jornada do comprador

Passos já decididos, na ordem em que acontecem:

1. **Página pública do sorteio**, pensada para o celular, de cima para baixo:
   1. **Prêmio:** fotos, nome do prêmio e valor por número.
   2. **Andamento:** barra de progresso do que já foi vendido, para o comprador perceber a
      movimentação.
   3. **Participar:** muda conforme a modalidade (dois layouts, no passo 2). Um botão fixo
      "Participar" acompanha a rolagem.
   4. **Prêmios:** o principal, as cotas premiadas (reveladas conforme a configuração do
      organizador) e o ranking.
   5. **Sobre:** descrição, organizador (nome e foto), regras de reserva e data prevista, ou a
      mensagem "Esse sorteio não tem uma data prevista de sorteio".
2. **Dois layouts de compra**, conforme a modalidade:
   - **Números fixos:** grade de números (livre, reservado e vendido) para o comprador escolher.
   - **Cotas aleatórias:** seletor de quantidade com **pacotes de cotas** como botões (por
     exemplo, +10, +50 e +100), cada um mostrando o valor, para ninguém clicar "+1" dezenas de
     vezes quando a cota é barata. Um pacote pode ter valor total menor que quantidade vezes
     preço, e aí é uma promoção ("50 cotas por R$ 12,00, economize R$ 0,50"). O organizador
     cadastra os pacotes, e o comprador também pode digitar a quantidade.

Regras dos pacotes: sem pacotes cadastrados, a página mostra +10, +50 e +100 pelo preço
cheio, e pacotes maiores que o total do sorteio não aparecem. O limite de reservas nunca pode
ser menor que o maior pacote: nas cotas o padrão é o tamanho do maior pacote (nos números
fixos continua 10), e o sistema avisa se o organizador cadastrar um pacote maior que o limite.

3. **Identificação e reserva.** Ao clicar em "Participar", a pessoa informa nome, e-mail
   (obrigatório) e telefone (opcional). A reserva é criada na hora, de forma atômica, com
   contagem regressiva. O limite de reservas é checado aqui, antes de qualquer QR code: se
   estourar, a mensagem diz quantas cotas estão reservadas, quantas em validação e quanto
   ainda pode reservar.
4. **Pagamento no PIX manual.** Tela com o QR code e o "copia e cola" com o valor exato, o
   nome do organizador e o prazo da reserva. O botão **"Já paguei"** é simples e marca a
   compra como em validação (`under_review`), o que avisa o organizador no painel. As regras
   desse status estão na seção 4 de `regras-de-negocio.md`.
5. **Depois.** O comprador recebe por e-mail o link de acesso aos bilhetes assim que reserva,
   e um novo aviso quando o pagamento é confirmado.

6. **Página de acesso aos bilhetes**, aberta pelo link do e-mail:
   - **Cabeçalho:** o nome do sorteio e o estado da compra (reservada, em validação ou paga),
     com a contagem regressiva enquanto estiver reservada.
   - **Os números ou cotas da pessoa.** Nos números fixos, a lista dos escolhidos. Nas cotas,
     a quantidade e, **só depois de paga**, os números atribuídos pelo sistema.
   - **Pagamento:** enquanto estiver reservada, o QR code e o "copia e cola" de novo, para quem
     fechou a tela, e o botão "Já paguei". Depois de paga, esse bloco some.
   - **Resultado:** quando o sorteio encerra, a página mostra se aquela compra ganhou algum
     prêmio.

As duas jornadas estão completas.
