# 006. Acompanhamento do módulo financeiro

Fonte persistente de contexto para a execução dos planos [004](004-modulo-financeiro.md) e [005](005-quitacoes-contas-e-cartoes.md). Quem inicia uma etapa, ou retoma depois de uma interrupção, lê primeiro **Estado atual** e a linha da etapa. Os planos dizem o que fazer; este documento diz o que foi feito e provado.

## Estado atual

| Campo | Valor |
| --- | --- |
| F0 | Encerrada em 01/01/2027 |
| Em desenvolvimento | Nenhum. Renegociação (F10A refeita) encerrada em 01/01/2027 |
| Próxima | Conferência com a pessoa do financeiro e questões contábeis, antes de dados reais |
| Último lote aprovado | L8 e entrega integrada, em 01/01/2027 |
| Ramo | `feat/renegociacao-de-titulo`, com envio e merge autorizados pelo responsável em 01/01/2027 |
| Banco de homologação | `prospera`, no PostgreSQL local. Cópia anterior ao financeiro em arquivo temporário da sessão |

## Responsabilidades

| Papel | Confere | Não faz |
| --- | --- | --- |
| Desenvolvedor | Implementa e corrige | Aprovar a própria entrega |
| Homologador visual e funcional | Opera pelo navegador, registra passos, esperado e encontrado | Criar dados direto no banco |
| Especialista em usabilidade | Passos, clareza, redundância, recuperação de erro | Avaliar só se a função existe |
| Auditor | Confronta plano, evidências e regressão, e emite veredito | Aceitar afirmação sem evidência |

Ciclo por lote: implementar, homologar, avaliar uso, auditar, corrigir, conferir de novo, registrar. Problema bloqueante impede avançar.

## Lotes de execução e correspondência

Nenhuma etapa do plano foi retirada. Os lotes só mudam a ordem.

| Lote | Etapas do plano | Conteúdo | Depende de | Situação |
| --- | --- | --- | --- | --- |
| L1 | F1, F2 em parte | Empresa principal, uso de classificações, Custo, `Money`, rateio compartilhado, unidades em contas novas, rótulos | F0 | Aprovado |
| L2 | F3, F4 | Formas, bancos, tipos e parâmetros | L1 | Aprovado |
| L3 | F5, F6, F11 | Contas financeiras, Fundo Fixo, permissão de saldo, motor, transferência, saldo inicial, ajuste, estorno, bloqueio por data, cards, extrato, PDF | L2 | Aprovado, com R1 corrigida e pendente de prova (ver Pendências) |
| L4 | F7, F7A, F8, F9, F10 | Lançamento, Outros valores, baixas, ficha única, listagem | L3 | Aprovado |
| L5 | F10A, F10B | Reparcelamento (refeito como renegociação do título, T77), devolução | L4 | Aprovado |
| L6A | F12 | Maquinetas, taxas, venda no cartão, Ajustar agenda | L5 | Aprovado |
| L6B | F13 | Tela Cartões a receber, compensação, taxa como despesa, devolução em cartão, carga inicial | L6A | Aprovado |
| L7 | F16A, F16B | Cartões da empresa, compras, faturas, pagamento | L5 | Aprovado |
| L8 | F14, F15 | Anexos, medições, chave do módulo, bancos da plataforma e homologação integrada | L6, L7 | Aprovado |
| Fora | F17, F18 | Permuta, crédito, cheques, contestação, antecipação e multiempresa | Planos próprios | Não será feito agora |

## Requisitos por lote

Os cenários do 004 (1 a 39) e do 005 (40 a 211) são a matriz de requisitos e o roteiro de homologação. A coluna Etapa do 005 diz a que lote cada um pertence. O registro por cenário entra aqui ao fim de cada lote, com uma das situações: **homologado pela interface**, **parcial**, **pendente de validação técnica** ou **pendente**.

## Decisões técnicas

