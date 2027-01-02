# 007. Integração contábil futura

Registro de planejamento. **Nada daqui está implementado nem autorizado.** Guarda o pedido e as condições para quando a frente for aberta. Os planos [004](004-modulo-financeiro.md) e [005](005-quitacoes-contas-e-cartoes.md) seguem como fonte do financeiro atual.

Marcações: **[D]** determinado pelo responsável, **[R]** recomendação, **[P]** pendente.

## Objetivo

Exportar lançamentos contábeis do Prospera para o sistema usado pela contabilidade do cliente, sem digitação repetida e sem reconhecer a mesma receita ou despesa duas vezes [D].

Sistemas previstos [D]: **Domínio Sistemas**, **SCI**, **Fortes**, **Cordilheira** e **Contabit**.

## O que a integração precisa considerar

| Tema | Regra |
| --- | --- |
| Vinculação do plano de contas [D] | Cada plano de contas analítico do Prospera aponta para o código usado no sistema de destino, por empresa e por sistema. Centro de custos, contas financeiras e contraparte seguem o mesmo caminho quando o destino exigir [R]. Sem vínculo, a exportação é recusada com a lista do que falta |
| Layouts versionados [D] | Cada sistema tem um layout com versão própria. Mudança do fabricante vira versão nova. O arquivo guarda o layout e a versão que o gerou, e um arquivo antigo pode ser gerado de novo igual |
| Lançamentos contábeis [D] | Camada própria entre o financeiro e o arquivo: débito, crédito, data, competência, histórico e origem. O layout só formata, e nenhuma regra contábil fica nele [R] |
| Histórico de exportações [D] | Cada lote guarda empresa, período, sistema, layout, quantidade, totais, arquivo, resumo criptográfico do conteúdo, autor e data. Lote não é alterado: é cancelado ou substituído por outro, com motivo [R] |
| Sem duplicidade [D] | Cada fato gera um lançamento com chave estável, e um fato já exportado não entra em outro lote, salvo reexportação explícita. Estorno depois da exportação gera lançamento de reversão, sem mudar o que já saiu [R] |

## Onde a duplicidade pode nascer

O financeiro já separa o título da movimentação de dinheiro. A camada contábil precisa manter essa separação:

- **Lançamento e baixa.** A receita ou a despesa é reconhecida uma vez. A baixa só troca a dívida por dinheiro.
- **Cartão.** A venda reconhece a receita. O repasse compensa o recebível, e só a taxa é despesa. Na compra com cartão da empresa, a despesa nasce na compra. O título do faturamento (`card_bill`) só liquida a dívida com o cartão: o item faturado (`billed`) fica fora do resultado, mesmo tendo plano de contas de despesa. Os itens incluídos depois no mesmo título contam normalmente.
- **Renegociação.** O saldo transportado (`carried`) não é receita nova. Só os acréscimos e itens novos são.
- **Estorno, frete de terceiros e transferência entre contas** seguem as regras próprias dos planos 004 e 005.
- **Juros, multa e desconto** usam as classificações de Configurações, Financeiro.

## Condições para começar

1. Respostas da contabilidade às questões C1 a C18 do 005, seção 18. Elas continuam pendentes e definem o momento do reconhecimento e as contrapartidas [P].
2. Escopo por empresa. Hoje plano de contas e centro de custos são da conta. Ver [Obrigatoriedade contábil](../convencoes/contabil.md) [P].
3. Layout oficial e atual de cada um dos cinco sistemas, com um arquivo de exemplo aceito. Nenhum foi consultado até aqui, e nenhum formato deve ser presumido [P].
4. Ordem de entrega dos sistemas, definida pelo uso real dos clientes [P].
5. Decisão sobre importar a resposta do sistema contábil ou só exportar [P].

## Primeira entrega sugerida [R]

Camada de lançamentos, vinculação, conferência em tela e um único sistema, homologado com a contabilidade de um cliente em período de teste. Os outros quatro entram depois como layouts, sem mudar a camada.
