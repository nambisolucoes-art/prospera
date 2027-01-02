# 006. Acompanhamento do módulo financeiro

Fonte persistente de contexto para a execução dos planos [004](004-modulo-financeiro.md) e [005](005-quitacoes-contas-e-cartoes.md). Quem inicia uma etapa, ou retoma depois de uma interrupção, lê primeiro **Estado atual** e a linha da etapa. Os planos dizem o que fazer; este documento diz o que foi feito e provado.

## Estado atual

| Campo | Valor |
| --- | --- |
| F0 | Encerrada em 01/01/2027 |
| Em desenvolvimento | Faturamento de cartões por Contas a pagar (T139 a T147). Pareceres do homologador, da usabilidade e do auditor ainda pendentes |
| Próxima | Conferência com a pessoa do financeiro e questões contábeis, antes de dados reais |
| Último lote aprovado | Cartões, Maquinetas, Extrato e Movimentações, em 01/01/2027, para dados de teste (PR nº 8) |
| Ramo | `fix/botoes-contas-no-celular` |
| Banco de homologação | `prospera`, no PostgreSQL local. Recriado em 01/01/2027, com os dados de homologação refeitos. Os registros citados em lotes anteriores não existem mais |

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
| Fora | F17, F18 | Permuta, crédito, contestação, antecipação e multiempresa | Planos próprios | Não será feito agora |

## Requisitos por lote

