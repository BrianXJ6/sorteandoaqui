# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

> Documentação em pt_BR por decisão do time: inglês é o padrão só para código (nomes de
> classes, variáveis, rotas internas etc.); documentação e modelo de trabalho seguem pt_BR.
> Exceção: `AGENTS.md` é gerado automaticamente pelo pacote `laravel/boost` em inglês (sem
> opção de idioma) e é sobrescrito a cada `composer update` — tratamos como saída de
> ferramenta, não como documentação nossa, e não tentamos traduzi-lo.

## O que é o SorteandoAqui

Uma plataforma de sorteios online (Laravel + Inertia/React). O nome da marca evita
deliberadamente a palavra "rifa" — ela performa mal em SEO e tráfego pago, e pode remeter a
jogo ilegal. "Sorteio" foi escolhido como um termo limpo e legítimo. Mantenha textos voltados
ao usuário, rotas e linguagem de marketing em torno de "sorteio", nunca "rifa".

**Quem usa:** qualquer pessoa, mas o foco principal são influenciadores realizando sorteios
para seus seguidores. Não é B2B-exclusivo — por exemplo, um responsável organizando um
pequeno sorteio escolar pra custear um passeio também é um usuário-alvo explícito (ver
monetização abaixo).

**Duas modalidades de sorteio (domínio principal, ainda não implementado):**

1. **Padrão** — um conjunto pequeno e fixo de números aparece na tela; o comprador escolhe
   número(s) específico(s), reserva, paga e aguarda o sorteio. Viável de renderizar porque a
   quantidade de números permanece pequena (**até 100**; acima disso a rifa é
   obrigatoriamente de cotas aleatórias).
2. **Cotas / aleatório** — o formato que a maioria dos influenciadores já usa hoje. Cotas
   muito baratas (ex: R$0,05 cada), centenas/milhares de cotas por sorteio. O comprador **não**
   escolhe os números — o sistema atribui números aleatórios disponíveis na compra. Deixar o
   usuário escolher entre milhares de números seria uma UX ruim e travaria o navegador
   tentando renderizar tantos itens selecionáveis.
3. Promoções por quantidade (pacotes de cotas, ex: 50 cotas por R$ 12,00) entram no MVP,
   depois do núcleo (decidido em 2026-11-18).

**Modelo de monetização (3 tipos de rifa, classificados automaticamente pelo faturamento
potencial = valor por número × quantidade):**

- **Grátis** (até R$ 1.000 **e** até 10 números): só números fixos; 1 ativa por vez, máx. 3 por mês.
  Faturamento até R$ 1.000 com mais de 10 números já é Básica.
- **Básica** (até R$ 10.000): números fixos ou cotas aleatórias; taxa única de ativação por faixa.
- **Avançada** (acima de R$ 10.000, sem teto): mesma mecânica, faixas de taxa maiores.
- A taxa de ativação é sempre avulsa, por rifa. Assinatura com créditos de ativação é uma
  ideia ainda em aberto.
- **Recebimento:** PIX manual (esforço zero da plataforma) ou a conta própria do organizador no
  Mercado Pago (OAuth), com confirmação e estorno automáticos pagos por uma **mensalidade pela
  automação** (decidido em 2026-12-28; **sem split e sem comissão** sobre as vendas). A plataforma
  **nunca** custodia o dinheiro.

Os detalhes completos e o porquê de cada decisão estão em `docs/regras-de-negocio.md`.

**Multi-tenancy (decidido): leve, "pooled".** App e banco únicos; as rifas pertencem a uma
**empresa** (`companies`) e não direto a um usuário — uma pessoa física que se cadastra é a
própria empresa dela. Pessoas se vinculam à empresa via `company_members` (papéis `owner` e
`colaborador`). Domínio próprio por empresa é um recurso adicional (middleware resolve
domínio → empresa), e um status da conta (ativo/suspenso/bloqueado) dá ao admin o controle
de acesso. Sem `TenantScope` global nem subdomínio por tenant como no xpandeai.

