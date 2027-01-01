# 005. Quitações, contas financeiras, cartões, compensações e extratos

Situação: **planejamento encerrado em 01/01/2027 (F0)**. A execução está em [006](006-acompanhamento-financeiro.md). Data: 01/01/2027. Base auditada: commit `f5cc557`.

Esta revisão incorpora a homologação independente do protótipo e as decisões de produto recebidas em 01/01/2027. A seção 2.3 resume o que mudou e a 2.4 separa o comprovado do especificado.

Este documento complementa o [plano 004](004-modulo-financeiro.md) e forma com ele um só plano. O 004 continua valendo para lançamento, itens, herança, rateio, descontos e parcelas. **Onde os dois divergirem, vale este.** A seção 2 lista cada ponto alterado. Etapas, permissões, decisões e numeração de cenários passam a ser únicas e ficam aqui.

| Marca | Significado |
| --- | --- |
| **[D]** | Definido pelo responsável do produto |
| **[R]** | Recomendação técnica, sujeita a aprovação |
| **[P]** | Pendente de decisão do produto |
| **[C]** | Pendente de validação contábil |

## 1. Resumo

0. **O financeiro é do tenant.** A empresa principal é a responsável, preenchida pelo servidor. Ninguém escolhe empresa nem estabelecimento [D].

1. **Um só motor.** Todo dinheiro que se move passa por uma operação com movimentos por conta financeira. Recebimento, pagamento, transferência, ajuste, compensação e estorno usam a mesma porta [D].
2. **Uma só ficha.** Receita e despesa têm um único cadastro, com seção opcional de quitação. Não haverá cadastro rápido separado [D].
3. **Quitar não é receber em caixa.** Uma venda no cartão quita o título e cria recebíveis. O dinheiro só aparece no banco na compensação [D].
4. **`settlement_effect` deixa de existir.** Cada forma passa a ter um comportamento ao receber e outro ao pagar, porque "Cartão de crédito" não faz a mesma coisa nos dois lados [R].
5. **Saldo nunca é digitado.** É a soma dos movimentos, que não podem ser alterados nem apagados. Corrigir é estornar [R]. Ver o saldo tem permissão própria, separada de usar a conta [D].
6. **Taxa de cartão é despesa comum**, criada na compensação pelo valor que o operador identificou. Diferença sem explicação fica pendente no recebível e nunca vira taxa [D].
7. **Quatro operações que não se confundem:** estorno corrige registro errado; devolução restitui dinheiro; renegociação encerra o saldo e gera um título novo; cancelamento encerra o título [D].
8. **Cartão da empresa quita o fornecedor e cria dívida com o emissor.** Fechar a fatura só agrupa o que já existe. Pagar a fatura reduz banco e dívida. Nenhum dos dois cria despesa [D].
9. **Contas a pagar usa o mesmo motor e a mesma ficha de contas a receber**, com a seção Outros valores para frete, custos, despesas e desconto geral [D].

As decisões de produto estão encerradas na seção 18. As contábeis continuam pendentes de validação profissional.

## 2. O que muda

### 2.1 Mudanças no plano 004

| Seção do 004 | Antes | Agora | Motivo |
| --- | --- | --- | --- |
| 5.2 | `establishment_id` obrigatório | Não existe. `company_id` é preenchido pelo servidor. Seção 2.2 | Decisão P1 |
| 5.2 e 5.5 | Sem competência | `competence`, mês e ano. Seção 6.6 | Decisão P4 |
| 5.4 | `due_on` | `due_on` é o vencimento vigente, e `original_due_on` guarda o primeiro. Seção 6.4 | Edição do vencimento |
| 5.4 e 5.5 | Forma prevista | Rótulo **Forma de cobrança prevista**, opcional | Decisão P3 |
| 5.2 | `idempotency_key` e `request_hash` no lançamento | Tabela `financial_submissions`, única para o motor | Um lote gera várias operações com uma só chave |
| 5.2 | Sem origem | `origin`: `manual`, `card_fee` ou `refund`. Técnico. Contraparte cruzada só em `refund` | Taxa não pode ser editada à mão. Devolução usa a mesma pessoa (6.10) |
| 5.4 | `settled_amount` adiado | Entra junto com a quitação | Agora há quem o escreva |
| 5.6 | `for_receipt`, `for_payment`, `settlement_effect` | `receipt_behavior`, `payment_behavior` | Seção 5 |
| 5.7 | Seis parâmetros, só plano de contas | Treze parâmetros, com rateio herdado ou próprio | Seção 6.5 |
| 6.3 | Juros e multa sem campo na tela | Campos na quitação | A quitação entrou no escopo |
| 6.6 | Situação da parcela | Situação financeira separada de indicadores. Seção 6.7. Fuso do estabelecimento principal da empresa principal | Máquina de estados |
| 7.1 | Quitada e parcial como contrato futuro | Valem já. Seção 6.4 | Idem |
| 8 | Renegociação futura | Mudar a data é edição da parcela (6.4). Renegociar as parcelas escolhidas, com acréscimos e novos itens, entra na 6.8. Juntar vários títulos continua fora | Pedido de 01/01/2027 |
| 7.3 | Quatro travas | Ordem global com oito posições. Seção 4.5 | Contas financeiras e recebíveis |
| 8 | Quitação e cadastro rápido futuros | Substituída pelas seções 6 e 10 | Idem |
| 9 | Seções da ficha | Acrescenta quitação. Uma linha de item na própria página | Operação simples precisa ser rápida |
| 10 | Realização = quitações `cash`; previsão = parcelas | Seção 12 | Com cartão, as duas medidas ficariam erradas |
| 11 | Rotas e permissões por estabelecimento, `todos` | Rotas e permissões no tenant. Seção 14 | Decisão P1 |
| 12 | E0 a E9 | F0 a F18, com correspondência. Seção 15 | Novas dependências |
| 15 | P1 a P10, C1 a C6 | Matriz única. Seção 18 | Uma só lista de decisões |

O lançamento ganha `origin`, `refund_of_entry_id` e `competence`, perde `establishment_id`, e o CHECK de contraparte passa a aceitar a devolução. Continuam sem alteração: as demais colunas do lançamento, herança, valores, rateio, parcelas, gerador, simulação, numeração, datas, listagem por parcela, retratos históricos e os 39 cenários, com as adaptações listadas na seção 16.

### 2.2 Contexto financeiro da primeira versão

**O que existe hoje.** `clients` é o tenant. `companies` são as empresas dele, e `establishments` as unidades, com uma principal por empresa (`establishments.is_primary`). **Nada indica qual empresa é a principal do tenant.** Clientes e fornecedores pertencem a uma empresa. Pessoas, itens, plano de contas e centros de custos pertencem ao tenant.

**Menor modelagem [R]:**

| Ponto | Regra |
| --- | --- |
| Marca da empresa principal | `companies.is_primary`, com índice único parcial por tenant e CHECK de que a principal está ativa. Mesmo molde de `establishments` |
| Tenant novo | A primeira empresa, que já nasce com a conta, recebe a marca |
| Tenant existente | Só empresa **ativa** recebe a marca. Uma ativa: ela. Várias: a que tem o documento do contratante. **Sem correspondência única, nenhuma é marcada [D]**: fica uma pendência administrativa, listada em `organization:check` e mostrada ao abrir o financeiro, até alguém com `account.companies.promote` escolher |
| Tenant sem empresa ativa | Fica sem principal e é listado. O financeiro não abre e orienta a ativar uma empresa. O mesmo vale enquanto a principal estiver indefinida: o financeiro mostra a pendência e não grava nada. A primeira ativada recebe a marca e o Fundo Fixo na mesma transação |
| Inativar a principal | Recusado em `UpdateCompanyAction`. O CHECK existe só no PostgreSQL, porque o SQLite não aceita CHECK em tabela existente; a Action garante a regra nos dois |
| Troca | Ação própria, com permissão `account.companies.promote`. Permitida enquanto não houver lançamento, operação, maquineta nem conta financeira criada pelo usuário. O Fundo Fixo não conta e muda de empresa na mesma transação. Depois é recusada, porque mudaria a responsável por fatos passados |
| `company_id` nos registros financeiros | Obrigatório e preenchido pelo servidor. Valor enviado pela tela é ignorado |
| `establishment_id` | **Não é criado** |
| Rotas | `/contas/{conta}/financeiro/...`, sem segmento de empresa ou unidade e sem `todos` |
| Permissões | Alvo `tenant` |
| "Hoje" | Fuso do estabelecimento principal da empresa principal. É só relógio, não vínculo |
| Contrapartes | Relações comerciais da empresa principal [P24]. Itens já são do tenant |

**Cinco coisas diferentes [D]:** o *tenant* contrata e isola os dados; a *empresa* responde juridicamente; o *estabelecimento* é uma unidade da empresa; a *conta financeira* guarda dinheiro; o *plano de contas* classifica.

**Consequência para acessos:** um cargo atribuído só a um estabelecimento não abre o financeiro. Quem opera o financeiro precisa de uma atribuição com abrangência "Toda a conta", em um cargo só com permissões financeiras.

**Exceção às convenções:** `contexto-organizacional.md` trata o financeiro como recurso de empresa escolhida na URL, e o grupo `empresa/{empresa}` diz que o sistema nunca escolhe a empresa. A F0 registra a exceção nesse documento.

**Evolução para multiempresa (F18), sem refazer tabelas:** `company_id` e as chaves por empresa já existem. Entram depois a rota da empresa, o alvo `company` nas permissões, o seletor e, se for o caso, `establishment_id` opcional. Nada disso é criado agora [D].

### 2.3 O que mudou nesta revisão

| Tema | Antes | Agora |
| --- | --- | --- |
| Organização | Estabelecimento obrigatório, caixa por unidade, contas liberadas por unidade | Tenant com empresa principal (2.2) |
| Caixas | Um por unidade | Livres, com **Fundo Fixo** já criado (7.3) |
| Saldo | Oculto para quem era de uma unidade | Permissão própria, para qualquer conta (7.4) |
| Competência | Dependia do contador | Campo mês e ano (6.6) |
| Baixa | Histórico com formas em texto corrido | Cada linha com sua conta, referência e repasses (6.9) |
| Devolução | Lançamento oposto | Dois efeitos e três caminhos para cartão (6.10) |
| Reparcelamento | Bloqueado | Substituído em 01/01/2027: a data é editada na parcela (6.4), e a renegociação gera um título novo com as parcelas escolhidas (6.8) |
| Cartão | Simulação só de leitura | Datas e valores editáveis antes de salvar (8.3) |
| Diferença no depósito | Virava taxa | Fica pendente. Taxa é informada à parte (8.4) |
| Depósitos | Agrupados por operadora, conta e data | O operador monta cada depósito (8.4) |
| Lançamento cancelado | Sumia da listagem no protótipo | Consultável em "Todas" e "Canceladas" (6.7) |
| Cartões a pagar | Contrato mínimo, depois da homologação | Cadastro, compras, faturas, pagamento e créditos, antes da homologação (9) |
| Despesa | Frete e custos sem lugar próprio | Seção Outros valores (6.11) |
| Nomes | "Conta do plano" | Sempre **plano de contas** e **centro de custos** |

### 2.4 Comprovado, especificado e dependente de implementação

| Situação | O que inclui |
| --- | --- |
| **Comprovado no protótipo**, com dados fictícios em memória | Os fluxos das telas e as contas dos cenários listados ao fim da seção 16 |
| **Só especificado** | Tabelas, travas, gatilhos, repetição de envio, permissões no servidor, auditoria, fechamento de período, arquivo PDF, catálogo completo de bancos, carga de cartões antigos |
| **Depende de implementação e teste real** | Todos os níveis F, PG e N da seção 16, as medições, a concorrência e o isolamento entre tenants |

O protótipo não prova segurança. Nele a permissão de saldo é uma simulação na tela.

## 3. Referências consultadas

- **Supera:** 16 imagens enviadas e as listas de opções do código público que o site entrega a qualquer visitante. Nenhuma conta foi acessada. Servidor e regras internas não foram vistos.
- **Entidades360:** telas de produção lidas com autorização, só por consulta, sem gravar. Foram vistos a estrutura das telas e os textos. Código do servidor e banco não foram vistos.
- **Banco Central:** arquivo oficial de participantes do STR, baixado em 01/01/2027.

| Observado | Decisão para o Prospera |
| --- | --- |
| E360: o tipo da conta só identifica; a disponibilidade é separada | Adotar |
| E360: totais Disponível, A receber e A pagar separados | Adotar |
| E360: saldo inicial com data-base | Adotar, recusando movimento até essa data em vez de mostrá-lo sem somar |
| E360: identidade bancária travada depois de definida | Adotar após o primeiro movimento |
| E360: conferência antes de confirmar e reenvio seguro | Adotar |
| E360: fatura por competência, com fechamento e encargos | Base para cartões a pagar |
| E360: formas de pagamento em lista fixa | **Não copiar.** Cadastro livre [D] |
| E360: taxa é só a diferença digitada na compensação | **Não copiar.** Taxa prevista no cadastro e comparada com a cobrada [D] |
| E360: transferência entre entidades marcada como repasse | **Não copiar.** Proibida entre empresas [D] |
| E360: uma conta de cartões a receber para todas as maquinetas | Não copiar. Uma por maquineta [R] |
| Supera: **Pagamento** e **Recebimento** são um tipo técnico por lado: cartão de crédito, cheque, dinheiro, adiantamento para fornecedor, adiantamento para cliente, boleto, crédito de devoluções, permuta, PIX e TED. Ao menos um é obrigatório, e nenhum muda após criar | Confirma o desenho da seção 5: descrição livre e comportamento por lado. Dinheiro, PIX, TED e boleto viram um só, `direct`, porque fazem a mesma coisa |
| Supera: tipos de conta fixos: caixa, corrente, poupança, investimento, outros, adiantamento de fornecedor, adiantamento de cliente | Tipos livres com natureza técnica. Adiantamento não é conta, e sim crédito por pessoa (5.2) |
| Supera: movimentação tem dois tipos, transferência entre contas e lançamento para saldo | Adotar os dois, num cadastro só (10.3) |
| Supera: cheque com situações aberto, compensado, devolvido, trocado, repassado a fornecedor e perdido | Referência para a F17 |
| Supera: cartão a receber com situações aberto e compensado, e estorno de várias parcelas | Adotar, com estorno por depósito |
| Supera: transferência com duas linhas na listagem | Não copiar. Uma linha [D] |
| Supera: cadastro normal, rápido e rápido completo | Não copiar. Ficha única [D] |
| Supera: aba Comparativo no extrato e campo Histórico | Não incluir [D] |

## 4. Motor de movimentações

### 4.1 Modelo consolidado

```text
Tenant
  ├── payment_methods, financial_account_types, banks próprios
  ├── financial_parameters ── financial_parameter_allocations
  └── financial_submissions (repetição de envio)
Plataforma
  └── banks (catálogo do Banco Central)

Empresa principal (preenchida pelo servidor)
  ├── financial_accounts
  ├── card_terminals ── card_terminal_rates
  ├── financial_entries ── itens ── rateios          (004)
  │     └── financial_installments                   (004)
  │           └── financial_installment_reschedules (vencimentos)
  └── financial_operations
        ├── financial_movements ──> financial_accounts
        ├── financial_settlements
        │     ├── financial_settlement_installments ──> parcelas de cobrança
        │     │     └── financial_settlement_apportionments ──> plano e centro
        │     └── financial_settlement_payments ──> forma e conta financeira
        │           └── card_transactions ── card_receivables ── card_receivable_revisions
        └── card_clearings ── card_clearing_items ──> card_receivables
```

### 4.2 `financial_operations`

Cabeçalho imutável do fato financeiro.

| Coluna | Regra |
| --- | --- |
| `account_id`, `company_id` | Obrigatórias, FK composta |
| `submission_id` | Envio que a criou |
| `kind` | `settlement`, `card_clearing`, `transfer`, `opening_balance`, `adjustment`, `card_opening`, `card_bill_payment`, `card_credit_refund`, `refund`, `reversal`. Enum técnico |
| `number` | Sequencial por empresa |
| `effective_on` | Data efetiva, tipo `date` |
| `document_number`, `description` | Opcionais |
| `reason` | Obrigatório em ajuste e estorno |
| `reversal_of_id` | Operação anulada, única |
| `replaces_operation_id` | Liga o novo registro ao corrigido |
| `counterpart_plan_id`, código e nome | Contrapartida de saldo inicial e ajuste [C] |
| `counted_balance`, `computed_balance` | Só em ajuste: o que foi contado e o que o sistema mostrava. Nunca recalculados |
| `user_id`, `created_at` | Autoria. Não há `updated_at` |

### 4.3 `financial_movements`

`operation_id`, `position`, `financial_account_id`, `account_id`, `company_id`, `effective_on`, `amount` com sinal, `role` (principal, taxa, ajuste), `description`, `plan_id` com código e nome da época, `reverses_movement_id`, `created_at`.

- **Sinal:** positivo melhora a posição da empresa, negativo piora. Logo o cartão a pagar tem saldo negativo, exibido como "A pagar" em valor absoluto.
- **Direção, documento, origem e autor:** a direção vem do sinal. Documento, tipo de origem, ligação com a origem e usuário vêm da operação, sem cópia.
- **CHECK:** valor diferente de zero e com duas casas, tipo válido, estorno sempre com referência. O `round` evita a falsa diferença do SQLite.
- **Imutável:** gatilhos recusam alterar e excluir. No PostgreSQL já há precedente no histórico de auditoria. No SQLite dos testes o gatilho será novo.
- **Índices candidatos:** `(financial_account_id, effective_on, id)` incluindo o valor; `(operation_id, position)` único; `(company_id, effective_on, id)` em operações.

**Conferências por tipo**, feitas na gravação e no comando `finance:check`, que só relata:

| Operação | Soma dos movimentos |
| --- | --- |
| Transferência | 0 |
| Compensação de cartão | Menos a taxa cobrada e as devoluções descontadas |
| Devolução | Igual ao dinheiro devolvido: negativa quando devolvemos ao cliente, positiva quando o fornecedor nos devolve ou credita o cartão. O abatimento de saldo não movimenta |
| Pagamento de fatura e reembolso do emissor | 0 |
| Quitação | Igual à soma das formas que movem conta: positiva ao receber, negativa ao pagar |
| Saldo inicial e ajuste | Igual ao valor informado ou à diferença calculada, em uma só conta |
| Carga de recebíveis antigos | Igual à soma dos brutos carregados |
| Estorno | Oposto exato da original |

Não é escrituração contábil oficial: não há partida dobrada pelo plano de contas nem livro diário [D].

### 4.4 Porta única

`PostFinancialOperationAction` é a única que insere movimentos. Um teste de arquitetura impede qualquer outra classe de fazê-lo. As Actions de quitação, compensação, transferência, ajuste e estorno montam os movimentos e a chamam.

**Saldo** é a soma dos movimentos, com uma consulta para todas as contas da página. Totais diários só serão criados se a medição da F6 exigir; nesse caso serão projeção reconstruível, nunca fonte.

**Datas futuras são recusadas [R, P17].** Previsão pertence a parcelas e recebíveis. "Hoje" segue a seção 2.2.

**Saldo negativo [R].** Regra por conta, `allows_negative`: caixa não permite, banco permite. A verificação considera os dias seguintes: uma saída com data passada é recusada se deixar negativo o fechamento de qualquer dia desde então. Vale também para estorno de entrada.

### 4.5 Concorrência e repetição

Ordem global de travas. Ninguém trava para trás:

| Posição | Recurso | Modo |
| --- | --- | --- |
| 1 | Tenant | Compartilhada |
| 2 | Chave de envio | Inserção |
| 3 | Relações comerciais e maquinetas, por ID | Compartilhada |
| 4 | Lançamentos, por ID. Protegem suas parcelas | Exclusiva |
| 5 | Operação a estornar | Exclusiva |
| 6 | Recebíveis, faturas e parcelas de cartão, nesta ordem e por ID | Exclusiva |
| 7 | Contas financeiras, por ID, em uma consulta | Exclusiva |
| 8 | Contador da empresa | Exclusiva |

- A Action descobre os envolvidos sem trava, trava na ordem e revalida. Se surgir recurso de posição anterior, responde 409.
- No cadastro com quitação, as contas financeiras são travadas antes do contador. As Actions internas encontram as travas já obtidas.
- Como no 004, o contador faz as gravações da mesma empresa esperarem entre si. É aceitável pelo volume esperado, e será medido.
- **Repetição de envio:** `financial_submissions` guarda chave, ação, resumo do conteúdo e resultado, única por tenant. Mesmo conteúdo devolve o resultado, após autorizar de novo. Conteúdo diferente responde 409. Recusa 422 não gasta a chave.
- **Versão:** quitar e estornar aumentam a `version` do lançamento. Dois operadores registrando o mesmo recebimento: o segundo recebe 409.
- Bloqueio mútuo residual responde 503, e a tela reenvia com a mesma chave. Repetir só a transação interna não funcionaria, porque `EnforceAudit` envolve a requisição inteira.

### 4.6 Estorno