| Nº | Decisão | Motivo |
| --- | --- | --- |
| T1 | Verificação principal pelo navegador. Testes automatizados só para aritmética e invariantes que a tela não prova | Determinação do responsável |
| T2 | Nenhum commit, push ou deploy | Idem |
| T3 | F5 passou do L2 para o L3 | O Fundo Fixo e a trava de banco dependem dos movimentos |
| T4 | Carga dos bancos por comando (`php artisan banks:sync`), sem tela de plataforma | É tarefa de manutenção. A tela `platform.banks` segue no plano como pendência |
| T5 | Parâmetros gravados todos em um só Salvar | Uma ficha, uma gravação |
| T6 | Estorno e correção na data original, com ciência quando há ajuste por contagem na data ou depois | 005, seção 4.6 |
| T7 | `php artisan finance:prepare` cria o Fundo Fixo nas contas existentes. Contas novas recebem na criação da empresa | 005, seção 7.3 |
| T8 | Em tela estreita, Corrigir e Estornar ficam no detalhe da movimentação | O valor precisa caber inteiro |
| T9 | F10 passou do L5 para o L4 | Sem a listagem não há como operar a ficha |
| T10 | Uma tabela só para as apropriações do lançamento, `financial_entry_lines` | Item, frete, custos e desconto se somam do mesmo jeito |
| T11 | Termo "Ajuste de saldo", sem campo Descrição: o motivo já explica | Campo redundante, apontado em usabilidade |
| T12 | Posição positiva ou negativa só em conta que aceita saldo negativo | Evita escolha sem efeito |
| T13 | Estorno anterior a um ajuste oferece estornar os dois juntos | O ajuste perderia o sentido |
| T14 | Desconto geral e desconto por item se excluem. Frete, custos e despesas por item são uma marcação só | Uma regra de rateio por vez |
| T15 | Registro de outro tenant: 404 na URL, 422 no campo de formulário | O operador vê o erro no campo certo. Cenário 54 ajustado |
| T16 | Campo de dinheiro segue o padrão do Prospera: valor inteiro aparece sem centavos | Componente compartilhado, anterior ao financeiro |
| T17 | Trocar o tratamento do frete e manter a despesa desfaz o vínculo. Cancelar a compra mantendo o frete preserva o vínculo | No primeiro caso a compra deixou de ter frete de outra empresa. O segundo segue o 005, 6.11 |
| T18 | Cancelada só a despesa de frete, a compra continua "cobrado por outra empresa" e editável | Nova despesa só nasce se for informada |
| T19 | Documento por parcela aparece com duas ou mais parcelas | Com uma, repete o documento do lançamento |
| T20 | Coluna opcional ligada faz a listagem rolar dentro da tabela | Valor nunca é cortado |
| T21 | Abatimento na devolução informado por parcela | Nenhuma regra escondida decide qual parcela reduzir |
| T22 | Estornar a devolução usa a permissão Estornar do lado do título | Mesma natureza do estorno de baixa |
| T23 | A devolução mostra só o dinheiro que voltou, e o abatimento fica nos detalhes | Abatimento não é caixa |
| T24 | Devolução exige dinheiro. Só abater saldo, sem devolver, fica fora | O 005, 6.10, trata de restituição que ocorreu |
| T26 | Na devolução, frete e outros valores do item seguem com ele, somados por centro de custos | O parâmetro de devolução dá uma classificação só, e a soma por centro é a mesma |
| T27 | ~~O botão se chama Mudar vencimento~~. Revisto em T76 | Operador entende reparcelar como dividir a dívida. Conceito do 005, 6.8, mantido |
| T28 | Com cancelamento integral valendo, nenhuma outra devolução do título é estornada antes dele | Ele foi calculado sobre as operações anteriores |
| T29 | Venda no débito tem prazo próprio na maquineta (`debit_days`, padrão 1 dia) | O plano previa um prazo só, e débito não cai em 30 dias |
| T30 | Taxa do parcelado por faixas contínuas: cada faixa começa onde a anterior terminou | Impede faixa sobreposta ou com buraco. Uma faixa só basta ao caso comum |
| T31 | A simulação é calculada no servidor, pela mesma classe que grava | Uma conta só para taxa, data e centavos |
| T32 | Prazo e taxa aparecem na simulação, e não na lista de maquinetas | O operador vê o efeito na venda, e a lista fica curta |
| T33 | O saldo da maquineta é comparado com os repasses em aberto em toda gravação, e a gravação falha se divergir | 005, seção 8.1 |
| T34 | Devolução só por forma direta até o L6B | O cancelamento na operadora é da F13 |
| T35 | `card-receivables.list`, `view`, `clear`, `reverse` e `import` entram com a tela do L6B | Permissão sem uso não é registrada |
| T36 | Forma que passa pela maquineta pode ser só débito, só crédito ou perguntar na venda (`card_kind`) | O nome é editável e não pode decidir taxa e prazo. Formas já gravadas seguem perguntando até serem marcadas |
| T37 | Venda no cartão não trava a maquineta: a trava da conta já serializa venda e edição | Confirmado pelo auditor |
| T38 | Cancelamento na operadora e A descontar pela operadora são formas especiais da devolução, fora do cadastro de formas | Só existem quando o título tem venda no cartão. Evita cadastro que o operador usaria errado |
| T39 | Devolução a descontar fica em aberto no lançamento de devolução, ligada à venda no cartão | Um caminho só para histórico, limite e estorno. Também pode ser paga depois por caixa ou banco |
| T40 | Um depósito tem uma operadora e uma conta. A taxa usa o item e a forma da maquineta e é um lançamento por depósito | Corresponde a uma linha do banco e a um demonstrativo |
| T41 | Taxa diferente da prevista pede confirmação e motivo. Diferença do valor pede motivo e continua a receber | Nenhuma diferença vira taxa, despesa ou receita sem decisão do operador |
| T42 | No saldo da conta de cartão, o estorno abate a coluna que ele desfaz, em todas as contas. Repassado passa a se chamar Compensado | Resolve a pendência do L6A |
| T43 | A operação aparece como Depósito de cartão no extrato | É o nome usado nas janelas |
| T44 | O repasse que absorve a diferença acompanha o depósito e a taxa, até o operador digitar outro valor | Evita pedir a mesma conta duas vezes |
| T45 | Cada venda entra em uma só linha de cancelamento por devolução | Somar na mesma linha dá o mesmo efeito, sem limite ambíguo |
| T46 | A linha do cartão da empresa é a trava única da agenda dele | Compra, fechamento, pagamento, devolução e ajuste disputam a mesma trava, sem ordem entre parcelas |
| T47 | Faturas fechadas e ciclos ainda abertos ficam na mesma lista | O operador vê numa tela o que fechar e o que pagar |
| T48 | O crédito do cartão é limitado pela compra original. O reembolso parcial divide o crédito | O resto do crédito continua disponível para a próxima fatura |
| T49 | Compras anteriores usam a espécie própria `card_opening` e não lançam despesa | A despesa pertence ao período anterior ao sistema |
| T50 | Em Contas a pagar, as faturas têm total à parte, só com permissão de saldo, e entram na primeira página | A despesa já está na compra. Somar duplicaria a obrigação |
| T51 | Encargo do cartão usa a ficha comum de Contas a pagar, já com emissor e cartão | Uma ficha só para qualquer despesa |
| T53 | O encargo lançado na conferência usa a data do fechamento e o ciclo conferido, e a conferência volta depois de salvar ou cancelar | Lançado com a data de hoje, cairia na fatura seguinte |
| T54 | Fechar antes da data do ciclo pede confirmação, só na tela | Evita juntar faturas sem querer. O banco pode de fato antecipar o fechamento |
| T55 | Colar o número inteiro do cartão deixa só os quatro últimos na tela. O servidor continua recusando mais de quatro | O número completo nunca é enviado |
| T52 | Na conta de cartão da empresa, A pagar aparece positivo na tela, no extrato e no PDF. As linhas mantêm o sinal do motor | Mesmo número em todas as telas |
| T56 | Anexos: PDF, JPG, PNG e WEBP, até 5 MB e 20 por lançamento, enviados na hora, sem depender do Salvar. Tipo conferido pelo conteúdo, repetido recusado | O arquivo não se perde se a ficha for descartada |
| T57 | Excluir anexo tira da ficha e preserva o arquivo e a auditoria | Documento de um fato financeiro |
| T58 | `financial_daily_totals` soma entradas e saídas por conta e dia, no mesmo passo em que o motor grava os movimentos. Os movimentos continuam sendo a fonte, e `finance:check` compara os dois | Critério do 005, seção 16, atingido com 1 milhão de movimentos numa conta |
| T59 | `PROSPERA_FINANCE=false` responde 404 nas rotas e tira os itens do menu. Permissões e dados não mudam | 005, seção 15 |
| T60 | Em **Bancos**, na plataforma, o administrador envia o CSV do STR. O comando continua | 005, permissões `platform.banks` |
| T61 | A agenda do cartão é conferida uma vez por lote de depósitos | Conferir a cada depósito multiplicava o tempo |
| T62 | Os totais saem do rodapé da tabela e vão para a Visão geral, acima dela, em Contas a receber, Contas a pagar e Cartões a receber | Pedido do responsável. Com muitas linhas por página, o rodapé não aparecia |
| T63 | Contas a receber e a pagar exportam pela própria listagem, com os filtros da tela: PDF em retrato, paisagem e sintético, e CSV. Não há tela de relatório. O desenho segue os relatórios do Supera | Pedido do responsável. Permissões próprias `account.receivables.export` e `account.payables.export`, porque o arquivo leva documento e telefone das contrapartes |
| T64 | Filtros do Supera sem correspondente ficaram de fora: fatura de associado, data base, representante, carteira, roteiro, tipo e data de associação, grupo e boletos | Os conceitos não existem no Prospera |
| T65 | Mais filtros é uma faixa recolhível acima da Visão geral, nas três listagens. A exportação usa os mesmos dois botões do Plano de contas, e o de PDF abre um menu com Retrato, Paisagem e Sintético | Pedido do responsável. Peças compartilhadas: `CollapsePanel` e `ExportActions` |
| T66 | O lançamento ganha descrição própria, opcional. Em branco, a tela mostra o nome do primeiro item. A listagem começa por Descrição e Contraparte e segue a última alteração de cada parcela (`changed_at`), não mais o vencimento. Os relatórios continuam por contraparte e vencimento | Pedido do responsável. Baixa, estorno e reparcelamento movem a parcela; edição, devolução, cancelamento e anexo movem o lançamento inteiro |
| T67 | A listagem abre com todas as situações, inclusive quitadas e canceladas. A situação vira múltipla escolha, com seis opções que não se sobrepõem. Reparceladas, com devolução e com baixa estornada passam para Ocorrência, em Mais filtros | Pedido do responsável. Sem sobreposição, "todas menos uma" exclui de fato a desmarcada |
| T68 | Em toda listagem, as colunas se redimensionam, menos a última e as travadas, inclusive valores, datas e situação, e o conteúdo fica à esquerda. A largura protegida vale só até o primeiro arraste | Pedido do responsável. Corrige o bloqueio que o módulo financeiro havia criado com `fixed` |
| T69 | Itens, parcelas e formas de baixa ou devolução passam a tabelas editadas em janela. Itens e parcelas começam vazios, e o gerador de parcelas mostra a simulação. Ao marcar a baixa no cadastro sem parcelas, o sistema cria uma com vencimento hoje | Pedido do responsável. Peças compartilhadas: `EditableTable`, `RowDialog` e `TotalCards` |
| T70 | Cada recebimento ou pagamento tem a própria data. Datas diferentes no mesmo registro viram uma baixa por data, na mesma operação | Pedido do responsável. Mantém caixa, estorno e extrato por data |
| T71 | Contrapartes e itens carregam ao abrir o campo, em páginas de 30, sem mínimo de letras. O documento completo aparece só para quem pode consultar o cadastro; para os demais, fica mascarado. Substitui o mínimo de 3 letras e o limite de 20 do plano 005 | Pedido do responsável. A busca segue restrita à conta e com limite de chamadas |
| T72 | Desconto, juros e multa ficam sempre à vista, ao lado de cada parcela da baixa. A simulação do cartão mantém a tabela anterior no lugar, com o loader, até a nova chegar | Pedido do responsável. Peças compartilhadas: `BusyRegion` e `useSimulation` |
| T73 | A coluna Situação mostra só a situação. Baixa, reparcelamento, devolução, estorno e desconto da operadora viram ícones na coluna Ocorrências, e cada um abre os detalhes na própria listagem | Pedido do responsável. O reparcelamento continua fora da situação, porque a parcela reparcelada segue em aberto, parcial ou quitada |
| T74 | Recebimentos e pagamentos registrados abrem os detalhes na própria linha, com o botão ⊕ à esquerda e a animação da listagem (`RowToggle` e `MainTableBranch`). Organização, Plano de contas e Centros de custos usam o mesmo botão | Pedido do responsável: reaproveitar o componente que já existia |
| T75 | O vencimento da parcela em aberto ou parcial é editado no lápis, sem motivo. Cada mudança entra no histórico da parcela, e a data original não muda. Quitada segue travada. Parcela com mudança de data não pode ser excluída, porque o histórico é imutável | O responsável separou editar a data de renegociar |
| T76 | Sai a renegociação por parcela: botão, janela, rotas e desfazer. Renegociar passa a ser do título inteiro (plano 005, 6.8) | Pedido do responsável |
| T77 | Renegociar encerra o saldo por uma coluna própria da parcela, `renegotiated_amount`, e não por uma baixa | Baixa exigiria operação sem dinheiro e entraria em recebido, caixa e extrato |
| T78 | O saldo transportado vira itens de natureza `carried`, com o item, plano e rateio do original. Ajustes são linhas de tipo próprio nesses itens | Reaproveita itens, rateio, baixa e apropriação sem um segundo motor, e separa o que não é receita nova |
| T79 | A renegociação usa a permissão `reschedule`, com o nome Renegociar. Ajustes pedem também `adjust-charges` | Mesma exigência da baixa |
| T80 | O título gerado não é cancelado nem tem itens editados. Parcelas, descrição e documento sim | Mudar itens desmontaria a composição registrada. Estornar e refazer é o caminho |
| T81 | O filtro Renegociadas passa a ser uma situação. Entra a marca Geradas por renegociação | A parcela renegociada não está quitada nem em aberto |
| T82 | A aba Renegociação fica sempre visível e desabilitada, e só se ativa pelo fluxo Ações, Renegociar | Pedido do responsável |
| T83 | Renegociar vale para as parcelas marcadas do mesmo título, e não mais para o título inteiro. Substitui essa parte da T76. As demais parcelas seguem no original | Pedido do responsável, como no sistema anterior |
| T84 | Cada acordo guarda quanto saiu de cada linha do original, em `financial_renegotiation_apportionments` | Sem isso, as baixas seguintes do original seriam distribuídas também sobre o que já saiu |
| T85 | As opções do menu Ações ficam sempre liberadas, sem texto de apoio. Seleção que não serve mostra um aviso no canto da tela. Renegociado e Gerado por renegociação usam o mesmo ícone | Pedido do responsável |
| T86 | Correção, juros e multa transportados viram um item por tipo e plano | Sem juntar, cada acordo sucessivo multiplicava os itens |
| T25 | Reparcelar não consulta o bloqueio por data | O 005, 4.7, limita o bloqueio a data efetiva e emissão |

