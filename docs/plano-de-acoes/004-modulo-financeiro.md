# 004. Módulo financeiro: lançamentos, parcelas e parametrização

Situação: **planejamento encerrado em 01/01/2027 (F0)**. A execução está em [006](006-acompanhamento-financeiro.md). Data: 01/01/2027. Base auditada: commit `f5cc557`.

> **Complementado pelo [plano 005](005-quitacoes-contas-e-cartoes.md)**, que inclui quitações, contas financeiras, cartões, compensações e extratos. Onde houver divergência, vale o 005. As seções alteradas trazem este aviso.
>
> **Segunda revisão, 01/01/2027:** o financeiro é do tenant, sem estabelecimento. Onde este texto fala em estabelecimento, unidade, fuso da unidade ou `todos`, vale a seção 2.2 do 005. Entraram também competência e renegociação. Toda reversão de baixa é estorno (005, 6.10).

Como ler: as origens das regras estão marcadas.

| Marca | Significado |
| --- | --- |
| **[D]** | Definido pelo responsável do produto no pedido |
| **[R]** | Recomendação técnica deste plano, sujeita a aprovação |
| **[P]** | Pendente de decisão do produto |
| **[C]** | Pendente de validação com profissional contábil |

A auditoria foi feita por leitura do código. Nada foi executado nem medido: índices e comportamentos propostos serão provados nas etapas.

## 1. Resumo

1. **O movimento financeiro não existe.** Não há tabela, rota, tela ou relatório de títulos, parcelas, quitações, faturamento ou formas de pagamento. Não haverá migração de títulos antigos, e o modelo pode nascer correto.
2. **As fundações existem e serão preservadas:** itens, unidades, plano de contas, centros de custos, rateio em pontos-base, exigência contábil, pessoas, clientes, fornecedores, auditoria e contexto organizacional.
3. **Quatro pontos das fundações precisam de ajuste antes** (etapa E1): a proteção de classificação em uso só enxerga Itens; o item não aceita contas de Custo; contas novas nascem sem unidades de medida; o rateio está preso ao cadastro de itens.
4. **Modelo proposto:** um lançamento, com itens, rateio por item e parcelas. São quatro tabelas de movimento, mais formas de pagamento, parâmetros e contador de numeração.
5. **Quitação e renegociação ficam fora**, com encaixe definido: serão tabelas novas ligadas à parcela, sem refazer as atuais.
6. **As decisões de produto estão encerradas** na matriz única do plano 005, seção 18. As contábeis (C1 a C14) continuam abertas e condicionam só o uso com dados reais.

## 2. Diagnóstico e evidências

### 2.1 O que existe

| Recurso | Evidência | Avaliação |
| --- | --- | --- |
| Itens, por conta | `items` em `database/migrations/2026_12_28_000001_unify_item_catalog.php`; `app/Domains/Items/Domain/Models/Item.php` | Reaproveitar |
| Unidades de medida, por conta | `item_units` em `2026_12_27_000002`; `ItemUnit.php` | Reaproveitar. Contas criadas depois da migration não recebem nenhuma unidade |
| Plano de contas e centros de custos, por conta | `item_financial_references`; `ItemFinancialReference.php` | Reaproveitar. Árvore, natureza, classificação, situação e auditoria prontas |
| Rateio por item | `item_allocations.basis_points`; `ItemSettings::allocation` | Complementar. Valida 100% sem ponto flutuante, mas não calcula R$ e só atende Itens |
| Exigência contábil | `clients.accounting_requirements`; `AccountingModule`; tela Configurações > Contábil | Complementar com os novos módulos |
| Pessoa, cliente e fornecedor | `people` por conta; `customers` e `suppliers` por empresa, únicos por `(company_id, person_id)` | Reaproveitar. A mesma pessoa já pode ter os dois papéis sem cadastro duplicado |
| Colaboradores, por empresa | `employees` com chave `(id, company_id, account_id)` | Pode servir como vendedor |
| Contexto, permissões e auditoria | `OrganizationContext`, `config/permissions.php`, `AuditLog` | Reaproveitar sem mudança estrutural |
| Data de negócio por fuso | `app/Support/BusinessDate.php`; `establishments.timezone` | Reaproveitar. Falta aritmética de meses |
| Mídia | `media` aceita só imagens, com dimensões obrigatórias | Não atende anexos financeiros |
| Interface | `MainForm`, `MainTable`, `FormTable`, `Modal`, `SelectControl`, `MoneyInput`, `DateField`, `StatisticsCard` | Reaproveitar com quatro extensões (seção 9) |

### 2.2 O que não existe

Títulos a receber e a pagar, parcelamento, faturamento, quitação, renegociação, boleto, conciliação, formas de pagamento, contas bancárias, DRE, fluxo de caixa, inadimplência, vendedor como conceito e calendário de dias úteis.

### 2.3 Lacunas que afetam este módulo

| Nº | Achado | Consequência | Etapa |
| --- | --- | --- | --- |
| A1 | `ItemFinancialReference::isUsed()` consulta só `items` e `item_allocations`; `ItemUnit::ensureRemovable()` só `items` | Seria possível mudar a natureza de uma conta já lançada e alterar relatórios passados. A exclusão terminaria em erro bruto do banco | E1 |
| A2 | Por regra documentada em `contabil.md`, `Item::validateReferences` exige classificação igual ao lado do item, e `ListItemFormOptionsQuery` oferece só Receita e Despesa | Contas de **Custo** (4.3) nunca podem ser usadas. Um serviço prestado por terceiro entraria como despesa | E1 |
| A3 | Unidades padrão inseridas por migration só nas contas da época | Toda conta nova começa sem unidades, e o cadastro de itens depende delas | E1 |
| A4 | O plano 001 (10.4) e `contexto-organizacional.md` dizem que centro de custos é da empresa; `contabil.md` e o código dizem que é da conta | Contradição documental a encerrar antes de modelar | E0 |
| A5 | Escritas de Itens travam a linha da conta com `lockForUpdate` | Copiar isso faria todos os lançamentos da conta esperarem em fila | E5 |
| A6 | Não há controle geral de edição simultânea nem de envio repetido | Tolerável em cadastro, grave em valores | E5 |
| A7 | Fichas enviam `FormData`, e não há `max_input_vars` configurado (padrão do PHP: 1000) | Uma ficha grande teria campos descartados em silêncio | E6 |
| A8 | `MoneyInput` não expõe a mudança de valor | Sem isso não há total ao vivo | E4 |
| A9 | Não há aviso ao sair de uma ficha com alterações | Risco de perder um lançamento longo | E4 |
| A10 | O plano não tem conta redutora, e o modelo inicial não traz contas de desconto, juros ou multa | A classificação de descontos depende do contador | E3 |

