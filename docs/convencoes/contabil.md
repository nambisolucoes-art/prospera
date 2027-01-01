# Obrigatoriedade contábil

A exportação para sistemas de contabilidade é uma frente futura, só planejada no [plano 007](../plano-de-acoes/007-integracao-contabil.md).

Dê a cada conta o controle sobre o uso obrigatório de plano de contas e centro de custos. A conta define duas opções independentes por módulo em **Configurações > Contábil**. As duas começam desligadas, inclusive nas contas existentes.

## Integração de um módulo

1. Registre o módulo em `AccountingModule`, com uma chave estável e o nome mostrado na configuração. Acrescente os dois campos ao histórico da conta em `Client::auditedFields()`.
2. Junto das opções da ficha, devolva a política do módulo para sinalizar campos obrigatórios. Preserve as permissões próprias para cadastrar classificações. Os seletores oferecem as classificações analíticas autorizadas para o contexto do registro.
3. Leia a política atual da conta na transação de criação ou edição, antes de gravar. Valide a obrigatoriedade no Model ou no Value Object e retorne erros de campo. A página de configuração usa a mesma trava de conta que as escritas de Itens, de modo que uma mudança concorrente seja aplicada segundo a ordem das transações.
4. Documente quais fluxos e seções exigem cada campo. Cubra com testes as opções independentes, a conta sem configuração, a separação entre contas e a edição de registros anteriores à mudança.
5. Use o registro da conta da URL e permissões por ação. A consulta da configuração usa `account.accounting.view`; a alteração usa `account.accounting.update`. Os eventos pertencem à conta e registram os valores alterados.

## Itens

Receita e Despesa são opcionais. Aplique a regra contábil somente nas seções marcadas. Exigir plano de contas pede um plano analítico na seção. Exigir centro de custos pede um rateio com ao menos um centro analítico, totalizando 100%. Rateios informados voluntariamente também totalizam 100%. Na tentativa de salvar, reúna os erros de formato e de obrigatoriedade contábil em uma única resposta.

A regra se aplica a novos cadastros e ao próximo salvamento dos existentes. A alteração da configuração mantém os dados já gravados. Desligar uma opção torna o campo opcional e mantém os vínculos cadastrados.

## Cadastros compartilhados da conta

Plano de Contas e Centros de Custo pertencem ao mesmo escopo de Itens, `account_id`. As empresas da conta compartilham esses cadastros. Uma eventual escrituração por empresa precisará de um modelo próprio de escopo e mapeamento.

O código é único na conta e no tipo de cadastro. O código do filho começa com o do superior e recebe um segmento numérico. Na raiz usa somente o número. No cadastro avulso, o prefixo do código identifica o superior imediato na mesma conta e no mesmo cadastro. A inclusão pelo botão + fixa o prefixo do superior, sugere o próximo segmento e verifica se ele está em uso. A gravação confirma a disponibilidade novamente sob a trava da conta. No cadastro ou na mudança de superior, o sistema gera o próximo segmento da árvore quando o campo fica em branco. O operador pode editar o código mantendo o prefixo hierárquico. O limite é de 240 caracteres, com até 15 dígitos por segmento. Centro de custos tem hierarquia própria. A necessidade de saldo inicial depende de uma futura definição contábil de origem, data e finalidade.

Ao editar o código ou mover um registro, a operação substitui o prefixo e ajusta o nível de cada descendente na mesma transação auditada. Os IDs ficam preservados. O superior deve ser sintético do mesmo cadastro e da mesma conta. A mudança de superior exige um destino ativo e exclui o próprio registro e seus descendentes. Mudanças de natureza se propagam às filhas já configuradas quando suas classificações e vínculos permitem. A operação é recusada se exigir nova classificação de Resultado em uma analítica filha ou violar vínculos de Itens. Contas pendentes seguem para revisão explícita.

A natureza do plano é definida na raiz e herdada pelas filhas. A classificação Receita, Despesa ou Custo é permitida em registros sintéticos de Resultado e obrigatória nos analíticos de Resultado. Quando o superior tem classificação, ela é herdada. A edição do grupo mostra o total de descendentes que receberão a nova classificação e aplica a mudança em transação auditada. Vínculos incompatíveis com Itens bloqueiam a operação. Ao retirar a classificação de um grupo, os descendentes conservam a classificação vigente. Os seletores de Itens aceitam Receita na seção de receita e Despesa ou Custo na seção de despesa. **Custo** é uma classificação contábil de resultado. **Custo de referência** é um valor cadastral do item e independe da classificação contábil.

**Conta transitória** e **Repasse de terceiros** são sinalizadores independentes em contas analíticas de qualquer natureza. O primeiro sinaliza valores temporários sujeitos a identificação, conciliação ou reclassificação. O segundo identifica valores de terceiros a entregar ao destinatário. Ambos são informativos. O reconhecimento contábil depende da operação e de suas contrapartidas, sem exclusão automática de receita ou de demonstrações.