## Problemas e correções

| Nº | Lote | Encontrado por | Problema | Correção | Conferido |
| --- | --- | --- | --- | --- | --- |
| 1 | L1 | Desenvolvedor | Selo Principal cortado ao lado do nome longo | Selo na coluna Situação | Sim |
| 2 | L2 | Desenvolvedor | Texto de apoio dos parâmetros em vermelho | Estilo discreto próprio | Sim |
| 3 | L3 | Desenvolvedor | Filtros das contas empilhados e cartão cortado em 320 px | Estilo da listagem carregado e largura mínima zero | Sim |
| 4 | L3 | Desenvolvedor | Valor cortado na listagem de movimentações em 390 e 320 px | T8 e data sob o destino | Sim |
| 5 | L3 | Auditor | Bloqueio mútuo no banco respondia erro 500 | Resposta 503 em português | Não comprovado: exige concorrência real |
| 6 | L3 | Usabilidade | Coluna Tipo cortada, quadro vazio nos totais do celular | Largura da coluna e distribuição dos totais | Sim |
| 7 | L2 | Homologador | Nome do banco some em 320 px | Código vira nota sob o nome | Sim |
| 8 | L3 | Usabilidade | Texto de apoio desalinhado nas janelas | Margem padrão da janela deixa de vencer a do campo | Sim |
| 9 | L4 | Desenvolvedor | Baixa sem caixa ou banco não apontava o campo | Campo obrigatório na validação | Sim |
| 10 | L4 | Desenvolvedor | Histórico e exclusão de linha quebrados em 390 e 320 px | Colunas e posição revistas | Sim |
| 11 | L4 | Desenvolvedor | Desconto maior que o item acusava o valor da parcela | Erro no próprio desconto | Sim |
| 12 | L4 | Auditor | Empresa principal podia mudar com lançamentos gravados, e eles sumiam da listagem | Troca recusada quando há lançamento | Sim |
| 13 | L4 | Auditor | Forma prevista, documento da parcela e complemento gravados sem auditoria e sem mudar a versão | O resumo comparado cobre tudo o que a ficha grava | Sim, no servidor |
| 14 | L4 | Auditor | Conta a receber aceitava frete e criava conta a pagar sem permissão | Recusado no servidor | Sim, no servidor |
| 15 | L4 | Auditor | Frete cancelado pela compra sem permissão própria e sem conferir o bloqueio por data. Criado na edição só com permissão de editar | Exige cancelar ou cadastrar em Contas a pagar e confere a data da despesa | Sim, no servidor |
| 16 | L4 | Auditor | Compra ficava presa na edição depois de manter ou cancelar o frete | Manter desfaz o vínculo. Cancelada a despesa, a compra segue editável | Sim |
| 17 | L4 | Auditor | Número de parcela removida era reutilizado, e o total exibido podia ser menor que o número | Maior número usado fica gravado (`000006`) | Sim |
| 18 | L4 | Homologador | Estornar pela ficha também enviava a ficha: gravava o digitado e escondia o erro ou a ciência | Formulário compartilhado não repassa o envio à ficha de trás | Sim |
| 19 | L4 | Homologador | Detalhes da baixa quebravam a tabela em 390 e 320 px | A linha de detalhes acompanha as colunas visíveis | Sim |
| 20 | L4 | Usabilidade | Vencimento nascia igual à emissão e, salvo, não tinha conserto na ficha | Vazio e obrigatório. Com baixa no cadastro, recebe a data de hoje | Sim |
| 21 | L4 | Usabilidade | Valor pedido duas vezes com uma só forma | O valor da forma só aparece a partir da segunda | Sim |
| 22 | L4 | Usabilidade | Lançamento mudado em outra aba deixava o operador sem saída | Botão que carrega a versão atual. Na baixa, o preenchido fica | Sim |
| 23 | L4 | Usabilidade | Cancelar lançamento oferecido com baixa, ao lado do Cancelar da ficha | Foi para o topo, desabilitado com a orientação | Sim |
| 24 | L4 | Auditor | Faltavam valor a distribuir, documento por parcela, movimentos no histórico e edição de complemento e vendedor após a baixa | Implementados | Sim |
| 25 | L4 | Desenvolvedor | Erro em data abria o calendário sobre a mensagem | Foco de validação não abre o calendário | Sim |
| 26 | L4 | Homologador | Colaboradores: o mouse não marcava a empresa do vínculo. Anterior ao financeiro | A lista não fecha quando o foco vai para o painel que a envolve | Sim |
| 27 | L4 | Homologador | Valor cortado no histórico em 320 px e com colunas opcionais em 1440 px | Ações em duas linhas e T20 | Sim |
| 28 | L4 | Usabilidade | Desmarcar a baixa deixava o vencimento em hoje. "Manter e acrescentar" repetia a primeira data | A sugestão sai, e as novas seguem a última parcela | Sim |
| 29 | L4 | Auditor | Troca entre itens de mesmo nome sem auditoria. Desconto no item e no total ignorava um deles | Item entra no resumo, e os dois juntos são recusados | Pela leitura e pela suíte |
| 30 | L5 | Auditor | **Bloqueante.** Devolução estornada pelo próprio lançamento de devolução corrompia o título e contornava a permissão | Só o título estorna, com teste de requisição | Sim |
| 31 | L5 | Homologador | **Bloqueante.** Redução parcial gravava a soma das formas, e não o valor informado | Total enviado e conferido no servidor | Sim |
| 32 | L5 | Auditor | Devolução travava o contador antes das contas | Contas primeiro | Sim |
| 33 | L5 | Auditor | Lançamento de devolução sem data, sem conta e fora do filtro por data da baixa | Consulta inclui a quitação da devolução | Sim |
| 34 | L5 | Homologador | Estorno fora de ordem reabria saldo de venda cancelada por inteiro | O cancelamento integral sai primeiro | Sim |
| 35 | L5 | Homologador | Conflito sem saída em Reparcelar, Estornar e Cancelar. Foco saía da janela após erro | Botão Atualizar saldo, e a janela devolve o foco | Sim |
| 36 | L5 | Usabilidade | A dica do cancelamento levava ao estorno. Venda cancelada parecia quitada. Reparcelar não dizia que só muda a data | Devolução ao lado da dica, marca Venda cancelada e botão Mudar vencimento | Sim |
| 37 | L5 | Auditor | Baixa corrigida para depois da devolução. Desfazer vencimento para antes da emissão. Estorno sem a pergunta da 4.6 | Recusas no servidor e pergunta na janela | Sim |
| 38 | L5 | Homologador | Extrato citava parcelas erradas ou nenhuma na devolução | Só as parcelas que mudaram | Sim |
| 39 | L5 | Homologador | Foco saía de janelas de outros módulos após erro. Esc fechava a janela com o calendário aberto | Regra do foco vale para toda janela, e Esc fecha só o calendário | Conferido pelo desenvolvedor no financeiro |
| 40 | L5 | Usabilidade | A pergunta do estorno não previa dinheiro lançado no título errado | Opção própria, e Cancelar sempre visível | Conferido pelo desenvolvedor |
| 41 | L5 | Auditor | `finance:check` não comparava movimento e forma. Baixa podia ser corrigida com cancelamento integral valendo | Conferência nova e recusa no servidor | Sim |
| 42 | L6A | Auditor | Conta "Cartões a receber" podia ser criada ou editada à mão, com ajuste de saldo sem repasse | O tipo sai do formulário, e o servidor recusa | Sim |
| 43 | L6A | Auditor | Valor em centavos menor que o número de parcelas gerava repasse de 0,00 | Recusa no campo de parcelas | Sim |
| 44 | L6A | Auditor | Estorno travava repasses depois das contas e na ordem inversa da agenda. Data de repasse sem limite | Venda, repasses e contas, nessa ordem. Datas até 2099 | Sim |
| 45 | L6A | Usabilidade | Forma Cartão de débito aceitava crédito parcelado e gravava prazo e taxa errados | A forma guarda o cartão aceito (T36). No débito a pergunta some, e o servidor recusa a combinação | Sim |
| 46 | L6A | Usabilidade | Ficha da maquineta não dizia o que é o item da taxa nem onde criar. Ordem do recibo, textos do histórico e da agenda confusos | Orientação nos campos, recibo depois da venda e Repasses da operadora | Sim |
| 47 | L6A | Homologador | Conflito no Ajustar agenda sem saída. Maquineta editada em duas abas perdia a taxa nova sem aviso | Botões que carregam a versão atual, e a segunda gravação é recusada | Sim |
| 48 | L6A | Homologador | Ficha cortada à direita em 320 px | Largura da aba compartilhada das fichas | Sim |
| 49 | L6A | Homologador | Motivo da simulação recusada escondido, erro antigo na maquineta, maquineta inativa sem explicação, permissão com nome de reparcelamento, colunas cortadas em 768 px | Corrigidos | Sim |
| 50 | L6B | Auditor | Devolução a descontar não podia ser paga por Pix em data posterior à dela (151, 191) | Corrigido, com teste em datas diferentes | Sim |
| 51 | L6B | Auditor | Erro 500 no PostgreSQL: referência acima de 60 caracteres e operadora com nome acima de 80 | Limite de 60 na tela e no servidor; nome cortado | Sim |
| 52 | L6B | Auditor | Erro 500 com a mesma venda em duas linhas de cancelamento, sem aviso do `finance:check` | Recusa no campo, opção escondida na segunda linha, regra nova no `finance:check` e teste | Sim |
| 53 | L6B | Auditor | Depósito anterior à carga inicial era aceito (96) | Recusado, e a data sugerida respeita o início | Sim |
| 54 | L6B | Usabilidade, Homologador | Correção de depósito: excedente falso quando o resto já caiu, devolução descontada sem recalcular, repasse errado sem como retirar | Corrigidos | Sim |
| 55 | L6B | Usabilidade | Mudar a taxa depois de indicar a falta pedia para lançar excedente | O repasse escolhido acompanha o depósito e a taxa | Sim |
| 56 | L6B | Homologador | Recusa sem o motivo quando o depósito tem um repasse só | O motivo aparece no depósito | Sim |
| 57 | L6B | Homologador | Devolução a descontar com R$ 0,00 no histórico e na venda cancelada | Corrigidos | Sim |
| 58 | L6B | Usabilidade | Seleção sem soma, recusa do estorno sem atalho, repasses do mesmo cliente iguais, opções que apagavam o digitado | Corrigidos | Sim |
| 59 | L6B | Todos | Acabamento: mensagem repetida, valor cancelado sem aviso, nomes diferentes, taxa sem ligação com o depósito, foco inicial, altura das linhas, auditoria da devolução descontada | Corrigidos | Sim |
| 60 | L7 | Homologador, Auditor | Cartão com nome de 50 letras derrubava a compra com erro 500 | Coluna ampliada na migration 000012 | Sim |
| 61 | L7 | Usabilidade | Encargo lançado na conferência caía na fatura seguinte, e a conferência se perdia | T53 | Sim |
| 62 | L7 | Homologador | Seleção de faturas continuava ativa depois de pagar | Limpa a cada gravação | Sim |
| 63 | L7 | Homologador | Estornar carga seguia a permissão errada na tela | Segue a permissão de carga | Sim |
| 64 | L7 | Usabilidade | Ciclo futuro fechava junto com os anteriores sem aviso | Aviso e confirmação, T54 | Sim |
| 65 | L7 | Usabilidade | Recusa do estorno de compra faturada sem atalho; final do cartão com os primeiros dígitos; vencimento antigo ao mudar o fechamento | Corrigidos | Sim |
| 66 | L7 | Auditor | Mesma compra em duas linhas de cancelamento dava erro 500; `finance:check` não via conta trocada no pagamento nem parcela em outro cartão | Recusa no campo e duas conferências novas | Sim |
| 67 | L7 | Todos | Acabamento: caixas sem marca, nomes das situações, ciclos em Contas a pagar, contagem, cortes em 320 e 768 px, rótulos do cartão da empresa | Corrigidos | Sim |
| 68 | L7 | Homologador | Adiar o fechamento mantinha o vencimento antigo | O campo de data compartilhado aceitava a data velha ao mudar valor e limite juntos. Corrigido na origem | Sim |
| 69 | L8 | Desenvolvedor | Com volume, contas levavam 4,9 s, movimentações 5,8 s e extrato 0,5 s | Consultas refeitas, índices das migrations 000014 e 000015 e totais diários | Sim |
| 70 | L8 | Desenvolvedor | Foco perdido depois de salvar janela, avisos de sucesso acumulados, datas cortadas e saldo ausente no extrato em 320 px, selos cortados em Empresas em 768 px | Corrigidos | Não |
| 71 | L8 | Usabilidade | Estornar na ficha apagava texto não salvo | Corrigir, estornar e operações dos detalhes ficam bloqueados até salvar | Sim |
| 73 | L8 | Usabilidade, Homologador | Operações na ficha e anexos sem confirmação na hora | O aviso espera a página que o mostra, e qualquer resposta pode trazê-lo. Edição simples ganhou aviso | Sim |
| 74 | L8 | Usabilidade, Homologador | Foco perdido quando o botão de origem some; 40 toques de Tab até o conteúdo | O foco vai ao controle mais próximo. Atalho Ir para o conteúdo em todas as telas | Sim |
| 75 | L8 | Usabilidade, Homologador | Botões cortados em 320 px, Mudar vencimento sobre o Documento, selos em Organização em 768 px, filtros demais em Cartões a receber, busca de item vazia sem explicação | Corrigidos | Sim |
| 76 | L8 | Auditor, desenvolvedor | O aviso de sucesso podia se repetir ou sumir com outra aba ou busca no mesmo instante | Gravação que responde em JSON leva o próprio aviso. Trocas de página e gravações sem conteúdo ainda usam a sessão | Sim, pelo desenvolvedor |
| 77 | L8 | Homologador, Usabilidade | Cadastros sem aviso, mensagem confusa no Ajustar agenda, aviso Parcela reparcelada, foco perdido ao cancelar, Pagar na última linha no celular | Corrigidos. Sem botão próximo, o foco vai ao começo do conteúdo | Sim, pelo desenvolvedor. A mensagem da agenda só no código |
| 72 | L8 | Auditor | 34 cenários sem registro, medições sem as condições, duas permissões `view` sem uso | Registro e medições refeitos. Permissões sem uso retiradas: quem governa é `list` | Sim |
| 78 | Renegociação | Responsável | O acordo levava o título inteiro | Só as parcelas marcadas na listagem, T83 a T86 | Sim |
| 79 | Renegociação | Auditor | Mudar vencimento depois do acordo trocava o número das parcelas; contraparte podia mudar depois de acordo estornado | Numeração congelada no acordo e contraparte travada | Sim, pelo desenvolvedor |
| 80 | Renegociação | Homologador | Número da parcela oculto em 768 e 1024 px, barra quebrada, link do original na parcela errada, acordo estornado sem destaque | Corrigidos | Sim, pelo desenvolvedor |
| 81 | Cartões | Responsável | Erro continuava no campo já corrigido das janelas de pagamento, item e parcela; quantidade de parcelas no cartão em lista | O erro sai ao corrigir. A quantidade é digitada, de 1 a 24 no cartão da empresa e de 2 ao limite da maquineta | Sim, pelo desenvolvedor |