- Espelho exato da original, montado pelo servidor. Sem estorno parcial.
- Uma operação só pode ser estornada uma vez. Estorno não se estorna: registra-se de novo.
- **Estorno é só para erro de registro [D].** Usa a data original, porque o fato nunca ocorreu [R, P13]. A tela avisa quando saldos passados vão mudar.
- **Devolver dinheiro não é estorno [D].** O recebimento existiu. Ver 6.10. A tela de estorno pergunta "O dinheiro chegou a entrar?" e, se sim, leva à devolução.
- **Motivo obrigatório.** Responsável, data, hora e motivo ficam na operação de estorno e **aparecem no histórico da baixa** [D]. A homologação mostrou que o protótipo não exibia o motivo.
- **Não cancela o título [D].** Ele volta a Em aberto ou Parcial, conforme as baixas que continuam válidas.
- Estornar um recebimento é recusado se deixar o quitado abaixo do já devolvido, **ou se algum repasse gerado por ele já teve valor cancelado na operadora**. Nos dois casos, estorna-se antes a devolução. Vale também para Corrigir. Sem a segunda regra, a conta da maquineta ficaria negativa.
- **Estornar uma devolução** é recusado se uma baixa posterior já ocupou o saldo que ela reabriu. O quitado nunca passa do valor da parcela nem fica abaixo de zero.
- O efeito em cada conta é somado **por operação** antes de verificar se o caixa ficaria negativo. Duas linhas no mesmo caixa contam juntas.
- **Ajuste posterior:** registro ou estorno com data igual ou anterior a um ajuste exige confirmação e lista os ajustes atingidos. `counted_balance` e `computed_balance` não mudam, e o ajuste passa a mostrar "Conferência anterior a movimento retroativo" [D]. No estorno, a tela também oferece estornar o ajuste junto. Sem isso, estornar um recebimento duplicado que a contagem já corrigiu deixaria o caixa errado duas vezes.
- **Corrigir** é uma ação só: estorna e registra de novo na mesma transação, com `replaces_operation_id`. O saldo negativo é conferido no **resultado final**, não no passo intermediário. Sem isso, trocar uma abertura de 500 por 480 seria recusado depois de gastar 450.
  Exige a permissão de estornar **e** a de criar aquele tipo de operação.
- **Saldo inicial** é a única operação aceita na própria data de corte, inclusive no estorno e na correção. A data de corte precisa ser anterior ao primeiro movimento da conta, tanto ao criar quanto ao corrigir.
- **Sem cascata.** Quitação com recebível já compensado, no todo ou em parte, é recusada, com a lista das compensações a estornar antes [D].
- Conta inativa precisa ser reativada para receber estorno, pois inativar exigiu saldo zero.

### 4.7 Período fechado

**Bloqueio financeiro por data [D].** Mecanismo mínimo, pronto antes de qualquer uso com dados reais. `financial_period_locks`, por empresa e imutável: `locked_through`, motivo, autor e momento. Vale a linha mais recente; reabrir é uma linha nova com data anterior ou vazia.

- `AssertFinancialPeriodOpenAction` é a única porta. O motor a chama com a data efetiva de cada operação, inclusive a data original no estorno. Criar, editar e cancelar lançamento a chamam com a emissão.
- **Vencimento em período fechado [D].** Título emitido em período fechado aceita mudar o vencimento de parcela em aberto ou parcial, e as observações. Emissão, competência, valores, baixas e movimentos ficam como estavam. A mudança guarda data anterior, nova, responsável e momento. Se o período fechar com a ficha aberta, o envio completo é recusado, para nada do que foi digitado sumir em silêncio.
- Operação com data até `locked_through` é recusada no campo da data, com a data do bloqueio na mensagem.
- Para corrigir erro em período bloqueado, reabre-se o período com motivo. Corrigir com data atual é a alternativa contábil em aberto [C4].
- Fica em Configurações > Financeiro. Permissões `account.financial-periods.view`, `close` e `reopen`.
- Não é fechamento contábil: não apura, não congela relatório e não gera lançamento.

## 5. Formas de pagamento e recebimento

`payment_methods`, por tenant: `name`, `normalized_name` único, `receipt_behavior`, `payment_behavior`, `active`. Ao menos um dos comportamentos é preenchido. Vazio significa "não se usa deste lado".

**São duas dimensões separadas [D]:** o nome é livre e administrado pelo usuário; o comportamento é uma lista técnica, porque cada um exige código que o execute. Nenhuma regra lê o nome.

| Comportamento | O operador lê | Lado | Efeito ao quitar | Entrega |
| --- | --- | --- | --- | --- |
| `direct` | Entra ou sai direto de caixa ou banco | Ambos | Movimento em conta disponível | F8 |
| `acquirer` | Passa pela maquineta | Receber. Na devolução, reduz os recebíveis da própria venda (6.10) | Recebíveis de cartão | F12 |
| `withheld` | Retida no repasse do cartão | Pagar | Baixa a taxa ou a devolução descontada pela operadora. Só a compensação a usa | F13 |
| `corporate_card` | Entra na fatura do cartão da empresa | Pagar. Na devolução, credita o cartão (9.7) | Obrigação com o emissor | F16A |
| `offset` | Encontro de contas | Ambos | Nenhum movimento | F17 |
| `credit` | Usa crédito ou adiantamento | Ambos | Consome saldo de crédito | F17 |
| `instrument` | Cheque | Ambos | Conta de cheques a compensar | F17 |

- Comportamento ainda sem execução pode ser **forma prevista**, com o aviso "A baixa ainda não está disponível". Quitar com ele é recusado no campo. Assim nenhuma modalidade personalizada quita sem operação legítima [D].
- `withheld` não aparece nas parcelas nem na quitação comum. Só a maquineta a seleciona.
- Em uso em um lado, o comportamento daquele lado não muda. Renomear e inativar são livres.
- Cartão de débito é `acquirer` ao receber e `direct` ao pagar. Por isso há dois campos.
- Cada pagamento grava o comportamento da época.

### 5.1 Campos por comportamento

| Comportamento | Campos |
| --- | --- |
| `direct` (dinheiro, Pix, transferência, boleto) | Forma, conta financeira, valor, número do recibo ou referência externa |
| `acquirer` | Forma, maquineta, modalidade, valor, número do recibo, primeira data prevista ("bom para"), quantidade de parcelas, simulação editável |
| `corporate_card` | Forma, cartão, valor a parcelar, recibo ou referência, quantidade de parcelas, fechamento da primeira fatura, descrição das parcelas, simulação editável (9.3) |
| `instrument` | Ver 5.3 |

**Boleto [D]** aqui é só a modalidade pela qual o valor foi pago fora do sistema. Não há emissão, remessa, retorno, CNAB nem API. Boleto como forma prevista não quita nada.

**Várias linhas [D].** Cada linha da baixa é independente. A mesma forma pode aparecer várias vezes, com contas iguais ou diferentes, e duas linhas idênticas são aceitas: podem ser dois pagamentos legítimos. Não há índice único nem aviso por coincidência. Repetição técnica é tratada pela chave de envio. O botão é **Adicionar recebimento** ou **Adicionar pagamento**.

### 5.2 Permuta e adiantamento (F17)

- **Permuta** é encontro entre um título a receber e um a pagar da mesma pessoa. Uma operação, duas quitações de mesmo valor, nenhum movimento. Receber 500 e pagar 300: compensa 300 e resta receber 200. Sem contrapartida, não há baixa.
- **Adiantamento**, de cliente ou a fornecedor, e **crédito de devolução** são crédito com saldo por pessoa. O dinheiro entra uma vez, na origem, sem virar receita [C]. Usar o crédito consome saldo, sem novo movimento, e nunca além do disponível. Não é conta financeira, pois misturaria pessoas diferentes.

### 5.3 Cheques (F17)

Cheque não é dinheiro disponível [D]. Usará uma conta intermediária de natureza própria: recebimento quita o título contra ela, compensação leva ao banco e devolução reabre o título. Campos previstos em tabela ligada ao pagamento: cheque existente ou novo, tipo, conta vinculada, data de cadastro, bom para, valor, número, agência, conta do cheque, banco e titular. Nenhuma tabela atual precisará ser refeita.

## 6. Quitação

**Três naturezas de parcela, nunca misturadas [D]:**

| Natureza | O que é | Tabela |
| --- | --- | --- |
| Parcela de cobrança | O que o cliente deve, ou o que se deve ao fornecedor | `financial_installments` |
| Baixa | O que foi pago ou recebido, no todo ou em parte | `financial_settlements` |
| Repasse do cartão | O que a operadora ainda vai depositar, ou o que se deve ao emissor | `card_receivables` e `corporate_card_charges` |

Uma parcela pode ter várias baixas, e uma baixa pode gerar vários repasses. Na interface, "baixa" aparece como **Recebimento** ou **Pagamento**.

### 6.1 Tabelas

| Tabela | Conteúdo |
| --- | --- |
| `financial_settlements` | `operation_id`, `entry_id`, `direction`, `effective_on`, `notes`, `reverses_settlement_id`, `sign`, `purpose` (quitação, devolução, abatimento, estorno). **Uma por lançamento dentro da operação**, única por `(operation_id, entry_id)`. Uma operação pode ter várias: a taxa e a devolução descontadas no mesmo depósito ou, no futuro, os dois lados da permuta |
| `financial_settlement_installments` | Parcela de cobrança, `principal`, `discount`, `interest`, `fine` |
| `financial_settlement_payments` | Posição, forma, nome e comportamento da época, conta financeira, valor, `reference`. Sem unicidade por forma. Conta obrigatória em `direct`, `acquirer`, `withheld` e `corporate_card` |
| `financial_settlement_apportionments` | Linha do lançamento ou acréscimo dela (6.11), plano e centro com retrato, tipo (principal, desconto, juros, multa) e valor |

`financial_installments.settled_amount` é projeção escrita só por quitação e estorno, conferida pelo `finance:check`.

### 6.2 Regras

- **Principal** é o que sai do saldo, incluindo o desconto. Soma das formas = principal menos desconto mais juros mais multa.
- Uma quitação cobre uma ou várias parcelas **de um lançamento**. Na tela, cada registro trata um lançamento por vez [R, P14]. Só a compensação e a devolução com abatimento criam várias quitações na mesma operação, uma por lançamento.
- **Uma baixa tem uma data.** Pagamentos em dias diferentes são baixas diferentes [D]. Depois de salvar, a tela oferece registrar outra.
- Cada linha da baixa gera o seu próprio movimento.
- O vencimento não muda com baixa parcial [D].
- Não se liga cada forma a cada parcela: seria um rateio que o operador não conhece. A tela mostra "nesta quitação".
- Excedente é recusado, nunca vira juros. Troco é só cálculo na tela.
- Desconto de 100% é recusado: perdão de dívida é outra operação [C].
- **Apropriação:** principal distribuído pelas linhas do lançamento sobre o saldo restante de cada uma, pelo maior resto. O estorno devolve exatamente o que foi gravado.
- Nova quitação não cria parcela de cobrança.

| Caso | Resultado |
| --- | --- |
| 500 = 200 dinheiro + 300 cartão | Caixa +200, recebíveis +300, título quitado |
| Parcela 380, recebe 200 | Parcial, saldo 180 |
| Parcela 380, recebe 200 com 10 de juros | Principal 190, saldo 190 |
| Parcela 380, desconto 10, recebe 370 | Principal 380, quitada |
| 380 + 380, desconto 5 na primeira e juros 10 na segunda | Formas somam 765 |
| 700 em 60/40, recebe 500 e depois 200 | 300/200 e 120/80. Soma 420/280 |
| 55 = 10 dinheiro no BB + 15 dinheiro na Caixa Econômica + 30 cartão em 2x | Quitado, BB +10, Caixa Econômica +15, dois recebíveis de 15, nada antecipado no banco |
| 60: 50 em Pix em 31/12/2026; 4 em Pix e 6 em dinheiro em 01/01/2027 | Parcial com saldo 10, depois quitado. Duas baixas, três movimentos |

### 6.3 Cadastro com quitação

`CreateSettledEntryAction` cria o lançamento com a mesma Action do cadastro comum e quita com a mesma Action da quitação posterior, em uma só transação auditada. Falha em qualquer parte desfaz tudo [D].

```json
{
  "submission_key": "uuid",
  "items": [], "installments": [{"key": "a", "due_on": "2027-01-05", "amount": "500.00"}],
  "settlement": {
    "effective_on": "2027-01-05", "notes": null,
    "installments": [{"key": "a", "principal": "500.00", "discount": "0.00", "interest": "0.00", "fine": "0.00"}],
    "payments": [
      {"payment_method_id": 1, "financial_account_id": 7, "amount": "200.00", "reference": null},
      {"payment_method_id": 2, "amount": "300.00", "card": {"terminal_id": 4, "modality": "credit", "installments": 5, "receipt": "123", "schedule": [{"expected_on": "2027-02-05", "amount": "60.00"}]}}
    ]
  }
}
```

O exemplo mostra só a primeira das cinco linhas de `schedule`. O lançamento leva também `"competence": "2027-01"`.

- Sem `settlement`, apenas cria. Na quitação posterior o bloco é o mesmo, com `id` e `version` no lugar de `key`. As chaves de erro são idênticas, como `settlement.payments.1.financial_account_id`.
- Exige permissão de criar **e** de quitar. Faltando a segunda, a seção não aparece e o servidor recusa.
- Na edição, a quitação não se mistura com alterações pendentes: "Receber" pede a ficha salva.
- **Três valores sempre distintos na tela [D]:** saldo da parcela escolhida, valor a baixar agora e saldo restante do lançamento inteiro.

### 6.4 Edição de lançamento com quitação

Substitui as linhas correspondentes da matriz 7.1 do 004. As demais linhas de lá continuam como contrato futuro.

| Situação | Valor da parcela | Vencimento | Remover parcela | Itens, líquido, emissão, competência e contraparte | Cancelar |
| --- | --- | --- | --- | --- | --- |
| Em aberto, sem histórico | Sim | Sim, no lápis | Sim | Sim | Sim |
| Parcial | Não | Sim, no lápis | Não | Não | Não, antes estornar |
| Quitada | Não | Não | Não | Não | Não, antes estornar |
| Em aberto, com outra quitada | Sim, mantido o líquido | Sim, no lápis | Sim, redistribuindo | Não | Não, antes estornar |
| Em aberto, com tudo estornado | Sim | Sim, no lápis | Não, há histórico | Editar e acrescentar itens sim; **remover** item que já teve apropriação não; contraparte não | Sim |
| Com vencimento já editado | Sim | Sim, no lápis | Não, há histórico | Sim | Sim |
| Título com todas as parcelas encerradas e alguma renegociada | Não | Não | Não | Não, só observações | Não, antes estornar a renegociação |
| Título gerado por renegociação, sem baixa | Sim, mantido o líquido | Sim, no lápis | Sim | Não. Descrição, documento, complemento e vendedor sim | Não. O caminho é estornar a renegociação |
| Com devolução registrada | Não | Sim, no lápis, se houver saldo | Não | Não | Não |
| Lançamento de taxa ou devolução | Não | Não | Não | Não | Só pelo estorno da operação que o criou |
| Devolução a descontar, ainda não descontada | Não | Não | Não | Não | Sim, com motivo, **só sem baixa em dinheiro vigente**. Se parte já foi paga por caixa, estornar antes. Desfaz também o abatimento, na mesma transação |

- A apropriação guarda plano, centro e valores próprios. Mudar o rateio depois do estorno não altera o que foi gravado.
- A primeira quitação congela a numeração das parcelas em definitivo, inclusive no cadastro.
- `InstallmentLockSource` ganha a primeira fonte real e distingue quitação vigente de histórico.
- O vencimento da parcela em aberto ou parcial é editável no lápis, sem motivo. Cada mudança é uma linha imutável em `financial_installment_reschedules`, e `original_due_on` não muda [D]. Quitada não muda de data. Parcela com mudança registrada não pode ser removida.
- O cenário 35 do 004, que altera vencimento com cadastro inativo, passa a valer pela edição no lápis.

### 6.5 Parâmetros de classificação

Treze chaves, por tenant: **desconto comercial** concedido e obtido, **desconto financeiro** concedido e obtido, juros recebidos e pagos, multas recebidas e pagas, devoluções a clientes e de fornecedores (6.10) e, opcionais, frete, outros custos e outras despesas (6.11). A separação dos descontos existe para o caso de o contador exigir [C1]. A tela oferece "Usar a mesma conta do desconto comercial", que grava a escolha. Não há substituição silenciosa.

- Valor maior que zero sem parâmetro válido é recusado no campo. Zero nunca exige [D].
- **Centro de custos:** só o plano não atendia ao pedido de avaliar centro e rateio. Cada parâmetro ganha `allocation_mode`: **herdar** do lançamento (padrão) ou **rateio próprio**, em `financial_parameter_allocations`, com soma de 10000 pontos. O desconto comercial continua sempre com o rateio do item.
- Lançamento antigo sem rateio pode ser quitado mesmo que o centro tenha se tornado obrigatório: o valor vai para "Não classificado", com aviso. A exigência é cobrada ao criar e editar, não ao receber.
- Taxa de cartão não é parâmetro: a classificação vem do item de despesa da maquineta.
- Os dois parâmetros de **devolução** aceitam Receita, Despesa ou Custo, aparecem na tela de configuração e são exigidos só quando a devolução reduz a venda ou a compra (6.10).

### 6.6 Competência

`financial_entries.competence`, inteiro no formato AAAAMM, como `202612`, com CHECK de mês entre 1 e 12 [R]. Não há dia guardado, portanto não há dia a interpretar. Ordena, filtra por intervalo e agrupa igual nos dois bancos. Na API, `"2026-12"`. Na tela, `12/2026` [D].

- Obrigatória. Sugerida pela emissão. Mudar a emissão atualiza a sugestão só enquanto o operador não a alterou.
- Independente de vencimento e baixa. Baixa, estorno, devolução, mudança de vencimento e renegociação **nunca** a alteram [D].
- Aparece na ficha, nos filtros (de e até) e como coluna opcional da listagem.
- Taxa de cartão nasce com o mês do depósito. Devolução nasce com o mês em que ocorreu, e o operador pode ajustar antes de salvar.
- As regras de relatório por competência continuam sujeitas ao contador [C3]. O campo não depende disso.

### 6.7 Situações e indicadores

**Situação** é uma só, calculada pelos valores. **Indicador** conta o que aconteceu, e vários podem aparecer juntos [D].

| Situação da parcela | Regra |
| --- | --- |
| Em aberto | Nada quitado |
| Parcial | Quitado maior que zero e menor que o valor |
| Quitado | Saldo zero, sem valor renegociado |
| Renegociado | Saldo zero, com parte transferida para outro título por renegociação vigente |
| Cancelado | O lançamento foi cancelado |

| Indicador | Regra |
| --- | --- |
| Vencido | Há saldo e o vencimento **vigente** é anterior a hoje. Vencer hoje não é vencido |
| Gerado por renegociação | O lançamento nasceu de uma renegociação vigente |
| Possui baixa estornada | Há baixa com estorno |
| Possui devolução | Há devolução não estornada |

**Transições:**

| De | Evento | Para |
| --- | --- | --- |
| Em aberto | Baixa parcial ou total | Parcial ou Quitado |
| Parcial | Nova baixa | Parcial ou Quitado |
| Parcial ou Quitado | Estorno de baixa | Em aberto ou Parcial, conforme o que restou |
| Parcial ou Quitado | Devolução em que a obrigação continua | Em aberto ou Parcial |
| Parcial ou Quitado | Devolução por venda cancelada ou reduzida | Não muda. Com abatimento do saldo, Parcial passa a Quitado |
| Em aberto ou Parcial | Renegociação do título | Renegociado |
| Renegociado | Estorno da renegociação | Em aberto ou Parcial, como estava |
| Qualquer, com saldo | Mudança de vencimento | Não muda |
| Em aberto, sem baixa válida | Cancelamento | Cancelado, final |

**Lançamento pai**, nesta ordem: cancelado, se `canceled_at`; renegociado, se não há saldo e alguma parcela foi renegociada; quitado, se todas as parcelas têm saldo zero; em aberto, se nada foi quitado em nenhuma; parcial, nos demais casos. Uma de cinco quitada é lançamento Parcial com quatro parcelas Em aberto. Cada indicador aparece no pai se alguma parcela o tiver.

**Na listagem:** "Todas as situações" inclui canceladas, que ficam **fora dos totais**. Há filtro Canceladas e filtros por indicador. O valor renegociado sai da carteira do título original e entra pela do novo, e nunca conta duas vezes. Taxa cancelada por estorno de compensação segue a mesma regra e continua consultável [D].

### 6.8 Renegociação do título

Substitui, por decisão de 01/01/2027, o reparcelamento da mesma parcela. Mudar uma data é edição comum (6.4). **Renegociar encerra o saldo das parcelas escolhidas e gera um título novo** [D]. As demais parcelas continuam no original, que segue recebendo baixas e novas renegociações. Vale para receitas e despesas.

**O que o operador faz.** Na listagem, marca uma ou mais parcelas do mesmo título, abre Ações e escolhe Renegociar. A aba Renegociação se abre, e só por esse caminho: fora dele ela aparece desabilitada [D]. As opções do menu ficam sempre liberadas: seleção vazia ou inválida mostra um aviso no canto da tela [D]. Não há Cobrar na fatura nem Consumo mensal [D].

**O que a tela mostra e pede**

1. Título original, contraparte e as parcelas escolhidas, com vencimento, situação, recebido e saldo.
2. Saldo transportado, por item, plano de contas e centro de custos.
3. Ajustes: correção e desconto, em valor ou percentual; juros e multa, em valor. O percentual incide sobre o saldo transportado, arredondado uma vez, meio para cima.
4. Novos itens, pela mesma janela do cadastro.
5. Novas parcelas, pela mesma tabela do cadastro, somando o total.
6. Data, competência, motivo e confirmação. Motivo e confirmação são obrigatórios.

**Cálculo**

| Parte | Exemplo | Regra |
| --- | --- | --- |
| Valor original | 600,00 | Não muda |
| Recebido | 200,00 | Continua no original, com a baixa e o caixa como estavam |
| Saldo transportado | 400,00 | Valor menos quitado, somando as parcelas com saldo |
| Correção, juros e multa | 20,00 | Somam |
| Desconto | 10,00 | Subtrai. Nunca passa do saldo transportado |
| Novos itens | 50,00 | Somam |
| **Novo título** | **460,00** | Precisa ser maior que zero |

**Dados**