**Posicionamento legal (decidido):** "não somos responsáveis pela rifa, e não somos
intermediador de pagamento" — a plataforma vende só tecnologia, e o organizador responde
pela legalidade, pelo prêmio e pelas obrigações fiscais da rifa dele. A plataforma
**não divulga sorteios**: não há vitrine nem divulgação, e cada sorteio só é achado pelo link que o organizador compartilha. O sorteio é sempre
externo e declarado pelo organizador; a plataforma nunca sorteia. Existe um alerta jurídico
em aberto (a lei de rifas só autoriza entidades filantrópicas), tratado como risco aceito e
monitorado — ver `docs/regras-de-negocio.md`, seção 6, antes de qualquer decisão de produto
que mexa nesse tema.

**O xpandeai (`../xpandeai`) é só referência de infraestrutura/configuração** — um projeto
Laravel irmão mais maduro cujo ambiente Docker (dev/prod) e padrões de `config/*.php`
(Redis, MySQL, MinIO, Mailpit, Horizon) foram trazidos para este repositório como ponto de
partida. O produto dele (um SaaS multi-tenant para negócios locais) e seu modelo de domínio
**não** são um modelo a ser imitado aqui — só as convenções de infra/config são relevantes.

## Estado atual

Starter kit Laravel 13 + React/Inertia (`laravel/react-starter-kit`) recém-criado, mais
Laravel Boost, Fortify (auth: login/registro/2FA/passkeys), Wayfinder (helpers de rota
tipados) e Horizon.

**Já implementado (Fase 2, em fatias):** empresas e membros (a pessoa física é a própria empresa,
e a empresa atual vai na URL), contas de recebimento do PIX manual com o gerador do BR Code, o
cadastro mínimo (nome de exibição e conta de recebimento) e o sorteio (criação em 3 passos,
rascunho, classificação do tier, revisão e publicação do Grátis) e as reservas de números (fixos e
cotas aleatórias, limite por comprador, "Já paguei", baixa com sorteio dos números das cotas e
expiração), só no domínio, e a página pública do sorteio (`/sorteio/{slug}`, com dois layouts e a
pré-visualização do organizador) e a compra sem login (reserva pela página, página da compra por link com
token com PIX e QR, "Já paguei", e-mails em fila e recuperação dos links) e o acompanhamento do organizador (tela de vendas com link e QR, baixa do pagamento,
"não encontrei", liberação de reservas, lembretes de 24h e 72h e contador no painel) e o resultado declarado
pelo organizador (registro do número sorteado, encerramento, e-mail ao ganhador e o resultado na página pública e
na de cada compra) e o Admin mínimo (status da conta, suspensão que vale para o organizador e para o público, tela do Admin e
auditoria) e o painel do Suporte (lista de sorteios sem dados financeiros e a correção auditada dos campos travados) e o seletor de
várias empresas (o login abre a última usada que pode operar) e o cancelamento
do sorteio (PIX manual: as vendas param e os compradores são avisados), inclusive o automático no teto de seis meses. **A taxa de ativação** já existe (PIX pelo Mercado Pago, confirmada por webhook assinado e por uma conciliação a cada minuto, validada contra um gateway simulado, ainda sem teste com credenciais reais), e **ainda não existem** a mensalidade pela automação nem o restante dos pagamentos. A cota premiada e o ranking de compradores já existem (Básica e Avançada), assim como os pacotes de cotas e as promoções e a denúncia de sorteios, analisada pelo Suporte, e as fotos do prêmio e os colaboradores convidados por e-mail, além da auditoria geral do Admin (com busca por pessoa e período, download em CSV, e as ações de dinheiro e de conta de recebimento) e de uma página inicial simples (`/`) com os caminhos de cada tipo de pessoa. As telas novas são
provisórias (cruas, sem estilo) até existir o design.

As fases de **regras de negócio** e de **arquitetura e convenções** estão concluídas (ver
`docs/`). A próxima etapa é o código de domínio, em passos pequenos e revisáveis.

## Documentação do projeto (ler antes de codar)

- `docs/regras-de-negocio.md` — decisões de produto, uma por tópico, com o porquê de cada
  uma, incluindo o risco jurídico aceito e monitorado.
- `docs/fluxo-mvp.md` — o que entra no MVP e em que ordem (em construção, tópico a tópico).
- `docs/pesquisas.md` — pesquisas e estudos de caso em aberto (concorrentes, jurídico), sem
  prazo e sem bloquear nada.