Os cenários do 004 (1 a 39) e do 005 (40 a 255) são a matriz de requisitos e o roteiro de homologação. A coluna Etapa do 005 diz a que lote cada um pertence. O registro por cenário entra aqui ao fim de cada lote, com uma das situações: **homologado pela interface**, **parcial**, **pendente de validação técnica** ou **pendente**.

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
| T25 | Substituída pela T87 | |
| T87 | Título emitido em período fechado aceita mudar vencimento de parcela em aberto ou parcial, e observações. O servidor recebe o pedido como restrito e ignora o resto | Decisão do responsável |
| T88 | Busca por texto com `pg_trgm` e índices GIN, migration `000020` | Problema 89 |
| T89 | Quitar e estornar em lote chamam as mesmas ações da baixa e do estorno individuais, dentro de uma transação e de uma chave de envio | Sem segundo motor |
| T90 | A tela envia o saldo que mostrou. Diferença recusa o lote inteiro, com o motivo na linha | Não quitar valor que a pessoa não viu |
| T91 | Recibo declara só baixas em vigor das parcelas marcadas. Em contas a pagar o texto é fixo e próprio, porque a empresa não emite recibo em nome do fornecedor | 005, seção 11.1 |
| T92 | Telefone e endereço da contraparte só saem no demonstrativo para quem pode consultar o cadastro | Mesma regra da tela |
| T93 | Cabeçalho e logo de todos os PDFs vêm de um só lugar, `ReportIdentityQuery`. Logo enviado é redesenhado em PNG | Padronização e segurança |
| T94 | O roteador pergunta antes de trocar de página (`leaveGuard`), e uma só janela, `UnsavedChanges`, atende todas as saídas. `MainForm` protege todos os cadastros sem código na tela | O aviso do navegador chega depois da saída, e cada ficha com a própria pergunta duplicava código |
| T95 | A proteção compara o conteúdo dos campos com o do início, em vez de marcar qualquer toque | Desfeita a alteração, não há o que perguntar |
| T96 | Navegação que substitui a própria página, como recarregar a lista ou seguir depois de gravar, não pergunta | O formulário continua montado, ou já foi gravado |
| T97 | A última linha da tabela de formas acompanha a assinatura do recibo | Assinatura nunca fica sozinha na folha |
| T98 | Toda `Modal` com campos entra na proteção de alterações não salvas, sem nada a configurar | Uma regra só, em vez de um aviso em cada janela. X e Cancelar continuam fechando direto |
| T99 | Compensar pede só a data e grava um depósito por maquineta, na conta dela. Divergência tem ação própria, Conciliar depósito. Substitui a janela única com "O valor do banco é outro" | Determinação do responsável em 01/01/2027: o fluxo misturava compensação, taxa, conciliação e devolução |
| T100 | Previsões em dias diferentes no mesmo depósito geram um aviso, sem separar sozinho | Antecipação junta datas. Só o extrato do banco responde |
| T101 | O extrato usa `MainTable`: o dia é a linha, e as movimentações abrem abaixo dele | Mesma animação, colunas ajustáveis e paginação das listagens |
| T102 | A composição do depósito aparece recuada e sem saldo | Não é movimentação: o banco teve um só crédito |
| T103 | Saldo bloqueado não aparece no extrato | O Prospera não tem bloqueio de saldo. O que a operadora deve fica na conta da maquineta |
| T104 | A taxa de cartão é classificada na maquineta por plano e centro, e o lançamento dela não tem item | Item e forma só existiam porque o Supera pede. Vendas e maquinetas antigas continuam pela classificação anterior |
| T105 | Exigência de plano para Maquinetas nasce ligada, e a de Cartões da empresa, desligada. Nenhuma das duas tem centro de custos | O pedido manda ligar a primeira. As duas classificam saldo patrimonial, que não tem centro |
| T106 | Troca da conta de destino vale para os recebíveis pendentes, nunca para o que já foi compensado | O dinheiro que falta cair vai para o banco novo. O histórico não é reescrito |
| T107 | Foco da janela só volta ao botão de envio depois de um envio | Um controle que sumia levava o foco ao botão, e o Enter gravava sem querer |
| T108 | Movimentações tem um cadastro só, com transferência e lançamento para saldo a crédito ou a débito. Saldo inicial e ajuste por contagem saem das telas e das rotas | Determinação do responsável em 01/01/2027: a pessoa credita ou debita direto, como no Supera. Os registros antigos ficam no histórico |
| T109 | A tela envia a conta que mostrou, só para conferência. Se a maquineta mudou de conta, a gravação é recusada | A conta continua vindo do cadastro. Sem isso, o depósito caía em conta diferente da exibida, sem aviso |
| T110 | A correção só aceita recebíveis que já estavam no depósito | Um recebível de fora cairia na conta original do depósito, e não na da maquineta dele |
| T111 | O PDF do extrato tem dois formatos, Retrato e Paisagem, escolhidos no botão, com quadros finais de resumo e saldo. Inclui a composição de depósitos e faturas, para quem pode vê-los | Determinação do responsável em 01/01/2027, no visual do Supera. Sem saldo bloqueado (T103), e sem cheque compensado, que não existem aqui |
| T112 | A tela do extrato é uma árvore por dia, no desenho do plano de contas, com a ordem de colunas e o Saldo do dia do Supera | Determinação do responsável em 01/01/2027. Sai a listagem azul, com a escolha e o ajuste de colunas |
| T113 | Movimentações entre contas e Extrato seguem como relatórios separados. No de Movimentações, todo salto de saldo ganha uma linha com o valor líquido dos outros movimentos, e a soma das contas só sai quando nenhuma ficou de fora | Determinação do responsável em 01/01/2027: o papel não pode induzir a uma leitura errada do saldo |
| T114 | O estorno é a única operação que reverte uma baixa. Saem a devolução, seu lançamento oposto, abatimento, classificação, permissão, situações e formas de cartão. Substitui T21 a T24, T26, T28, T34, T38, T39 e T45 | Determinação do responsável em 01/01/2027: o motivo é texto de auditoria e não muda o comportamento. Detalhes no 005, seções 4.6 e 6.10 |
| T115 | O estorno fica na data original da baixa, também quando o dinheiro voltou ao cliente depois | Correção retroativa aceita pelo responsável. A questão C12 vai ao contador |
| T116 | Venda já depositada e compra já faturada podem ser estornadas. Viram estorno a descontar no próximo depósito e crédito na próxima fatura | O depósito e a fatura são fatos do banco e não mudam. O acerto com a operadora pertence ao estorno |
| T117 | Cancelar lançamento sai da ficha e fica só em Ações, na listagem | Determinação do responsável: estornar não cancela o título |
| T118 | As migrations do financeiro foram reescritas sem a devolução, e o banco local foi recriado | Não há produção nem dados reais. Autorizado pelo responsável |
| T119 | O extrato abre sem conta escolhida, com linhas finas em uma linha só e sem contagem de ocultos | Determinação do responsável, no desenho do Supera |
| T120 | Com os estornos ocultos, baixa e estorno saem juntos do saldo por linha e dos totais do extrato | Antes o saldo saltava sem explicação na tela. Mesma data, soma zero: o saldo do dia não muda |
| T121 | Em Cartões a pagar, as ações saem das janelas de fatura, compra e crédito e vão para o menu Ações das listagens | Determinação do responsável: janela de informação não tem botão de ação |
| T122 | Vencido deixa de ser situação: a data de vencimento fica em vermelho. Cancelado passa a ter etiqueta vermelha | Determinação do responsável. O filtro virou Prazo, em Mais filtros. Vale para títulos, faturas e recebíveis de cartão |
| T123 | Cartões a pagar abre em Todas, nas duas abas | Regra do responsável: situação nunca vem filtrada. Sem isso, a fatura paga a estornar não aparecia |
| T124 | Plano de contas obrigatório por padrão em contas financeiras, com exigência em Configurações, Contábil | Determinação do responsável. Conta antiga sem plano continua funcionando e a próxima edição pede a escolha |
| T125 | A lista de bancos do Banco Central é carregada na partida do servidor e no seed, só quando o catálogo está vazio | Ninguém cadastra banco à mão. O arquivo do repositório nunca desfaz uma lista mais nova enviada pela plataforma |
| T126 | Contas financeiras no formato dos produtos do tema: totais em um card, filtro por tipo em grupo de botões com transição, ações em ícones ao passar o mouse, PDF e CSV com permissão própria de exportar | Determinação do responsável. No toque, as ações ficam sempre visíveis |
| T127 | O cadastro passa a se chamar Formas de pagamento e recebimento. No menu, Pagamento e recebimento | Determinação do responsável. O nome inteiro não cabe no menu |
| T128 | Cartões a receber e a pagar ganham o filtro Prazo. Vencidas e Atrasados saem da Situação | Aprovado pelo responsável. Mesma regra de contas a receber e a pagar |
| T129 | Cartões a pagar tem uma lista só, a das compras do cartão escolhido, com as faturas do mês em cards. **Faturar** agrupa as compras marcadas e registra o pagamento numa gravação. Saem a visão Faturas, Fechar fatura e a conferência do ciclo | Determinação do responsável. Substitui as telas da 9.5, 9.6 e 9.8 do plano 005. O motor é o mesmo |
| T130 | Faturar não pede item nem lança despesa | A despesa já está na compra. Um item na fatura contaria o gasto duas vezes no DRE |
| T131 | **Desfazer faturamento** estorna junto o pagamento da própria fatura. Se ele quitou também outra fatura, é preciso estorná-lo antes | Determinação do responsável. Um passo só no caso comum |
| T132 | Um cartão pode ter mais de uma fatura na mesma data de fechamento (migration 000023). A parcela continua em uma fatura vigente só | Permite faturar só parte das compras |
| T133 | O nome em todo o sistema é cartão de crédito. No cadastro: Descrição, Fornecedor, Descrição do título e bandeira cadastrada na própria ficha | Determinação do responsável |
| T134 | O PDF segue o modelo do sistema anterior, com o total de cada grupo. No modelo, os totais acumulavam de um fornecedor para o outro | Total de grupo que soma os anteriores engana quem lê |
| T135 | Cartões a pagar só fatura. Saem Pagar o que falta, Estornar pagamento, Ajustar agenda, Receber e estornar reembolso, Lançar encargo, Compras anteriores e Estornar compras anteriores, com as rotas e as permissões. A agenda segue no título, na baixa | Determinação do responsável. Substitui a T129 no que divergir e as seções 9.5, 9.7 e 9.10 do plano 005. Crédito devolvido em dinheiro pelo banco fica sem operação própria |
| T136 | Duas situações para a compra: Em aberto e Faturado. O que faltar de uma fatura paga a menor vira a linha Restante da fatura, em aberto, e entra no próximo Faturar | Determinação do responsável. Nenhuma parcela é criada: é o saldo da própria fatura |
| T137 | A fatura aparece sempre em Contas a pagar, com o filtro para esconder. O que ainda não foi faturado fica só em Cartões a pagar | Determinação do responsável. Segue fora dos totais |
| T138 | O extrato abre sempre discriminado, na tela, no PDF e no CSV: vendas do depósito, compras da fatura e parcelas da baixa. Vale para todo lançamento agrupado | Determinação do responsável. Quem confere não pode depender de clicar linha a linha |
| T139 | Faturar abre o cadastro comum de Contas a pagar, preenchido. Título, quitação, saídas das contas e vínculo das compras são uma gravação só | Determinação do responsável. Substitui T129, T130 e T137 no que divergir. Nada é gravado antes de salvar |
| T140 | O cartão exige um item do cadastro comum, escolhido pelo usuário. O sistema não cria item nem categoria de cartão | Determinação do responsável |
| T141 | O que impede a despesa em dobro é a origem do lançamento e a marca do item faturado, e não o item | Determinação do responsável. Vale para totais, filtros, relatórios e para o futuro DRE |
| T142 | Um título por cartão e por mês de fatura | Determinação do responsável: ciclos não se misturam. O vencimento é um só |
| T143 | O pagamento soma exatamente o valor marcado. Pagar no próprio cartão ou em outro cartão é recusado | Determinação do responsável. Substitui T136: não nasce mais Restante da fatura. Os restantes antigos só se resolvem em Desfazer faturamento |
| T144 | No título faturado, entram novos itens e parcelas. Item faturado e parcela paga não mudam, na tela e no servidor | Determinação do responsável. Os novos contam nos totais e não tocam no extrato da fatura |
| T145 | Desfazer faturamento cancela o título com os itens incluídos depois. Se eles já foram pagos ou renegociados, é preciso desfazer isso antes | Evita duas obrigações pelas mesmas compras, sem apagar pagamento alheio à fatura |
| T146 | Seleção em que os créditos zeram as compras não é faturada | Não há valor a quitar. Basta marcar junto outra compra da mesma fatura |
| T147 | Toda exportação traz exatamente as linhas da listagem filtrada. O PDF de Cartões a pagar ganha fechamento e vencimento | Determinação do responsável. Sem o vencimento, uma compra de dezembro parecia de outra fatura |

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
| 82 | Complementar | Auditor | Importante. Título com devolução vigente não deixa mudar o vencimento, mesmo com saldo, e o envio direto responde sucesso sem gravar. Contraria o 005, 6.4 (`UpdateEntryAction`, `EntryForm`) | Vencimento muda com devolução e saldo | Sim, pelo desenvolvedor |
| 83 | Complementar | Homologador | Importante. Abatimento de devolução aparece como recebido nas informações da renegociação: 180,00 em vez de 150,00 no título 397. Saldo, caixa e novo título estão certos | O abatimento sai do recebido | Sim, pelo desenvolvedor |
| 84 | Complementar | Usabilidade | Importante. Janela de pagamento com cartão da empresa fecha com a soma das faturas errada; o erro só volta ao salvar. O servidor recusa (`PaymentLines`) | A janela confere a soma antes de fechar | Sim, pelo desenvolvedor |
| 85 | Complementar | Usabilidade | Importante. Erro continua no campo corrigido: motivo e competência da renegociação, contraparte do cadastro | O erro sai ao corrigir, também nos formulários comuns (`JsonForm`) | Sim, pelo desenvolvedor |
| 86 | Complementar | Usabilidade | Importante. Voltar do navegador descarta a ficha preenchida sem aviso (`RecordTabs`, compartilhado) | A primeira correção não funcionava e foi reprovada pela usabilidade. Refeita no roteador, T94 | Sim, pelo desenvolvedor |
| 87 | Complementar | Usabilidade | Importante. Foco do teclado invisível no botão Renegociar e na caixa de confirmação (`Button.css`, `ChoiceControl.css`, compartilhados) | Foco visível nos componentes compartilhados | Sim, pelo desenvolvedor |
| 88 | Complementar | Usabilidade | Importante. Em 320 e 390 px, valores a partir de 10.000,00 quebram no meio do número nas tabelas da renegociação | O número fica inteiro | Sim, pelo desenvolvedor |
| 89 | Complementar | Desenvolvedor | Importante. Busca por texto em Contas a receber leva de 3,4 a 4,0 s com 520 mil parcelas | T88. De 0,27 a 0,34 s. Nome presente em metade dos títulos ainda leva de 2,7 a 2,9 s | Sim, pelo desenvolvedor |
| 90 | Complementar | Todos | Acabamento. Filtro inválido no endereço entra em redirecionamento sem fim; recusa do estorno repetida na janela; janela de informações longa com dezenas de acordos; data cortada em Ajustar repasses em 320 px; "Renegociado" quebrado na ficha em 390 px e Referência cortada em 1280 px; ajuste de datas e valores perdido sem aviso ao mudar a quantidade; foco inicial das janelas e foco após recusa; duas mensagens para data impossível; Concluir ajuste com a soma errada; auditoria do acordo sem a data negociada | Corrigidos, com a data dos repasses em 320 px refeita na segunda rodada | Sim, pelo desenvolvedor |
| 91 | Lote | Auditor | Importante. Demonstrativo mostrava telefone e endereço a quem não pode consultar o cadastro | T92, com teste | Sim, pelo desenvolvedor |
| 92 | Lote | Auditor | Importante. Coluna Valor recebido do recibo incluía o desconto | Colunas Principal, Acréscimo, Desconto e Recebido | Sim, pelo desenvolvedor |
| 93 | Lote | Usabilidade | Importante. Estorno em lote espremido de 320 a 1024 px | O rodapé conta só as colunas visíveis | Sim, pelo desenvolvedor |
| 94 | Lote | Usabilidade | Importante. Erro da quitação fora da tela e foco perdido | `useErrorFocus` leva a tela e o foco ao erro | Sim, pelo desenvolvedor |
| 95 | Lote | Usabilidade | Importante. Valores a partir de um milhão cortados na listagem | Colunas maiores e dica com o valor inteiro | Sim, pelo desenvolvedor |
| 96 | Lote | Todos | Acabamento. Recusa do recibo em aba nova sem o motivo; devolução e juros fora do demonstrativo; continuação sem o número do título; sair de Recibos e documentos sem aviso; foco inicial da escolha; títulos de coluna cortados em 1920 px; mensagens diferentes para o mesmo caso | Corrigidos | Sim, pelo desenvolvedor |
| 97 | Lote | Responsável | Demonstrativo de uma via saía em paisagem. A referência guarda a página deitada com rotação de 90 graus, e abre em pé | Uma e duas vias refeitas em pé, com totais, data da quitação e assinatura no fim | Sim, pelo desenvolvedor, em cinco títulos |
| 98 | Lote | Auditor | Importante. Aviso de filtro inválido não aparecia ao abrir o endereço direto; Duplicar levava o documento da parcela e do item. Acabamento: devolução ainda não paga aparecia como feita no recibo | O aviso espera a tela; documentos em branco na cópia; Devolvido e A devolver separados | Sim, pelo desenvolvedor |
| 99 | Lote | Auditor | Importante. Com dívida mantida, o demonstrativo mostrava o recebido já sem a devolução, diferente do recibo. Acabamento: cancelado sem a linha do valor cancelado | Recebido bruto e linha Cancelado | Sim, pelo desenvolvedor |
| 100 | Lote | Usabilidade | Acabamento. Erro de lista não saía ao escolher e foco perdido após recusa nos formulários comuns e ao abrir o segundo título da sequência | `SelectControl` avisa o formulário, e `JsonForm` usa `useErrorFocus` | Sim, pelo desenvolvedor |
| 101 | Ajustes | Responsável | Título com saldo não podia ser pulado, e o resumo não separava as situações | Pular e resumo com quatro situações (005, 6.12) | Sim, pelo desenvolvedor |
| 102 | Ajustes | Responsável | Cadastros comuns perdiam o que foi digitado | T94 a T96 | Sim, pelo desenvolvedor |
| 103 | Ajustes | Responsável | Baixar agora cortava valores altos em 320 px, botões cobriam o título do `FormTable` e a assinatura do recibo ficava só | Campo na linha inteira, título em linha própria quando não cabe, T97 | Sim, pelo desenvolvedor |
| 104 | Ajustes | Desenvolvedor | Queda de conexão mostrava a mensagem do navegador, em inglês | Mensagem própria em `apiRequest`, com os dados mantidos | Sim, pelo desenvolvedor |
| 105 | Ajustes | Desenvolvedor | Resumo da quitação sobrepunha colunas em 320 px | Situação vai para baixo do nome. Correção incompleta, ver 106 | Não |
| 106 | Ajustes | Todos | Resumo da quitação espremido abaixo de 1100 px: a quantidade fixa de colunas criava duas colunas vazias | Quantidade segue a largura. O saldo do título parcial aparece abaixo do nome | Sim |
| 107 | Ajustes | Homologador | Voltar e fechar a página perdiam o que foi digitado em janelas, sem perguntar | A própria `Modal` compara os campos dela (T98) | Sim |
| 108 | Ajustes | Homologador | Marcar a caixa de uma linha contava como alteração | Seleção e paginação de tabela ficam fora da comparação | Sim |
| 109 | Ajustes | Usabilidade | Sem rede, o próximo título da sequência não podia ser carregado de novo | Botão Tentar novamente | Sim |
| 110 | Ajustes | Usabilidade e homologador | Acabamento: foco ao continuar editando e ao fechar o resumo; Tab preso no editor de texto; código sugerido que chega tarde contava como alteração; "Atualizar saldo" não resolvia envio já gravado; desconto cortado em 320 px | Foco volta ao último campo usado ou ao conteúdo; Tab sai do editor; só conta o que muda depois de uma ação da pessoa; atualizar o saldo renova a chave do envio; cada valor ocupa a linha no menor celular | Sim |
| 111 | Ajustes | Auditor e homologador | Data escolhida só com o mouse no calendário e opção criada pelo "+" de um seletor não contavam como alteração | `announceEdit` avisa a ficha; as janelas de unidade e de centro de custos ficam dentro dela | Sim |
| 112 | Ajustes | Homologador e usabilidade | Acabamento: a quitação rápida pedia para atualizar sem oferecer o botão; o foco se perdia em Tentar novamente | Atualizar lista aparece na recusa e renova a chave do envio, também na devolução; o foco fica no botão ou vai para a ficha | Sim. Foco em Tentar novamente só pelo desenvolvedor |
| 113 | Ajustes | Auditor | O aviso de recusa continuava na devolução, no cancelamento e no estorno depois de atualizar o saldo; falha ao atualizar a lista da quitação rápida não avisava | O aviso sai com o saldo novo, e a falha aparece na tela | Pelo desenvolvedor, na devolução e na quitação rápida |
| 114 | Cartões | Auditor | Importante. Troca de conta com a janela aberta gravava o depósito na conta nova, sem avisar | Conferência da conta exibida, com conflito (T109) | Sim, por teste |
| 115 | Cartões | Auditor | Importante. Requisição montada incluía na correção um recebível de fora do depósito | Recusa (T110) | Sim, por teste |
| 116 | Cartões | Auditor e homologador | Importante. Taxa fixa vazia virava zero, e ligar o controle trazia débito e crédito em 0,00 | Todas são obrigatórias e começam vazias | Sim, por teste |
| 117 | Cartões | Auditor | Importante. A reversão da migration 000022 não olhava vendas classificadas | Trava também pelas vendas | Sim, em PostgreSQL 18 descartável |
| 118 | Cartões | Homologador | Importante. Em 768 px, as linhas de Cartões a receber ficavam iguais entre si | Previsão, parcela e maquineta sob o cliente | Sim |
| 119 | Cartões | Homologador | Acabamento: resumo repetido em Compensar em 768 px, maquineta como operadora dela mesma, extrato com tudo oculto dizia não haver movimento, aviso de cadastro incompleto cortado, contas diferentes em Conciliar abriam uma janela só com erro | Ajustados | Sim |
| 120 | Movimentações | Homologador | Importante. O aviso do campo de dinheiro continuava depois de preenchido, em todos os formulários comuns | O campo diz ao formulário qual é o erro dele | Sim |
| 121 | Movimentações | Homologador | Acabamento: Estornar cortado em 320 px e rótulo quebrado nos detalhes | Valor sob o destino e largura do rótulo | Sim |
| 122 | Extrato, PDF | Homologador dos PDFs | Importante. No cartão da empresa, o resumo chamava compra de pagamento | Rótulos pela natureza da conta | Sim |
| 123 | Extrato, PDF | Homologador dos PDFs | Importante. Nada junto aos quadros dizia que eles contam os ocultos. Acabamento: quadros sozinhos na última página, sem conta nem período | Aviso e identificação junto aos quadros | Sim |
| 124 | Movimentações, PDF | Homologador dos PDFs | Importante. O saldo saltava entre linhas sem explicação, e a soma das contas omitia as sem linha | Decisão T113 e aviso com a quantidade de contas de fora | Sim |
| 125 | Maquinetas | Desenvolvedor | O que falta só aparecia ao passar o mouse, e um plano de contas que não é de despesa não era apontado, mas a gravação o recusava | A ficha diz o que informar, e o plano inválido conta como falta | Sim, pela interface |
| 126 | Cartões a pagar | Homologador dos PDFs | Acabamento. Descrição do pagamento de muitas faturas cortada no meio de um nome | Nomes inteiros e a quantidade do resto. Os pagamentos já gravados ficam como estão | Por teste |
| 127 | Estorno único | Auditor | Importante, anterior à mudança. Taxa de cartão marcada no estorno em lote derrubava o lote com erro sem explicação | A taxa aparece bloqueada, com a orientação de desfazer a compensação, e a gravação responde no campo | Sim |
| 128 | Extrato | Usabilidade e homologador | Bloqueante. Com estornos ocultos, o saldo saltava e créditos e débitos contavam o que não estava à mostra | Decisão T120 | Sim |
| 129 | Cartões a pagar | Usabilidade | Bloqueante. Crédito de compra estornada aparecia como R$ 0,00 na janela e em Receber reembolso | Valor lido da própria linha | Sim |
| 130 | Cartões a receber | Usabilidade | Importante. Estornos a descontar levava a reabrir o depósito que pagou a venda | Aviso para marcar os recebíveis em aberto, e a venda não desconta do próprio depósito | Sim |
| 131 | Cartões a pagar | Usabilidade | Importante. Janelas de informação com botões de ação | Decisão T121 | Sim |
| 132 | Cartões a receber | Desenvolvedor | Conciliar sugeria descontar mais do que o depósito tinha, e ele ficava negativo | Sugere até o que cabe | Sim |
| 133 | Estorno único | Auditor, usabilidade e homologador | Acabamento: frases explicativas nos estornos; texto de Desfazer compensação em venda estornada; motivo do estorno cortado no extrato; recebível sem dizer o que já foi descontado | Corrigidos | Sim |
| 134 | Corrigir compensação | Usabilidade | Importante. Venda estornada mandava para Conciliar depósito, que recusava | A orientação some quando o depósito só tem venda estornada | Sim |
| 135 | Extrato | Homologador | Importante. Na composição do depósito, o estorno descontado aparecia somando | Valor com sinal de menos, como no PDF | Sim |
| 136 | Extrato | Homologador | Importante. Com Só movimentações entre contas, o saldo saltava sem explicação | A coluna e o fechamento do dia passam a dizer Saldo real, em qualquer largura | Sim |
| 137 | Cartões a pagar e estornos | Homologador | Acabamento: menu Ações fora do quadro; aba Parcelas apertada em 320; vírgula solta; nomes diferentes para Desfazer fechamento; botão Estornar 0 baixas; ajuda com o nome antigo | Corrigidos | Sim |
| 138 | Faturamento de cartões | Auditor | Importante. Juros, multa ou desconto de um item incluído no título faturado iam em parte para o centro de custos do item faturado | O rateio ignora o item faturado | Por teste técnico, sem nova conferência do auditor |
| 139 | Faturamento de cartões | Auditor | Acabamento. À noite, Faturado em mostrava o dia seguinte | Data no fuso da empresa | Por teste técnico, sem nova conferência do auditor |
| 140 | Faturamento de cartões | Auditor | Acabamento. Com a parcela nova paga, o complemento e o responsável do item faturado ainda mudavam | Item só para consulta, na tela e no servidor | Por teste técnico, sem nova conferência do auditor |
| 141 | Faturamento de cartões | Auditor | Acabamento. Emissão e competência de título faturado podiam mudar | Bloqueadas na tela e recusadas no servidor | Por teste técnico, sem nova conferência do auditor |
| 142 | Faturamento de cartões | Auditor | Acabamento. Divisão de crédito no faturamento não era mais alcançada | Código removido | Por teste técnico, sem nova conferência do auditor |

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
| Complementar | Pelo homologador, no navegador: receita na maquineta em 2x e 3x e despesa no cartão da empresa em 2x e 3x, renegociadas e estornadas, com recebíveis, cobranças e faturas iguais por SELECT; depósito, fatura fechada, paga e desfeita com acordo vigente; devolução integral, parcial e ao cartão (títulos 365 a 415) |
| Complementar | Pelo homologador: três perfis restritos, pela tela e por envio direto (403); período fechado até 31/12/2026, recusas e reabertura; três níveis de acordo, com estorno fora de ordem impedido e volta ao valor inicial |
| Complementar | Pelo auditor: linhas inteiras comparadas antes, durante e depois do acordo (373, 381, 387); 59 sequências aleatórias em SQLite; totais recalculados iguais à tela e ao CSV em quatro filtros de cada lado |
| Complementar | Pela usabilidade: sete larguras sem rolagem lateral, renegociação inteira pelo teclado (369 para 394) |
| Complementar | `finance:check` sem divergência ao fim de tudo |
| Lote | Pelo homologador, no navegador: rápida com três fornecedores (100, 250 e 50) e recusa inteira com uma já paga em outra aba; manual com Pix, dinheiro, maquineta em 3x e cartão da empresa em 2x; parada no terceiro de quatro; estorno em lote com baixa que cobre outra parcela e quatro tipos de impedimento; duplicação com frete, desconto e rateio; clique duplo sem repetir |
| Lote | Pelo homologador: recibo, comprovante e demonstrativos individuais e em lote, com 30 itens; logo PNG e JPG, cabeçalho e texto próprios, devolvidos ao padrão; vencimento mudado com o período fechado, nos dois lados |
| Lote | Pelo auditor: envios simultâneos com uma só gravação, 404 e 422 para ids de outra conta, outro lado, conta inativa e saldo mudado, sem efeito parcial; SVG, PHP e imagens gigantes recusados no logo; permissões e máscara por teste; migrations `000020` e `000021` de ida e volta em SQLite |
| Lote | Pelo desenvolvedor, depois das correções: Voltar com e sem alterações, erros, estorno e quitação rápida em 1920, 1440, 768, 390 e 320 px, sem rolagem lateral nem erro no console |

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

