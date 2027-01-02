# 008. Controle de cheques

Executa a parte de cheques da F17 do [plano 005](005-quitacoes-contas-e-cartoes.md) (seção 5.3). Este documento é o contrato entre as frentes: quem implementa uma parte não muda a fronteira sem registrar aqui.

## 1. Arquitetura

Cheque é um **instrumento**, não dinheiro. O título é quitado contra uma conta intermediária do sistema, e o banco só se move na compensação. Nada novo no motor: toda operação passa por `PostFinancialOperationAction` e todo desfazer por `ReverseFinancialOperationAction` ou `UndoSettlementAction`.

### 1.1 Contas do sistema, por empresa

Criadas no primeiro uso de um cheque numa baixa, como as contas de maquineta e de cartão. Conta nova do Prospera não nasce com elas.

| Chave técnica | Nome | Natureza | Saldo |
| --- | --- | --- | --- |
| `check_portfolio` | Cheques em carteira | `check_receivable` (Ativo) | Soma dos cheques Em carteira |
| `check_deposit` | Cheques depositados | `check_receivable` (Ativo) | Soma dos cheques Depositados. É o saldo bloqueado |
| `check_issued` | Cheques emitidos a compensar | `check_payable` (Passivo) | Menos a soma dos cheques Emitidos |

Nenhuma entra em Disponível. `finance:check` confere as três igualdades e `CheckPositionQuery::ensure()` as confere a cada gravação.

### 1.2 Estados

| Valor | Rótulo | Tipo |
| --- | --- | --- |
| `registered` | Cadastrado | Ambos. Sem efeito financeiro, disponível para uso |
| `in_hand` | Em carteira | Terceiro. Quitou um título a receber |
| `deposited` | Depositado | Terceiro |
| `endorsed` | Repassado a fornecedor | Terceiro. Quitou um título a pagar |
| `issued` | Emitido | Próprio. Quitou um título a pagar |
| `cleared` | Compensado | Ambos |
| `returned` | Devolvido | Ambos |
| `lost` | Perdido | Ambos |

Trocado, Estornado compensado e Estornado pago a fornecedor do Supera são **ocorrências** no histórico, não estados.

### 1.3 Transições e efeito

| Ação | De | Para | Movimento |
| --- | --- | --- | --- |
| Receber título | registered (terceiro) | in_hand | Baixa: + carteira |
| Pagar com próprio | registered (próprio) | issued | Baixa: − emitidos |
| Pagar com terceiro | in_hand | endorsed | Baixa: − carteira |
| Depositar | in_hand | deposited | `check_deposit`: − carteira, + depositados |
| Compensar terceiro | deposited | cleared | `check_clearing`: − depositados, + banco do depósito |
| Compensar próprio | issued | cleared | `check_clearing`: + emitidos, − banco do cheque |
| Transferir | registered, in_hand (terceiro) | igual | Nenhum. Só a custódia (conta atual) muda |
| Devolver, para a carteira | deposited, cleared, endorsed | in_hand | Estorna compensação e depósito, ou o pagamento ao fornecedor |
| Devolver, reabrindo o título | in_hand, deposited, cleared, endorsed, issued | returned | Estorna tudo, do mais recente ao mais antigo, até a baixa original |
| Devolver | registered | returned | Nenhum. Papel devolvido ao titular |
| Perdido | registered, in_hand, issued | lost | Estorna a baixa original, se houver |
| Estornar | deposited, cleared | anterior | Estorna só a última operação do cheque |
| Estornar | returned, lost | registered | Nenhum. O cheque volta a ficar disponível |
| Estornar baixa no título | in_hand, issued, endorsed | registered, registered, in_hand | O estorno de sempre |
| Excluir | registered sem ocorrência além do cadastro | | Nenhum |

- Estornar a baixa de um cheque já depositado, compensado ou repassado é recusado, com a orientação de desfazer antes em Controle de cheques. Corrigir segue a mesma regra.
- **Trocar** não existe como operação. É a correção da baixa (`replaces_id`), que já estorna com motivo e registra a nova forma com vínculo. Depois dela o cheque volta a Cadastrado, e Devolver registra a entrega do papel.
- O estorno segue na data original. Período bloqueado recusa, como no resto do sistema, inclusive transferir, devolver e registrar perda sem movimento. Só o cadastro do cheque aceita data em período bloqueado.
- A ocorrência tem a data informada. Nenhuma pode ser futura nem anterior à situação vigente. O cheque só Cadastrado aceita baixa com data anterior ao cadastro, para registros retroativos.

### 1.4 Uma baixa por cheque

`SettlementInput::byDate()` já divide formas de datas diferentes em baixas separadas. Passa a separar também **cada cheque**. Assim a devolução de um estorna só a parte dele, sem mexer no Pix ou no outro cheque do mesmo recebimento. O valor da linha é sempre o valor do cheque. Um cheque quita parcelas de um título só.