A validação independente (frente 8) conferiu estes achados no código e apontou 21 correções, já incorporadas a esta versão.

## 3. Comparação com a referência

| Comportamento observado no Supera | Decisão |
| --- | --- |
| Ficha única com itens e parcelas | Adotar [D] |
| Uma linha por parcela na listagem, mesma ficha ao abrir | Adotar [D] |
| Centro de custos e rateio por item | Adotar [D] |
| Gerador com simulação, combinável com parcelas manuais | Adotar [D] |
| Campo "Intervalo de dias: 30" que produz 01/01, 01/02, 01/03, 01/04 | Não copiar. O rótulo diz dias e o resultado é mensal. Teremos duas opções explícitas [R] |
| Numeração 1/4 a 4/4 convivendo com uma 1/1 | Não copiar. Sequência única do lançamento [R] |
| Histórico | Excluído [D] |
| Campo Fatura | Não incluir (5.5) |
| Impostos, seguro, retenções e outros custos | Fora do escopo [D] |
| Totais por filtro acima da listagem | Adotar com os totais que já têm dado real [R] |

## 4. Princípios de modelagem

1. **Cada número tem uma só fonte.** Item é valor econômico, parcela é previsão e quitação será realização. Nenhum relatório soma duas delas.
2. **A parcela não conhece itens, e o item não conhece parcelas.** Os dois lados se encontram no lançamento.
3. **Cadastro sugere, lançamento registra.** Ao salvar, o lançamento guarda sua própria cópia do que foi herdado.
4. **O nome de um cadastro nunca decide comportamento.**
5. **Estado técnico é enum; opção de negócio é registro.**
6. **Dinheiro:** `decimal(14,2)` no banco, texto decimal no transporte e centavos inteiros no cálculo. O servidor calcula o valor oficial.
7. **Um só motor.** O futuro cadastro rápido chamará as mesmas Actions.

## 5. Estrutura proposta

### 5.1 Entidades

```text
Empresa / Estabelecimento
  └── financial_entries (lançamento: a receber ou a pagar)
        ├── contraparte: customers OU suppliers ──> people
        ├── financial_entry_items ──> items, item_units, plano de contas, employees
        │     └── financial_entry_item_allocations ──> centros de custos
        └── financial_installments ──> payment_methods
              └── (futuro) quitações, boletos, renegociação

Conta
  ├── payment_methods
  └── financial_parameters ──> plano de contas
```

`financial_entry_counters` guarda o último número por empresa. A linha é criada com inserção que ignora conflito e depois travada. É dado técnico, com exclusão justificada na auditoria.

Domínio novo: `App\Domains\Finance`. O domínio Items continua dono de itens e classificações.

### 5.2 `financial_entries`

> **Sem `establishment_id`.** `company_id` é preenchido pelo servidor, e entra `competence` (005, seções 2.2 e 6.6).
>
> `idempotency_key` e `request_hash` passam para uma tabela única do motor, e entra a coluna `origin`. Ver [plano 005](005-quitacoes-contas-e-cartoes.md), seções 2 e 4.5.

| Coluna | Regra |
| --- | --- |
| `account_id`, `company_id`, `establishment_id` | Obrigatórias, FK composta [R, P1] |
| `direction` | `receivable` ou `payable`. Enum técnico, imutável |
| `number` | Sequencial interno por empresa, gerado pelo sistema, único. Não é a chave primária |
| `document_number` | Texto opcional. Referência externa, sem unicidade |
| `issued_on` | Data de emissão, tipo `date` |
| `customer_id`, `supplier_id` | FK composta com a empresa. CHECK: receber exige cliente, pagar exige fornecedor |
| `gross_amount`, `discount_amount`, `net_amount` | Somatórios gravados pelo servidor. CHECK `net_amount = round(gross_amount - discount_amount, 2)`. O `round` é necessário: no SQLite dos testes, 0,40 - 0,10 difere de 0,30 |
| `notes` | Observações |
| `canceled_at`, `cancel_reason` | Cancelamento sem exclusão |
| `sequence_locked_at` | Momento em que a numeração das parcelas foi congelada (6.5) |
| `version` | Controle de edição simultânea |
| `idempotency_key`, `request_hash` | UUID da ficha, único por conta, e resumo do conteúdo enviado |

**Por que estabelecimento obrigatório [R, P1].** O plano 001 o previa como opcional. As listagens do projeto filtram por estabelecimentos autorizados: um lançamento sem unidade sumiria da visão de todos ou exigiria regra especial em cada consulta. O "hoje" que define vencida também depende do fuso da unidade. Empresa com uma só unidade não percebe o campo, e a responsável jurídica continua sendo a empresa.

**Contraparte.** O lançamento aponta para a relação comercial, e a pessoa vem dela. Nome e CPF/CNPJ não são copiados, porque a convenção do projeto os mantém em Pessoas. Boleto e nota fiscal futuros guardarão sua própria cópia do que foi emitido. Relação inativa não entra em lançamento novo, e os existentes continuam íntegros.

### 5.3 `financial_entry_items`

| Coluna | Regra |
| --- | --- |
| `entry_id`, `position`, colunas de escopo | Ordem estável |
| `item_id` | Vínculo com o item original |
| `description` | Cópia editável só nesta operação |
| `unit`, `unit_label` | Chave da unidade e abreviatura da época |
| `document_number`, `complement` | Opcionais |
| `seller_id` | `employees`, opcional [P5] |
| `quantity` | `decimal(15,4)`, maior que zero, até 999.999,9999 |
| `unit_price` | `decimal(16,4)`, com tela limitada a 2 casas nesta entrega |
| `gross_amount`, `discount_amount`, `net_amount` | Calculados no servidor. Mesmo CHECK com `round`; desconto entre zero e o bruto |
| `plan_id`, `plan_code`, `plan_name` | Vínculo vivo e retrato da época. Opcionais, salvo exigência em Contábil |
| `discount_plan_id`, `discount_plan_code`, `discount_plan_name` | Preenchidos só quando há desconto |