- `docs/arquitetura.md` — camadas, fluxo de requisição, DTO, pastas, padrões, clean code,
  pacotes de terceiros e empresa atual.
- `docs/brrifas-legado.md` — mapeamento do sistema legado BRRIFAS (regras que valem
  reaproveitar e erros que não podem se repetir).

## Ritmo de trabalho

- Documentar antes de codar: cada decisão entra no documento certo, não só na conversa.
- Passos pequenos o bastante para o time revisar com atenção — muitos arquivos e regras de
  uma vez cansam a revisão e escondem detalhes.
- Não escrever código de domínio sem alinhamento prévio.

## Commits

- Commits e descrições de PR levam **apenas a identidade do autor do repositório**. Nunca incluir
  `Co-Authored-By`, `Signed-off-by` de IA, "Generated with ..." nem qualquer outra linha de
  atribuição a ferramenta ou agente. Isso vale para qualquer IA e substitui o padrão que a
  ferramenta queira adicionar. A regra também está em `.ai/rules/git-commits.md`, que o Boost
  indexa para os agentes.
- Mensagens em inglês, no padrão Conventional Commits, um commit por pacote ou por fatia pequena.
- Só enviar para o GitHub quando o dono do repositório pedir.

## Ambiente de desenvolvimento (Docker)

A aplicação roda em Docker, não no PHP do host. Serviços (`compose.yaml`): `sorteandoaqui`
(app — Nginx + PHP 8.5-FPM + Supervisor rodando Horizon + scheduler), `mysql` (8.4), `redis`,
`minio` (storage compatível com S3), `mailpit` (captura de e-mail), além de `phpmyadmin` e
`redis-commander` como conveniência.

```bash
docker compose up -d                              # sobe tudo
docker compose logs -f sorteandoaqui              # logs do app (nginx/php-fpm/horizon/scheduler)
docker compose exec sorteandoaqui php artisan ...  # rodar artisan
docker compose exec sorteandoaqui composer ...     # rodar composer
docker compose exec -u sail sorteandoaqui npm ...   # rodar npm (como usuário sail)
```

- **App**: http://localhost:8000 · **Painel do Horizon**: http://localhost:8000/horizon
- **phpMyAdmin**: http://localhost:8888 · **Redis Commander**: http://localhost:8081
- **Console do MinIO**: http://localhost:8900 · **Mailpit**: http://localhost:8025

Detalhes completos (o que é supervisionado, comportamento de bootstrap no primeiro boot,
particularidades conhecidas) estão em `docker/develop/README.md` e
`docker/production/README.md`.

**Pegadinhas herdadas do ambiente de referência do xpandeai:**

- `node_modules` é um volume nomeado isolado dentro do container
  (`sorteandoaqui-node-modules-vol`), deliberadamente *não* compartilhado com o `node_modules`
  do host — o container é Alpine/musl e a maioria dos hosts é glibc, então bindings nativos
  (Vite/rolldown) de um lado quebram o outro. Rode `npm` sempre via `docker compose exec`,
  nunca assuma que o `node_modules` do host é usável dentro do container.
- Por causa desse volume nomeado, o diretório de montagem do `node_modules` já existe (vazio)
  desde o primeiro boot do container, então a checagem `[ ! -d node_modules ]` do
  `docker/develop/start-container` nunca dispara o `npm install` automaticamente num container
  novo. Rode `docker compose exec -u sail sorteandoaqui npm install` manualmente depois do
  primeiro `up`.
- O `supervisord.conf` (dev + prod) é copiado pra dentro da imagem no momento do build
  (`COPY`, não bind-mount) — editá-lo exige `docker compose build` + recriar o container, não
  basta reiniciar.
- O bucket do MinIO (`sorteandoaqui-local`) e sua policy de leitura pública **não** são
  criados por nenhum script — foram configurados manualmente via `mc` dentro do container
  `minio` (`mc alias set local http://localhost:9000 <key> <secret>`, `mc mb`, e a policy).
  Se o volume `minio-vol` for apagado algum dia, repita esse passo. **A policy deve liberar só
  `s3:GetObject` nas fotos (`raffles/*`), nunca o atalho `mc anonymous set download`**: ele inclui
  `s3:ListBucket`, e qualquer pessoa conseguiria listar todas as fotos do bucket, inclusive as de
  sorteios ainda em rascunho. Em um arquivo JSON, com `Effect: Allow`, `Principal: {"AWS": ["*"]}`,
  `Action: ["s3:GetObject"]` e `Resource: ["arn:aws:s3:::sorteandoaqui-local/raffles/*"]`, aplique
  com `mc anonymous set-json <arquivo> local/sorteandoaqui-local`. Não reuse esse bucket (público)
  para backups. As fotos guardam os metadados EXIF originais (inclusive GPS): ainda não são
  removidos no envio.