### Renegociação com volume

Pelo navegador, em 01/01/2027, numa cópia isolada do banco com 270 mil títulos, 520 mil parcelas e 20 mil acordos gravados direto. PostgreSQL 18 e FrankenPHP com 2 workers, quatro aberturas por tela, na mesma máquina do navegador. Sem movimentos de caixa, medidos no L8, e sem usuários simultâneos.

| Medição | Tempo até a tela pronta |
| --- | --- |
| Contas a receber, todas | 1,3 a 1,4 s |
| Situação Renegociadas | 1,0 a 1,1 s |
| Por data de renegociação, um mês | 1,0 a 1,2 s |
| Busca por texto | 3,4 a 4,0 s. Depois da `000020`, 0,27 a 0,34 s |
| Última página | 1,6 a 2,1 s |
| Abrir a renegociação | 0,3 a 0,5 s |
| Gravar, 1 parcela e 30 parcelas | 0,2 e 0,4 s |
| Ficha com 120 parcelas e 61 acordos | 0,4 s |
| Informações de uma cadeia de 40 acordos | 0,3 s |
| CSV com 82 mil parcelas | 8,0 s |
| PDF com 10 mil parcelas | 1,0 a 1,3 s |

### Conexão e repetição

Pelo navegador, em 01/01/2027, na quitação rápida (a pagar) e na manual (a receber e a pagar).