### 5.4 `financial_entry_item_allocations` e `financial_installments`

> `due_on` passa a ser o vencimento vigente, com `original_due_on` (005, 6.8). O índice por estabelecimento dá lugar a `(company_id, direction, due_on, id)`.
>
> `settled_amount` passa a entrar com a quitação. Ver [plano 005](005-quitacoes-contas-e-cartoes.md), seção 6.1.

**Rateio:** `entry_item_id`, `center_id`, `center_code`, `center_name`, `basis_points`, `net_amount`, `discount_amount`. Ou o item não tem rateio, ou soma exatamente 10000 pontos.

**Parcela:** `entry_id`, colunas de escopo e `direction` copiadas para índice, `sequence`, `due_on`, `amount` maior que zero, `description`, `document_number`, `payment_method_id` opcional.

Não serão criados agora `settled_amount`, situação de quitação, boleto ou conciliação: colunas sem quem as escreva tendem a ficar erradas. A seção 8 mostra como entram depois.

### 5.5 Conceitos resolvidos

> **Competência** foi confirmada, em mês e ano. **Forma prevista** passa a se chamar Forma de cobrança prevista. Ver 005, seções 2.1 e 6.6.

| Tema | Conclusão |
| --- | --- |
| **Número do lançamento** | `number` é gerado, sequencial por empresa, sob trava de contador. Nunca `max + 1` |
| **Número do documento** | Opcional no lançamento, no item e na parcela. Em contas a pagar, repetir o número para o mesmo fornecedor gera aviso discreto, sem bloquear [R] |
| **Data de emissão** | Obrigatória, separada de vencimento, quitação e `created_at` |
| **Data de competência** | Não existe. Há necessidade real: nota emitida em fevereiro referente a janeiro. Conforme pedido, **não foi adicionada**. Até decidir, a emissão faz esse papel. Pode entrar depois, preenchida com a emissão [P4, C] |
| **Faturamento** | Não existe no Prospera. O campo não será apresentado. Um futuro módulo de faturamento criará o lançamento e manterá o vínculo |
| **Vendedor** | Não existe. Recomendo usar Colaboradores, sem cadastro paralelo [P5] |
| **Forma prevista** | Pertence à **parcela**: entrada em Pix e saldo em boleto é caso comum. O gerador aplica uma forma a todas as que cria. Não quita nada [R] |
| **Rascunho** | Não haverá. O lançamento só é salvo completo |

### 5.6 `payment_methods`

> Revisto: `for_receipt`, `for_payment` e `settlement_effect` dão lugar a `receipt_behavior` e `payment_behavior`. Ver [plano 005](005-quitacoes-contas-e-cartoes.md), seção 5.

Por conta: `name`, `normalized_name` (único na conta), `for_receipt`, `for_payment`, `settlement_effect`, `active`.

- **Aplicabilidade em dois campos sim/não**, com ao menos um marcado. São independentes, e uma forma pode servir aos dois lados. A semântica dos campos do Supera é desconhecida e não foi presumida.
- **Comportamento (`settlement_effect`)** é pergunta explícita ao usuário: "Ao quitar com esta forma, entra ou sai dinheiro de caixa ou banco?". Valores técnicos: `cash` e `non_cash`. Permuta e compensação são `non_cash`. O código precisa saber executar cada efeito, por isso ele é enum; a lista de formas é livre. Um terceiro efeito, como a liquidação posterior de cartão, entra sem mudar os cadastros.
- Até existir quitação, o efeito é apenas cadastral e não movimenta nada.
- **Em uso:** não pode ser excluída nem mudar de efeito. Pode ser renomeada ou inativada. Inativa some dos novos lançamentos e continua nos antigos.
- **Sugestões:** botão "Adicionar sugestões" na listagem vazia, com seleção. Cria registros comuns, editáveis e excluíveis. Nada é imposto por migration.

Molde: Funções (nome normalizado, ativar e inativar), Unidades de medida (escopo e exclusão protegida) e Etiquetas ("inative em vez de excluir").

### 5.7 `financial_parameters`

> Ampliado para treze parâmetros, com rateio herdado ou próprio. Ver [plano 005](005-quitacoes-contas-e-cartoes.md), seção 6.5.

Por conta: `parameter` (chave técnica), `plan_id` com FK. Sem linha, não está configurado. Tabela em vez do JSON de `clients` porque precisa de FK, bloqueio de exclusão e consulta de uso.

| Parâmetro | Usado em | Classificações aceitas |
| --- | --- | --- |
| Descontos concedidos | Item de receita; futura quitação a receber | Receita ou Despesa [C] |
| Descontos obtidos | Item de despesa; futura quitação a pagar | Receita, Despesa ou Custo [C] |
| Juros recebidos | Futura quitação a receber | Receita |
| Juros pagos | Futura quitação a pagar | Despesa ou Custo |
| Multas recebidas | Futura quitação a receber | Receita |
| Multas pagas | Futura quitação a pagar | Despesa ou Custo |

A conta deve ser analítica, ativa, de Resultado e não marcada como repasse.

**Conta redutora sem mudar o plano [R].** O sinal vem da origem do valor, e não da conta: desconto concedido sempre diminui o resultado, desconto obtido sempre aumenta. A classificação da conta só define a seção em que aparece. O contador pode escolher dedução da receita ou despesa financeira sem nova arquitetura.

**Escopo [R].** Por conta, igual ao plano de contas.

## 6. Regras de negócio

### 6.1 Herança do item

Ao selecionar o item, a ficha recebe descrição, unidade, preço (`sale_price` ou `reference_cost`), plano e rateio do lado correspondente. O operador altera só aquela operação.

