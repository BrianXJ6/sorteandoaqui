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
