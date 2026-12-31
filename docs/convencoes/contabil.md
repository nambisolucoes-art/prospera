# Obrigatoriedade contábil

Dê a cada conta o controle sobre o uso obrigatório de plano de contas e centro de custo. A conta define duas opções independentes por módulo em **Configurações > Contábil**. As duas começam desligadas, inclusive nas contas existentes.

## Integração de um módulo

1. Registre o módulo em `AccountingModule`, com uma chave estável e o nome mostrado na configuração. Acrescente os dois campos ao histórico da conta em `Client::auditedFields()`.
2. Junto das opções da ficha, devolva a política do módulo para sinalizar campos obrigatórios. Preserve as permissões próprias para cadastrar classificações. Os seletores oferecem as classificações analíticas autorizadas para o contexto do registro.
3. Leia a política atual da conta na transação de criação ou edição, antes de gravar. Valide a obrigatoriedade no Model ou no Value Object e retorne erros de campo. A página de configuração usa a mesma trava de conta que as escritas de Itens, de modo que uma mudança concorrente seja aplicada segundo a ordem das transações.
4. Documente quais fluxos e seções exigem cada campo. Cubra com testes as opções independentes, a conta sem configuração, a separação entre contas e a edição de registros anteriores à mudança.
5. Use o registro da conta da URL e permissões por ação. A consulta da configuração usa `account.accounting.view`; a alteração usa `account.accounting.update`. Os eventos pertencem à conta e registram os valores alterados.

## Itens

Receita e Despesa são opcionais. Aplique a regra contábil somente nas seções marcadas. Exigir plano de contas pede um plano analítico na seção. Exigir centro de custo pede um rateio com ao menos um centro analítico, totalizando 100%. Rateios informados voluntariamente também totalizam 100%. Na tentativa de salvar, reúna os erros de formato e de obrigatoriedade contábil em uma única resposta.

A regra se aplica a novos cadastros e ao próximo salvamento dos existentes. A alteração da configuração mantém os dados já gravados. Desligar uma opção torna o campo opcional e mantém os vínculos cadastrados.