- Só entram itens ativos e habilitados para o lado do lançamento.
- Classificação inativa no cadastro não é herdada em silêncio: o campo mostra o erro e pede substituição.
- **Referência inativada depois** (item, plano, centro, vendedor, contraparte ou forma): aceita se já estava naquela mesma linha, recusada em linha nova ou em troca. Assim, corrigir um vencimento antigo nunca é impedido por cadastro inativo.
- Alterar o cadastro depois não muda lançamentos. Não há reaplicação automática.
- **Plano de contas** pode mudar naquela operação. A permissão `classify` só é exigida para trocar uma classificação herdada **válida**. Preencher um plano vazio, substituir um inativo e alterar o rateio fazem parte da edição comum, para não travar o operador. As opções são contas analíticas, ativas e compatíveis: Receita no receber; Despesa ou Custo no pagar [R]. Contas patrimoniais (imobilizado, empréstimo, repasse) dependem de [C2].
- O histórico guarda código e nome da época. Relatórios agrupam pelo vínculo e pela árvore atual, para que renomear uma conta não a divida em duas.

### 6.2 Valores

- Bruto = quantidade x unitário, arredondado uma vez para centavos (meio para cima).
- Líquido = bruto menos desconto. Total do lançamento = soma das linhas já arredondadas.
- Desconto é informado em R$ nesta entrega.
- Uma linha pode ter líquido zero, como um brinde com 100% de desconto. O **lançamento** não pode, pois não há parcela possível [R].
- Linha ou total acima de 999.999.999.999,99 é recusado no campo. O produto usa decimal exato (`brick/math`, hoje só dependência indireta, passará a ser declarada).

### 6.3 Desconto, juros e multa

> Juros, multa e desconto financeiro passam a ter campos na quitação. Ver [plano 005](005-quitacoes-contas-e-cartoes.md), seções 6 e 10.2.

| Momento | Desconto | Juros e multa |
| --- | --- | --- |
| **Lançamento** | Comercial: reduz o líquido do item | Não pertencem aqui |
| **Cobrança** | Condições como "2% até o vencimento" são evolução futura | Percentuais previstos são evolução futura |
| **Quitação** | Financeiro: não altera o item nem o valor original | Pertencem aqui |

- Desconto zero nunca exige configuração [D].
- Desconto maior que zero sem configuração válida bloqueia o salvamento, no servidor, com erro em `items.N.discount` [D]: "Configure a classificação de descontos em Configurações > Financeiro antes de informar este valor."
- O mesmo validador atenderá juros e multas na quitação. Nesta entrega os quatro parâmetros são cadastráveis e testados no domínio, sem campo na ficha.
- **Conta inativada:** enquanto apontada por um parâmetro, a inativação é recusada, com orientação para substituí-la antes. Se ainda assim ficar incompatível, a operação valida de novo e recusa.
- Trocar o parâmetro não reclassifica o passado. Na edição de uma linha, desconto igual ou menor mantém a conta gravada, mesmo que o parâmetro tenha sido removido. Desconto novo ou maior exige parâmetro válido, e a linha passa a usar a conta vigente.

### 6.4 Centro de custos e rateio

| Operação | Centro de custos |
| --- | --- |
| Item | Herdado do cadastro, alterável na operação |
| Desconto do item | Sempre o mesmo rateio do item |
| Desconto, juros e multa na quitação | Herdado do lançamento, ponderado pelo líquido. Rateio próprio será decidido na etapa de quitação |

- Opcional, salvo quando exigido em Configurações > Contábil. `AccountingModule` ganha Contas a receber e Contas a pagar.
- **Base:** valor líquido. O desconto é distribuído com os mesmos pesos, e bruto por centro é a soma dos dois.
- **Centavos:** método do maior resto; empate pela ordem da linha. A soma sempre fecha.
- **Entrada por percentual** com R$ calculado ao lado. Entrada por valor fica para evolução: R$ 633,33 de R$ 1.900 é 33,3332%, que duas casas não representam [P7].
- Centro inativo é recusado em linha nova e preservado na linha que já o tinha.

Exemplo: R$ 700,00 com Eventos 60% e Administrativo 40% grava R$ 420,00 e R$ 280,00.

### 6.5 Parcelas

- **Uma ou várias, sempre na mesma estrutura.** À vista é uma parcela. Ao adicionar manualmente, o valor já vem com o que falta distribuir.
- **A soma deve ser igual ao líquido.** A ficha mostra "Restante" ou "Excedente" o tempo todo, e o servidor recusa diferença com erro em `installments`.
- **Gerador:** primeiro vencimento, quantidade, periodicidade (mensal ou a cada N dias), valor a distribuir (sugere o restante), descrição base e forma prevista.
- **Simular não grava.** Gerar acrescenta à ficha, e só Salvar persiste. Parcelas geradas são editáveis antes e depois.
- **Centavos:** as primeiras parcelas recebem 1 centavo a mais. R$ 100,00 em 3 = 33,34 + 33,33 + 33,33 [R].
- Valor que geraria parcela zerada é recusado.
- Limite técnico sugerido: 120 parcelas por lançamento [P6].

**Datas.** Mensal calcula sempre a partir do primeiro vencimento, nunca da parcela anterior:

| Primeiro vencimento | Resultado |
| --- | --- |
| 30/01/2027 | 28/02, 30/03, 30/04 |
| 31/01/2027 | 28/02, 31/03, 30/04 |
| 31/01/2028 (bissexto) | 29/02, 31/03, 30/04 |

Primeiro vencimento em 28/02 gera dia 28. Não há regra de dias úteis nem calendário de feriados no projeto. Os horários das unidades não servem para isso. Nenhum ajuste será feito sem aprovação.

**Numeração [R].** Sequência única do lançamento: no exemplo 1 x 500 + 4 x 50, as parcelas são 1/5 a 5/5.

- Ordem por vencimento; em empate, a ordem da ficha.
- Salvar renumera em duas passadas, com faixa temporária negativa, para não colidir com o índice único.
- O primeiro boleto, quitação ou conciliação grava `sequence_locked_at`. O congelamento é **definitivo**, mesmo após estorno.
- Depois de congelar, novas parcelas entram no fim, números removidos não são reutilizados e o total exibido é o maior número. Documento já emitido guarda sua própria cópia do texto.

**Descrição [R].** O operador informa "Campanha Natalina", e a tela exibe "Campanha Natalina, parcela 1/5". O número não é gravado dentro do texto, para não ficar errado após renumerar. Parcelas individuais aceitam descrição própria. Sem número de documento informado, exibe-se a referência 1/5. Os exemplos do pedido usam travessão, que a convenção do projeto proíbe em textos.

### 6.6 Situação da parcela