## Evidências

| Lote | Evidência |
| --- | --- |
| L1 a L3 | Pela interface: empresa principal definida, 8 formas e 5 tipos por sugestão, nome repetido recusado, 2 contas cadastradas, saldo inicial, segundo saldo inicial recusado, transferência, recusa por saldo, recusa na data do saldo inicial, ajuste, ciência, estorno repetido em duas abas recusado na segunda, correção, extrato com e sem estornos, PDF |
| L4 | Pela interface: lançamento em 3 parcelas com centavos na primeira, baixa no cadastro em dinheiro e Pix, parcial, estorno seletivo, correção de 950,00 para 900,00, despesa com dois itens, frete do fornecedor e desconto geral, frete de outra empresa com despesa própria, cancelamento mantendo o frete, recusa por saldo, aviso de alterações não salvas, pagamento da mesma parcela em duas abas recusado na segunda, clique duplo com uma só baixa, acesso sem permissão negado, sem rolagem lateral em 768, 390 e 320 px |
| L4 | Técnicas: suíte em SQLite (531 testes), PHPStan, `npm run check`, `audit:check`, `finance:check` sem divergência, teste da porta única do motor |
| L5 | Pela interface, nos dois lados: reparcelar duas vezes e desfazer, recusas de data e motivo, venda de 60 com 50 recebidos cancelada por inteiro e estornada, dívida mantida em uma de duas parcelas, redução parcial com abatimento, recusa de estornar baixa já devolvida, nova baixa e recusa de estornar a devolução anterior, filtros Reparceladas e Com devolução |
| L6A | Pela interface, pelo desenvolvedor: maquineta com quatro taxas, baixa mista de 55,00 (10, 15 e 30 em 2x), agenda 10 e 20, soma errada recusada, ajuste posterior com motivo, correção e estorno da baixa mista, 260 em 5x, 500 em dinheiro e cartão, 100 em 3x a 3,19%, mudança de taxa sem efeito em venda antiga, 768, 390 e 320 px sem rolagem lateral |
| L6B | Pela interface, pelo desenvolvedor: 300 com taxa de 6,50 e depósito de 200 (pendência de 93,50 com motivo), correção para 250 com taxa de 7,00, três repasses separados em dois depósitos, diferença de 20,78 recusada sem repasse indicado, devolução de 50 dividida em 20 no cancelamento e 30 a descontar, depósito com a devolução de 30 (20,96), composição pelo extrato, carga de 80,00 anterior, 768, 390 e 320 px sem rolagem lateral |
| L6B | PostgreSQL, pelo auditor: 6 compensações simultâneas do mesmo repasse gravaram uma; 5 envios com a mesma chave, um depósito; lotes em ordens cruzadas e estornos em dobro sem bloqueio mútuo |
| L7 | Pela interface, pelo desenvolvedor: dois cartões e Pix numa despesa de 1.000,00 (3x com 166,67, 166,67 e 166,66), fatura com três fornecedores, pagamento parcial de 100,00, duas faturas numa saída de 427,17 com composição no extrato, estorno da saída, fechamento desfeito, devolução com cancelamento de parcelas e crédito, reembolso de 50,00, encargo de 22,83, compra anterior, fatura paga em duas abas recusada na segunda, 768, 390 e 320 px sem rolagem lateral |
| L7 | Técnicas: suíte em SQLite (539 testes; a única falha era do teste novo, corrigida e repetida com sucesso), PHPStan, `npm run check`, `audit:check`, `finance:check` sem divergência |
| L1 a L3 | Técnicas: suíte em SQLite (527 testes), PHPStan, `npm run check`, `audit:check`, `finance:check` sem divergência |
| L8 | Pela interface, pelo desenvolvedor: anexos com acento, repetido, PDF falso, maior que 5 MB, exatos 5 MB e vazio; chave desligada e religada; bancos da plataforma com arquivo vazio, falso, curto e completo |
| L8 | Dia integrado, pelo homologador, numa conta criada do zero: cadastros, baixa mista, parcial e sucessiva, mudança de vencimento, desconto, devolução, compensação com pendência, fatura, transferência e contagem. Card, extrato e PDF iguais à planilha: Disponível 2.142,60, Cartões a receber 343,33, Cartão da empresa 240,00 |
| L8 | PostgreSQL isolado: ver Medições. Trezentas gravações simultâneas misturadas (cadastro com baixa, depósito de cartão e transferência nos dois sentidos, 20 operadores) sem recusa e sem bloqueio mútuo, com espera de até 3,0 s, numeração única e totais iguais aos movimentos |
| L8 | PostgreSQL, pelo auditor: Ajustar agenda contra compensar (10 disputas) e devolução a descontar contra depósito (16), sempre um só vencedor. Seis transferências de 80,00 com saldo de 100,00: uma gravada |
| L8 | Pelo auditor: 3.966 comparações de contas e extratos e 3.794 de lançamentos contra cálculo independente, sem erro. Quatro cargos conferidos, sem saldo na resposta de quem não pode ver |
| L8 | Técnicas: suíte em SQLite (539 testes, sem falha, depois da última alteração), PHPStan, `npm run check`, `audit:check`, `finance:check` sem divergência |
| Renegociação | Pela interface, pelo homologador: acordo de uma e de várias parcelas, parcial, ajustes, novos itens, acordos sucessivos e estorno, em Contas a receber e a pagar, com valores iguais aos do banco |
| Renegociação | Pelo auditor: 520 sequências aleatórias em SQLite e 12 em PostgreSQL, com concorrência e repetição, sem centavo perdido no total do título |
| Renegociação | Técnicas: suíte em SQLite (554 testes), 26 testes de tela, PHPStan, tipos, arquitetura e `finance:check` sem divergência |