A trava da conta precede as leituras em escritas do cadastro, dos Itens e das suas exigências contábeis. A situação de um nó é individual. Inativar um grupo impede incluir filhos nele, preservando a situação dos filhos existentes. Um item pode manter a conta compatível já vinculada e um rateio com centro inativo no mesmo lado e com o mesmo percentual.

### Migração e revisão

A migração aditiva preenche códigos e níveis onde o esquema anterior não tinha esses campos, por ordem de ID entre irmãos. A migração preserva IDs, descrições, relações da árvore, itens e rateios. Contas contábeis antigas sem natureza permanecem pendentes até revisão explícita. As classificações já existentes são preservadas, sem inferência por nome ou por uso. Revise primeiro as raízes e depois suas filhas. A ficha do item mostra o vínculo incompatível e exige revisão no próximo salvamento. Uma conta antiga usada dos dois lados só poderá continuar em um deles após receber classificação. Corrija o outro lado na ficha do item. A migração interrompe se encontrar uma árvore desconectada, ciclo ou filhos de um registro analítico, preservando os dados para correção explícita.

Antes de aplicar a migração, o inventário abaixo identifica os itens da conta com vínculos a revisar. Use o ID da conta no parâmetro `:account_id`. Quando os dois IDs forem iguais, a mesma conta foi usada nas duas seções e pelo menos uma seção precisará de outro vínculo.

```sql
SELECT id, revenue_plan_id, expense_plan_id
FROM items
WHERE account_id = :account_id
  AND (revenue_plan_id IS NOT NULL OR expense_plan_id IS NOT NULL)
ORDER BY id;
```

### Modelos iniciais opcionais

Os modelos do Prospera incluem quatro naturezas e exemplos de Receita, Despesa e Custo. O plano inicial tem quatro raízes sintéticas: Ativo, Passivo, Patrimônio Líquido e Resultado. As quatro raízes do modelo são protegidas por sua identificação no banco. Podem receber nova descrição e ter a situação alterada mediante permissão. Código, natureza, superior e tipo ficam fixos, e o modelo mantém quatro raízes. Os filhos diretos de Resultado devem definir a classificação quando ainda não a herdaram. Planos personalizados ou importados mantêm suas raízes próprias e seguem as regras gerais de hierarquia. O modelo inicial se aplica somente a um cadastro vazio. Uma migração reconhece a estrutura padrão anterior pela combinação de códigos, tipos, naturezas e grupos de Resultado. O modelo de centros parte de uma raiz sintética, com Administrativo, Comercial, Eventos e Operações e seus desdobramentos. Foram pensados para associações, CDLs e entidades sem finalidade de lucros, com contas de patrimônio social, mensalidades e serviços. A entidade pode adaptar a estrutura, inclusive para segregar atividades e recursos sujeitos a restrições. [Plano de contas no CFC](https://cfc.org.br/tecnica/perguntas-frequentes/plano-de-contas/), [ITG 2002 (R1)](https://cfc.org.br/tecnica/normas-brasileiras-de-contabilidade/normas-especificas/).

A aplicação é explícita e exige o código da conta, o tipo de cadastro e o e-mail de um operador com permissão de criação. A operação verifica o vínculo ativo, registra a autoria e aplica o modelo somente se aquele tipo de cadastro estiver vazio. Reexecuções após a aplicação ou personalização preservam o cadastro. O provisionamento normal inicia com árvores vazias.

```bash
php artisan accounting:apply-template codigo-da-conta plan --actor=operador@entidade.example
php artisan accounting:apply-template codigo-da-conta center --actor=operador@entidade.example
```

`ChartOfAccountsSeeder` e `CostCenterSeeder` usam os modelos no cenário sintético local. Para contas reais, use o comando específico em vez de executar os seeders de demonstração.

Na ECD, o I050 descreve o plano próprio, com código, natureza, tipo, nível e superior. O I051 é o mapeamento referencial, o I052 vincula códigos de aglutinação das demonstrações e o I100 identifica os centros de custos usados na contabilidade. A Lei 6.404/1976 trata a estrutura patrimonial nos arts. 178 a 182 e a demonstração do resultado no art. 187. A árvore de centros, a numeração automática, a classificação para uso em Itens e os indicadores são decisões do Prospera. [Manual da ECD, leiaute 9, janeiro de 2026](https://www.gov.br/sped/pt-br/assuntos/escrituracoes-digitais/ecd/manuais-e-documentos-tecnicos/manual_de_orientacao_da_ecd_leiaute_9_janeiro_2026.pdf/@@display-file/file), [Lei 6.404/1976](https://www.planalto.gov.br/ccivil_03/leis/l6404compilada.htm).