> Substituído pelo 005, seção 6.7.

"Em aberto" e "Vencida" são calculadas; "Cancelada" vem do lançamento. Vencida é `due_on` anterior a hoje **no fuso do estabelecimento**. Vencer hoje não é estar vencida. Parcial e quitada chegam com a quitação. Não há rotina noturna para mudar situação. No consolidado, cada unidade é comparada com o seu próprio dia, agrupando por fuso no SQL, como já faz `ListTimezoneDatesQuery` em Colaboradores.

## 7. Integridade na edição

### 7.1 Matriz

> Estabelecimento sai da tabela "Demais campos". Vencimento de parcela salva só muda por Reparcelar. As linhas de quitação valem já, com detalhes no [plano 005](005-quitacoes-contas-e-cartoes.md), seção 6.4.

| Situação | Valor e vencimento da parcela | Descrição | Remover parcela | Itens, líquido, contraparte | Cancelar lançamento |
| --- | --- | --- | --- | --- | --- |
| Em aberto | Sim | Sim | Sim | Sim | Sim |
| Parcialmente quitada | Não | Sim | Não | Não | Não, antes estornar |
| Quitada | Não | Sim | Não | Não | Não, antes estornar |
| Boleto ou cobrança emitida | Não, antes baixar ou alterar o boleto | Interna | Não | Não | Não, antes baixar |
| Conciliada | Não, antes desfazer a conciliação | Sim | Não | Não | Não |
| Renegociada | Não | Não | Não | Não | Não |
| Documento fiscal vinculado [C5] | Conforme regra fiscal | Sim | Não | Não | Não, antes cancelar o documento |
| Cancelada | Não | Não | Não | Não | Já cancelado |

Demais campos:

| Campo | Regra |
| --- | --- |
| Estabelecimento e direção | Imutáveis. Corrigir exige cancelar e lançar de novo |
| Data de emissão | Editável enquanto nenhuma parcela estiver bloqueada |
| Forma prevista e número do documento da parcela | Seguem valor e vencimento |
| Número do documento do lançamento, complemento e vendedor | Editáveis, salvo documento fiscal, renegociação ou cancelamento |
| Observações | Sempre editáveis, salvo cancelamento |

Uma parcela bloqueada não trava as demais em aberto: elas podem ser redistribuídas desde que o líquido não mude. Reclassificar plano ou centro após quitação é [C4].

Nesta entrega só existem as situações Em aberto e Cancelada. As outras linhas definem o contrato para os próximos módulos.

### 7.2 Como o bloqueio funciona

Um contrato `InstallmentLockSource`, registrado por tag como o `MediaUsageChecker` já existente, devolve motivos de bloqueio por parcela. Quitação, boleto e conciliação registrarão os seus. A Action consulta todos depois de travar o lançamento, e a resposta da ficha traz os motivos para a interface. Os testes registram uma fonte simulada para provar o bloqueio desde já.

### 7.3 Gravação

> Ordem de travas e repetição de envio ampliadas no [plano 005](005-quitacoes-contas-e-cartoes.md), seção 4.5.

1. Transação auditada (`AuditLog::transaction`): tudo ou nada.
2. Ordem de travas. **Criar:** conta (compartilhada), relação comercial (compartilhada, revalidando se está ativa), contador da empresa. **Editar:** conta (compartilhada), lançamento (exclusiva), relação se mudou. Isso complementa a ordem empresa, unidade, registro de `arquitetura.md`.
   - Lançamentos simultâneos convivem na conta. Criações da **mesma empresa** esperam pelo contador até o fim da transação, por isso ele é o último passo antes de inserir.
   - Convites, cargos e Itens travam a conta de forma exclusiva, e esperam ou fazem esperar. O ensaio em PostgreSQL medirá essa espera e a ausência de bloqueio mútuo.
3. `version` divergente responde 409, sem apagar o que foi digitado.
4. `idempotency_key` repetida com o mesmo conteúdo, direção e unidade devolve o lançamento já criado, após autorizar de novo. Conteúdo diferente responde 409. A violação de unicidade é tratada fora da transação interna. Tentativa recusada com 422 não gasta a chave.
5. Itens e parcelas são sincronizados **por ID**. Nunca apagar e recriar, pois a parcela terá vínculos externos.
6. ID de outro lançamento, empresa ou conta responde 404.
7. Cancelar exige motivo, não apaga e encerra todas as parcelas. Não há exclusão física de **lançamento** [R]. Parcela em aberto pode ser removida da ficha, com registro na auditoria.

## 8. Encaixe futuro de quitação e renegociação

> Substituído pelo [plano 005](005-quitacoes-contas-e-cartoes.md), seções 6 e 10. Reagendar o saldo está na 6.8; renegociar com acréscimo continua fora. Não haverá cadastro rápido separado.

- **Quitação:** tabela própria com N registros por parcela, data, valor, forma efetiva, efeito vigente, juros, multa, desconto e estorno. R$ 380,00 recebe 200,00 e 180,00 sem criar parcelas.
- `settled_amount` entra na parcela com padrão zero, em migration aditiva, alterado só pela Action de quitação.
- **Apropriação por plano e centro:** uma quitação é distribuída pelas linhas de rateio do lançamento, sempre sobre o **saldo restante** de cada linha, com maior resto. Assim o último pagamento zera tudo.
- **Renegociação:** as parcelas de origem ficam preservadas e bloqueadas, e as novas apontam para o acordo.
- **Cadastro rápido:** chamará a mesma Action de criação. Nenhum requisito foi presumido.

## 9. Experiência e componentes

> Ampliado pelo [plano 005](005-quitacoes-contas-e-cartoes.md), seção 10.

Protótipo navegável, com dados fictícios: <https://claude.ai/artifact/NhLV4uTFGwK3AVDVUxE9NR>. Ele demonstra fluxo e organização; os componentes reais prevalecem nos detalhes.

### 9.1 Ficha

Uma página rolável, sem abas internas, porque abas escondem erros e totais: Dados gerais, Itens, Parcelas, Observações e rodapé com Cancelar e Salvar.