## Medições

PostgreSQL 18 isolado, 128 MB de memória compartilhada, dados sintéticos gravados direto no banco. As requisições passam pelo kernel do Laravel em linha de comando, sem rede nem FrankenPHP. Não representam o tempo sentido no navegador nem p95 de produção.

Estado final, 20 repetições, 5,9 milhões de movimentos (1 milhão numa conta), 500 mil parcelas e 500 mil repasses:

| Medição | Mediana | p95 |
| --- | --- | --- |
| Contas financeiras, 50 contas | 22 ms | 23 ms |
| Extrato, abertura | 16 ms | 17 ms |
| Extrato, ano inteiro, primeira página | 331 ms | 346 ms |
| Extrato, ano inteiro, última página | 769 ms | 813 ms |
| Movimentações | 63 ms | 71 ms |
| Contas a receber, em aberto | 514 ms | 548 ms |
| Contas a receber, todas | 684 ms | 854 ms |
| Contas a receber, vencimento em um mês | 175 ms | 180 ms |
| Contas a receber, competência de um mês | 338 ms | 366 ms |
| Contas a receber, busca por documento | 1.547 ms | 1.644 ms |

Gravações misturadas, 20 operadores ao mesmo tempo nas mesmas contas, 300 no total: mediana de 0,3 a 0,5 s, p95 de até 2,9 s e máximo de 3,0 s. Cada conta financeira atende uma gravação por vez, então a espera cresce com a disputa.

