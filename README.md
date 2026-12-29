# SorteandoAqui

Plataforma de sorteios online, pensada para influenciadores e para qualquer pessoa que queira
organizar um sorteio para o seu público. O organizador cria o sorteio, o comprador escolhe ou
recebe os números sem precisar de cadastro, e o pagamento cai direto na conta de quem organiza.

> **Estado do projeto:** em planejamento ativo. A fase de regras de negócio e a de arquitetura
> estão concluídas e documentadas, e o código de domínio está sendo escrito em fatias pequenas:
> empresas e membros, contas de recebimento (PIX manual com o BR Code), cadastro mínimo e o
> sorteio (criação em 3 passos e publicação do Grátis) já existem, e as regras de reserva de
> números (atômica, com limite e expiração) estão prontas no domínio, e já existe a página pública do
> sorteio, por onde o comprador reserva sem criar conta, paga por PIX com QR code e acompanha a compra por um
> link. O organizador já acompanha as vendas, confere os pagamentos, é lembrado dos que esperam e registra o
> resultado do sorteio, que encerra o sorteio e avisa o ganhador, e a administração pode suspender uma conta e o suporte corrigir um sorteio com auditoria, quem tem mais de uma empresa escolhe entre elas, o organizador pode cancelar um sorteio, marcar uma compra como estornada, qualquer visitante denuncia um sorteio ao Suporte, o prêmio tem fotos, o dono convida colaboradores, o Admin lê a auditoria geral, e o que passa de seis meses no ar é cancelado sozinho;
> a taxa de ativação (PIX pelo Mercado Pago, validada contra um gateway simulado e ainda sem teste com credenciais reais) já existe;
> a cota premiada, o ranking de compradores e os pacotes de cotas com promoção também; a mensalidade pela automação e o restante dos pagamentos ainda não. As telas novas são provisórias,
> sem estilo, até existir o design.

## Stack

- **Backend:** Laravel 13, PHP 8.5, MySQL 8.4, Redis, Horizon (filas)
- **Frontend:** React com Inertia.js, TypeScript e Vite
- **Autenticação:** Laravel Fortify (login, 2FA e passkeys)
- **Armazenamento e e-mail em dev:** MinIO (compatível com S3) e Mailpit
- **Qualidade:** Laravel Pint (PSR-12), Larastan, PHPUnit com testes rodando em MySQL
- **Pacotes de domínio:** `spatie/laravel-permission`, `owen-it/laravel-auditing` e
  `spatie/laravel-data` (usado apenas como DTO)

## Como rodar localmente

Requer Docker. O ambiente completo (app, MySQL, Redis, MinIO, Mailpit) sobe com:

```bash
docker compose up -d
docker compose exec -u sail sorteandoaqui npm install
docker compose exec sorteandoaqui php artisan migrate
```

Para dar um papel interno a um usuário já cadastrado (`admin`, que abre `/admin/empresas`, ou `support`, que abre `/suporte/sorteios`):

```bash
docker compose exec sorteandoaqui php artisan user:grant-role seu@email.com          # admin
docker compose exec sorteandoaqui php artisan user:grant-role seu@email.com support
```

Para pagar a taxa de ativação em desenvolvimento, crie uma aplicação no painel de desenvolvedores do Mercado Pago, use as
credenciais de **teste** e preencha no `.env` (que não é versionado) `MERCADOPAGO_ACCESS_TOKEN` e `MERCADOPAGO_WEBHOOK_SECRET`.
Sem um endereço público para o Mercado Pago chamar (`MERCADOPAGO_NOTIFICATION_URL`), a confirmação vem do botão "Já paguei,
conferir agora" da tela e da conferência que roda a cada minuto.

### Onde fica cada coisa (em <http://localhost:8000>)

| Endereço | Para quem | O que é |
|---|---|---|
| `/` | todos | A página inicial: o que é a plataforma e os caminhos de cada pessoa (entrar, criar conta, abrir o painel, reenviar bilhetes e, para a equipe, as áreas internas) |
| `/register` e `/login` | quem organiza | Criar conta e entrar. Quem se cadastra já tem a própria empresa |
| `/empresas/nova` | quem organiza | Criar outra empresa (até 3 como dono) |
| `/dashboard` | quem organiza | Abre o painel da última empresa usada (`/empresas/{empresa}/painel`), de onde saem os sorteios, as contas de recebimento, a equipe e o perfil |
| `/sorteio/{endereço}` | compradores | A página pública de um sorteio, que só se acha pelo link que o organizador compartilha |
| `/recuperar-bilhetes` | compradores | Reenvia por e-mail os links das compras |
| `/admin/empresas` e `/admin/auditoria` | **Admin** | Suspender, bloquear e reativar contas, e a auditoria geral (com busca e download em CSV) |
| `/suporte/sorteios` e `/suporte/denuncias` | **Suporte** e Admin | Achar e corrigir sorteios, e a fila de denúncias |
| `/horizon` | dev | Painel das filas |
| <http://localhost:8025> | dev | Mailpit, onde chegam todos os e-mails |

As áreas `/admin` e `/suporte` não aparecem para quem não tem o papel (dão "não encontrado"), e a página inicial só mostra o link
delas a quem tem. Para dar um papel a um usuário que já se cadastrou, use o comando `user:grant-role` acima.

A aplicação fica em <http://localhost:8000>. No primeiro boot o container cria o `.env` a partir do
`.env.example` e instala as dependências do Composer. Os detalhes do ambiente e as pegadinhas
conhecidas estão em [`docker/develop/README.md`](docker/develop/README.md) e no `CLAUDE.md`.

Testes e estilo de código:

```bash
docker compose exec -u sail sorteandoaqui php artisan test
docker compose exec -u sail sorteandoaqui vendor/bin/pint
```

## Documentação

Cada decisão do projeto é registrada antes de virar código, um tópico por vez:

| Documento | Conteúdo |
|---|---|
| [`docs/regras-de-negocio.md`](docs/regras-de-negocio.md) | Decisões de produto: multi-tenancy leve, tipos de sorteio, monetização, compra sem login, pagamento (PIX manual e Mercado Pago, sem split nem comissão) e papéis internos |
| [`docs/arquitetura.md`](docs/arquitetura.md) | Camadas, Actions e DTOs, organização de pastas, padrões, regras de código, pacotes e fluxo de trabalho |
| [`docs/fluxo-mvp.md`](docs/fluxo-mvp.md) | O que entra no MVP e em que ordem |
| [`docs/pesquisas.md`](docs/pesquisas.md) | Pesquisas e estudos de caso em aberto, como concorrentes e questões jurídicas |
| [`docs/brrifas-legado.md`](docs/brrifas-legado.md) | Mapeamento de um sistema legado de rifas, usado como fonte de regras reaproveitáveis e de erros a não repetir |

## Como o projeto é conduzido

- Documentar antes de codar, em passos pequenos o bastante para revisar com atenção.
- Código e mensagens de commit em inglês; documentação em pt_BR.
- Um commit por pacote instalado e um por fatia pequena de domínio, sempre com testes e Pint verdes.