- **Dados gerais:** Contraparte com busca no servidor, número do documento, emissão. O rótulo é "Contraparte" nos dois lados [D].
- **Itens:** tabela com bruto, desconto, líquido, plano e centros. Edição em modal largo, com o rateio **dentro do mesmo modal**. Classificação diferente do cadastro recebe a marca "Alterado neste lançamento".
- **Parcelas:** adicionar, gerar e remover. Restante sempre visível.
- **Erros:** no campo, com o estilo atual (12 px, `#f6504d`). Resumo curto no topo leva ao primeiro erro.
- **Anexos:** etapa posterior, após o primeiro salvamento (E8).

### 9.2 Listagem

Contas a receber e Contas a pagar são a mesma tela com direção diferente. Colunas: vencimento, contraparte, parcela, documento, forma prevista, valor, situação. Totais do **filtro inteiro**: previsto, em aberto, vencido. Vencido é parte do em aberto, e a tela deixa isso claro. Recebido, acréscimos e descontos de quitação só aparecem quando existirem.

Editar qualquer parcela abre o mesmo lançamento com a linha destacada. Voltar preserva filtros, página, rolagem e foco, como `RecordTabs` já faz. Haverá endereço direto com `?parcela=`.

### 9.3 Extensões de componentes

| Componente | Extensão | Motivo |
| --- | --- | --- |
| `MoneyInput` | `onValueChange` | Totais ao vivo |
| `SelectControl` | `onSearch` | Milhares de contrapartes |
| `FormTable` | Rodapé por coluna e linha destacada | Totais alinhados e parcela de origem |
| `MainTable` | Alinhamento por coluna e faixa de totais | Valores à direita e resumo |
| `RecordTabs` | Aviso de alterações não salvas | Preservar o digitado |
| `ItemAllocationTable` e `ItemAllocationEditor` | Mover para área compartilhada, com coluna R$ opcional | Um só rateio na interface |
| `useApiForm` | Envio em JSON, hoje só `FormData` | Evitar descarte de campos (A7) |

As chaves de erro continuam as mesmas.

### 9.4 Menu

Grupo **Financeiro** com Contas a receber e Contas a pagar. **Formas de pagamento** em Cadastros. **Financeiro** em Configurações, ao lado de Contábil. Contábil responde "o que é obrigatório", e Financeiro responde "onde classificar".

### 9.5 Auditoria das listas fixas

| Local | Veredito |
| --- | --- |
| Unidades, funções, departamentos, etiquetas, cargos, planos e centros | Conforme: vêm do banco |
| Natureza, classificação, situação, módulos, pessoa física ou jurídica, UF, dias da semana | Estado técnico ou domínio legal: manter |
| `ContactType` (7 tipos fixos, com "cobrança") | Limítrofe: mistura canal com finalidade de negócio. Tratar fora deste plano |
| `Company::TAX_REGIMES` (4 opções) | Limítrofe: domínio legal, mas falta imune ou isenta, comum em associações. Tratar fora deste plano |
| Redes sociais institucionais | Limítrofe aceitável: depende de domínio validado |

Nenhuma violação clara nos cadastros financeiros atuais.

## 10. Relatórios: contrato de leitura

> Substituído pelo [plano 005](005-quitacoes-contas-e-cartoes.md), seção 12.

Não há relatório hoje. Este contrato evita duplicidade quando forem construídos.

| Medida | Fonte única | Data |
| --- | --- | --- |
| Receita ou despesa bruta, por plano | `financial_entry_items.gross_amount` | Competência (hoje, emissão) |
| Desconto comercial | `financial_entry_items.discount_amount` por conta de desconto | Competência |
| Item sem plano | Aparece como "Não classificado" | Competência |
| Resultado por centro | Rateio; item sem rateio aparece como "Não classificado" | Competência |
| Previsão de caixa | `financial_installments.amount` (futuro: menos quitado) | Vencimento |
| Inadimplência | Parcela em aberto vencida | Vencimento |
| Realização | Futuras quitações com efeito `cash` | Quitação |
| Juros, multas e descontos financeiros | Futuras quitações | Quitação |

Regras: nunca somar após juntar itens com parcelas; cancelados ficam fora; filtros por item, plano ou centro na listagem de parcelas usam `EXISTS`; totais do lançamento servem para conferência.

**Prova com R$ 1.900,00 em 5 x 380,00:** resultado 1.900,00 na competência; previsão de 380,00 em cada vencimento; após receber 200,00 e 180,00 na primeira, caixa 380,00, saldo 1.520,00 e resultado ainda 1.900,00. Em nenhum relatório aparece 9.500,00.

## 11. Segurança, permissões e desempenho

> Rotas e permissões passam para o tenant. A matriz completa de permissões está no [plano 005](005-quitacoes-contas-e-cartoes.md), seção 14.

- **Escopo:** rotas em `/contas/{conta}/estabelecimento/{unidade}/contas-a-receber` e `contas-a-pagar`. `todos` é somente leitura. Toda consulta filtra por conta e estabelecimentos autorizados antes de paginar.
- **Permissões:** `account.receivables.*` e `account.payables.*` com `list`, `view`, `create`, `update`, `cancel` e `classify` (trocar plano herdado válido), alvos empresa e estabelecimento. `account.payment-methods.*` e `account.financial-settings.view|update` no alvo conta. Cargos personalizados não recebem nada automaticamente.
- **Opções da ficha** (itens, planos, centros, contrapartes, formas) vêm de consultas do próprio módulo, autorizadas pela permissão do lançamento. As permissões atuais desses cadastros são de conta ou de empresa, e o operador de unidade receberia 403. A busca de contraparte mostra só nome e documento mascarado das relações ativas da empresa, mesmo a quem não acessa a ficha de Clientes. É uma ampliação de visibilidade deliberada, sujeita à sua aprovação.
- **Auditoria:** evento do lançamento com resumo de itens e rateio; evento próprio por parcela alterada. Na criação e na renumeração, as parcelas são gravadas em lote com um registro explícito, porque o Eloquent geraria um evento por parcela. `version`, `idempotency_key` e `request_hash` entram em `unauditedFields()`.
- **Desempenho:** paginação atual mantida (a auditoria já foi medida com 1 milhão de linhas neste padrão). Índices candidatos, a confirmar por `EXPLAIN`: parcelas por `(establishment_id, direction, due_on, id)`, única `(entry_id, sequence)`, junção de 1 para 1 com o lançamento para excluir cancelados, lançamentos por `(company_id, customer_id)` e `(company_id, supplier_id)`. Totais em uma agregação com o mesmo critério da página. Número constante de consultas por página.