Evolução durante o lote. Os valores de "antes" são de momentos diferentes do código, conforme cada consulta foi refeita, e servem só para mostrar o ganho de cada mudança:

| Medição | Volume | Antes | Depois |
| --- | --- | --- | --- |
| Contas financeiras, 50 contas | 10 mil movimentos por conta | 4.876 ms | 88 ms |
| Contas financeiras, 50 contas | 100 mil por conta, 1 milhão em uma | 520 ms | 23 ms |
| Extrato, abertura | 365 mil numa conta | 485 ms | 54 ms |
| Extrato, abertura | 1 milhão numa conta | 533 ms | 17 ms |
| Extrato, ano inteiro | 1 milhão numa conta | 846 ms | 328 ms |
| Movimentações | 855 mil movimentos | 5.455 ms | 73 ms |
| Contas a receber | 500 mil parcelas, 200 mil baixas, 50 mil reagendamentos | 1.529 ms | 508 ms |
| Contas a receber, busca por documento | 500 mil parcelas | 2.059 ms | 1.777 ms |
| Cartões a receber | 500 mil repasses | | 242 ms |
| Cadastro com baixa | | | 57 ms |
| Cadastro com 50 itens e 120 parcelas | | | 143 ms |
| Ficha com 120 parcelas e 200 baixas | | 540 ms | 102 ms |
| Compensar 50, 200 e 500 num depósito | | 202, 364 e 729 ms | 207, 410 e 739 ms |
| Compensar 200 em 200 depósitos | | 21,4 s | 8,0 s |
| PDF do extrato, cerca de 1.000 e 5.000 linhas | Acima de 5.000 é recusado | | 64 e 215 ms, pico de 50 e 64 MB |
| 20 cadastros com baixa simultâneos | Mesma conta | | 157 a 1.049 ms |
| 5 operadores compensando 50 repasses | | | 220 a 855 ms |