- **Os workers do Horizon carregam o código quando sobem e não o recarregam.** O que roda na fila (e-mails e notificações, jobs, e o que as ações
  disparam nelas) continua com o código antigo depois de uma mudança, enquanto a tela já mostra o novo. Ao testar à mão algo que passa pela fila, rode
  `php artisan horizon:terminate` (o supervisord sobe de novo) antes; em produção isso faz parte de todo deploy. Já enganou um teste: o e-mail real saiu
  com o comportamento de antes da correção, e o teste automatizado, que sobe o código novo a cada caso, passava.
- **Mudar o `APP_NAME` no `.env` muda o prefixo das chaves do Redis e do Horizon** (`laravel_horizon:` vira `sorteandoaqui_horizon:`, e o
  das filas e do cache também). O Horizon que já está rodando continua com o prefixo antigo e **não enxerga as filas novas**: e-mails e
  jobs ficam parados, e `horizon:status` diz "inativo" porque olha o prefixo novo. Depois de trocar o nome, **reinicie o container**
  (`docker compose restart sorteandoaqui`) em vez de `horizon:terminate`. As sessões e o cache também recomeçam (é preciso entrar de novo).
- Trocar o Horizon no `supervisord.conf` exige rebuild do container pra valer (ver item
  acima) — ele foi temporariamente substituído por um `queue:work` simples enquanto o pacote
  ainda não estava instalado, e revertido depois que o `laravel/horizon` foi adicionado.

## Internacionalização (preparo, não implementação)

MVP é pt_BR único, sem internacionalização por agora — mas todo texto voltado ao usuário
(mensagens de validação, notificações, UI) deve usar os arquivos de tradução do Laravel
(`__('arquivo.chave')`) desde já, em vez de string solta no código, mesmo só existindo
`lang/pt_BR/`. Isso deixa a arquitetura coerente pro dia em que outros idiomas entrarem —
não vamos nos aprofundar nesse tópico agora, só manter essa disciplina enquanto o código vai
sendo escrito.

**Estado atual:** o idioma padrão já é pt_BR (`APP_LOCALE=pt_BR`, com `en` de fallback). Existem
`lang/pt_BR/` (auth, pagination, passwords e validation) e `lang/pt_BR.json` (e-mails do framework e
os toasts do back-end). Ao criar um campo novo em formulário, acrescente o rótulo em
`validation.attributes`. O texto fixo das telas React do starter kit continua em inglês de
propósito: elas serão refeitas quando o design existir, e a escolha do mecanismo de tradução do
front-end fica para essa hora.

## Fuso horário

A aplicação roda em `America/Recife` (variável `APP_TZ`, a mesma que já define o `TZ` do contêiner).
O fuso vale para o PHP (`config/app.php`) **e** para a sessão do MySQL (`timezone` na conexão em
`config/database.php`), para o relógio do banco e o do Laravel nunca divergirem. O motivo é de
negócio: regras como o contador mensal do Grátis zeram em dias do calendário brasileiro, não em dias
UTC. As colunas são todas `TIMESTAMP`, que o MySQL guarda em UTC, então trocar o fuso não desloca
dados existentes. Nunca crie coluna `DATETIME` sem decidir o fuso dela antes (ela não converte sozinha).

## Convenções

As diretrizes do Laravel Boost (formatação via Pint, workflow Artisan-first, comandos de
teste, convenções de Inertia/React etc.) ficam no `AGENTS.md`, que é gerado, está em inglês e
não é versionado. Este `CLAUDE.md` importa esse arquivo em vez de duplicá-lo:

@AGENTS.md

As escolhas de arquitetura próprias do projeto (camadas, Actions, DTO etc.) ficam em
`docs/arquitetura.md`.