| Situação | Resultado |
| --- | --- |
| Conexão cai antes de o envio chegar | Mensagem, dados mantidos, nenhuma operação |
| O servidor grava e a resposta se perde | Mensagem igual, e a tela não sabe que gravou |
| Salvar de novo | Mesmo resultado. Rápida com 2 parcelas: 2 operações, 2 movimentos e 1 envio. Cada manual: 1, 1 e 1 |

Mudar os dados antes de repetir é recusado, com a orientação de atualizar e conferir antes de enviar de novo. O recibo foi gerado com 232 combinações de itens, formas e devolução, e a assinatura nunca ficou sozinha.

## Migrations executadas no banco local

`2027_01_02_000001_prepare_financial_foundations`, `2027_01_02_000002_create_financial_catalogs`, `2027_01_02_000003_create_financial_engine` e as três do L4, numeradas `000004`, `000005` e `000006`. Do L5, `2027_01_02_000007_create_financial_installment_reschedules`. Do L6A, `2027_01_02_000008_create_card_terminals_and_receivables` e `2027_01_02_000009_add_card_kind_to_payment_methods`. Do L6B, `2027_01_02_000010_create_card_clearings`. Do L7, `2027_01_02_000011_create_corporate_cards` e `2027_01_02_000012_widen_corporate_card_names`. Do L8, `2027_01_02_000013_create_financial_entry_attachments`, `000014_index_financial_movements_by_operation`, `000015_index_financial_links` e `000016_create_financial_daily_totals`.