## 2. Banco

`financial_checks`: `account_id`, `company_id`, `kind` (`own`, `third_party`), `status`, `status_on`, `registered_on`, `good_on`, `financial_account_id` (próprio: conta bancária. Terceiro: conta atual, um Caixa), `bank_id`, `branch`, `account_number` (terceiro), `number`, `holder`, `amount`, `identity_key`, `receipt_payment_id`, `issue_payment_id` (baixas vigentes), `deposit_account_id`, `deposit_operation_id`, `clearing_operation_id` (vigentes), `version`, datas.

- `identity_key` única por empresa. Terceiro: banco, agência, conta e número. Próprio: conta financeira e número. Só letras e números, sem zeros à esquerda.
- CHECK no PostgreSQL: valor positivo, campos por tipo e coerência entre situação e vínculos.

`financial_check_occurrences`, imutável: `check_id`, escopo, `kind` (`registered`, `received`, `issued`, `endorsed`, `deposited`, `cleared`, `transferred`, `returned`, `lost`, `reversed`), `from_status`, `to_status`, `effective_on`, `operation_id`, `from_account_id`, `to_account_id`, `reason`, `reference`, `user_id`, `created_at`.

Os vínculos em `financial_checks` são só os vigentes. Para achar o cheque de uma baixa, depósito, compensação ou estorno em qualquer época, use `financial_check_occurrences.operation_id`.

## 3. API, em `@/financeiro/cheques`

| Rota | Corpo | Controller |
| --- | --- | --- |
| `GET /` | filtros `search` (número, titular ou contraparte)`, kind, status, bank_id, account, date_by (registered_on, good_on, status_on), from, to, sort, direction, per_page` | `CheckController@index` |
| `GET /opcoes` | devolve `{banks, cash_accounts, bank_accounts, today}` com `Option[]` | `CheckController@options` |
| `GET /disponiveis?use=receipt\|payment&search=` | cheques utilizáveis: recebimento traz terceiro `registered`. Pagamento traz próprio `registered` e terceiro `in_hand`. Devolve `{checks: []}` | `CheckController@available` |
| `GET /{id}` | dados, vínculos e ocorrências | `CheckController@show` |
| `GET /exportar/{pdf,csv}` | mesmos filtros | `CheckController@export` |
| `POST /`, `PATCH /{id}`, `DELETE /{id}` | campos do cheque (abaixo), `version` na edição | `CheckOperationController` |
| `POST /depositar` | `checks[], financial_account_id, effective_on, reference?` | `CheckOperationController` |
| `POST /compensar` | `checks[], effective_on, reference?` | idem |
| `POST /transferir` | `checks[], financial_account_id, effective_on` | idem |
| `POST /devolver` | `checks[], effective_on, reason, outcome` (`portfolio`, `reopen`) | idem |
| `POST /extraviar` | `checks[], effective_on, reason` | idem |
| `POST /estornar` | `checks[], reason` | idem |

Escritas em lote levam `submission_key` e `acknowledged`, são todas ou nenhuma, e erram em `checks.{índice}`. Campos do cheque: `kind, registered_on, good_on, financial_account_id, number, bank_id, branch, account_number, holder, amount`.

Linha da baixa: `settlement.payments.*.check`, com `{id}` ou `{new: {campos do cheque, sem amount}}`. O valor de um cheque novo é o `amount` da linha. O cheque novo nasce na mesma gravação da baixa: cancelar o formulário não deixa registro.

Linha de cheque em JSON (`index`, `show`, `available`): `id, version, kind, kind_label, status, status_label, status_on, registered_on, good_on, number, bank, bank_id, branch, account_number, holder, amount, financial_account_id, account_name, counterparty, entry {direction, installment_id, number} ou null, actions[]`. `actions` lista o que a situação e a permissão aceitam: `deposit, clear, transfer, return, lose, reverse, update, delete`.

## 4. Permissões

`account.checks.` seguido de `view, create, update, delete, deposit, clear, transfer, return, lose, reverse, export`. Cadastrar cheque dentro da baixa exige `create`. Devolver ou registrar perda que desfaz baixa exige também estornar naquele lado (`AuthorizeEntryAction`, `reverse`).

## 5. Travas

Submissão, lançamentos, operações, cartões, **cheques**, contas. `LockFinancialResourcesAction` recebe `checkIds` e inclui os cheques ligados às operações. Situação e vínculos são relidos depois da trava. As contas do sistema são garantidas antes dela, com savepoint e releitura em caso de corrida.

## 6. Limites desta entrega

- Um cheque quita um título. Cheque maior que o saldo depende de crédito de cliente, que é outro item da F17.
- Não há tela de fluxo de caixa no Prospera.
- Faturamento de cartão e quitação rápida em lote não aceitam cheque.