Metas propostas: 200 ms na abertura de contas e extrato, 1 s nas listagens e nas gravações comuns. Ficam fora: busca por documento em 500 mil parcelas e lotes com centenas de depósitos separados.

## Migrations executadas no banco local

`2027_01_02_000001_prepare_financial_foundations`, `2027_01_02_000002_create_financial_catalogs`, `2027_01_02_000003_create_financial_engine` e as três do L4, numeradas `000004`, `000005` e `000006`. Do L5, `2027_01_02_000007_create_financial_installment_reschedules`. Do L6A, `2027_01_02_000008_create_card_terminals_and_receivables` e `2027_01_02_000009_add_card_kind_to_payment_methods`. Do L6B, `2027_01_02_000010_create_card_clearings`. Do L7, `2027_01_02_000011_create_corporate_cards` e `2027_01_02_000012_widen_corporate_card_names`. Do L8, `2027_01_02_000013_create_financial_entry_attachments`, `000014_index_financial_movements_by_operation`, `000015_index_financial_links` e `000016_create_financial_daily_totals`.

Da renegociação, `2027_01_02_000018_create_financial_renegotiations` e `2027_01_02_000019_renegotiate_chosen_installments`. O congelamento da numeração foi acrescentado à `000019` depois de aplicada, e o mesmo comando rodou direto no banco local, em 10 títulos.

## Vereditos