- `financial_installments.renegotiated_amount`: parte encerrada por renegociação vigente. Saldo = valor - quitado - renegociado, e a soma nunca passa do valor. **Não há baixa, movimento nem forma de pagamento** [D].
- `financial_renegotiations`: título original, título gerado, data, motivo, autor, as cinco composições (saldo, correção, juros, multa, desconto, novos itens) e o total. Os valores não mudam. O estorno só preenche quem, quando e por quê, uma vez.
- `financial_renegotiation_installments`, imutável: parcela, vencimento, valor, recebido e transferido na data.
- `financial_renegotiation_apportionments`, imutável: quanto saiu de cada linha (item, tipo e centro) do original. Com isso, as baixas seguintes do original se distribuem só sobre o que restou. A parte de cada linha é proporcional ao que faltava nela.
- `financial_entry_items.nature`: `regular` ou `carried`. O item transportado guarda item, vendedor, plano e rateio do original.
- O título novo tem `origin = renegotiated`, a mesma contraparte e número próprio. Nasce pelo mesmo motor do cadastro: itens, rateio, parcelas e numeração.

**Classificação.** Cada item do original leva só a parte ainda não recebida de cada plano e centro, calculada pela apropriação das baixas (6.2). Juros e multa usam os parâmetros de 6.5. A correção usa o parâmetro de juros, em linha própria [R, C15]. O desconto usa o parâmetro de desconto financeiro [R, C16]. Sem parâmetro, o valor é recusado no campo.

**Regras**

- Só título ativo, com saldo, de origem manual, frete ou renegociação. Devolução e taxa de cartão são recusadas.
- Parcela com cobrança ativa bloqueia, pelo mesmo contrato `InstallmentLockSource`.
- A data não é futura, não é anterior à emissão nem à última baixa vigente das parcelas escolhidas, e respeita o bloqueio por período.
- Desconto, correção, juros ou multa exigem também `adjust-charges`.
- Contraparte inativa não impede: a dívida já existe.
- A parcela renegociada não aceita baixa, estorno de baixa, edição nem outra renegociação. Com alguma parcela renegociada, o título inteiro não aceita devolução, estorno de devolução nem cancelamento, e os itens e o valor total não mudam. As parcelas livres seguem editáveis, mantido o total, e a numeração fica congelada. A contraparte não muda mais, nem depois do estorno. A recusa diz para estornar a renegociação antes.
- Renegociar de novo parte do título gerado. Cada elo tem o próprio registro, e a tela mostra a cadeia inteira.
- Uma renegociação vigente por parcela. O mesmo título pode ter várias, cada uma sobre as suas parcelas e estornável por si. Juntar parcelas de títulos diferentes não entra nesta entrega [R].
- Novos itens exigem também a permissão `create`. Repetir o envio devolve o mesmo resultado.

**Estorno da renegociação.** Exige motivo e usa a mesma permissão `reschedule`. Cancela o título gerado, devolve o saldo às parcelas do original e não toca em nenhuma baixa. É recusado, com a orientação do que fazer, se o título gerado tem baixa ou devolução vigente, cobrança vinculada ou outra renegociação vigente. Baixa já estornada não impede. Depois do estorno, o original pode ser renegociado de novo.

**Informações da renegociação.** O original mostra Renegociado, com o recebido e o transferido. O novo mostra Gerado por renegociação. Os dois usam o mesmo ícone e abrem a mesma janela, com composição, parcelas, autor, motivo, cadeia e acesso ao outro título.

`financial_installment_reschedules` continua como histórico imutável de vencimentos. Linhas antigas de reagendamento permanecem legíveis na ficha e não indicam renegociação.

### 6.9 Histórico das baixas

A ficha tem a seção **Recebimentos registrados** ou **Pagamentos registrados**. Cada baixa é uma linha que se expande [D].

| Parte | Conteúdo |
| --- | --- |
| Linha | Data efetiva, parcelas, valor total, situação, ações |
| Composição | Principal, desconto, juros e multa por parcela |
| Linhas de recebimento | Forma, conta financeira, valor, referência; no cartão, maquineta, modalidade e repasses, com acesso a cada recebível |
| Movimentos | Número da operação, conta e valor, com acesso ao extrato de quem tem permissão |
| Registro | Responsável, data e hora, observações |
| Estorno | Responsável, data, hora e motivo |

O recebível tem o caminho de volta: **Ver recebimento de origem**. Devoluções aparecem na mesma seção, com sinal e rótulo próprios. O conteúdo vem das linhas gravadas, com nomes da época, e não muda se o lançamento for alterado depois. Consultar a baixa não revela saldo de conta.

### 6.10 Devolução

Restituição de dinheiro que de fato ocorreu. Ação **Registrar devolução** na baixa ou no título [D].

**Campos:** origem, valor, data, forma, conta financeira, motivo e **o que acontece com a obrigação**, sem valor pré-marcado:

| Escolha | Efeito |
| --- | --- |
| **A venda foi cancelada por inteiro** ou **foi reduzida em parte** [D] | O título continua Quitado. Cria lançamento no sentido oposto, `origin = refund`, com `refund_of_entry_id`, já quitado na mesma transação. O resultado diminui pela classificação do parâmetro de devolução |
| **O cliente continua devendo** | Baixa de sentido contrário, com a data real. O saldo da parcela reabre. Nenhum lançamento novo, e a receita não muda |

Em despesas, os textos são "A compra foi cancelada ou reduzida" e "Continuamos devendo".

- **Cancelamento integral e redução parcial são escolhas distintas [D].** No cancelamento integral, a tela preenche a devolução de tudo o que foi recebido e o abatimento de todo o saldo, e exige que os dois fechem o valor do título. Na redução parcial, o operador informa quanto devolver e quanto abater, sempre abaixo do total. `refund_scope` guarda `full` ou `partial`.
- **Enquanto houver devolução vigente**, o título não pode ser cancelado nem ter itens, valores ou parcelas alterados, mesmo que o saldo tenha voltado inteiro.
- Devolução a descontar que já foi paga em parte por caixa é descontada só pelo **saldo que falta**, e o depósito guarda o valor descontado.
- Reabrir uma parcela vale só para o que veio de baixa, e nunca para valor abatido.
- **Limite:** principal recebido, já sem descontos financeiros, menos estornos e devoluções anteriores. Devolver juros e multa fica fora e é recusado com mensagem [R].
- Itens e rateio são copiados na proporção devolvida. Sem parâmetro configurado, a primeira escolha é recusada no campo.
- A contraparte é a mesma do original. O CHECK do 004 aceita cliente em conta a pagar, ou fornecedor em conta a receber, só em `refund`.
- Os recebimentos anteriores não mudam. Devolução registrada por engano pode ser estornada.
- **Dívida mantida e desconto pela operadora** não se combinam: a tela recusa. Quando o depósito vier menor, a diferença fica pendente com a natureza contestação (8.4), até a F17.
- **Dívida mantida com várias parcelas:** o operador informa o valor por parcela. A reabertura nunca passa do que foi quitado em cada uma.
- **Venda cancelada com saldo em aberto [R, P25].** Recebidos 50 de 60 e venda cancelada: devolver 50 deixaria 10 cobrados para sempre. A tela mostra o saldo e pede **quanto abater dele**, de zero ao total. O lançamento de devolução nasce com 60: 50 quitados em dinheiro e 10 por encontro com a parcela aberta, na mesma operação e sem movimento. O título fica Quitado, e o resultado, zero. Usa as tabelas da 6.1 com `offset` interno e `purpose = abatement`, sem oferecê-lo na tela de baixa. O limite vale só para a parte em dinheiro, e o abatido nunca conta como recebido em devolução futura nem como caixa. Cancelar uma devolução ainda não descontada pela operadora desfaz o abatimento e reabre os 10.

**Cartão, tratamento mínimo:**

| Situação | Tratamento |
| --- | --- |
| Ainda não compensado | Forma "Cancelamento na operadora". Reduz os recebíveis em aberto da venda, no todo ou em parte, e a conta da maquineta. Nada sai do banco. O operador informa de quais repasses a operadora abateu |
| Já compensado, devolvido por caixa ou banco | Devolução comum. Os recebíveis não mudam |
| Já compensado, a operadora vai descontar | O lançamento de devolução fica **em aberto**, marcado "A descontar pela operadora". É quitado dentro do depósito em que o desconto aparecer (8.4). Enquanto não for descontado, pode ser **cancelado com motivo** ou **quitado por caixa ou banco** |

Exemplo do terceiro caso: bruto 300,00, taxa 6,00, devolução 100,00. Entram 194,00 no banco, e a devolução fica quitada.

### 6.11 Despesas: fornecedor e outros valores

**Nada é duplicado [D].** Despesa e receita usam as mesmas tabelas, Actions e ficha. `direction` decide textos, contraparte, parâmetros e sinal. Baixa, estorno, devolução, renegociação, competência e histórico valem iguais nos dois lados.

**Fornecedor.** O Prospera já resolve o compartilhamento: `people` guarda a identidade no tenant, e `customers` e `suppliers` são relações independentes. A mesma pessoa pode ter as duas. Não há tabela nova.

- Na ficha, **Cadastrar fornecedor** pede tipo de pessoa, CPF ou CNPJ e nome, e usa a Action que já existe, na empresa principal. Exige `account.suppliers.create` e, para pessoa nova, `account.people.create`.
- A tela busca o documento **antes de gravar**, como as fichas comerciais já fazem. Se a pessoa existe, envia `person_id` e cria só a relação que falta.
- **Emissor do cartão, operadora da maquineta e transportadora são fornecedores.** Não há cadastro próprio para eles. `banks` é catálogo de códigos, e não contraparte.

**Outros valores.** Seção recolhida da despesa:

| Campo | Efeito no total |
| --- | --- |
| Modalidade do frete: Sem frete, Por conta do emissor, Por conta do destinatário | Nenhum. Só diz quem contratou |
| Valor do frete | Conforme o tratamento, abaixo |
| Outros custos, Outras despesas | Somam |
| Desconto comercial geral | Subtrai. É o mesmo desconto dos itens, com a mesma configuração |

**Tratamento do frete [R]**, campo explícito, sugerido pela modalidade:

| Tratamento | Quando | Resultado |
| --- | --- | --- |
| Cobrado por este fornecedor | Sugestão em "emissor" | Soma à obrigação |
| Cobrado por outra empresa | Sugestão em "destinatário" | Cria outra despesa, com transportadora, item e vencimento próprios, ligada por `related_entry_id`, na mesma transação. Não soma aqui |
| Já incluído no preço | Informativo | Não soma |

**Despesa ligada do frete.** O transporte é um serviço de outra empresa, e cancelar a compra não o cancela por si só [D]. Ao cancelar a compra, a tela mostra a despesa ligada e pergunta **Manter** ou **Cancelar também**, sem opção pré-marcada. Mantida, ela continua a pagar e preserva a referência à compra cancelada. Cancelar também exige que ela não tenha baixa vigente. Trocar o tratamento do frete segue a mesma pergunta. O valor do frete fica só na despesa ligada, e na compra é leitura. Cancelar só o frete desfaz a ligação.

**Uma só verdade [D].** Os valores ficam gravados **nos itens**, em `financial_entry_item_charges` (item, tipo, valor, plano de contas com retrato). O cabeçalho guarda só modalidade, tratamento e a **incidência** de cada tipo: geral ou por item, nunca as duas. Em "geral", o total é repartido pelos itens pelo maior resto, com peso no bruto menos o desconto do próprio item, e a coluna do item fica só leitura. Sem base, usa o bruto; se também for zero, partes iguais.

- **Líquido do item** = bruto - desconto + frete somado + outros custos + outras despesas. **É este o valor da despesa.** Relatórios leem bruto, desconto e acréscimos como partes dele, e nunca somam os acréscimos ao líquido.
- **Cada acréscimo é uma linha própria** de classificação: tem plano de contas e rateio de centros gravados, entra separado na apropriação da baixa e é copiado na devolução, sempre pelo maior resto. Devolver metade de 950,00 é 500,00 - 50,00 + 25,00 = 475,00. O CHECK do 004 passa a incluir os acréscimos. As parcelas somam o líquido total, centavo a centavo.
- **Classificação:** por padrão, o plano de contas e os centros de custos do próprio item. Três parâmetros opcionais (Frete, Outros custos, Outras despesas) permitem outro plano de contas [R, C13]. São 13 chaves, e não mais 10.
- **Desconto comercial** reduz o líquido no lançamento. **Desconto financeiro** só existe na baixa (6.2). Chaves e relatórios são separados.
- Nesta entrega a seção aparece só em despesas [R].
- **Fiscal fora [D]:** IBS, CBS e demais tributos pertencem ao futuro módulo fiscal. Nenhum campo é criado.

Exemplo: itens de 600,00 e 400,00, desconto geral 100,00, frete 50,00 somado. Desconto 60,00 e 40,00. Frete 30,00 e 20,00. Líquidos 570,00 e 380,00. Total 950,00.

### 6.12 Aba Quitação e operações em lote

**Uma aba, um motor [D].** Receber ou pagar abre a aba **Quitação**, ao lado de Cadastro e Renegociação. Como a de Renegociação, ela fica visível e desabilitada fora do fluxo. Substitui a janela de baixa. **Corrigir** continua em janela, e a baixa junto com o cadastro continua na ficha, com os mesmos componentes.

A aba mostra contraparte, título, parcelas escolhidas com vencimento, valor, já quitado e saldo, baixar agora, desconto, juros e multa, as formas com data, conta ou cartão, observações, total da operação e saldo restante.

**Menu Ações [D]:** Quitar receita ou Pagar despesa, Estornar, Renegociar, Estornar renegociação, Duplicar, Imprimir recibo ou comprovante, Demonstrativo em uma e em duas vias. Cada opção aparece por permissão e nunca fica bloqueada: seleção que não serve mostra um aviso.

**Escolha da quitação [D].** Com mais de uma parcela marcada, uma janela pergunta entre rápida e manual. Vale só o que foi marcado: nenhuma outra parcela do título entra sozinha.

| | Rápida | Manual |
| --- | --- | --- |
| Para quê | Quitar o saldo inteiro de todas | Tratar cada título |
| Dados | Data, forma, conta e observação comuns | Todos os da aba, um título por vez |
| Formas | Só as de entrada ou saída direta. Cartão pede dados de cada título e fica na manual | Todas |
| Registro | Uma baixa própria por parcela, com valor, contraparte e vínculo | Uma ou mais baixas por título |
| Falha | Tudo ou nada, com o impedimento na linha | O que foi salvo fica. **Pular** passa ao próximo sem registrar nada no título. **Cancelar** encerra a sequência, sem desfazer |
| Fim | Volta à listagem com os filtros | Resumo com a contagem de quitados integralmente, parcialmente, pulados e pendentes, e o valor e o saldo de cada um |

- Até 100 parcelas por vez [R]. A tela envia o saldo que mostrou: se outro operador mudou o título, o lote inteiro é recusado e a linha explica. A chave de envio impede repetição.
- Parcelas do mesmo título ficam juntas em um passo da sequência manual, com o progresso "Título 2 de 4". Integral ou parcial é em relação ao saldo do título, e não só às parcelas marcadas [R].

**Estorno em lote [D].** Mostra cada baixa em vigor das parcelas marcadas, com data original, formas, valor e impedimento. O estorno fica na data original e respeita o período fechado. Motivo obrigatório, tudo ou nada.

- A baixa que também cobre uma parcela não marcada vem desmarcada, com o aviso de qual parcela seria estornada junto.
- Repasse compensado, fatura paga, devolução e renegociação impedem, com a orientação do que desfazer antes.

**Duplicar [D].** Abre o Cadastro preenchido com contraparte, descrição, itens, classificações, rateios, descontos, outros valores, observações, parcelas e vencimentos. Não leva número, baixas, movimentos, recebíveis, faturas, estornos, acordos, anexos nem documentos. Um aviso lembra que as datas são as do original. Nada é gravado até salvar. Título gerado por renegociação, devolução e taxa de cartão não são duplicados [R].

## 7. Bancos e contas financeiras

### 7.1 Bancos

Catálogo da plataforma, somado a bancos próprios de cada tenant [R].

| Coluna | Regra |
| --- | --- |
| `account_id` | Nula no catálogo da plataforma |
| `code` | Texto de 3 posições, preserva zeros (`001`, `077`). Pode ser vazio |
| `ispb` | Texto de 8 posições. Chave da sincronização |
| `name`, `short_name` | Descrição |
| `source`, `source_status`, `last_seen_at`, `active` | Origem e situação |