## 12. Etapas

> Substituído pelo [plano 005](005-quitacoes-contas-e-cartoes.md), seção 15, que mostra a correspondência entre E0 a E9 e F0 a F18.

Cada etapa é uma entrega revisável. A aprovação por etapa foi substituída pelo ciclo de quatro responsabilidades do [acompanhamento](006-acompanhamento-financeiro.md).

| Etapa | Conteúdo | Depende de |
| --- | --- | --- |
| **E0. Decisões** | Respostas da seção 15 e correção dos documentos contraditórios (A4) | Você |
| **E1. Fundações** | Contrato de uso de classificações e unidades, incluindo os marcadores de repasse e transitória; **mudança da regra** de `contabil.md` para aceitar Custo no lado despesa; `CostCenterAllocation` e `Money` extraídos do código atual; sugestões de unidades para contas novas | E0 |
| **E2. Formas de pagamento** | Tabela, CRUD, sugestões, ajuda e tour. A proteção de forma em uso é completada na E5 | E0 |
| **E3. Configurações > Financeiro** | Parâmetros, validação, bloqueio de inativação, ajuda e tour | E1 |
| **E4. Componentes** | Extensões da seção 9.3, sem mudar telas atuais | E0 |
| **E5. Motor do lançamento** | Tabelas, Actions, rateio, parcelas, simulação, bloqueios, concorrência e novos casos de `AccountingModule` | E1, E2, E3 |
| **E6. Ficha** | Cadastro e edição de receber e pagar, ajuda e tour | E4, E5 |
| **E7. Listagem** | Uma linha por parcela, totais, filtros, destaque, menu, ajuda e tour | E6 |
| **E8. Anexos** | Armazenamento privado para PDF e imagens | E6 |
| **E9. Homologação** | Roteiro da seção 14, medições e ajustes | E7 |

De E5 a E7, uma chave de configuração mantém rotas e menu desligados até a conclusão da E7. E2 e E4 podem correr em paralelo à E1. Depois, em planos próprios: quitação, renegociação, cadastro rápido e relatórios.

### Migração e rollback

- Só migrations aditivas. Nenhuma tabela atual é recriada, e nenhum dado existente é convertido.
- Reversão enquanto as tabelas estiverem vazias: remover tabelas. Com dados, `down()` recusa e orienta restaurar backup, como já faz `2026_12_28_000001`.
- O CI só testa o rollback da última migration, em banco vazio. Cada etapa provará também atualização de um banco com dados sintéticos e reversão das suas migrations.
- Retorno operacional: a mesma chave desliga rotas e menu sem perder dados. Retirar permissões não basta, pois a sincronização as devolve ao Administrador.
- Na E1, aceitar Custo amplia opções e não altera itens existentes.

## 13. Cenários e critérios de aceite

> Continuam válidos. Os cenários 40 a 211 estão no [plano 005](005-quitacoes-contas-e-cartoes.md), seção 16.

Nível: **U** domínio, **F** requisição em SQLite, **PG** PostgreSQL isolado, **N** navegador.

| Nº | Cenário | Resultado esperado | Nível |
| --- | --- | --- | --- |
| 1 | Receita com uma parcela | 1 lançamento, 1 item, 1 parcela igual ao líquido, 1 linha na listagem | F, N |
| 2 | Despesa simples | Só fornecedores como contraparte; não aparece em contas a receber | F, N |
| 3 | Vários itens | Líquido é a soma exata das linhas; valor enviado pelo cliente é ignorado | U, F |
| 4 | Herança do item | Unidade, valor, plano e rateio iguais aos do cadastro | F, N |
| 5 | Rateio alterado na operação | 60/40 de 700,00 grava 420,00 e 280,00; cadastro e outros lançamentos intactos | F |
| 6 | Desconto sem configuração | 422 em `items.0.discount` com a mensagem definida; nada gravado | F, N |
| 7 | Desconto zero sem configuração | Salva | F |
| 8 | Desconto com configuração | Salva com `discount_plan_id` e retrato da conta | F |
| 9 | Juros e multas | Validador recusa valor positivo sem parâmetro e aceita zero; ficha não mostra os campos | U |
| 10 | Forma personalizada | Criada na tela, aparece na parcela do lado compatível sem alterar código | F, N |
| 11 | Forma não monetária | Lançamento salvo sem movimentação; nenhuma regra lê o nome | F |
| 12 | Inativar forma usada | Some dos novos, aparece no antigo; exclusão recusada com orientação | F |
| 13 | Parcelas iguais | 700,00 em 5 gera 5 x 140,00; simular não grava nada | U, F |
| 14 | Parcelas diferentes | Aceitas se somarem o líquido; 1 centavo de diferença é recusado | F |
| 15 | Manuais e geradas | 500,00 + 4 x 50,00 = 700,00, numeradas 1/5 a 5/5. Ajustar data, valor e descrição na simulação se reflete no que é gravado | F, N |
| 16 | Centavos | 100,00 em 3 soma 100,00; 0,02 em 3 recusado; varredura de valores e quantidades sempre fecha | U |
| 17 | Meses curtos | Tabela da seção 6.5, incluindo bissexto | U |
| 18 | Listagem individual | 1.900,00 em 5 mostra 5 linhas de 380,00 com vencimentos próprios | F, N |
| 19 | Mesma ficha | As 5 parcelas abrem o mesmo lançamento, com a escolhida destacada; voltar mantém filtro e página | F, N |
| 20 | Parcela bloqueada | Com fonte simulada: alterar valor, vencimento, remover ou cancelar é recusado; demais seguem editáveis | F |
| 21 | Sem duplicidade | 2 itens x 5 parcelas: totais 1.900,00 por item, parcela, plano e centro | F, PG |
| 22 | Histórico preservado | Renomear conta, item ou unidade não muda o retrato; conta usada não muda de natureza nem é excluída | F |
| 23 | Isolamento | IDs de outra conta, empresa ou unidade respondem 404 na leitura e na escrita, em cada referência | F |
| 24 | Quitação parcial futura | Ensaio descartável com 200,00 + 180,00 mantém 5 parcelas e zera o saldo, só com migration aditiva | PG |
| 25 | Edição simultânea | Segunda gravação responde 409 e preserva o digitado | F, PG |
| 26 | Envio repetido | Mesma chave cria um só lançamento, também em paralelo | F, PG |
| 27 | Falha no meio | Erro na última parcela não deixa lançamento, item nem auditoria | F |
| 28 | Parâmetro inativado | Inativação recusada enquanto a conta estiver configurada | F |
| 29 | Ficha no limite | 120 parcelas e 50 itens com rateio chegam completos ao servidor | F, N |
| 30 | Volume | Listagem com 500 mil parcelas: consultas constantes por página, tempos e planos registrados | PG |
| 31 | Conta de Custo | Item e despesa aceitam conta 4.3; receita recusa | F |
| 32 | Descrição e documento por parcela | Cada parcela guarda os seus; em branco, mostra 1/5 | F, N |
| 33 | Cancelamento | Exige motivo; parcelas saem dos totais e do vencido; registro continua consultável | F, N |
| 34 | Numeração | Inserir, remover e empatar vencimento renumera sem colisão; após congelar, nada muda de número | F, PG |
| 35 | Edição com cadastro inativo | Alterar vencimento de lançamento com item, plano e vendedor inativos é aceito | F |
| 36 | Desconto em edição | Igual ou menor mantém a conta; maior sem parâmetro é recusado | F |
| 37 | Sem `classify` | Operador troca plano inativo e preenche vazio; trocar plano válido é recusado | F |
| 38 | Fusos no consolidado | Duas unidades em fusos diferentes têm "vencida" correta na virada do dia | F, PG |
| 39 | Documento repetido do fornecedor | Aviso exibido e salvamento permitido | F, N |