| Lote | Homologador | Usabilidade | Auditor |
| --- | --- | --- | --- |
| L1 | Aprovado | Aprovado | Aprovado |
| L2 | Aprovado, com o problema 7 a conferir | Aprovado | Aprovado |
| L3 | Aprovado | Aprovado, com acabamentos a conferir | Aprovado com a ressalva R1, problema 5 |
| L5 | Reprovado na primeira rodada, aprovado com ressalvas na segunda, corrigidas no problema 39 | Aprovado, com o ajuste do problema 40 | Reprovado na primeira rodada, aprovado com ressalva na segunda, corrigida no problema 41. Ele confere no início do L6 |
| L4 | Aprovado com ressalvas, corrigidas nos problemas 26 e 27 | Aprovado, com os ajustes do problema 28 | Reprovado na primeira rodada, aprovado na segunda |
| L6A | Aprovado na segunda rodada | Aprovado na segunda rodada | Reprovado na primeira rodada pelo problema 42, aprovado na segunda |
| L7 | Reprovado na primeira rodada pelos problemas 60, 62 e 63, aprovado na terceira | Reprovado na primeira rodada pelo problema 61, aprovado na segunda | Reprovado na primeira rodada pelo problema 60, aprovado na segunda |
| L8 | Aprovado | Aprovado | Aprovado |
| Integração | Aprovado | Aprovado. Reprovado na primeira rodada pelos problemas 71 e 73 | Aprovado para dados de teste |
| L6B | Reprovado na primeira rodada pelos problemas 54, 56 e 57, aprovado na segunda | Reprovado na primeira rodada pelo problema 54, aprovado na segunda | Reprovado na primeira rodada pelo problema 50, aprovado na segunda |
| Renegociação | Aprovado na parte funcional | Aprovado junto com o homologador | Aprovado, com o problema 79 corrigido depois |

## Registro por cenário

Consolidado pelo auditor no L8, com uma situação por número. Substitui os registros por lote. A coluna da interface soma o que os avaliadores e o desenvolvedor operaram no navegador.

| Situação | 004 | 005 |
| --- | --- | --- |
| Homologado pela interface (121) | 1, 4, 14 a 19, 25, 33, 39 | 40, 41, 43 a 47, 53, 56 a 61, 63 a 66, 70, 76, 78, 80, 83, 85, 87, 89, 92, 93, 96, 97, 101, 103, 107, 113, 115 a 120, 124, 125, 126, 128, 129, 130, 132, 134, 135, 136, 139 a 144, 148 a 151, 153 a 159, 161, 162, 163, 165 a 180, 184, 185, 186, 188 a 191, 193 a 204, 206, 207, 208, 210, 211 |
| Provado só no servidor (80) | 2, 3, 5, 6, 7, 8, 10 a 13, 20 a 23, 26 a 32, 34 a 37 | 42, 48 a 52, 54, 55, 62, 67, 68, 69, 71 a 75, 77, 79, 81, 82, 84, 86, 88, 90, 91, 94, 95, 99, 100, 105, 106, 108 a 112, 114, 121, 122, 123, 131, 133, 137, 138, 145, 146, 147, 160, 164, 183, 187, 192, 205, 209 |
| Parcial (5) | | 104, 127, 152, 181, 182 |
| Substituído por cenário do 005 | 9, 24, 38 | |
| Fora do escopo, F18 | | 98, 102 |

Ressalvas: parte do 53 foi por requisição, e maquineta, cartão, item e fornecedor não têm exclusão no produto. No 92, a aceitação depois do estorno só foi provada no servidor. O 20 e o 137 usam fonte de bloqueio simulada, porque boleto não existe nesta entrega.

Os cinco parciais dependem de relatório de resultado e de previsão. A seção 12 do 005 é contrato de leitura, sem tela nesta entrega. Caixa, título e dívida estão provados.

O 30 e o 78 foram fechados pelo desenvolvedor, sem nova conferência do auditor. No 30, a listagem de Contas a receber fez 28 consultas em todos os filtros medidos. O plano da página usa índices e leva menos de 1 ms. O tempo está nos totais: a soma do que foi pago lê `financial_settlement_installments` e `financial_entries` inteiras (289 ms em aberto, 449 ms em todas). O filtro por vencimento usa o índice de empresa, direção e vencimento. No 78, os cinco totais aparecem lado a lado em Contas financeiras, sem soma entre eles.

## Dados deixados pela homologação

Registros com prefixo `hom-` e `uso-` são dos avaliadores: cinco contas financeiras, um banco, um tipo inativo, um cargo e um usuário suspenso. Os parâmetros do financeiro foram preenchidos para testar descontos, juros e frete, com uma classificação qualquer, sem valor contábil. Itens Material de limpeza, Serviço de transporte e Consultoria mensal também são de teste.

A conta `hom- Integração` foi criada na homologação integrada, com administração fictícia. Registros `des-` e `aud-` são do desenvolvedor e do auditor.

Da renegociação ficaram os lançamentos `HG`, `H2`, `US teclado`, `Acordo homologado` e `Parcela avulsa 28780`.

## Pendências reais

- Renegociação: a conversão de acordos do modelo antigo pode errar 1 centavo em caso raro. Eles só existem no banco local, já conferido.
- Renegociação, não comprovado: acordo com cartão, devolução integral antes do acordo, usuário sem permissão, período fechado, leitor de tela e volume.
- Seguir um link nas informações da renegociação perde o filtro da listagem, e Home e End não funcionam no menu Ações.
- Itens em 320 px: os botões da tabela cobrem o começo do título Centros de custos. Acabamento do `FormTable`.
- Exigência de plano de contas para contas financeiras e contrapartida dos ajustes: dependem das questões contábeis C7 e C9.
- Componentes da F2 ainda sem consumidor: criados no lote que os usar primeiro.
- Ordem de travas no cadastro com baixa difere da 005, seção 4.5: contas antes da contraparte. O auditor não encontrou ciclo.
- Resposta a bloqueio mútuo (problema 5): provada por simulação. Em 300 gravações simultâneas nenhum bloqueio mútuo ocorreu, então a resposta não foi exercitada de verdade.
- `finance:check` com milhões de movimentos não foi comprovado: os dados da medição são incoerentes e esgotam a memória com avisos.
- Foco ao trocar de tela pelo menu recomeça no topo. O atalho Ir para o conteúdo atende.
- Campos de dinheiro escondem os centavos zerados fora da edição. É o padrão do componente em todo o sistema, mantido.
- Conta nova começa com plano de contas vazio, e o modelo só é aplicado por comando, como manda a convenção contábil. Oferecer o modelo na tela depende de decisão do responsável.
- Ativar cliente na lista ainda perde o foco do teclado, porque o botão muda de nome.
- Uma gravação sem conteúdo na resposta, como cadastrar cliente, ainda guarda o aviso na sessão. Com outra aba no mesmo instante, ele pode se perder.
- Maquineta com taxa pede antes fornecedor, plano de contas e item de despesa. A tela orienta só sobre o item.
- Questões contábeis C1 a C14 (005, seção 18): nenhuma validada. Condicionam o uso com dados reais.