A `000017` também foi executada. Da renegociação, `2027_01_02_000018_create_financial_renegotiations` e `2027_01_02_000019_renegotiate_chosen_installments`. O congelamento da numeração foi acrescentado à `000019` depois de aplicada, e o mesmo comando rodou direto no banco local, em 10 títulos.

Das operações em lote, `2027_01_02_000020`, com a extensão `pg_trgm` e os índices da busca, e `2027_01_02_000021_create_document_settings`. O `permissions:sync` criou `account.document-settings.view` e `update`, não removeu nenhuma, e a chave `reschedule` manteve as concessões com o nome Renegociar. O requisito da extensão está no [README](../../README.md#rodar-com-docker).

Na unificação do estorno, as migrations do financeiro foram reescritas sem as tabelas e os campos da devolução e executadas de novo em banco vazio, com `migrate:fresh --seed`. Não há migration de conversão: não existem dados reais. O que segue descreve as execuções anteriores.

Da revisão de cartões, `2027_01_02_000022_classify_card_fees_on_terminals`. O `permissions:sync --prune` removeu `account.opening-balances.create` e `account.opening-balances.reverse`.

A volta e a reaplicação da `000020` e da `000021` foram feitas num PostgreSQL 18 descartável, com usuário sem superpoderes: em banco vazio, com o esquema idêntico antes e depois, e sobre uma cópia dos dados locais (523 títulos, 1.209 movimentos), com `finance:check` sem divergência. A volta da `000021` apaga cabeçalho, texto e logo personalizados, que não são recuperados. A extensão permanece.

A `000022` foi testada do mesmo modo, sobre uma cópia dos dados locais (382 recebíveis, 159 vendas, 19 maquinetas, 1.613 movimentos). Com taxas já classificadas, a volta é recusada, e o esquema e os dados ficam intactos. Sem elas, a volta e a reaplicação funcionam, com o esquema idêntico ao de antes, as mesmas quantidades e somas, e `finance:check` sem divergência. Na prática, depois do primeiro uso das novas maquinetas, voltar exige restaurar um backup.

**Cargos personalizados.** Na mesma cópia, `permissions:sync --prune` retirou `account.opening-balances.*` do cargo que as tinha e não mudou nenhum outro. Ninguém ganhou acesso: quem só tinha saldo inicial precisa receber Lançamento para saldo, e a exportação de Movimentações precisa ser marcada nos cargos. Só o cargo Administrador recebe as novas sozinho.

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
| Complementar, `2a9fc99` | Aprovado com ressalva, problema 83 | Aprovado com ressalvas, problemas 84 a 88 | Aprovado com ressalvas para dados de teste, problema 82 |
| Lote, sem commit | Aprovado, com acabamentos | Reprovado na primeira rodada pelos problemas 86 e 93 a 95, aprovado na segunda | Aprovado com ressalvas na primeira e na segunda rodada, aprovado na terceira. Problemas 91, 92, 98 e 99 corrigidos |
| Ajustes finais do lote | Reprovado na primeira rodada pelos problemas 106 a 108, aprovado na segunda | Reprovado na primeira rodada pelos problemas 106 e 109, aprovado na segunda | Reprovado na primeira rodada pelo problema 106, aprovado na terceira. Problema 113 corrigido depois |
| Cartões, Maquinetas, Contábil e Extrato, sem commit | Reprovado na segunda rodada pelos problemas 116 e 118 e na terceira pelo 120, aprovado na quarta, com Movimentações. O PDF do extrato não foi avaliado por ele | Aprovado na segunda rodada | Reprovado na segunda rodada pelos problemas 114 a 117, aprovado na terceira, com Movimentações |
| Estorno único e extrato em árvore, sem commit | Estornos, cartões, cancelamento, documentos e PDFs aprovados na segunda rodada. Extrato na tela reprovado pelos problemas 135 e 136, aprovado na terceira com a ressalva do saldo em tela estreita, corrigida depois | Reprovado na primeira rodada pelos problemas 128 a 131, aprovado na segunda, com o problema 134 corrigido depois | Aprovado: um único motor, e o motivo nunca muda o comportamento. Não avaliou a interface nem concorrência real |

## Registro por cenário

Consolidado pelo auditor no L8, com uma situação por número. Substitui os registros por lote. A coluna da interface soma o que os avaliadores e o desenvolvedor operaram no navegador.

| Situação | 004 | 005 |
| --- | --- | --- |
| Homologado pela interface (121) | 1, 4, 14 a 19, 25, 33, 39 | 40, 41, 43 a 47, 53, 56 a 61, 63 a 66, 70, 76, 78, 80, 83, 85, 87, 89, 92, 93, 96, 97, 101, 103, 107, 113, 115 a 120, 124, 125, 126, 128, 129, 130, 132, 134, 135, 136, 139 a 144, 148 a 151, 153 a 159, 161, 162, 163, 165 a 180, 184, 185, 186, 188 a 191, 193 a 204, 206, 207, 208, 210, 211 |
| Provado só no servidor (80) | 2, 3, 5, 6, 7, 8, 10 a 13, 20 a 23, 26 a 32, 34 a 37 | 42, 48 a 52, 54, 55, 62, 67, 68, 69, 71 a 75, 77, 79, 81, 82, 84, 86, 88, 90, 91, 94, 95, 99, 100, 105, 106, 108 a 112, 114, 121, 122, 123, 131, 133, 137, 138, 145, 146, 147, 160, 164, 183, 187, 192, 205, 209 |
| Parcial (5) | | 104, 127, 152, 181, 182 |
| Substituído por cenário do 005 | 9, 24, 38 | |
| Fora do escopo, F18 | | 98, 102 |

Cenários da renegociação, 212 a 230, depois da homologação complementar:

| Situação | 005 |
| --- | --- |
| Homologado pela interface | 212, 214, 217, 219 a 223, 226, 228, 230 |
| Provado só no servidor | 213, 215, 216, 224, 229 |
| Parcial | 218, recusas da tela operadas em parte; 225, sem frete no original; 227, Voltar do navegador não pede confirmação |

Cenários das operações em lote, 231 a 255:

| Situação | 005 |
| --- | --- |
| Homologado pela interface | 236 a 238, 240, 249 a 253 |
| Parcial | 254: período fechado pela interface, falta de permissão só no servidor |
| Provado em PostgreSQL descartável, pelo desenvolvedor | 255 |
| Coberto pelo veredito da etapa Lote, sem situação por número | 231 a 235, 239, 241 a 248 |

Ressalvas: parte do 53 foi por requisição, e maquineta, cartão, item e fornecedor não têm exclusão no produto. No 92, a aceitação depois do estorno só foi provada no servidor. O 20 e o 137 usam fonte de bloqueio simulada, porque boleto não existe nesta entrega.

Os cinco parciais dependem de relatório de resultado e de previsão. A seção 12 do 005 é contrato de leitura, sem tela nesta entrega. Caixa, título e dívida estão provados.

O 30 e o 78 foram fechados pelo desenvolvedor, sem nova conferência do auditor. No 30, a listagem de Contas a receber fez 28 consultas em todos os filtros medidos. O plano da página usa índices e leva menos de 1 ms. O tempo está nos totais: a soma do que foi pago lê `financial_settlement_installments` e `financial_entries` inteiras (289 ms em aberto, 449 ms em todas). O filtro por vencimento usa o índice de empresa, direção e vencimento. No 78, os cinco totais aparecem lado a lado em Contas financeiras, sem soma entre eles.

## Dados deixados pela homologação

**O banco local foi recriado em 01/01/2027, e nada do que esta seção citava existe mais.** Os dados atuais vêm do seeder e de cenários lançados pela interface: recebimentos e pagamentos em Pix, vendas em maquineta, compras em cartão da empresa e transferências, de novembro de 2026 a janeiro de 2027. Os registros com prefixo `hv-`, `hv2-`, `uz-` e `uz2-` são dos avaliadores do estorno único. O texto abaixo fica como registro histórico.

Registros com prefixo `hom-` e `uso-` são dos avaliadores: cinco contas financeiras, um banco, um tipo inativo, um cargo e um usuário suspenso. Os parâmetros do financeiro foram preenchidos para testar descontos, juros e frete, com uma classificação qualquer, sem valor contábil. Itens Material de limpeza, Serviço de transporte e Consultoria mensal também são de teste.

A conta `hom- Integração` foi criada na homologação integrada, com administração fictícia. Registros `des-` e `aud-` são do desenvolvedor e do auditor.

Da renegociação ficaram os lançamentos `HG`, `H2`, `US teclado`, `Acordo homologado` e `Parcela avulsa 28780`.

Da homologação complementar ficaram os lançamentos `hc-`, `uc-` e `ac-`, o cartão `hc- Cartão`, o cargo `hc- Consulta` e um usuário de teste suspenso. A fatura 02/2027 do cartão de teste final 5151 foi paga com 60,00, incluindo 10,00 de uma compra anterior.

Das operações em lote ficaram os lançamentos `hl-`, `h3-`, `u3-`, `a3-`, `h4-`, `u4-` e `a4-`, alguns com baixa, estorno, devolução ou acordo. O `u3- F enorme` foi cancelado para não inflar os totais. Bloqueio por data e configurações de documentos voltaram ao padrão.

Da revisão de cartões e movimentações ficaram contas, maquinetas e vendas `h6-`, `u6-`, `a6-`, `h7-`, `u7-`, `a7-`, `a8-` e `H8-`, com depósitos compensados, corrigidos e desfeitos, e os lançamentos para saldo `m1-`, estornados.

## Controle de cheques

Entregue em 02/01/2027 pelo [plano 008](008-controle-de-cheques.md), com auditoria independente, disputa simultânea em PostgreSQL e homologação no navegador em 1440, 390 e 320 px.

## Pendências reais

- Cheques: um cheque quita um único título. As contas do sistema dos cheques ficam sem plano de contas, à espera do contador.
- Cheques, não comprovado no navegador: reabrir o título direto de Depositado, perda de cheque Em carteira e isolamento com uma segunda conta real. Os testes automatizados cobrem o isolamento.
- Estorno único, não comprovado pela interface: gravar Corrigir compensação com estorno descontado, estornar compras anteriores, manter o frete ao cancelar o lançamento e estornos simultâneos. A fatura vencida com data vermelha só foi conferida no código, porque a base local não tem uma.
- Depósito que só tem venda estornada: a janela corrige data e taxa. Se o banco mostra outro valor, não há caminho próprio para acertá-lo.
- Relatórios: 5.000 linhas reais e impressão em papel não foram testadas.
- Integração com sistemas de contabilidade: só planejada, no [plano 007](007-integracao-contabil.md).
- Se a resposta de uma baixa se perde e a pessoa cancela em vez de repetir, a listagem só mostra a baixa depois de atualizar, e o resumo a conta como pendente.
- Janelas de edição continuam fechando no X e em Cancelar sem perguntar. Clicar fora ou Esc não descarta o que foi digitado.
- Renegociação: a conversão de acordos do modelo antigo pode errar 1 centavo em caso raro. Eles só existem no banco local, já conferido.
- Renegociação, não comprovado: leitor de tela e gravações simultâneas com volume.
- Busca por nome presente em metade dos títulos, com 520 mil parcelas, leva de 2,7 a 2,9 s.
- Quais planos de contas usar em cada conta financeira (C7) e contrapartida dos ajustes (C9): dependem do contador. A exigência já existe (T124).
- Conta financeira sem módulo próprio ainda: dados de boleto, débito automático e adiantamento de fornecedor.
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
- Questões contábeis C1 a C18 (005, seção 18): nenhuma validada. Condicionam o uso com dados reais.
