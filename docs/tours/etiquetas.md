# Tours de Etiquetas

Artigo `/ajuda/etiquetas`. Listagem em `/conta/etiquetas`. Os endereços antigos de cadastro e edição abrem o formulário na própria página.

1. `PageHeaderTour`: título e abas **Listagem** e **Cadastro**.
2. `BusinessListTour`: filtros, tabela, **Cadastrar** à direita de **Colunas** e paginação.
3. `tag-fields` e `tag-modal-actions`: explicam os dados e ações quando o formulário já estiver aberto.


Etiquetas especiais não podem ser alteradas. Na inspeção somente leitura, ações de escrita são ocultadas. Conferir validação, seletor de cor, retorno do foco, cadastro e edição na aba Cadastro, além de 1440, 390 e 320 px.

O marcador Especial com estrela é exclusivo da listagem de Etiquetas. Os modais e demais telas mantêm nome e cor, sem estrela.

O formulário apresenta Situação. A listagem mostra Ativa ou Inativa e a ação Excluir etiqueta com ícone de borracha, desabilitada quando existem vínculos. O tour não confirma exclusões nem altera a situação.

A paleta sobrepõe os campos sem aumentar a altura do formulário. Cancelar é branco e Salvar é verde. A confirmação de exclusão usa modal pequeno com botão Excluir sem ícone; a borracha permanece na tabela.

A visualização da etiqueta usa o tamanho padrão do Modal (600 px no desktop), com adaptação automática ao celular. A revisão mantém os alvos e a ordem do tour: o ajuste reduz somente a largura da janela de leitura, sem alterar os controles do cadastro.

Validação do ajuste de largura: Chromium em 1440, 390 e 320 px, visualização carregada com nome, badge e situação, fechamento por Esc e botão e retorno de foco à ação da tabela. Sem rolagem horizontal. Visualização de Cargos preservada em 900 px. Arquitetura e TypeScript aprovados; Docker reconstruído e saudável.

O filtro e o seletor **Módulo** incluem Clientes, Fornecedores e Colaboradores. No cadastro novo, Clientes é o padrão. Registros anteriores preservam sua classificação como Cadastro anterior; podem ser inativados sem remover seus vínculos. Os alvos e a ordem do tour permanecem válidos. Etiquetas comerciais convencionais são oferecidas no formulário do próprio papel.

A etiqueta especial Colaborador (S04) aparece na listagem como Sistema, somente leitura, sem editar nem excluir. Os alvos e a ordem do tour permanecem válidos.