## 14. Homologação

1. Conta sintética com uma empresa e outra com duas empresas e três unidades.
2. Roteiro do operador: receita à vista, campanha em 5 parcelas, entrada com saldo parcelado, despesa com dois itens e rateio, desconto sem e com configuração, edição e cancelamento.
3. Validação visual em 1440, 390 e 320 px, e percurso completo só com teclado.
4. Conferência dos totais contra planilha, com a pessoa do financeiro.
5. Validação contábil das classificações antes de usar dados reais.
6. Aceite por etapa, registrado neste documento.

## 15. Decisões

> A matriz única e atual está no [plano 005](005-quitacoes-contas-e-cartoes.md), seção 18. Esta fica como registro da primeira frente.

### Do produto

| Nº | Decisão | Recomendação | Afeta |
| --- | --- | --- | --- |
| **P1** | Estabelecimento obrigatório no lançamento? | **Sim.** Preenchido pela unidade aberta | Tabelas, listagem |
| **P2** | Centro de custos por conta ou por empresa? | **Conta**, como está. O lançamento já separa por empresa | Documentos; mudar custaria refazer Itens |
| **P3** | Forma prevista na parcela? | **Sim** | Tabelas |
| **P4** | Incluir data de competência agora? | **Sim, opcional na tela e sugerida pela emissão**, se o contador confirmar o uso | Tabelas, DRE |
| P5 | Vendedor é um Colaborador? | Sim | Item do lançamento |
| P6 | Limite de 120 parcelas? | Sim. Contratos de 360 exigem ajuste | Gerador |
| P7 | Rateio por valor em R$ já na primeira entrega? | Não, só percentual | Rateio |
| P8 | Centavo extra nas primeiras parcelas? | Sim. A alternativa é a última | Gerador |
| P9 | Numeração única 1/5 a 5/5? | Sim | Parcelas |
| P10 | Anexos depois da listagem? | Sim | E8 |

### Contábeis

| Nº | Questão | Bloqueia |
| --- | --- | --- |
| C1 | Desconto concedido é dedução da receita ou despesa financeira? Obtido é receita ou redução de custo? A mesma conta serve ao comercial e ao financeiro? | Uso real da E3; não bloqueia o código |
| C2 | Compra de imobilizado, estoque, empréstimo e repasse entra por contas a pagar? Com quais contas? | Ampliação da E5 |
| C3 | Competência por data única basta ou há receita diferida? | P4 e DRE |
| C4 | Pode reclassificar após quitação? Haverá fechamento de período? | Quitação |
| C5 | Efeito do documento fiscal sobre edição e vencimento | Módulo fiscal |
| C6 | Juros capitalizáveis e separação de multa fiscal e contratual | Quitação |

## 16. Riscos

| Risco | Tratamento |
| --- | --- |
| Classificação alterada com lançamentos existentes | E1 antes de qualquer tabela que aponte para o plano |
| Bloqueio mútuo entre lançamento e configuração | Ordem única de travas e ensaio em PostgreSQL |
| Valor somado em dobro | Contrato da seção 10 e cenário 21 |
| Desconto comercial classificado errado | Validação C1 antes de dados reais |
| Ficha longa e cansativa | Protótipo aprovado antes da E6 e teste com operador real |
| Regressão em Itens ao extrair o rateio | `ItemCatalogTest` passa sem alteração de regra |
| Crescimento silencioso do escopo | Tributos, cobrança bancária e quitação só em planos próprios |

## 17. Ficha do módulo

> Respostas 1, 2, 4 a 6, 8 e 9 substituídas pela seção 21 do 005.

Respostas ao [checklist de módulos](../convencoes/checklist-modulos.md):

1. **Proprietário:** lançamento, itens e parcelas pertencem à empresa, com estabelecimento de origem. Formas e parâmetros pertencem à conta.
2. **Nó e alvos:** lançamento no estabelecimento, com permissões em empresa ou estabelecimento. Formas e parâmetros na conta.
3. **Compartilhamento:** itens, classificações, formas e pessoas são da conta. Lançamentos nunca são compartilhados entre empresas.
4. **Uso:** qualquer estabelecimento ativo autorizado.
5. **Leitura:** `list` e `view` no escopo da atribuição.
6. **Escrita:** `create`, `update`, `classify` e `cancel`, sempre em uma unidade.
7. **Auditoria:** eventos com empresa e estabelecimento do lançamento.
8. **Consolidado:** somente leitura, pelos estabelecimentos autorizados.
9. **Contexto:** pela URL, no grupo de estabelecimento.
10. **Proteção:** consulta com escopo, FK composta, resposta 404 e cenário 23.