- **Fonte oficial:** [participantes do STR](https://www.bcb.gov.br/content/estabilidadefinanceira/str1/ParticipantesSTR.csv), do Banco Central, atualizado diariamente. Em 01/01/2027 tinha 473 linhas: 7 sem código e 3 com código `0`, que são sistemas e não bancos. Por isso o código não pode ser chave.
- **Carga:** arquivo inicial versionado no repositório e comando idempotente que atualiza por ISPB. Cabeçalho errado ou queda brusca de linhas cancela tudo. Execução manual primeiro.
- **Instituição que sai da fonte** não é excluída. Some dos novos cadastros e continua nas contas existentes.
- **Quem administra:** a plataforma só sincroniza. Cada tenant cria, edita e inativa os próprios, e só exclui os que não estão em uso. Um banco próprio atende instituição fora da lista.
- Por que não copiar para cada conta: seriam 473 linhas por cliente, com nomes divergindo a cada atualização.
- FK composta não protege linhas do catálogo. A Action valida o escopo, com teste específico.

### 7.2 Tipos e naturezas

`financial_account_types`, por tenant: nome livre, natureza técnica, `requires_branch`, `requires_number`, ativo. Criar "Conta garantida" não muda o motor; a natureza é que decide.

| Natureza | Exemplos de tipo | Disponível | Exigido | Proibido |
| --- | --- | --- | --- | --- |
| `cash` | Caixa | Sim | Nada além do nome | Banco, agência, número |
| `institution` | Corrente, Poupança, Cooperativa, Carteira digital | Sim | Banco; agência e número conforme o tipo | |
| `investment` | Aplicação | Não. "Investimentos" | Banco | |
| `transit` | Transitória, valores a identificar | Não. "Direitos transitórios" | Finalidade | Banco, agência, número |
| `card_receivable` | Cartões a receber | Não. "Cartões a receber" | Maquineta. Só o sistema cria | Banco, agência, número |
| `card_payable` | Cartão corporativo | Não. "Cartões a pagar" | Cartão. Só o sistema cria | Número completo do cartão e código de segurança |

A natureza não muda depois que há conta do tipo. Os tipos usuais são oferecidos como sugestões, no mesmo modelo das formas.

### 7.3 `financial_accounts`

Nome, tipo, banco, agência, dígito da agência, número, dígito da conta, plano de contas, `allows_negative`, `system_managed`, `opening_operation_id`, `opening_on`, situação. Agência, número e dígitos são texto, porque há zeros à esquerda e dígito X.

- **Caixas livres [D].** Caixa Guanambi, Caixa Valença, Caixa Administrativo: o nome só identifica. Sem vínculo com estabelecimento. O operador escolhe a conta ao receber, pagar ou transferir.
- **Fundo Fixo [D].** Todo tenant nasce com uma conta do tipo Caixa chamada Fundo Fixo:
  - Chave técnica `default_cash`, única por empresa. Repetir a criação não duplica, mesmo depois de renomear.
  - Criada junto com a conta nova e, nas existentes, por comando que pode ser repetido.
  - Pode ser renomeada e inativada, mas não excluída.
  - **Classificação sem código fixo no programa:** o modelo de plano de contas ganha uma finalidade técnica, `cash`, na linha Caixa, e a aplicação do modelo a grava na tabela. A criação procura a finalidade, nunca o código. Sem ela, a conta nasce sem classificação e mostra a pendência. Em tenant que já usa o modelo, a migration reconhece a linha Caixa comparando a estrutura inteira, como já faz `protect_standard_financial_roots`. Em plano próprio, o operador escolhe a classificação na ficha da conta.
  - O tipo **Caixa** é criado junto, com chave técnica, porque os demais tipos são só sugestões.
- **Várias contas financeiras na mesma classificação do plano de contas** são permitidas: duas contas correntes podem apontar para "Bancos Conta Movimento", e o extrato é por conta financeira.
- **Plano de contas:** classificação analítica, ativa, patrimonial. Passivo para `card_payable`, Ativo para as demais; `transit` aceita os dois. Opcional por padrão, com exigência em Configurações > Contábil [C7].
- Classificação transitória é sugerida, não exigida, para recebíveis. Classificação marcada como repasse gera aviso [C7].
- Trocar a classificação depois vale para os movimentos novos. Os antigos guardam o retrato.
- Banco, agência e número travam após o primeiro movimento. Corrigir digitação exige motivo.
- Agência e número repetidos no mesmo banco geram aviso, sem bloquear.

**Campos bancários: agora e depois**

| Campo | Situação |
| --- | --- |
| Banco, agência, número, dígitos, plano de contas | Nesta entrega |
| Código da carteira e convênio de boleto | Integração de boletos. Não aparece |
| Débito automático | Integração bancária. Não aparece |
| Plano de contas para cheques a compensar | F17, com a conta intermediária de cheques. Não aparece |

Campo sem função não é exibido nem gravado [D].

**Inativar** exige saldo zero, nenhum recebível aberto e nenhuma maquineta ativa apontando para ela. A recusa lista as pendências. Inativa aparece esmaecida e com etiqueta, mantém extrato e não recebe operações. Conta com movimento nunca é excluída.

Situações desta entrega: ativa e inativa. Não há conta bloqueada, porque nada hoje produziria o bloqueio. O bloqueio por período tem ponto único (4.7).

### 7.4 Quem vê o saldo

Usar uma conta e ver o saldo dela são permissões diferentes [D]. Quem só usa registra o recebimento no Banco do Brasil e vê `R$ ••••••`.

`account.financial-balances.view` vale para todas as contas financeiras. Permissão por conta específica fica para evolução [P26].

**O servidor não envia o valor.** A resposta traz `"balance": null, "balance_visible": false`. A máscara é desenhada pela tela.

| Lugar | Sem a permissão |
| --- | --- |
| Cards, totais do topo e movimentação no período | Mascarados |
| Seletores de conta | Só o nome, para todos |
| Extrato, PDF e exportação | Exigem também a permissão de saldo. Somar as linhas desde o início revelaria o saldo |
| Movimentações entre contas | Lançamento para saldo não entra na lista nem pode ser cadastrado. Numa conta nova, ele é o próprio saldo |
| Aviso de ajuste posterior | Só a data, sem valores |
| Cartões a receber e a pagar | Nenhum total de tela, de cartão ou de linhas selecionadas. As linhas continuam, pois são o trabalho do operador |
| Totais de recebido por conta | Omitidos quando há filtro por conta |
| Saldo insuficiente | "Saldo insuficiente nesta conta", sem valor |
| Auditoria | Não grava saldo. Os valores contados do ajuste só aparecem com a permissão |

**Limites conhecidos:** quem fecha faturas vê o total da fatura que está conferindo e, com todas as parcelas marcadas, pode recompor o total devido daquele cartão. E quem tenta saídas de valores diferentes pode estimar o saldo de um caixa pela recusa. O risco é aceito, e as tentativas repetidas ficam no registro de aplicação.

### 7.5 Cards

Cada card mostra nome, tipo, banco, agência e conta, plano de contas, valor com o rótulo da natureza (**Saldo atual**, **A receber**, **A pagar**), movimento no período, situação e ações Extrato, Transferir e Editar. Conta do sistema traz cadeado e a etiqueta "Do sistema".

Acima, cinco totais separados: **Disponível**, **Investimentos**, **Direitos transitórios**, **Cartões a receber**, **Cartões a pagar**. Nunca somados [D].

O seletor de período muda entradas, saídas e "Saldo em [data final]". O saldo atual não muda com o período, e os dois rótulos são diferentes [D].

## 8. Cartões a receber

### 8.1 Posição e agenda

A dúvida era entre conta intermediária gravada e posição derivada. Recomendo as duas, com papéis distintos [R]:

- **Conta intermediária** (`card_receivable`), uma por maquineta, criada pelo sistema, no mesmo motor. Movimentos definem o **saldo**.
- **Recebíveis** definem a **agenda**: quando e quanto.
- **Regra de conferência:** saldo da conta = soma dos brutos ainda em aberto, incluindo as partes pendentes. Verificada na gravação e no `finance:check`. Se divergir, há defeito, e não duas verdades.

Conta do sistema não aceita transferência, ajuste, saldo inicial nem exclusão. Cartão não pode ser "recebido" por transferência comum.

### 8.2 Maquinetas

`card_terminals`, da empresa principal: nome, código de identificação, operadora, conta intermediária, conta de liquidação, prazos, controle de taxas, plano de contas e centro de custos das taxas, situação. Conta intermediária e conta de liquidação são campos distintos.

- **Operadora é o fornecedor da taxa:** um só campo, para que um depósito nunca tenha duas contrapartes.
- O **plano de contas** aparece na ficha da maquineta, mas é gravado só na conta intermediária.
- Operadora, planos de contas e centro de custos são **seleções dos cadastros**, nunca texto livre [D].
- **Obrigatórios [D]:** nome, código, conta de destino, prazo do débito, prazo do primeiro repasse e periodicidade dos demais. O plano de contas dos recebíveis segue a exigência de Maquinetas na configuração contábil, ligada por padrão.
- **Maquinetas anteriores** sem esses dados continuam funcionando, aparecem como Cadastro incompleto e são cobradas na próxima edição. Nada é preenchido pelo sistema.

**Troca da conta de destino [D]** é uma ação própria, com motivo e auditoria. Recebíveis pendentes seguem a conta nova. Depósitos já compensados, e a correção deles, ficam na conta original.

**Prazo ("bom para"):** primeiro repasse em dias corridos ou meses; demais mensais ou a cada N dias. Mensal calcula sempre pela primeira data: 29/11, 29/12, 29/01, 28/02. As datas sugeridas podem ser editadas na simulação, em ordem e nunca antes da venda. Não há ajuste por dia útil: no exemplo do Supera, 03/01/2027 é domingo.

**Taxas** em `card_terminal_rates`: modalidade, parcelas de e até, percentual, valor fixo por operação. Quatro taxas: **débito**, **crédito à vista**, **crédito parcelado** e **fixa por operação** [D]. A fixa nunca é multiplicada pelos repasses.

- **Controle ligado exige tudo [D]:** operadora, plano de contas da despesa, centro de custos se Contas a pagar exigir, e cada taxa. Zero é uma taxa válida, e vazio é recusado. Item e forma de pagamento não são pedidos: a taxa é um lançamento sem item, quitado por retenção.
- Mudar a maquineta não altera vendas antigas: cada transação guarda percentuais, prazos, fornecedor e classificação. Venda anterior sem classificação usa a atual da maquineta.
- Inativa não recebe vendas novas e continua compensando até zerar.

### 8.3 Venda no cartão

`card_transactions`: pagamento da quitação, maquineta, modalidade, recibo, quantidade de parcelas, retrato. `card_receivables`: sequência, data prevista, bruto, taxa prevista, `cleared_amount`, `cancelled_amount`. Em aberto = bruto menos compensado menos cancelado. A situação é calculada: A receber, Compensado em parte, Compensado, Cancelado. Um CHECK impede que compensado mais cancelado passem do bruto.

- O vínculo com as parcelas de cobrança vem da quitação: um cartão pode liquidar três parcelas do título, e ainda assim a taxa fixa é uma só.
- Recibo é texto opcional e pode repetir. As imagens mostram valores como "0" e repetidos no uso real.
- Simular mostra data, bruto, taxa e líquido, sem gravar.
- **Antes de salvar, data e valor de cada repasse são editáveis [D].** A soma dos brutos tem de ser exatamente o valor da linha; a tela mostra o que falta ou sobra. Datas em ordem e nunca antes da venda. Mudar um valor recalcula as taxas previstas.
- **Depois de salvar, nada é sobrescrito [D].** "Ajustar agenda" muda data e valor dos repasses em aberto, sem alterar a soma nem gerar movimento, e guarda o anterior, o novo, motivo e autor em `card_receivable_revisions`. Repasse já compensado, no todo ou em parte, não entra. Valor total errado se resolve com Corrigir a baixa.

**Taxa prevista:** percentual sobre o total, arredondado uma vez e distribuído pelo maior resto. Fixa entra uma vez, no primeiro recebível; se não couber, passa ao seguinte.

| Caso | Taxas | Líquidos |
| --- | --- | --- |
| 260 em 5x, 2% | 5 x 1,04 | 5 x 50,96 |
| 260 em 5x, 2% + 0,50 fixa | 1,54 + 4 x 1,04 = 5,70 | 50,46 + 4 x 50,96 |
| 100 em 3x, 3,19% | 1,07 + 1,06 + 1,06 | 32,27 + 32,27 + 32,27 |

### 8.4 Compensação

`card_clearings`: operação, operadora, conta de destino, data, **referência do depósito**, bruto compensado, taxa, devoluções descontadas, depositado. `card_clearing_items`: recebível, bruto compensado, taxa prevista, taxa cobrada, devolução descontada, líquido, e natureza e observação da pendência.

**Um registro para cada depósito real [D].** Gera uma operação e **uma linha no banco**, que abre a composição. Todos os recebíveis de um depósito têm a mesma operadora e a mesma conta de destino.

**Duas operações distintas [D]:**

| | Compensar | Conciliar depósito |
| --- | --- | --- |
| Para quê | O banco mostra o líquido previsto | O banco mostra outro valor |
| Pede | Só a data | Data, valor depositado, taxa cobrada, referência, devoluções descontadas |
| Seleção | Uma ou várias maquinetas | Recebíveis de um depósito |
| Resultado | Sempre integral, com a taxa prevista | Integral, ou parcial com a natureza da diferença |
| Depósitos | Um por maquineta, na conta cadastrada nela | Um |

A conta nunca vem da requisição: o servidor usa a da maquineta, e conta inativa impede a operação. **Corrigir compensação** muda data e taxa de um depósito e pede motivo; outra divergência vai para a conciliação. Recebíveis parciais já gravados são preservados.

**Quatro atos diferentes:** desfazer a compensação anula o depósito; estornar a baixa anula o recebimento; a devolução registra dinheiro que voltou ao cliente e nasce só no título; a devolução descontada é apenas vinculada na conciliação, sem novo movimento de devolução.

Na conciliação:

**O operador informa, o sistema não deduz [D]:**

| Campo | Regra |
| --- | --- |
| Valor depositado | O que caiu no banco. Sugere o líquido previsto |
| Taxa cobrada | O que a operadora informou como taxa. Sugere a prevista. **Não muda quando o depósito muda** |
| Devoluções descontadas | Só as marcadas "A descontar pela operadora" (6.10) |
| **Diferença sem explicação** | Bruto menos os três acima. Calculada |

- **Diferença zero:** compensa por inteiro.
- **Diferença positiva:** só compensa a parte explicada. O resto **continua a receber**, com a natureza escolhida: depósito parcial, retenção temporária, antecipação, contestação, cancelamento ou não identificada. Nenhuma despesa é criada por ela.
- **Diferença negativa:** recusada. O excedente é outra receita, a lançar com sua origem.
- **Taxa diferente da prevista** exige confirmar que consta no demonstrativo da operadora e um motivo.
- **Taxa prevista do que resta** é a prevista menos a já cobrada, nunca negativa, e é recalculada quando há cancelamento. No exemplo abaixo, os 94,00 restantes são sugeridos com taxa zero.
- **Encerrar a pendência:** novo depósito com o que faltava; taxa identificada depois, com depósito zero; ou devolução, se a venda foi cancelada. Contestação e custo de antecipação não têm fluxo próprio ainda e permanecem pendentes até a F17.

**Exemplo da homologação:** bruto 300,00, taxa prevista 6,00, depositado 200,00. Entram 200,00 no banco, 6,00 viram despesa e **94,00 continuam a receber**, pendentes. Antes o sistema lançaria 100,00 de taxa.

**Prova com 260 em 5x, taxa de 2%:**

| Evento | Cartões a receber | Banco | Receita | Despesa | Título a receber | Taxa a pagar |
| --- | --- | --- | --- | --- | --- | --- |
| Venda lançada | 0 | 0 | 260,00 | 0 | 260,00 | 0 |
| Quitada no cartão | +260,00 | 0 | 0 | 0 | -260,00 | 0 |
| Repasse líquido da primeira | -50,96 | +50,96 | 0 | 0 | 0 | 0 |
| Despesa de taxa | 0 | 0 | 0 | 1,04 | 0 | +1,04 |
| Taxa quitada por retenção | -1,04 | 0 | 0 | 0 | 0 | -1,04 |
| **Posição** | **208,00** | **50,96** | **260,00** | **1,04** | **0** | **0** |

Depois das cinco: recebíveis 0, banco 254,80, despesa 5,20, receita 260,00.

- **A taxa** é um `financial_entries` a pagar, `origin = card_fee`, um por depósito, com uma linha por classificação, já quitado na mesma operação. Passa pela mesma classificação e rateio das demais despesas. Aparece em "Todas" e em "Quitadas", nunca em "Em aberto".
- **Vários recebíveis no mesmo depósito:** taxa cobrada, desconto e diferença podem ser informados por recebível. Se o operador só tem o total, "Distribuir" reparte a taxa pelo maior resto, com peso na prevista, ou no bruto se a prevista for zero. A diferença **não** é distribuída: ele indica o recebível.
- Líquido zero é aceito, sem linha no banco. Taxa cobrada em maquineta sem taxas configuradas é recusada no campo até informar operadora e classificação.
- **Momento contábil da taxa:** na compensação, conforme o pedido. Reconhecer na venda é questão C8.
- Fornecedor ou item inativado depois da venda não impede compensar.

**Lote.** O pedido era definir o tratamento. Recomendação [R]:

1. A prévia mostra os depósitos montados pelo operador, com bruto, taxa, líquido, pendência e impedimentos.
2. Confirmar revalida tudo. Um impedimento recusa o lote inteiro, com o motivo de cada recebível. Nada é gravado pela metade.
3. Dado alterado desde a prévia responde 409.
4. Trava no recebível, conferência do valor em aberto e CHECK do total impedem compensar duas vezes, mesmo com dois operadores simultâneos.
5. "Selecionar todos do filtro" é resolvido no servidor, que confere quantidade e soma. Limite inicial de 500, a medir. Acima disso recusa, nunca corta.

**Estornar** desfaz aquele depósito inteiro: recebíveis voltam, o banco devolve, as quitações da taxa e das devoluções descontadas são desfeitas. O lançamento da taxa fica **Cancelado e consultável** (6.7). "Corrigir depósito" estorna e refaz sem o item errado, em uma transação.

**Fora desta entrega:** fluxo próprio de contestação, antecipação e dia útil. A carga de repasses de vendas anteriores ao sistema existiu e foi **retirada a pedido** em 01/01/2027: não há mais tela, rota nem permissão. Cargas já gravadas (`card_opening`) continuam no histórico e podem ser compensadas. Nelas, `card_transactions` aponta para a operação de carga, e não para um pagamento. Um CHECK exige exatamente um dos dois.

### 8.5 Tela

- **Filtros:** maquineta, conta de compensação, número do recibo, situação, com pendência, tipo de data (prevista, compensação ou venda), período com data inicial e final, contraparte.
- **Indicadores do filtro:** total a receber, previsto até hoje, total compensado.
- **Colunas:** prevista para, contraparte, maquineta, recibo e parcela, bruto, taxa, líquido, situação. Em telas largas, também data do recebimento original, data da compensação e conta. A diferença entre previsto e cobrado só aparece quando existe.
- **Ordem:** data do pagamento, da mais recente à mais antiga, com os recebíveis da mesma venda juntos. Situação não muda a posição, e compensar, corrigir ou desfazer preserva página, filtros e ordem. "Previsão mais próxima" é opcional.
- **Ações:** compensar uma ou várias, conciliar depósito, abrir o título com dois cliques, ajustar agenda, ver o recebimento de origem, ver a composição do depósito, corrigir e desfazer a compensação. Compensar fica no alto da tabela, e as outras, no menu Ações. As janelas do recebível e do depósito só informam, também no extrato e na ficha [D]. Não há botão de compensar por linha.

## 9. Cartões a pagar

### 9.1 Como funciona

| Fato | Fornecedor | Cartão, a pagar | Banco | Despesa |
| --- | --- | --- | --- | --- |
| Compra de 900,00 lançada | 900,00 a pagar | 0 | 0 | 900,00 |
| Paga no cartão em 3x | quitado | 900,00 | 0 | 0 |
| Fatura de 300,00 fechada | | 900,00 | 0 | 0 |
| Fatura paga | | 600,00 | -300,00 | 0 |
| **Depois das três** | **quitado** | **0** | **-900,00** | **900,00** |

- **Maquineta** é dinheiro que a operadora nos deve. **Cartão corporativo** é dinheiro que devemos ao emissor. Cadastros, telas e contas separados [D].
- **Conta do cartão:** uma por cartão, natureza `card_payable`, criada pelo sistema. Não aceita transferência, ajuste, saldo inicial nem exclusão. Só recebe compras, créditos, pagamentos de fatura, reembolsos do emissor e estornos [D].
- **Conferência:** total devido = parcelas a faturar + saldo das faturas, com os créditos abatidos. Verificada na gravação e no `finance:check`.
- A despesa ou o ativo vem da classificação do item, nunca do uso do cartão [D].

### 9.2 Cadastro

`corporate_cards`: descrição, quatro últimos dígitos, bandeira, emissor, dia de fechamento, dia de vencimento, conta padrão de pagamento, plano de contas, descrição padrão da fatura, situação.

- **Emissor** é fornecedor da empresa principal. **Bandeira** vem de `card_brands`, cadastro livre por tenant com sugestões. **Operadora** existe só na maquineta. Não há cadastro de "instituição operadora": seria um segundo cadastro de fornecedor [R].
- O plano de contas aparece na ficha e é gravado só na conta do cartão, como na maquineta.
- Número completo, código de segurança e senha nunca são pedidos. Mais de quatro dígitos é recusado.
- Inativo não recebe compras e continua faturando e pagando até zerar.
- Sem titular nem estabelecimento [D].

### 9.3 Compra e parcelas

`corporate_card_purchases`: linha da baixa que a originou, cartão, recibo, quantidade, dias de fechamento e vencimento da época. `corporate_card_charges`: compra, sequência, valor, descrição, fechamento e vencimento previstos, `cancelled_amount`, e sentido (cobrança ou crédito).

**Ciclo sugerido:**

1. Fechamento: o primeiro dia de fechamento **depois** da data da compra. Compra **no dia** do fechamento vai para a fatura seguinte [R, P29].
2. Vencimento: no mesmo mês, se o dia de vencimento for maior que o de fechamento; senão, no mês seguinte.
3. Se o ciclo da compra já tem fatura fechada, a sugestão passa para o ciclo seguinte. O fechamento e o vencimento gravados na parcela valem na hora de fechar, mesmo que os dias do cartão tenham mudado.
4. Em mês curto vale o último dia. Se fechamento e vencimento caírem no mesmo dia, a tela pede confirmação. Cada mês é calculado a partir do dia configurado, e não do mês anterior: 31/01, 28/02, 31/03.
5. Centavos que sobram vão às primeiras parcelas [P8]: 100,00 em 3x = 33,34 + 33,33 + 33,33.

- O operador pode mudar o fechamento da primeira fatura, e cada valor, fechamento e vencimento, **antes de salvar**. A soma deve ser exata, e as datas, em ordem.
- Depois de salvar, **Ajustar agenda** muda parcelas ainda não faturadas, com motivo e versão anterior guardada, como na 8.3.
- A data da compra é a data da baixa. Nunca muda por causa da fatura.
- Uma baixa pode misturar Pix, dinheiro e um ou mais cartões, uma linha para cada.
- **Mudar os dias do cartão** só vale para compras novas. Compras e faturas guardam as próprias datas [D].

### 9.4 Situações

Três naturezas, nenhuma deduzida da outra [D]. Todas calculadas, sem campo de status.

| Natureza | Situações |
| --- | --- |
| **Compra**, perante o fornecedor | As da 6.7. Fica Quitada já na baixa |
| **Parcela do cartão** | Prevista: fechamento futuro. A faturar: fechamento já chegou. Faturada: em fatura fechada. Paga: a fatura inteira foi paga. Cancelada |
| **Fatura** | Fechada, Parcialmente paga, Paga. Indicador Vencida: há saldo e o vencimento passou. Fechamento desfeito: só no histórico |

Com fatura parcialmente paga, as parcelas continuam **Faturadas**. O sistema não escolhe qual delas foi paga.

### 9.5 Fatura

`corporate_card_bills`: cartão, **mês de referência**, fechamento efetivo, vencimento, descrição, total, responsável, e data, autor e motivo do desfazimento. `corporate_card_bill_charges`: fatura, parcela, valor, liberada em.

**Fechar fatura:**

1. Escolher cartão e ciclo. A tela traz as parcelas com fechamento previsto até aquela data, inclusive as que ficaram de ciclos anteriores.
2. Conferir com a fatura real: desmarcar o que não veio, e marcar parcela de ciclo futuro que o emissor antecipou. O que fica fora continua a faturar.
3. Informar fechamento efetivo, vencimento e, se quiser, o total impresso. Diferença é mostrada e **não bloqueia nem vira lançamento** [R].
4. Confirmar.

- **Não movimenta dinheiro, não quita e não cria despesa** nem item "Cartão de crédito" [D].
- Índice único parcial impede uma parcela em duas faturas vigentes, mesmo com dois operadores.
- Créditos entram com sinal negativo. Se superarem as compras, o crédito é **dividido** em duas linhas da mesma origem: uma zera esta fatura, a outra fica a faturar. Crédito de 300 com compras de 200: fatura zero, já Paga, e 100 para a próxima.
- Uma fatura vigente por cartão e **data de fechamento**. O mês de referência é só um rótulo: sugere o do vencimento, pode ser editado e pode repetir, por exemplo quando o emissor muda o dia do cartão [R, P30]. Não se confunde com a competência da despesa.
- **Antes de fechar**, o ciclo é só um agrupamento calculado, sem registro.

**Encargos reais** (anuidade, juros, multa, IOF, tarifas) são despesas novas do emissor, com classificação própria, pagas com o próprio cartão em 1x. **Lançar encargo** abre a ficha comum já preenchida. Assim entram na fatura sem regra especial.

### 9.6 Pagamento da fatura

**Registrar pagamento da fatura:** fatura, conta de origem (sugere a padrão), valor, data efetiva, referência, observação. Operação `card_bill_payment` com dois movimentos de soma zero: banco -X, cartão +X. `corporate_card_bill_payments` liga a operação à fatura.

- Parcial e sucessivo, de contas diferentes.
- **Uma saída bancária pode liquidar várias faturas [D]**, do mesmo emissor ou não. O operador marca as faturas e informa quanto vai para cada uma. É uma operação, **um movimento no banco** com o total e um movimento por cartão. `corporate_card_bill_payments` guarda uma linha por fatura, e a soma tem de ser o valor da saída. No extrato, a linha se expande e mostra a composição. Estornar desfaz a saída inteira e todas as faturas dela.
- **Acima do saldo é recusado [R, P31].** Nunca vira despesa nem crédito automático.
- Só fatura fechada recebe pagamento. Data não pode ser futura nem anterior ao fechamento [R].
- O sistema registra pagamentos já feitos. Não envia nada ao banco [D].
- **Saldo não pago** continua na mesma fatura, vencida, mesmo que o emissor o leve para a seguinte. O pagamento único do banco é apropriado entre as faturas, como acima [P32]. Parcelamento da fatura pelo emissor fica para plano próprio.

### 9.7 Desfazer, estornar e cancelar

| Situação | Ação | Efeito | Bloqueio |
| --- | --- | --- | --- |
| Fatura fechada errada | **Desfazer fechamento**, com motivo | Libera as parcelas. A fatura fica no histórico. Nenhum movimento | Há pagamento vigente: estornar antes |
| Pagamento registrado errado | **Estornar pagamento**, com motivo | Banco e cartão voltam, e a situação é recalculada | Regras da 4.6 |
| Compra baixada no cartão por engano | **Estornar baixa** | Dívida com o fornecedor volta, parcelas canceladas | Alguma parcela em fatura vigente, ou já cancelada ou creditada em parte |
| Compra cancelada de verdade, parcela não faturada | **Registrar devolução**, "Cancelar parcelas não faturadas" | Reduz as parcelas escolhidas e o total devido, na data real | Até o valor ainda não faturado e o limite do cartão da linha abaixo |
| Crédito dado depois de faturar | **Registrar devolução**, "Crédito no cartão" | Cria crédito para a próxima fatura e reduz o total devido. A fatura fechada não muda | Até o que foi pago **naquele cartão**, menos cancelamentos e créditos já dados |

- **Ordem para corrigir tudo:** estornar pagamentos, desfazer o fechamento, estornar a baixa.
- As duas devoluções usam a pergunta da 6.10: a compra foi cancelada ou reduzida, ou continuamos devendo.
- Estornar uma devolução é recusado se o crédito, **ou a parcela que ela reduziu**, já está em fatura vigente, ou se o crédito já foi reembolsado.
- **Reembolso do emissor:** quando o crédito é depositado em conta, e não abatido em fatura, a operação `card_credit_refund` lança banco +X e cartão -X, sem receita, e encerra o crédito. Sem isso, um cartão encerrado nunca zeraria.
- Crédito do emissor sem compra de origem, como estorno de anuidade, é devolução da despesa do encargo.

### 9.8 Telas

**Cartões a pagar**, com duas visões:

- **Parcelas.** Filtros: cartão, recibo, fornecedor, situação, tipo de data (compra, fechamento, vencimento) e período, fatura, mês de referência. Colunas: cartão, fornecedor, recibo, data da compra, parcela, fechamento previsto e efetivo, vencimento, fatura, valor, situação, acesso à despesa.
- **Faturas.** Ciclos abertos e faturas fechadas, com previsto, faturado, pago e em aberto. Ações: fechar, conferir, pagar, estornar pagamento, desfazer.

Acima, por cartão: faturado em aberto, a faturar, próximos meses e total devido. O card em Contas financeiras mostra **A pagar**, em valor positivo. **Todos os totais por cartão seguem a 7.4**, porque somados revelam o total devido. Sem a permissão, aparecem só as linhas de parcelas e faturas.

**Extrato do cartão:** compras, créditos, pagamentos, estornos, obrigação anterior e final. A compra parcelada entra inteira na data da compra. O pagamento aparece nos dois extratos, com o mesmo número de operação.

### 9.9 Sem contar duas vezes

| Visão | De onde vem |
| --- | --- |
| DRE | Itens da despesa original e dos encargos. Nunca da fatura nem do pagamento |
| Caixa realizado | Saída do banco no pagamento da fatura |
| Caixa previsto | Saldo de cada fatura fechada, no vencimento, mais as parcelas **ainda não faturadas**, no vencimento previsto. Uma parcela está em um grupo ou no outro |
| Contas a pagar com "Incluir faturas de cartão" | Faturas e ciclos como linhas do tipo Fatura, com total próprio. Não entram nos totais das despesas |

### 9.10 Implantação

Compras feitas antes do sistema entram por carga (`card_opening`), que cria parcelas e dívida sem despesa nova, como na 8.4.

## 10. Ficha única e telas

Protótipo navegável, com dados fictícios: <https://claude.ai/artifact/NhLV4uTFGwK3AVDVUxE9NR>.

### 10.1 Ficha

- Abre com **uma linha de item na própria página** e **uma parcela que acompanha o líquido** até o operador alterá-la.
- Operação simples: contraparte, item, valor, competência já sugerida e vencimento. Não há campo de empresa nem de estabelecimento [D]. Documento, complemento, vendedor e observações ficam em "Mais opções". Em despesas, **Outros valores** é uma seção recolhida (6.11). Plano e centros aparecem como resumo herdado e abrem sozinhos quando há erro ou exigência.
- Segundo item ou segunda parcela transforma a linha em tabela, sem trocar de tela.

### 10.2 Seção de quitação

Caixa **"Registrar recebimento agora"** (ou pagamento), no mesmo padrão da seção Receita e Despesa de Itens. Desligada, mostra só a legenda.

| Campo | Comportamento |
| --- | --- |
| Data de recebimento ou pagamento | Hoje |
| Parcelas desta baixa | Saldo da parcela e **Baixar agora**. Serve à baixa parcial e à total |
| Total a receber ou pagar | Calculado |
| Desconto, juros e multa | Recolhidos, exigem parâmetro se maiores que zero |
| Recebimentos | Linhas que se adicionam, editam e removem: forma, conta ou maquineta, valor, referência. Primeira linha já com o total e a forma de cobrança prevista. Botão **Adicionar recebimento** |
| Total recebido e saldo restante | Ao vivo |
| Observações da quitação | Opcional |

- Trocar a forma efetiva não altera a prevista.
- Desligar a caixa **não apaga** o digitado, apenas não envia. Em Itens hoje apaga; lá nada muda.
- O botão continua **Salvar**, como manda a convenção. O total recebido e o saldo restante aparecem na própria seção, antes do botão.
- Resposta perdida: a tela oferece reenviar o mesmo pedido, sem risco de duplicar.

### 10.3 Movimentações entre contas

> Refeita em 01/01/2027, por determinação do responsável (T108 do 006). Saldo inicial e ajuste por contagem deixaram de existir como operações próprias.

O botão **Transferir** abre a aba **Cadastro**, sem janela. O primeiro campo é o **Tipo de lançamento [D]**:

| Tipo | Campos, todos obrigatórios |
| --- | --- |
| Transferência entre contas | Conta de origem, conta de destino, data, número do documento, descrição, valor |
| Lançamento para saldo | Conta, data, número do documento, descrição, tipo de movimentação (crédito ou débito), valor |

Sem Histórico nos dois.

- **Transferência:** uma operação, duas pontas, tudo ou nada. Uma linha na listagem, e uma em cada extrato. Origem diferente do destino. Contas ativas da empresa principal.
- **Lançamento para saldo:** uma conta só. Saldo inicial é um crédito na conta nova. Sangria ou retirada é um débito. Não há limite de um por conta nem data-base. Exige também a permissão de ver saldo.
- Nenhum dos dois é receita nem despesa. O lançamento para saldo fica fora do resultado até o contador definir a contrapartida [C9].
- Conta que não aceita saldo negativo recusa o débito que a deixaria negativa em qualquer dia.
- **Corrigir** e **Estornar** ficam na coluna Ações. Corrigir usa a mesma aba Cadastro e grava estorno e registro novo juntos. A janela de detalhes só informa, também no extrato.
- **Registros antigos** de saldo inicial e ajuste por contagem continuam no histórico, com o nome Lançamento para saldo, e seguem as regras em que nasceram: conta com saldo inicial antigo só aceita movimento depois dele, e registro anterior a uma contagem pede confirmação. Corrigir um deles gera um lançamento para saldo comum.
- **Colunas da listagem:** data, tipo, origem, destino, documento, descrição, valor, situação, ações.

**Filtros:** texto, documento, datas, conta, tipo, incluir contas inativas.

### 10.4 Menu

```text
Financeiro: Contas a receber · Contas a pagar · Contas financeiras · Movimentações entre contas · Cartões a receber · Cartões a pagar · Extrato
Cadastros financeiros: Formas de pagamento · Bancos · Tipos de conta · Maquinetas · Cartões da empresa · Bandeiras
Configurações: Contábil · Financeiro (parâmetros) · Recibos e documentos
```

O operador diário usa só o primeiro grupo. Cada item aparece por permissão, e grupo vazio some. O auxiliar atual só reconhece `list` ou `create`; passará a aceitar uma lista de permissões por item.

### 10.5 Listagem e ficha: campos das referências

| Campo ou ação vista nas imagens | Decisão |
| --- | --- |
| Emissão, data da última baixa, acréscimos, descontos e total quitado | Colunas opcionais na F10. Visíveis por padrão: vencimento, competência, contraparte, número e descrição da parcela, documento, forma prevista, valor, saldo e situação |
| Botão para criar contraparte na ficha | Adotar na F9, só para quem tem a permissão de cadastro |
| Aviso de contraparte inadimplente | Adotar na F10 como etiqueta, para quem lista contas a receber |
| Impressão de Cartões a receber | Evolução, com o mesmo gerador do extrato |

**Filtros das duas listagens:** texto (documento ou contraparte), situação com Vencidas e Quitadas, tipo de data (vencimento, emissão, pagamento) e período, competência, forma prevista, plano de contas, centro de custos. Em contas a pagar, também "Incluir faturas de cartão". **Conta financeira prevista** não é adotada: a conta é escolhida na baixa [R, P33].

**Totais do filtro inteiro:** previsto, em aberto, pago, acréscimos, descontos e geral. Geral = previsto + acréscimos - descontos financeiros. Pago = o que saiu pelas formas, menos devoluções em que a dívida continua. Abatimento de saldo (6.10) entra em descontos, com detalhe próprio. Assim, geral = pago + em aberto.

**Data do pagamento** mostra a última baixa e, quando há mais de uma, a quantidade. **Contas utilizadas** lista as contas ou cartões. Os detalhes ficam na ficha (6.9). Sispag e outras integrações das imagens não são simuladas [D].

### 10.6 Padrão visual

- Datas em dia/mês/ano e competência em mês/ano, com `DatePicker` e um seletor de mês. Nunca o campo nativo do navegador, que segue o idioma da máquina [D].
- Textos de apoio e mensagens de erro em 12 px, como já é hoje. Uma frase por campo, no máximo [D].
- Só componentes, cores e tipografia do Prospera. As referências servem para comportamento, não para aparência [D].
- Rótulos: **Plano de contas** e **Centro de custos**. O produto hoje usa "Centro de custo" em algumas telas; a padronização entra na F1.

### 10.7 Componentes além da seção 9.3 do 004

| Componente | Situação | Uso |
| --- | --- | --- |
| `RecordCard` e grade | Novo, sobre `CardBox` | Contas financeiras |
| `ExpandableRow` em `FormTable` | Extensão | Histórico de baixas, composição do depósito |
| `MonthPicker` | Novo, sobre `DatePicker` | Competência |
| `MaskedAmount` | Novo | Saldo sem permissão |
| `ToggleSection` | Extraído de `ItemFinancialFields` | Quitação, taxas |
| `PeriodFilter` | Novo, sobre `DatePicker` | Contas, cartões, extrato |
| `MainTable.groupBy` | Extensão | Fechamento diário |
| `MainTable.selection` | Extensão | Lote: linha, página, filtro |
| `PdfTable` e `ReportHeader` | Extraídos de `FinancialRegistryPdf` | Extrato e relatórios futuros |
| Editor de recebimentos | Novo, um só | Ficha e ação Receber ou Pagar |

## 11. Extrato

- **Filtros [D]:** conta, data inicial, data final, exibir estornos, só movimentações entre contas.
- **Indicadores:** saldo anterior, créditos, débitos, saldo final. Bloqueado e disponível não aparecem, porque não há regra que os produza.
- **Linhas** agrupadas por dia: tipo, descrição, contraparte, documento, valor, saldo acumulado e acesso à origem. A linha do dia traz a quantidade de movimentos visíveis e ocultos, os créditos, os débitos e o saldo do dia, e abre ou recolhe as movimentações.
- **Ordem:** data e sequência de registro. Lançamento com data passada mostra "registrado em".
- **Uma quitação com várias parcelas na mesma conta é uma linha**, como no banco. Um depósito de cartão também, com expansão para os recebíveis.
- **Dia dividido entre páginas** aparece como continuação, sempre com os totais do dia inteiro.

**Só movimentações entre contas** inclui os estornos de transferências.

**Filtro nunca falseia saldo [D].** O saldo acumulado é calculado sobre todos os movimentos e só depois as linhas são ocultadas. Com filtro ativo a tela mostra três coisas distintas: saldo real da conta, total das linhas visíveis e aviso de linhas ocultas. Ocultar estornos esconde só pares completos dentro do período.

**Nomenclatura por natureza:** banco e caixa usam créditos, débitos e saldo; cartões a receber usam vendido, compensado e a receber; cartão corporativo usa compras, pagamentos e a pagar.

**Sem a permissão de saldo, o extrato não abre** (7.4).

**PDF e CSV [D]:** o CSV traz uma linha por movimentação, com os filtros da tela e o mesmo limite. O PDF traz os mesmos filtros, totais e avisos da tela, inclusive **quantas linhas estão ocultas, o total das visíveis e a frase de que o saldo é o real da conta**. Usa a mesma consulta da tela, o gerador que já existe em `app/Support/Pdf` e traz empresa, conta, período, filtros, saldos, agrupamento diário e data de emissão. Respeita filtros e permissões. Limite de 5.000 linhas, que em PDF podem passar de 280 páginas em pé e 370 deitadas quando há muita composição. Acima disso recusa e pede período menor, sem cortar. A exportação é registrada na auditoria.

**Formatos do PDF [D]:** o botão abre o menu com **Retrato** (data em cada linha, um só valor com C ou D) e **Paisagem** (agrupado por dia, com créditos e débitos em colunas). Os dois abrem com o saldo anterior e fecham com dois quadros: a movimentação do período por forma de pagamento ou operação, cuja soma fecha com créditos e débitos reais, e os saldos. A composição do depósito e da fatura sai recuada, dentro do histórico e sem saldo, só para quem pode ver recebíveis ou faturas. Na conta de cartão a receber ela mostra o bruto, que é o que sai da conta. No cartão da empresa, só as faturas dele.

### 11.1 Recibos e demonstrativos

Emitidos pelo menu Ações, para um ou vários títulos, em um só PDF na ordem da seleção. Exigem a permissão de ver o lançamento e deixam registro na auditoria. O documento da contraparte segue a máscara da tela (seção 14).

| Documento | O que declara | Folha |
| --- | --- | --- |
| **Recibo** (contas a receber) | Só o dinheiro das baixas em vigor nas parcelas marcadas, com principal, acréscimo, desconto, datas, formas e valor por extenso | A4 em pé, um título por página |
| **Comprovante de pagamento** (contas a pagar) | O mesmo, com texto próprio: é a empresa registrando o que pagou, e não um recibo do fornecedor | Igual |
| **Demonstrativo, uma via** | O título inteiro, mesmo em aberto: partes, itens, parcelas quando há mais de uma, acréscimos, descontos, valor total e, conforme o caso, recebido, renegociado, devolvido, a devolver, cancelado e saldo. Recebido é tudo o que entrou, antes da devolução. Data da quitação em branco enquanto não houver. Diz que a quitação se dá por comprovante de pagamento | A4 em pé, um título por página, totais e assinatura no fim da folha |
| **Demonstrativo, duas vias** | O mesmo, com 1ª e 2ª via | Na mesma folha, uma em cada metade, com linha de corte. Sem espaço, cada via ganha as próprias páginas, sem reduzir a letra |

- Parcela sem recebimento em vigor não tem recibo. Baixa estornada, abatimento e renegociação não são dinheiro recebido. Desconto aparece à parte. Devolução vigente é informada.
- Quando a baixa cobriu outra parcela, entra só a parte das marcadas, dividida entre as formas pelo maior resto.
- A numeração de página recomeça em cada título, e a continuação repete o número dele.

**Configurações > Recibos e documentos [D].** `document_settings`, uma linha por conta; campo nulo usa o padrão. Permissões `account.document-settings.view` e `update`.

- **Cabeçalho de todos os PDFs**, centralizado em `ReportHeader` e `ReportIdentityQuery`: logo e até cinco linhas. Padrão: logo do Prospera e dados da empresa principal. Vale também para relatórios, extrato, plano de contas e centros de custos.
- **Logo:** PNG ou JPG de até 2 MB, redesenhado em PNG sobre branco, em disco privado.
- **Texto do recibo:** padrão copiado da referência, com campos entre chaves. Nome da contraparte e valor são obrigatórios, campo inexistente é recusado, e o padrão pode ser restaurado.

## 12. Relatórios: contrato revisto

Substitui a seção 10 do 004. Continua a regra de nunca somar após juntar itens com parcelas.

| Conceito | Fonte única | Data |
| --- | --- | --- |
| Receita, despesa e desconto comercial | Itens `regular` do lançamento e seus rateios | Competência |
| Saldo renegociado | Bruto de itens `carried`. **Não é receita nem despesa**: já foi reconhecido no título de origem [C17] | Não entra no resultado |
| Ajustes da renegociação | Desconto e linhas `correction`, `interest` e `fine` dos itens `carried` | Competência do título novo |
| Devolução | Itens de lançamentos `refund`, sempre com sinal oposto ao do original, qualquer que seja a classificação do plano. Receita de 500 com devolução de 100 resulta em 400, nunca 600 | Competência da devolução |
| Devolução com obrigação mantida | `financial_settlements` com `purpose = refund`. Reduz quitação e caixa, nunca a receita | Data da devolução |
| Vencimento e inadimplência | Saldo da parcela | Vencimento vigente |
| Quitação do título | `financial_settlement_installments` | Quitação |
| Juros, multa e desconto financeiro | `financial_settlement_apportionments` | Quitação |
| Recebível de cartão | `card_receivables` em aberto, com as partes pendentes identificadas | Data prevista |
| Obrigação com o emissor | Faturas com saldo e parcelas ainda não faturadas (9.9) | Vencimento |
| Frete, outros custos e outras despesas | `financial_entry_item_charges`. Partes do líquido do item, nunca somadas a ele | Competência |
| Pagamento de fatura | `corporate_card_bill_payments`. Nunca é despesa | Data efetiva |
| Entrada e saída efetivas | Movimentos em contas `cash` e `institution`, menos transferências, saldo inicial e ajustes, que têm linha própria | Data efetiva |
| Transferência | Operações `transfer` | Data efetiva |
| Compensação | `card_clearings` | Data do depósito |
| Taxa de cartão | Itens de lançamentos `card_fee` | Competência do depósito |
| Estorno | Entra **na mesma linha da operação original**, com sinal oposto. Estornar transferência, saldo inicial ou ajuste não vira entrada nem saída | Data original |
| **Previsão de caixa** | Saldo das parcelas + líquido previsto dos recebíveis - faturas com saldo - parcelas não faturadas | Cada vencimento |

- **Somar quitações não mede caixa:** a venda de 260 no cartão daria 260 recebidos sem dinheiro.
- **Disponível, recebíveis e obrigações** são três números, nunca um.
- **Resultado em regime de caixa por plano e centro:** na venda com cartão, reconhecer na quitação ou no repasse? [C10]
- O desconto comercial e o financeiro já nascem em fontes separadas.

**Prova da renegociação:** original de 600,00 com 200,00 recebidos; novo título de 460,00. Resultado: 600,00 na competência original e 20,00 - 10,00 + 50,00 = 60,00 na competência nova, total de 660,00. Caixa: 200,00 + 460,00 = 660,00. Previsão: só os 460,00. O título gerado e estornado, cancelado, sai de todas as linhas.

**Prova com 1.900,00 em 5 x 380,00**, primeira parcela recebida com 200,00 em dinheiro e 180,00 no cartão em 2x sem taxa: receita 1.900,00; título com saldo de 1.520,00; caixa 200,00; cartões a receber 180,00; previsão 1.520,00 + 180,00. Compensar move 180,00 para o banco, e a receita continua 1.900,00.

## 13. Fluxos operacionais

1. **Receber na hora:** ficha, caixa de recebimento, forma e conta, salvar.
2. **Receber depois:** Contas a receber, Receber na linha, mesma seção. Com ficha aberta, mesma ação.
3. **Entrada mais parcelas:** ficha, gerar parcelas, marcar recebimento, escolher a primeira.
4. **Cartão:** venda, recebíveis, compensação, banco.
5. **Receber aos poucos:** uma baixa por data, até o saldo zerar.
6. **Adiar uma parcela:** editar o vencimento no lápis. **Refazer a dívida:** marcar as parcelas, Ações, Renegociar.
7. **Devolver:** Registrar devolução, dizer se a venda acabou ou se a dívida continua, escolher conta e forma.
8. **Dia do caixa:** contas financeiras, extrato do caixa, contagem, ajuste se autorizado, transferência ao banco.
9. **Corrigir:** estornar com motivo, registrar de novo. Com cartão compensado, estornar antes a compensação.
10. **Cartão da empresa:** despesa, baixa no cartão, conferir e fechar a fatura, registrar o pagamento.

## 14. Segurança, permissões e auditoria

Todas as permissões têm alvo `tenant` (2.2). Uma unidade ou empresa nunca é o nó da autorização nesta versão.

| Permissões | Observação |
| --- | --- |
| `account.receivables` e `account.payables`: `list`, `view`, `create`, `update`, `cancel`, `classify` | Como no 004 |
| `account.receivables` e `account.payables`: **`settle`** | Registrar baixa. Não vem com `create` |
| `account.receivables` e `account.payables`: **`adjust-charges`** | Informar desconto financeiro, juros ou multa na baixa [D]. Sem ela, os campos não aparecem e o servidor recusa valor maior que zero |
| `account.receivables` e `account.payables`: **`reverse`** | Estornar baixa |
| `account.receivables` e `account.payables`: **`refund`** | Registrar devolução do que foi recebido ou pago. Dispensa `create` no lado oposto: é consequência autorizada |
| `account.receivables` e `account.payables`: **`reschedule`** | Renegociar o título e estornar a renegociação |
| `account.payment-methods`, `account.financial-account-types`, `account.banks`: `list`, `create`, `update`, `activate`, `deactivate`, `delete` | |
| `account.financial-settings`: `view`, `update` | Parâmetros |
| `account.document-settings`: `view`, `update` | Cabeçalho dos PDFs e texto do recibo (11.1) |
| `account.financial-accounts`: `list`, `create`, `update`, `activate`, `deactivate`, `delete` | Excluir só sem movimento |
| `account.financial-periods`: `view`, `close`, `reopen` | Bloqueio financeiro por data (4.7) |
| **`account.financial-balances.view`** | Ver saldo. Independe de usar a conta (7.4) |
| `account.financial-statements`: `view`, `export` | Exigem também ver saldo |
| `account.financial-transfers`: `list`, `export`, `create`, `reverse` | Sem exigir saldo |
| `account.balance-adjustments`: `create`, `reverse` | Lançamento para saldo. Exigem também ver saldo |
| `account.card-terminals`: `list`, `view`, `create`, `update`, `activate`, `deactivate` | |
| `account.card-receivables`: `list`, `view`, `reschedule`, `clear`, `reverse` | `reschedule` é Ajustar agenda |
| `account.corporate-cards`, `account.card-brands`: `list`, `create`, `update`, `activate`, `deactivate` | |
| `account.card-bills`: `list`, `view`, `reschedule`, **`close`**, **`reopen`**, **`pay`**, **`reverse`**, **`refund-credit`**, `import` | Fechar, desfazer, pagar, estornar e registrar reembolso do emissor são separadas. `reverse` estorna pagamento e reembolso |
| `account.companies.promote` | Trocar a empresa principal (2.2) |
| `platform.banks`: `list`, `sync` | Plataforma |

- **Separação [D]:** quem só cadastra não recebe baixa, estorno, devolução, renegociação, compensação, transferência nem ajuste.
- **Contrapartes [D]:** quem lança pesquisa por nome ou documento e vê só nome e documento, de relações ativas, em páginas de 30. O documento aparece mascarado para quem não pode consultar o cadastro (decisão T71 do 006). Não dá acesso à ficha nem a telefone, e-mail ou endereço. Limite de requisições por minuto evita cópia do cadastro.
- Ao baixar, os seletores de conta e de maquineta trazem só nome, prazo e taxa prevista.
- **Atenção:** a sincronização dá toda permissão nova ao Administrador em todos os tenants. Para ele o controle é auditoria e justificativa. Aprovação por duas pessoas é P20.
- Cargos sugeridos, sem imposição: Lançador, Caixa, Tesouraria, Consulta. Só Tesouraria nasce com saldo.
- As permissões precisam ter `Gate::authorize` literal. Com alvo `tenant`, o menu já as recebe por `slugsFor`.

**Isolamento:** FK composta com tenant e empresa, consulta com escopo e 404 para ID alheio, em cada referência. A empresa vem da marca `is_primary`, lida no servidor.

**Proteção de referências:** forma, conta financeira, tipo, banco, maquineta, cartão da empresa, bandeira, plano de contas, centro de custos, fornecedor e item em uso não podem ser excluídos nem mudar o que altere o passado. Entram no contrato de uso da F1, com FK restritiva.

**Auditoria:** um evento por operação e um por lançamento afetado, com o mesmo `operation_id`, totais e contagens. Estorno, devolução, renegociação e ajuste levam motivo. Movimentos, recebíveis e reagendamentos são linhas imutáveis, e a própria linha é o histórico. Nenhum evento grava saldo.

## 15. Etapas

Substitui a seção 12 do 004. A ordem efetivamente executada e a correspondência com estas etapas ficam no [acompanhamento](006-acompanhamento-financeiro.md).

| Etapa | Conteúdo | Era | Depende de |
| --- | --- | --- | --- |
| **F0. Decisões** | **Encerrada em 01/01/2027.** Seção 18, `contexto-organizacional.md` e plano 001 ajustados | E0 | |
| **F1. Fundações** | **Empresa principal do tenant**, uso de classificações e unidades, finalidade técnica no modelo de plano de contas, aceitar Custo, `Money` e rateio compartilhado, unidades em contas novas, rótulo Centro de custos | E1 | F0 |
| **F2. Componentes** | Extensões da 9.3 do 004 e da 10.7 | E4 | F0 |
| **F3. Cadastros** | Formas de pagamento, bancos com carga oficial, tipos de conta | E2 | F0 |
| **F4. Parâmetros** | Treze chaves, rateio herdado ou próprio | E3 | F1 |
| **F5. Contas financeiras** | Cadastro, **Fundo Fixo**, plano de contas, **permissão de saldo**, troca da empresa principal | | F1, F3 |
| **F6. Motor** | Envios, operações, movimentos, travas, saldo inicial, ajuste com saldos guardados, transferência, estorno, **bloqueio financeiro por data**, `finance:check`. Medição de saldo | | F5 |
| **F7. Lançamento** | Tabelas, **competência**, rateio, parcelas, forma de cobrança prevista, situações, simulação | E5 | F1, F3, F4, F6 |
| **F7A. Outros valores** | Frete, custos, despesas e desconto geral, despesa da transportadora | | F7 |
| **F8. Baixas** | Forma direta, **mista, parcial e sucessiva**, encargos, apropriação, **histórico detalhado**, estorno com motivo | | F6, F7 |
| **F9. Ficha única** | Cadastro, edição, Outros valores, seção de baixa e histórico expansível | E6 | F2, F7A, F8 |
| **F10. Listagem** | Parcelas, competência, situações, indicadores, canceladas, totais, receber e pagar | E7 | F9 |
| **F10A. Renegociação do título** | Vencimento editável com histórico; novo título a partir do saldo, ajustes, novos itens, estorno, cadeia | | F10 |
| **F10B. Devolução** | Dois efeitos, por caixa ou banco, integral e parcial, configuração | | F4, F10A |
| **F11. Contas e extrato** | Cards, movimentações, lançamento para saldo, extrato, PDF com contexto dos filtros | | F2, F6. Homologação com baixas após a F9 |
| **F12. Maquinetas e venda no cartão** | Cadastro, quatro taxas, agenda editável, Ajustar agenda | | F8, F9 |
| **F13. Compensação** | Depósitos montados pelo operador, pendências, lote, taxas, estorno por depósito, **devolução em cartão**, carga inicial | | F10B, F11, F12 |
| **F16A. Cartões da empresa** | Bandeiras, cadastro, conta do cartão, compra parcelada, agenda, créditos | | F9, F10B, F11 |
| **F16B. Faturas** | Fechamento, desfazimento, pagamento, estorno, visão consolidada, carga inicial | | F16A |
| **F14. Anexos** | Arquivos privados | E8 | F9 |
| **F15. Homologação** | Roteiro integrado e medições | E9 | F7A, F10A, F10B, F11, F13, F16B |
| **F17. Permuta, crédito, cheques, contestação e antecipação** | Um plano próprio para cada um | | F15 |
| **F18. Multiempresa** | Plano próprio, a partir da 2.2 | | F15 |

- **Cartões a pagar deixam de vir depois da homologação.** F16A e F16B correm ao lado de F12 e F13, porque usam o mesmo motor e tabelas diferentes. Os números antigos foram mantidos.
- **Em paralelo:** F1, F2 e F3. Depois F4 com F5. Depois da F6, F11 corre ao lado de F7 a F10. A F10B vem depois da F10A, porque as duas mexem nas mesmas situações.
- **Contratos antes das telas:** F6 entrega o contrato de operação, F7 o do lançamento e F8 o da quitação. A F9 só consome.
- **Chave de configuração** mantém rotas e menus desligados. Há três pontos seguros para ligar: após a F11 com F10A e F10B prontas (dinheiro, Pix, banco), após a F13 (cartões a receber) e após a F16B (cartões a pagar).
- Renegociação que junta vários títulos, cobrança na fatura, conciliação, boleto e relatórios continuam em planos próprios.

### Migração e rollback

Valem as regras do 004, mais:

- Só migrations aditivas. Não há título nem movimento antigo a converter.
- `payment_methods` já nasce com os dois comportamentos. Nada a migrar, pois `settlement_effect` nunca existiu no banco.
- Os gatilhos de imutabilidade saem junto com a tabela vazia. Com movimento gravado, `down()` recusa.
- `companies.is_primary` é aditiva e preenchida na própria migration, com a regra da 2.2. Reverter remove só a coluna, enquanto não houver registro financeiro.
- O Fundo Fixo só é removido na reversão se não tiver movimento.
- A carga de bancos não altera registros próprios.
- Erro financeiro em produção corrige-se com estorno, nunca com SQL.
- Desligar a chave preserva tudo. Operações já gravadas continuam corretas ao religar.

## 16. Cenários

Os 39 do 004 continuam, com estas adaptações: o 9 passa a valer também na tela de quitação; o 11 usa `offset`; o 20 usa quitação real; o 24 deixa de ser ensaio; o 23 passa a testar IDs de outro tenant e de outra empresa; o 35 altera o vencimento na ficha (6.4); o 38, de dois fusos no consolidado, vai para a F18, e em seu lugar vale o 131.

Nenhum cenário foi eliminado. Os que dependiam de unidade foram reescritos para o novo contexto ou marcados **F18**, mantendo o número.

Os cenários da F11 que usam baixas (54, 55, 106, 111, 112, 145) fecham quando a F9 estiver pronta.

Nível: **U** domínio, **F** requisição em SQLite, **PG** PostgreSQL isolado, **N** navegador. Aprovado quando o resultado descrito ocorre por inteiro.

| Nº | Cenário | Resultado esperado | Nível | Etapa |
| --- | --- | --- | --- | --- |
| 40 | Receita sem quitação | 1 lançamento, 0 operações, parcela em aberto | F, N | F9 |
| 41 | Receita com quitação imediata | Mesmo envio grava lançamento, quitação e 1 movimento; saldo 0 | F, N | F9 |
| 42 | Vários itens e quitação | Apropriação soma o líquido por plano e centro | F | F8 |
| 43 | Parcelada, quitando a primeira | 1 de 5 quitada; numeração congelada; 4 em aberto | F, N | F9 |
| 44 | Recebimento parcial | 380 recebe 200: Parcial, saldo 180, continua 1 parcela | F, N | F9 |
| 45 | Várias modalidades | 500 = 200 dinheiro + 300 cartão: caixa +200, recebíveis +300 | F, N | F12 |
| 46 | Pagamento direto de despesa | Conta diminui; fornecedor quitado; uma despesa | F, N | F9 |
| 47 | Prevista diferente da efetiva | Boleto previsto, Pix efetivo: os dois preservados | F | F8 |
| 48 | Não monetária | Quitar com `offset` recusado no campo; nenhum movimento | F, N | F9 |
| 49 | Banco com zeros | `001` e `077` iguais após salvar, listar, editar e recarregar o catálogo | F, N | F3 |
| 50 | Banco em várias contas | 3 contas no mesmo banco; exclusão recusada | F | F5 |
| 51 | Caixa sem banco | Salva sem agência, banco nem estabelecimento; enviar banco é recusado | F, N | F5 |
| 52 | Conta bancária completa | Banco, agência, número, dígitos com X e plano de contas preservados | F, N | F5 |
| 53 | Referências em uso | Excluir forma, banco, tipo, conta, maquineta, plano de contas, centro de custos, fornecedor ou item usado é recusado com motivo. Inativar só é recusado em conta financeira com pendência e em classificação apontada por parâmetro ou conta financeira ativa | F | F13 |
| 54 | Isolamento | Conta de outro tenant, ou de empresa que não é a principal, responde 404 quando vem na URL (leitura, extrato, movimento) e 422 no campo quando vem em formulário (baixa, transferência) | F | F11 |
| 55 | Conta usada por várias pessoas | Dois operadores recebem na mesma conta. Com a permissão, o saldo é o total; sem ela, o valor não está no JSON, no PDF nem no erro. Uso por estabelecimentos: F18 | F, N | F11 |
| 56 | Cartão em 5 repasses | 260 gera 5 x 52; disponível não muda | F, N | F12 |
| 57 | Sem duplicar títulos | Contas a receber continua com 1 parcela, quitada | F | F12 |
| 58 | Compensação individual | 208,00 / 50,96 / 1,04 | F, N | F13 |
| 59 | Compensação em lote | Recebíveis de duas operadoras exigem ao menos dois depósitos; totais iguais aos da prévia | F, N | F13 |
| 60 | Compensação repetida | Segunda tentativa recusada; em paralelo, só uma grava | F, PG | F13 |
| 61 | Classificação das taxas | Despesa com plano de contas, rateio e fornecedor da maquineta; quitada; fora de "Em aberto" | F | F13 |
| 62 | Taxa fixa | 0,50 uma vez em 5x, também quando o cartão quita 3 parcelas do título | U, F | F13 |
| 63 | Taxa alterada depois | Venda antiga mantém 2%; nova usa 3% | F | F13 |
| 64 | Líquido diferente do bruto | Taxa informada 1,20 em vez de 1,04 e depósito 50,80: despesa 1,20, motivo exigido, sem pendência; acima do bruto recusado | F, N | F13 |
| 65 | Estorno de compensação | Posição volta a 260,00 / 0 / 0; taxa Cancelada e visível em Todas e Canceladas, fora dos totais; pode compensar de novo | F, N | F13 |
| 66 | Caixa para banco | Uma linha na listagem, duas pontas, soma 0, resultado inalterado | F, N | F11 |
| 67 | Mesma conta | Recusada em `destination_account_id` | F | F6 |
| 68 | Empresas diferentes | O motor recusa contas de empresas diferentes, sem movimento | U, F | F6 |
| 69 | Falha na segunda ponta | Nenhuma operação, movimento ou auditoria | F | F6 |
| 70 | Ajuste autorizado | Diferença calculada no servidor; justificativa, autor e evento gravados; fora do resultado | F, N | F11 |
| 71 | Ajuste sem permissão | 403 no servidor e ação ausente na tela | F, N | F11 |
| 72 | Saldo anterior | Soma de tudo antes da data inicial, incluindo saldo inicial | F | F11 |
| 73 | Acumulado e fechamento | Último acumulado do dia = fechamento = anterior + entradas - saídas, também com dia dividido em páginas | F, N | F11 |
| 74 | Extrato filtrado | Saldo de cada linha igual ao sem filtro; total visível em rótulo próprio | F, N | F11 |
| 75 | PDF igual à tela | Mesmas linhas, totais e saldos; acima do limite recusa sem cortar | F, N | F11 |
| 76 | Fornecedor por cartão corporativo | Fornecedor quitado, obrigação criada, banco intacto | F, N | F16A |
| 77 | Pagamento de fatura | Banco diminui, obrigação zera, despesa total inalterada | F, N | F16B |
| 78 | Posições separadas | Os cinco totais da 7.5 não se somam em tela nenhuma. A pagar com valor real na F16A | F, N | F16B |
| 79 | Sem duplicidade | Venda de 260, quitação e 5 compensações: receita 260,00, despesa 5,20, entradas 254,80 | F, PG | F13 |
| 80 | Após estornos | Estornar tudo volta ao início, e `finance:check` não acusa diferença | F | F13 |
| 81 | Concorrência na conta | Duas saídas simultâneas em caixa sem saldo para ambas: uma recusada | PG | F6 |
| 82 | Requisição repetida | Mesma chave em cadastro com quitação, quitação, transferência, ajuste, compensação e estorno grava uma vez | F, PG | F13 |
| 83 | Falha no cadastro com quitação | Erro na segunda forma não deixa lançamento, recebível nem movimento. Com duas formas diretas já na F9 | F | F12 |
| 84 | Consolidação | Cada conta aparece uma vez, com o saldo de todos os movimentos do tenant, e respeita permissões. Consolidação por estabelecimento: F18 | F | F11 |
| 85 | Encargos sem parâmetro | Juros, multa e desconto financeiro: recusados no campo; zero aceito | F, N | F9 |
| 86 | Estorno fora de ordem | Recebe 500 e 200, estorna 500: apropriação fecha por centro | U, F | F8 |
| 87 | Quitação com recebível compensado | Estorno recusado com a lista das compensações | F | F13 |
| 88 | Saída retroativa | Recusada se deixar negativo qualquer fechamento posterior em caixa | F | F6 |
| 89 | Criar sem quitar | Com `create` e sem `settle`, bloco de quitação recusado e nada gravado | F | F9 |
| 90 | Travas cruzadas | Cadastro com quitação, compensação e transferências opostas em paralelo, sem bloqueio mútuo | PG | F13 |
| 91 | Carga de bancos | Arquivo truncado não altera nada; repetir não duplica; ausente é mantido | F | F3 |
| 92 | Saldo inicial | Movimento até a data de corte recusado; segundo saldo inicial recusado; após estorno, aceito | F | F6 |
| 93 | Inativar conta | Recusada com saldo ou recebível; depois de zerar, some dos seletores e mantém extrato | F, N | F13 |
| 94 | Movimento imutável | Alterar ou excluir por SQL falha nos dois bancos | F, PG | F6 |
| 95 | Rateio próprio do parâmetro | Juros vão ao centro do parâmetro; no modo herdar, aos do lançamento | F | F8 |
| 96 | Carga de recebíveis antigos | Cria agenda e saldo iguais, sem receita | F | F13 |
| 97 | Lote com um impedido | 10 selecionados, 1 inválido: nada gravado e motivo indicado | F, N | F13 |
| 98 | Depósito com duas unidades | **F18.** 52 de A e 52 de B: uma linha de 101,92 no banco, e 50,96 como parte de cada unidade | F, PG | F18 |
| 99 | Estorno nos relatórios | Transferir e estornar, ajustar e estornar: entradas e saídas efetivas continuam zero | F | F11 |
| 100 | Corrigir saldo inicial | 500 para 480 depois de gastar 450: aceito em uma ação; para 440, recusado | F | F6 |
| 101 | Item com histórico | Receber, estornar e remover o item: recusado; editar o valor: aceito, apropriação antiga intacta | F | F8 |
| 102 | Caixa da unidade | **F18.** Operador de uma unidade só movimenta o caixa dela | F, N | F18 |
| 103 | Permissões sensíveis | Sem `reverse`, `refund`, `reschedule`, `clear` ou `import`, o servidor responde 403 e a tela não mostra a ação | F, N | F13 |
| 104 | Devolução por venda reduzida | Recebido 500 em janeiro, devolvido 100 em fevereiro: mesma contraparte, sem criar fornecedor; título segue quitado; caixa de fevereiro -100; janeiro intacto; resultado acumulado 400; devolver mais 401 recusado; estornar os 500 recusado | F, N | F10B |
| 105 | Taxa divergente em dois recebíveis | Prevista 2,08, informada 2,40: distribuir dá 1,20 para cada, soma exata | U, F | F13 |
| 106 | Estorno antes de contagem | Recebimento duplicado de 200 e ajuste posterior de -200: aviso exibido; estornar os dois mantém o saldo contado | F, N | F11 |
| 107 | Taxa sem configuração | Taxa informada em maquineta sem item: recusada no campo, nada gravado | F | F13 |
| 108 | Empresa principal | Lançamento, conta e operação gravam a principal; `company_id` enviado é ignorado; não há campo de empresa nem unidade | F, N | F9 |
| 109 | Marca da principal | Tenant com uma empresa e com documento correspondente recebem a marca certa; com várias e sem correspondência, nenhuma é marcada e surge a pendência; segunda principal, inativar a principal e trocar com movimento são recusados | F, PG | F6 |
| 110 | Fundo Fixo | Criar duas vezes e após renomear mantém um só; classificado pela finalidade; sem modelo de plano de contas, nasce com pendência; excluir recusado | F | F5 |
| 111 | Caixas livres | Guanambi, Valença e Administrativo criados, usados em recebimento e transferência, sem estabelecimento | F, N | F11 |
| 112 | Saldo protegido | Sem a permissão: recebe no Banco do Brasil, e card, totais, seletor, extrato, PDF, ajuste, saldo inicial, avisos e erros não trazem o valor. O teste procura o número em toda a resposta | F, N | F11 |
| 113 | Competência | Sugerida `12/2026` pela emissão; alterada para `11/2026` e a emissão muda depois: continua `11/2026`; mês 13 recusado; filtro e coluna corretos | F, N | F10 |
| 114 | Competência preservada | Baixa parcial, quitação, estorno, devolução e renegociação não a alteram | F | F10B |
| 115 | Baixa mista de 55,00 | Dinheiro BB 10, dinheiro Caixa Econômica 15, cartão 30 em 2x: quitado, saldo 0, BB +10, Caixa Econômica +15, dois recebíveis de 15, receita 55 | F, N | F12 |
| 116 | Formas repetidas | Duas linhas iguais de forma, conta e valor são aceitas e geram dois movimentos; repetir o envio não duplica | F, PG | F8 |
| 117 | Baixa mista a pagar | Despesa de 55 paga de duas contas na mesma forma: duas saídas, fornecedor quitado | F, N | F9 |
| 118 | Baixas sucessivas | 60: 50 em 31/12/2026; 4 + 6 em 01/01/2027. Parcial com saldo 10, depois Quitado. Duas baixas com datas próprias, vencimento igual | F, N | F9 |
| 119 | Três saldos | Em lançamento com várias parcelas, a tela mostra saldo da parcela, valor a baixar e saldo do lançamento | N | F9 |
| 120 | Histórico detalhado | Cada linha mostra forma, conta, valor e referência; cartão leva aos repasses, e o repasse volta à baixa; renomear a forma depois não muda o histórico | F, N | F12 |
| 121 | Estorno seletivo | Do 118, estornar a segunda: saldo 10, Parcial; estornar a primeira: Em aberto. O título não é cancelado | F, N | F9 |
| 122 | Motivo do estorno | Sem motivo, recusado; com motivo, aparece no histórico com autor, data e hora | F, N | F9 |
| 123 | Estorno repetido | Segunda tentativa recusada, também em paralelo | F, PG | F8 |
| 124 | Estorno de baixa mista | Do 115, antes de compensar: as duas contas e os dois recebíveis voltam | F, N | F12 |
| 125 | Estorno em período bloqueado | Com bloqueio financeiro real até a data, recusado sem gravar nada | F | F8 |
| 126 | Devolução com obrigação mantida | Recebido 60, devolvidos 20, cliente continua devendo: saldo 20, Parcial, receita 60, caixa -20 na data real, nenhum lançamento novo | F, N | F10B |
| 127 | Devolução integral | Recebido 60, devolvidos 60 por cancelamento: título Quitado com indicador, resultado 0; segunda devolução recusada | F, N | F10B |
| 128 | Devolução de cartão não compensado | 300 em 3x, cancelados 100 na operadora: recebíveis 200, banco intacto, devolução quitada | F, N | F13 |
| 129 | Devolução descontada pela operadora | Bruto 300, taxa 6, devolução 100: banco +194, devolução quitada, sem pendência | F, N | F13 |
| 130 | Devolução sem parâmetro | Recusada no campo; com obrigação mantida, aceita | F, N | F10B |
| 131 | Virada do dia | "Vencido" muda à meia-noite do fuso da empresa principal, não em UTC | F | F10 |
| 132 | ~~Reparcelar~~ Substituído por 212 a 227 | 60, recebidos 50: vencimento de 31/01 para 28/02/2027; saldo 10; mesma parcela; emissão, competência, caixa e receita iguais; Parcial e Reparcelado | F, N | F10A |
| 133 | ~~Recusas do reparcelamento~~ Substituído por 212 a 227 | Sem motivo, mesma data, data passada, parcela quitada ou cancelada: recusados | F, N | F10A |
| 134 | ~~Reparcelar de novo e desfazer~~ Substituído por 212 a 227 | Duas mudanças guardam as duas; desfazer volta à anterior e fica registrado; após nova baixa, desfazer é recusado | F, N | F10A |
| 135 | ~~Estorno após reparcelamento~~ Substituído por 212 a 227 | Estornar os 50: saldo 60, Em aberto, vencimento 28/02/2027 mantido, original visível | F, N | F10A |
| 136 | ~~Reparcelar despesa~~ Substituído por 212 a 227 | Igual em contas a pagar | F | F10A |
| 137 | ~~Boleto ativo~~ Substituído por 212 a 227 | Com fonte simulada, reparcelar é recusado com a orientação | F | F10A |
| 138 | Situações e indicadores | Tabelas da 6.7, com combinações e agregação ao lançamento; filtros por indicador | U, F | F10B |
| 139 | Canceladas consultáveis | Lançamento e taxa cancelados em Todas e Canceladas, fora dos totais, com motivo | F, N | F10 |
| 140 | Agenda do cartão editada | 30 em 2x mudada para 10 e 20, com datas novas: taxas recalculadas; soma diferente de 30 recusada | U, F, N | F12 |
| 141 | Ajustar agenda depois | Muda datas e valores mantendo a soma, sem movimento, com motivo e anterior guardado; repasse compensado recusado | F, N | F13 |
| 142 | Depósito menor que o esperado | Bruto 300, taxa 6, depósito 200: despesa 6, pendência 94 a receber, natureza exigida; novo depósito de 94 encerra | F, N | F13 |
| 143 | Dois depósitos no mesmo dia | Dois recebíveis da mesma operadora em depósitos separados: duas linhas no extrato, referências próprias; estornar um mantém o outro | F, N | F13 |
| 144 | Sem agrupamento automático | Com dois recebíveis, não avança sem escolher como foram depositados | N | F13 |
| 145 | Ajuste e movimento retroativo | Ajuste de 400 para 385; depois, recebimento de 20 com data anterior: aviso, ajuste segue -15 com 400 e 385 guardados, marcado como conferência anterior | F, N | F11 |
| 146 | PDF filtrado | Traz linhas ocultas, total das visíveis e explicação, iguais aos da tela | F, N | F11 |
| 147 | Busca de contraparte | Só nome e documento, mascarado sem permissão de consultar o cadastro; ficha responde 403 | F | F7 |
| 148 | Datas brasileiras | Datas em dia/mês/ano e competência em mês/ano com navegador em inglês | N | F9 |
| 149 | Três naturezas | Título em 2 cobranças, a primeira paga em cartão 3x: 2 parcelas, 1 baixa, 3 repasses, e nenhuma lista mistura as três | F, N | F12 |
| 150 | Estorno de baixa com cartão cancelado em parte | 500 = 300 cartão + 200 Pix; cancelados 100 na operadora: estornar a baixa do cartão é recusado; após estornar a devolução, aceito, e a maquineta termina em 0 | F | F13 |
| 151 | Devolução nunca descontada | Cancelar com motivo libera o limite de devolução; ou quitar por Pix, com saída no banco | F, N | F13 |
| 152 | Venda cancelada com saldo | 60, recebidos 50: devolver 50 e abater 10 deixa o título Quitado, caixa 0, resultado 0; estornar volta a Parcial com saldo 10 | F, N | F10B |
| 153 | Dívida mantida em várias parcelas | 380 + 380 quitadas, devolvidos 100 na segunda: só ela reabre, com saldo 100 | F, N | F10B |
| 154 | Corrigir vencimento | Substituído pelo 212 | F, N | F10A |
| 155 | Troca da empresa principal | Só com Fundo Fixo sem movimento: aceita, e ele muda junto; com um lançamento: recusada; tenant sem empresa ativa: financeiro orienta a ativar | F | F7 |
| 156 | Cartão parcialmente compensado | Restam 94 depois de cobrar os 6 previstos: a tela sugere taxa 0 e depósito 94, e a previsão de caixa usa 94 | U, F | F13 |
| 157 | Devolução a descontar com abatimento, cancelada | 60, recebidos 50 no cartão, abatidos 10: cancelar a devolução volta o título a Parcial com saldo 10 | F | F13 |
| 158 | Frete e desconto comercial | 600 e 400, desconto geral 100, frete somado 50: 570 + 380 = 950; cada centavo classificado uma vez | U, F, N | F9 |
| 159 | Frete de outra empresa | Despesa de 1.000 ao fornecedor e outra de 50 à transportadora, ligadas, na mesma transação; falha em uma desfaz as duas | F, N | F9 |
| 160 | Incidência única | Frete geral e por item no mesmo envio: recusado | F | F7A |
| 161 | Desconto financeiro depois | 950, baixa com desconto 20: paga 930; comercial 100 e financeiro 20 em fontes separadas | F, N | F9 |
| 162 | Cartão à vista | 1 parcela no ciclo certo; fornecedor quitado; banco intacto | F, N | F16A |
| 163 | Centavos no cartão | 100 em 3x: 33,34 + 33,33 + 33,33; soma editada diferente é recusada | U, F, N | F16A |
| 164 | Baixa mista com cartões | 500 = 100 Pix + 50 dinheiro + 200 cartão A + 150 cartão B: duas saídas, duas dívidas, uma baixa | F, N | F16A |
| 165 | Antes, no dia e depois do fechamento | Fecha dia 25: compra em 24/12 fecha em 25/12; em 25/12 e 26/12, em 25/01 | U, N | F16A |
| 166 | Meses curtos | Fecha dia 31: 31/01, 28/02, 31/03. Vencimento em mês seguinte correto, também em ano bissexto | U | F16A |
| 167 | Fatura de vários fornecedores | Três compras de dois fornecedores em uma fatura; total igual à soma; cada parcela leva à despesa | F, N | F16B |
| 168 | Fechar não movimenta | Nenhum movimento, nenhuma despesa, nenhum saldo alterado | F, N | F16B |
| 169 | Faturar duas vezes | Parcela já faturada não é elegível; envio forjado recusado; em paralelo só uma fatura grava | F, PG | F16B |
| 170 | Pagamento integral | Banco -300, cartão +300, fatura e parcelas Pagas | F, N | F16B |
| 171 | Parcial, sucessivo e de contas diferentes | 300 = 100 do Banco do Brasil + 200 da Caixa Econômica; depois do primeiro, parcelas seguem Faturadas | F, N | F16B |
| 172 | Pagamento acima do saldo | Recusado no campo, nada gravado | F, N | F16B |
| 173 | Estorno do pagamento | Duas contas voltam, fatura reabre com saldo, motivo visível | F, N | F16B |
| 174 | Desfazer fechamento | Parcelas voltam a faturar; fatura no histórico com motivo; nenhum movimento; pode fechar de novo | F, N | F16B |
| 175 | Desfazer fatura paga | Recusado, também com pagamento parcial; após estornar, aceito | F, N | F16B |
| 176 | Cancelar compra antes de faturar | 900 em 3x, 600 não faturados: cancelar 600 deixa o total devido 300 e reduz a despesa | F, N | F16B |
| 177 | Crédito após faturar | Crédito de 300 entra na próxima fatura; a fechada não muda; crédito maior que as compras não fecha negativo | F, N | F16B |
| 178 | Estorno de baixa faturada | Recusado com a fatura indicada; após desfazer, aceito | F, N | F16B |
| 179 | Mudar dias do cartão | Compras e faturas antigas iguais; compra nova usa os dias novos | F, N | F16A |
| 180 | Três extratos coerentes | Total devido = a faturar + saldo das faturas; pagamento com a mesma operação no banco e no cartão | F, N | F16B |
| 181 | DRE sem duplicar | 900 em 3x, três faturas pagas: despesa 900, banco -900; anuidade de 50 soma só 50 | F | F16B |
| 182 | Previsão sem duplicar | Antes de fechar, depois de fechar e após pagar parte: a soma prevista é sempre o que falta pagar | F | F16B |
| 183 | Isolamento e saldo | Cartão de outro tenant responde 404; sem a permissão, nenhum total por cartão, nem de seleção, sai do servidor | F | F16B |
| 184 | Concorrência e repetição | Fechar e pagar em paralelo, ou repetir o envio, grava uma vez e nunca passa do saldo | F, PG | F16B |
| 185 | Dados do cartão | Mais de quatro dígitos recusado; nenhum campo para número completo ou código | F, N | F16A |
| 186 | Fornecedor pela ficha | Documento de um cliente existente: reaproveita a pessoa e cria só a relação de fornecedor; sem permissão, 403 | F, N | F9 |
| 187 | Conta do cartão protegida | Transferência, ajuste e saldo inicial recusados | F | F16A |
| 188 | Totais da listagem | Geral = pago + em aberto, com juros e desconto; ligar as faturas não altera os totais das despesas | F, N | F16B |
| 189 | Estorno de devolução com nova baixa | 90 quitados, 30 devolvidos com dívida, 30 recebidos de novo: estornar a devolução é recusado; saldo nunca negativo | F, N | F10B |
| 190 | Abatido não reabre | Parcela de 50 abatida: devolver com dívida mantida não a reabre; saldo nunca maior que a parcela | F | F10B |
| 191 | Devolução a descontar paga em parte | 50 a descontar, 20 pagos por Pix: o depósito desconta 30; estornar o depósito devolve 30 | F, N | F13 |
| 192 | Caixa somado por operação | 100 em duas linhas de 50, transferidos 40: estornar é recusado | F | F8 |
| 193 | Devolvido por inteiro continua travado | 90 recebidos e devolvidos com dívida: cancelar e editar recusados até estornar | F, N | F10B |
| 194 | Cadastro da época | Trocar operadora, item ou nome da maquineta depois da venda não altera depósito, taxa nem histórico | F | F13 |
| 195 | Crédito maior que a fatura | Crédito 300, compras 200: fatura zero e Paga, 100 a faturar; total devido igual antes e depois | F, N | F16B |
| 196 | Reembolso do emissor | Crédito de 300 depositado: banco +300, cartão zera, sem receita; estornar reabre o crédito | F, N | F16B |
| 197 | Estorno de cancelamento já faturado | Parcela 300 reduzida a 200 e faturada: estornar a devolução é recusado até desfazer a fatura | F | F16B |
| 198 | Dois vencimentos no mesmo mês | Cartão muda de dia: faturas de 05/01 e 20/01 aceitas | F | F16B |
| 199 | Frete ligado | Cancelar a compra pergunta o que fazer com o frete: manter deixa a despesa a pagar; cancelar também encerra as duas; com frete pago, só manter | F, N | F9 |
| 200 | Apropriação de acréscimos | 950 com frete em plano próprio, pagos 475: metade de cada linha, soma exata por plano e centro | U, F | F9 |
| 201 | Cancelar devolução paga em parte | 50 a descontar, 20 pagos por Pix: cancelar é recusado até estornar os 20; o limite de devolução não é liberado antes | F, N | F13 |
| 202 | Crédito limitado ao cartão | 450 pagos, 10 no cartão e 440 em Pix: crédito de 450 no cartão recusado, 10 aceito | F, N | F16B |
| 203 | Mudança de vencimento do cartão | Vencimento de 5 para 15 com compra já feita: a fatura sugere o vencimento gravado, 05/01 | F, N | F16A |
| 204 | Cartão inativo | Sem cartão ativo, a baixa é recusada e nada é gravado | F, N | F16A |
| 205 | Principal indefinida | Duas empresas ativas sem correspondência: o financeiro mostra a pendência, não grava e abre depois da escolha | F, N | F5 |
| 206 | Autorização de encargos | Sem `adjust-charges`, os campos não aparecem e juros, multa ou desconto enviados são recusados; a baixa simples continua | F, N | F9 |
| 207 | Uma saída para várias faturas | 300 do cartão A e 200 do cartão B pagos por uma saída de 500: uma linha no banco, expansível em duas; estornar reabre as duas | F, N | F16B |
| 208 | Integral e parcial | 60, recebidos 50. Integral propõe devolver 50 e abater 10 e recusa outra soma; parcial de 20 mantém o restante como estava | F, N | F10B |
| 209 | Bloqueio por data | Bloqueado até 31/12: baixa, transferência, ajuste, estorno e lançamento com data até lá são recusados no campo; reabrir com motivo libera | F, N | F11 |
| 210 | Ajuste exige origem | Diferença no depósito nunca vira taxa, despesa nem receita sem ação do operador | F, N | F13 |
| 211 | Transporte independente | Compra cancelada com frete mantido: a despesa da transportadora continua em aberto e pode ser paga | F, N | F9 |
| 212 | Editar o vencimento | No lápis, em aberto ou parcial: muda na hora, guarda data anterior, autor e hora; quitada é recusada; não vira renegociação | F, N | F10A |
| 213 | Exemplo da 6.8 | 600, recebidos 200, juros 20, desconto 10, itens 50: título de 460; original Renegociado, com 200 recebidos e 400 transferidos | F, N | F10A |
| 214 | Sem baixa fictícia | Renegociar não cria operação, movimento, baixa nem forma; saldo das contas e recebido iguais | F | F10A |
| 215 | Classificação preservada | Dois itens, planos e rateios diferentes, com baixa parcial: cada centro leva exatamente o que faltava | F | F10A |
| 216 | Percentual e valor | Correção de 2,5% e desconto de 1/3 arredondados uma vez; tela e servidor iguais | U, F, N | F10A |
| 217 | Novos itens e parcelas | Item novo com plano e rateio; três parcelas geradas e editadas; soma diferente do total é recusada na tabela | F, N | F10A |
| 218 | Recusas | Sem saldo, cancelado, devolução, taxa, sem motivo, sem confirmação, desconto maior que o saldo, data futura, período bloqueado | F, N | F10A |
| 219 | Original protegido | Na parcela renegociada, baixa, estorno e edição recusados; no título, devolução e cancelamento recusados, com orientação | F, N | F10A |
| 220 | Renegociação sucessiva | A, B e C: cada um com um elo; juros do primeiro acordo seguem no plano de juros; só o último tem saldo | F, N | F10A |
| 221 | Estorno | Volta o saldo exato, cancela o novo, mantém as baixas; pode renegociar de novo | F, N | F10A |
| 222 | Estorno impedido | Com baixa, devolução, cobrança ou outra renegociação no novo título: recusado, dizendo o que desfazer | F, N | F10A |
| 223 | Sem duplicidade | Totais da listagem, relatórios e vencidos iguais antes e depois, salvo ajustes e itens novos | F, N | F10A |
| 224 | Repetição e concorrência | Mesmo envio duas vezes gera um título; versão antiga é conflito | F | F10A |
| 225 | Despesa | Igual em contas a pagar, com frete e outros valores no original | F, N | F10A |
| 226 | Permissões | Sem `reschedule`, sem ação nem rota; sem `adjust-charges`, ajustes recusados; outra conta, 404 | F, N | F10A |
| 227 | Aba Renegociação | Sempre visível e desabilitada; só ativa pelo fluxo; sair com dados digitados pede confirmação | N | F10A |
| 228 | Só as parcelas escolhidas | Quatro de 100, renegociar a segunda: ela fica Renegociada, as outras seguem recebendo, mudando de vencimento e sendo renegociadas; cada acordo é estornado por si | F, N | F10A |
| 229 | Rateio depois do acordo | Em cada linha do original, baixado mais transferido mais em aberto é igual ao valor dela. Estornar uma devolução fora de ordem pode deslocar 1 centavo entre linhas, sem mudar o total do título | F | F10A |
| 230 | Avisos do menu Ações | Sem seleção, com títulos diferentes, sem saldo ou já renegociada: a opção fica liberada e um aviso diz o que falta | N | F10A |
| 231 | Vencimento em período fechado | Emissão em mês fechado: só vencimento e observações mudam, com histórico; valores e emissão ficam | F, N | Lote |
| 232 | Vencimento com devolução | Título com devolução e saldo: o vencimento muda | F, N | Lote |
| 233 | Quitação pela aba | Botão da linha e da ficha abrem a aba; fora do fluxo ela fica desabilitada | F, N | Lote |
| 234 | Quitação rápida | 100 + 250 + 50, de pessoas diferentes: três baixas próprias, soma 400 | F, N | Lote |
| 235 | Rápida com impedimento | Uma parcela já quitada por outro operador: nada é gravado e a linha explica | F, N | Lote |
| 236 | Quitação manual | Pix, dinheiro e cartão em títulos seguidos, com parcial; progresso e resumo corretos | F, N | Lote |
| 237 | Interromper a sequência | Parar no terceiro de quatro: dois ficam quitados, dois sem baixa, filtros mantidos | F, N | Lote |
| 238 | Estorno em lote | Várias baixas, cada uma na data original, com um motivo | F, N | Lote |
| 239 | Estorno que cobre outra parcela | Vem desmarcado, com o aviso da parcela não selecionada | F, N | Lote |
| 240 | Estorno impedido | Repasse compensado, fatura paga, devolução ou período fechado: linha desabilitada com o motivo | F, N | Lote |
| 241 | Duplicar | Título quitado vira cadastro novo sem baixas, editável e com número próprio | F, N | Lote |
| 242 | Recibo | Parcial declara só o recebido; estornada fica fora; juros, multa e desconto separados | F, N | Lote |
| 243 | Recibo de baixa compartilhada | Baixa de duas parcelas, recibo de uma: formas somam o valor da marcada | F, N | Lote |
| 244 | Comprovante de pagamento | Texto próprio, sem parecer recibo do fornecedor | F, N | Lote |
| 245 | Demonstrativo | Uma e duas vias, individual e em lote; muitos itens quebram página com legibilidade | F, N | Lote |
| 246 | Cabeçalho e logo | Padrão, personalizado e restaurado, em todos os PDFs | F, N | Lote |
| 247 | Texto do recibo | Alterado, recusado com campo inexistente e restaurado | F, N | Lote |
| 248 | Isolamento dos documentos | Outra conta não vê nem muda; sem permissão, 403; documento mascarado | F, N | Lote |
| 249 | Pular na sequência | Nada gravado no título; com algo digitado, pergunta antes; no último, encerra com o resumo | N | Lote |
| 250 | Resumo da sequência | Conta quitados integralmente, parcialmente, pulados e pendentes, nos dois lados | N | Lote |
| 251 | Conexão cai antes do envio chegar | Mensagem clara, dados mantidos, nada gravado | N | Lote |
| 252 | Conexão cai depois de gravar | Salvar de novo devolve o mesmo resultado, sem segunda baixa, na rápida e na manual | N | Lote |
| 253 | Sair de um cadastro com alterações | Pergunta por menu, aba, seletor, Voltar e fechamento. Sem alterações, desfeitas ou gravadas, não pergunta | N | Lote |
| 254 | Estorno em lote em período fechado ou sem permissão | Impedimento na linha e recusa no envio; 403 sem a permissão | F | Lote |
| 255 | Volta e reaplicação da `000020` e `000021` | Índices e tabela saem e voltam, esquema idêntico, usuário sem superpoderes | P | Lote |

**Exercitados no protótipo, por teste automático de tela:** 41, 44, 45, 66, 70, 73, 74, 106, 112, 113, 115, 117, 118, 120, 121, 122, 126, 129, 132, 135, 139 a 146, 148 e 152. Na frente de contas a pagar e cartões: 76, 77, 158, 159, 163, 164, 165, 168, 170 a 175, 178, 180, 185, 186, 189 a 193, 196, 199 e 202 a 204. Os valores do exemplo podem diferir dos da tabela.

**Exercitados em parte:** 49 (criação com zeros), 65, 75 (só a prévia), 111 (só o cadastro), 124, 128, 133, 134, 150, 154, 156, 162, 166, 167, 176, 177, 183, 188 e 194.

Isso comprova navegação e contas com dados fictícios em memória. Não comprova banco, permissão no servidor, concorrência, auditoria nem arquivo PDF. Todos os cenários continuam obrigatórios na implementação.

### Medições em PostgreSQL

Metas serão fixadas após a primeira medição, como manda a convenção de desempenho. Critério inicial para criar totais diários: p95 acima de 100 ms na lista de contas ou 200 ms na abertura do extrato.

| Medição | Volume |
| --- | --- |
| Listagem de parcelas e de recebíveis | 500 mil linhas |
| Saldo de 50 contas em uma consulta | 10 mil, 100 mil e 1 milhão de movimentos por conta |
| Extrato, primeira e última página | 365 mil movimentos em uma conta |
| PDF: tempo e memória | 1.000, 5.000 e 10.000 linhas |
| Geração de parcelas e recebíveis em lote | 120 parcelas, 50 itens |
| Compensação | Lotes de 50, 200 e 500, e 5 operadores simultâneos |
| Espera no contador da empresa | 20 cadastros com quitação simultâneos |
| Listagem com filtro de competência e indicadores | 500 mil parcelas, 50 mil reagendamentos |
| Ficha com histórico | 120 parcelas e 200 baixas |

## 17. Homologação integrada

1. Dois tenants sintéticos: um com uma empresa; outro com duas empresas, para provar que só a principal aparece. Fundo Fixo, dois caixas livres e dois bancos.
2. Dia completo: baixa mista; baixa parcial e sucessiva; renegociar o título; pagar despesa; devolver; transferir; compensar com pendência; contar o caixa; ajustar; tirar o extrato e o PDF.
3. Conferir saldos, taxas e extrato com planilha, com a pessoa do financeiro.
4. Repetir com cada cargo: lançador, caixa sem saldo, tesouraria e consulta.
5. 1440, 390 e 320 px, e percurso completo só com teclado.
6. Validação contábil antes de dados reais.

## 18. Decisões: matriz única

Substitui a seção 15 do 004.

**Contagem:** 35 números, P1 a P35. P19 perdeu o objeto, e restam **34 decisões de produto, todas encerradas**: 10 confirmadas antes e 24 adotadas no encerramento da F0. As **14 questões contábeis**, C1 a C14, continuam abertas.

### Confirmadas em 01/01/2027

| Nº | Decisão | Onde |
| --- | --- | --- |
| P1 | Sem estabelecimento. Operação no contexto da empresa principal do tenant | 2.2 |
| P2 | Centro de custos por tenant | 2.2 |
| P3 | Forma de cobrança prevista, opcional, em cada parcela, sem efeito realizado | 2.1 |
| P4 | Competência por mês e ano | 6.6 |
| P11 | Caixas livres, sem estabelecimento | 7.3 |
| P12 | Saldo com permissão própria e máscara no servidor | 7.4 |
| P15 | Débito, crédito à vista e parcelado separados, mais a fixa | 8.2 |
| P16 | Uma linha no extrato por depósito real, com composição | 8.4 |
| P21 | Busca limitada de contrapartes | 14 |
| P23 | Devolução mínima | 6.10 |

P3 e P15 vieram como recomendação sua e estão tratadas como aprovadas. P19, sobre operador de unidade, perdeu o objeto e volta na F18.

### Adotadas no encerramento da F0

O responsável do produto adotou as recomendações como premissas da primeira implementação, com os ajustes indicados. As que mudam tabelas estão em negrito.

| Nº | Decisão | Adotado | Impacto |
| --- | --- | --- | --- |
| P5 | Vendedor é Colaborador? | Sim | Item do lançamento |
| P6 | Limite de 120 parcelas? | Sim | Gerador e repasses |
| P7 | Rateio em R$ já? | Não | Nenhum |
| P8 | Centavo extra nas primeiras? | Sim | Parcelas, repasses e taxas |
| P9 | Numeração única, congelada na primeira baixa? | Sim | Parcelas |
| P10 | Anexos depois? | Sim | F14 |
| P13 | Estorno usa a data original? | Sim | O extrato passado muda, com aviso |
| P14 | Quitar títulos diferentes de uma vez? | Não nesta entrega | Tela |
| P17 | Recusar movimento com data futura? | Sim | Saldo sem ambiguidade |
| P18 | Subtipos cadastráveis de transferência? | Não. Sugestões na descrição | Filtro |
| P20 | Ajuste exige segunda aprovação? | Não agora | Etapa própria |
| P22 | Permissão própria para desconto, juros e multa na baixa? | **Sim [D]**, `adjust-charges` | Uma permissão por lado |
| **P24** | Tenant com várias empresas: o financeiro usa só clientes e fornecedores da principal? | Sim. Os demais precisam de vínculo com ela | Busca de contrapartes |
| **P25** | Venda cancelada com parte em aberto: abater o saldo na própria devolução? | Sim, sem dinheiro e reduzindo o resultado. Sem isso, o saldo fica cobrado para sempre | F10B |
| P26 | Permissão de saldo vale para todas as contas? | Sim. Por conta específica, depois | Permissões |
| P27 | Permitir estornar a renegociação? | Sim, sem operação posterior no título gerado | F10A |
| P28 | Vencimento editado pode ser no passado? | Sim, desde a emissão, para acertar digitação | F10A |
| P29 | Compra no dia do fechamento entra na fatura seguinte? | Sim. Editável antes de salvar | Ciclo sugerido |
| **P30** | Mês de referência da fatura é o do vencimento, editável? | Sim | Rótulo e filtro |
| P31 | Recusar pagamento de fatura acima do saldo? | Sim, nesta versão | F16B |
| P32 | Saldo não pago fica na fatura de origem, sem passar à seguinte? | Sim. Uma saída bancária pode ser apropriada entre várias faturas **[D]** | F16B |
| P33 | Conta financeira prevista na parcela? | Não | Listagem |
| P34 | Controlar limite, titular e cartões adicionais? | Não agora. Adicional na mesma fatura usa o mesmo cadastro | F16A |
| P35 | Outros valores também em receitas? | Depois | F7A |

### Ajustes determinados no encerramento da F0

| Nº | Determinação | Onde |
| --- | --- | --- |
| A1 | Empresa principal ambígua vira pendência, nunca escolha silenciosa | 2.2, cenário 205 |
| A2 | Autorização própria para encargos e desconto na baixa | 14, cenário 206 |
| A3 | Uma saída bancária para várias faturas | 9.6, cenário 207 |
| A4 | Cancelamento integral distinto de redução parcial | 6.10, cenário 208 |
| A5 | Bloqueio financeiro por data | 4.7, cenário 209 |
| A6 | Diferença na compensação nunca é transformada sozinha | 8.4, cenário 210 |
| A7 | Cancelar a compra não cancela o transporte por si só | 6.11, cenários 199 e 211 |

### Contábeis

Nenhuma foi validada. Não impedem o desenvolvimento com dados fictícios e **são condição para uso com dados reais** quando a coluna indicar.

| Nº | Questão | Bloqueia |
| --- | --- | --- |
| C1 | Classificação de descontos. Comercial e financeiro em contas distintas? | Uso real. As chaves separadas já permitem |
| C2 | Imobilizado, estoque, empréstimo e repasse por contas a pagar? | Ampliação da F7 |
| C3 | Uma só competência por lançamento basta, ou há receita diferida? | DRE. Não bloqueia o campo |
| C4 | Reclassificar após quitação? Em período bloqueado, erro antigo se corrige reabrindo ou com data atual? | Fechamento contábil futuro. O bloqueio por data (4.7) não depende disso |
| C5 | Efeito do documento fiscal | Módulo fiscal |
| C6 | Juros capitalizáveis; multa fiscal e contratual | Parâmetros |
| C7 | Plano de contas para caixa, banco, aplicação, cartões a receber e a pagar. Obrigatório? Transitório? | Uso real da F5. O modelo inicial só tem Caixa e Bancos Conta Movimento |
| C8 | Taxa de cartão na compensação ou na venda? | DRE por competência |
| C9 | Contrapartida de saldo inicial e de ajuste | Linha "Ajustes" nos relatórios |
| C10 | Regime de caixa: cartão conta na venda ou no repasse? | DRE de caixa |
| C11 | Adiantamentos, perdão de dívida e cheques | F17 |
| C12 | Classificação de devolução a cliente, de fornecedor e de contestação de cartão. Competência no mês da devolução? | Uso real da 6.10 |
| C13 | Frete, outros custos e outras despesas compõem o custo do item ou têm plano de contas próprio? | Uso real da 6.11. O padrão segue o item |
| C14 | Classificação de anuidade, juros, multa e IOF do cartão | Uso real da 9.5 |
| C15 | Correção monetária na renegociação: mesma conta dos juros ou conta própria? | Uso real da 6.8. Adotada a de juros, em linha separada |
| C16 | Desconto negociado: financeiro, perdão de dívida ou redução da receita original? | Uso real da 6.8. Adotado o desconto financeiro, na competência nova |
| C17 | Renegociação baixa o título antigo e reconhece outro, ou é a mesma obrigação modificada? | DRE e balanço. Adotada a mesma obrigação: o saldo não volta ao resultado |
| C18 | Ajustes reconhecidos na data do acordo ou conforme o prazo das parcelas? | DRE por competência. Adotada a data do acordo |

## 19. Riscos

| Risco | Tratamento |
| --- | --- |
| Somar quitações como caixa | Contrato da seção 12 e cenário 79 |
| Nota mensal da operadora lançada além das taxas | Aviso na ajuda e ao lançar despesa para esse fornecedor |
| Operador marca permuta como "direto" e cria dinheiro | Texto da pergunta, sugestões prontas e revisão em homologação |
| Saldo visto sem permissão | Omissão no servidor e cenário 112 |
| Empresa principal marcada errada em tenant com várias empresas | Lista em `organization:check` e troca livre até o primeiro registro |
| Acesso amplo demais: permissão no tenant inteiro | Cargo só com permissões financeiras |
| Devolução usada no lugar de estorno, ou o contrário | Pergunta antes do estorno e escolha obrigatória na devolução |
| Pendência de cartão esquecida | Indicador, filtro e total próprio |
| Renegociação esconder inadimplência | Original continua consultável como Renegociado, com vencimentos e motivo; mudanças de data ficam no histórico |
| Estorno altera extrato já entregue | PDF com data de emissão; aviso na tela; fechamento futuro |
| Conta transitória vira depósito permanente | Total separado e visível |
| Ajuste usado para esconder falta de caixa | Permissão própria, justificativa e relatório por autor |
| Espera entre gravações da mesma empresa | Medição na F6 e na F15 |
| SQLite não prova concorrência | Cenários em PostgreSQL |
| Crescimento do escopo | Três pontos de liberação; F17 separada |

## 20. Rastreabilidade

| Seção do pedido | Onde | Etapas |
| --- | --- | --- |
| 1. Revisão do 004 | 2, 16, 18 | F0 |
| 2. Ficha única | 6.3, 10.1 | F9 |
| 3. Seção de quitação | 6, 10.2 | F8, F9 |
| 4. Comportamento das formas | 5 | F3 |
| 5. Formulários, cheques, permuta, adiantamento | 5.1 a 5.3 | F8, F12, F17 |
| 6. Bancos | 7.1 | F3 |
| 7. Contas financeiras | 7.2 a 7.4 | F5 |
| 8. Cards | 7.5 | F11 |
| 9. Cartões como posição | 8.1, 9 | F12, F16A |
| 10. Motor | 4 | F6 |
| 11. Recebimento em cartão | 8.3 | F12 |
| 12. Maquinetas e taxas | 8.2 a 8.4 | F12, F13 |
| 13. Tela de cartões a receber | 8.5 | F13 |
| 14. Compensação e lote | 8.4 | F13 |
| 15. Cartões a pagar | 9 | F16A, F16B |
| 16. Movimentações e saldo | 10.3, 4.6 | F6, F11 |
| 17. Extrato e PDF | 11 | F11 |
| 18. Relatórios e parâmetros | 12, 6.5 | F4, F8 |
| 19. Decisões | 18 | F0 |
| 20. Menu | 10.4 | F10, F11 |
| 21. Referências e permissões | 14 | Todas |
| 22. Etapas, migração e rollback | 15 | |
| 23. Cenários e medições | 16 | F15 |
| 24. Protótipo | 10 | F0 |
| 25. Agentes e validação | 22 | |
| 26. Entrega | Este documento e o 004 | |

**Complemento de 01/01/2027:**

| Seção do pedido | Onde | Etapas | Cenários |
| --- | --- | --- | --- |
| 1. Contexto organizacional | 2.2, 14 | F1, F18 | 54, 108, 109, 131, 155 |
| 2. Contas e caixas | 7.1 a 7.3, 7.5 | F5 | 49 a 53, 78, 110, 111 |
| 3. Permissão de saldo | 7.4, 14 | F5, F11 | 55, 112 |
| 4. Competência | 6.6 | F7, F10 | 113, 114 |
| 5. Forma de cobrança prevista | 2.1 | F7 | 47 |
| 6. Várias formas | 5.1, 6.2 | F8, F12 | 115 a 117 |
| 7. Três naturezas e agenda editável | 6, 8.3 | F12 | 140, 141, 149 |
| 8. Parcial e sucessivas | 6.2, 6.3, 10.2 | F8, F9 | 118, 119 |
| 9. Histórico | 6.9 | F8, F9 | 120 |
| 10. Estorno | 4.6, 4.7 | F8 | 87, 121 a 125, 135 |
| 11. Devolução | 6.10 | F10B, F13 | 104, 126 a 130, 150 a 153 |
| 12. Renegociação | 6.4, 6.8 | F10A | 154, 212 a 230 |
| 13. Situações | 6.7 | F7, F10 | 138, 139 |
| 14. Maquinetas e taxas | 8.2, 8.3 | F12 | 61 a 63, 107 |
| 15. Diferença na compensação | 8.4 | F13 | 64, 65, 142, 156 |
| 16. Agrupamento | 8.4 | F13 | 59, 143, 144 |
| 17. Transferências e ajustes | 4.2, 4.6, 10.3 | F6, F11 | 66 a 71, 145 |
| 18. Extrato e visual | 10.6, 11 | F2, F11 | 72 a 75, 146, 148 |
| 19. Decisões | 18 | F0 | 147 |
| 20. Entrega | 2.3, 2.4, 22 | F0 | |

**Complemento sobre contas a pagar e cartões corporativos:**

| Seção do pedido | Onde | Etapas | Cenários |
| --- | --- | --- | --- |
| 1. Motor único | 6.11 | F7 a F10B | 46, 117, 136 |
| 2. Fornecedores | 6.11 | F9 | 147, 186 |
| 3. Outros valores | 6.11, 6.5 | F7A, F9 | 158 a 161, 199, 200 |
| 4. Listagem | 10.5 | F10, F16B | 188 |
| 5. Cadastro do cartão | 9.2 | F16A | 185 |
| 6. Conta do cartão | 9.1 | F16A | 180, 187 |
| 7. Pagar com cartão | 9.3 | F16A | 76, 162 a 166, 179 |
| 8. Tela | 9.8 | F16B | 167 |
| 9. Fechamento | 9.5 | F16B | 167 a 169 |
| 10. Pagamento | 9.6 | F16B | 77, 170 a 172 |
| 11. Desfazer e cancelar | 9.7 | F16B | 173 a 178, 195 a 198 |
| 12. Situações | 9.4 | F16B | 171 |
| 13. DRE e fluxo | 9.9, 12 | F16B | 181, 182 |
| 14. Extrato | 9.8, 11 | F16B | 180, 183 |
| 15. Validação | 16, 22 | | 157 a 211 |

Requisitos do primeiro pedido: cobertos pelo 004, com as mudanças da seção 2.

## 21. Ficha dos módulos novos

Respostas ao [checklist de módulos](../convencoes/checklist-modulos.md):

1. **Proprietário:** contas financeiras, maquinetas, cartões, operações, recebíveis e faturas são da empresa principal. Formas, tipos, bandeiras, parâmetros e bancos próprios são do tenant. O catálogo de bancos é da plataforma.
2. **Nó e alvos:** tenant.
3. **Compartilhamento:** nenhum entre tenants. Entre empresas, só na F18.
4. **Uso:** quem tem atribuição no tenant.
5. **Leitura:** nome, saldo e extrato têm permissões diferentes.
6. **Escrita:** uma permissão por operação sensível.
7. **Auditoria:** tenant e empresa principal.
8. **Consolidado:** não há `todos`; o financeiro já é único no tenant.
9. **Contexto:** conta pela URL, empresa pelo servidor.
10. **Proteção:** escopo na consulta, FK composta, 404 e cenários 54, 108 e 112.

## 22. Validação independente

As três primeiras rodadas avaliaram a versão anterior. Achados sobre unidades foram superados pela seção 2.2.

Um agente que não participou do desenho confrontou os documentos com os dois pedidos, refez as contas e conferiu alegações no código.

**Primeira rodada: devolvido.** 2 problemas bloqueantes, 8 importantes e 10 menores.

| Achado | Correção |
| --- | --- |
| Taxa de duas unidades violava a chave da quitação | Uma quitação por lançamento (6.1) |
| Operações da empresa sem rota de escrita | Tabela de rotas (14) |
| Caixa da unidade não conseguia ajustar nem depositar | Permissões na unidade (14, P19) |
| Estorno de transferência virava entrada de caixa | Estorno segue a original (12) |
| Saldo inicial errado podia ficar sem correção | Ação Corrigir (4.6) |
| Devolução real reabria o título como vencido | Separada do estorno (4.6, P23) |
| Remover item apagava apropriação | Item com histórico não sai (6.4) |
| Depósito de várias unidades sumia da visão da unidade | Parte por unidade (7.4) |
| Dependências e etapas de cenários | 15 e 16 |
| Rateio da taxa real e fornecedor duplicado | 8.2 e 8.4 |

**Segunda rodada: sem bloqueantes.** Os achados anteriores foram dados como resolvidos, menos a devolução, resolvida em parte. Surgiram 7 pontos, 3 importantes e 4 menores, corrigidos nesta versão: contraparte e classificação da devolução, conta da empresa na rota da unidade, taxa cobrada sem configuração, ajuste posterior ao estorno, regras de Corrigir, alcance da inativação e o texto desta seção.

**Terceira rodada: sem bloqueantes nem importantes.** Os 7 pontos foram dados como resolvidos. Restaram 4 ajustes menores de texto na devolução (sinal nos relatórios, estorno depois de devolver, permissão e frases desatualizadas), incluídos nesta versão. O validador considerou o documento consistente para revisão com esses ajustes e dispensou nova rodada.

O validador não abriu o protótipo nem as fontes externas.

### Revisão de 01/01/2027

Um revisor novo, que não participou do desenho, confrontou os dois planos com os três pedidos, as imagens de referência e o código.

**Quarta rodada: devolvido.** 1 bloqueante, 6 importantes e 8 menores, todos corrigidos:

| Achado | Correção |
| --- | --- |
| **Bloqueante:** estornar baixa de cartão já cancelada em parte tirava o valor duas vezes | Recusa até estornar a devolução (4.6) |
| Devolução a descontar sem saída | Cancelar ou quitar por caixa (6.10) |
| Dívida mantida com desconto pela operadora | Recusada, com orientação (6.10) |
| Venda cancelada com saldo cobrado para sempre | Abatimento (6.10, P25) |
| Fundo Fixo impedia trocar a empresa principal | Não conta e muda junto (2.2) |
| Marca em empresa inativa e CHECK no SQLite | Só ativa, regra na Action (2.2) |
| Saldo inicial revelava o saldo | Oculto sem permissão (7.4) |
| Etapas impossíveis, correção de vencimento, campos das imagens e textos | 6.8, 10.5, 15 e 16 |

Ele conferiu como corretas as contas de 260 em 5x, 55,00 misto, 60,00 em duas baixas, 300/200/6/94 e 300 menos 6 menos 100, e a viabilidade da seção 2.2 no código.

**Quinta rodada: sem bloqueantes.** 1 importante e 5 menores, corrigidos: cancelar devolução não descontada desfaz o abatimento; `purpose` próprio para o abatimento; empresa ativada em tenant sem principal; caminho da contestação; etapas e referências.

**Sexta rodada, com contas a pagar e cartões: sem bloqueantes.** 7 importantes e 7 menores, corrigidos: crédito maior que a fatura, reembolso do emissor, estorno de parcela reduzida, unicidade por fechamento, acréscimos sem contagem dupla, ciclo do frete ligado e totais por cartão protegidos, além de datas, etapas e textos.

**Protótipo, revisão por execução.** Outro revisor testou a versão anterior com sequências combinadas, inclusive 32 aleatórias de até 60 passos. Encontrou 5 bloqueantes, 9 importantes e 11 menores. Os bloqueantes eram de estorno e devolução fora de ordem, e três mostraram regras que faltavam no plano: agora estão na 4.6, na 6.10 e nos cenários 189 a 194.

**Sétima rodada do plano: sem bloqueantes.** Os 14 pontos da sexta foram confirmados como resolvidos. Surgiram 1 importante e 3 menores, todos corrigidos: cancelar devolução já paga em parte (cenário 201), permissão do reembolso do emissor, etapa do cenário 200 e textos repetidos. O revisor considerou o documento consistente depois dessas correções, sem pedir nova rodada.

**Protótipo, segunda revisão por execução: sem bloqueantes.** Os 14 defeitos bloqueantes e importantes da primeira foram confirmados como corrigidos. Em 120 sequências aleatórias de até 80 passos, o total devido sempre foi igual às parcelas a faturar mais o saldo das faturas, sem título, fatura ou caixa negativo e sem despesa criada por fechamento ou pagamento. Surgiram 4 importantes e 6 menores, corrigidos depois e cobertos por testes automáticos meus, **sem nova revisão independente**: vencimento gravado na parcela, frete ligado, limite de crédito por cartão (cenário 202) e cartão inativo.
