# Arquitetura do frontend

As decisões de frontend seguem os [pilares de arquitetura do Prospera](arquitetura.md#pilares-de-arquitetura). Use dois espaços em TypeScript, JavaScript, JSX, TSX e CSS. O [`.editorconfig`](../../.editorconfig) define o recuo. Ao editar uma tela, quebre assinaturas, objetos e propriedades JSX quando isso facilitar a leitura. Aplique a convenção aos trechos trabalhados.

| Quero alterar | Começo em |
| --- | --- |
| Login, recuperação de senha, verificação e segundo fator | `app/auth/` |
| Escolha da conta e aceitação de convites | `app/access/` |
| Perfil, senha, aparência e segurança da identidade | `app/settings/` |
| Administração da plataforma e cadastro do contratante | `app/platform/accounts/` |
| Tela de negócio | `app/modules/<domínio>/` |
| Menu, seleção organizacional e moldura das telas internas | `app/navigation/` |
| A casca autenticada | `resources/js/app/AppShell.tsx` |
| Uma listagem de registros | `components/MainTable/MainTable.tsx` |
| Uma tabela dentro de uma ficha | `components/FormTable/FormTable.tsx` |
| Linhas de uma ficha editadas em janela, com seleção, exclusão e totais | `components/FormTable/EditableTable.tsx`, com `components/Modal/RowDialog.tsx` para a janela |
| Bloco que recalcula no servidor sem sair do lugar | `components/BusyRegion/BusyRegion.tsx` |
| Totais em caixas no fim de uma ficha ou janela | `components/TotalCards/TotalCards.tsx` |
| Busca no servidor com mais de um dado por opção | `columns` em `RemoteSelect` e `SearchFilter`. A busca acontece ao abrir |
| Uma ficha de negócio | `components/MainForm/MainForm.tsx` e `components/MainForm/FormFields.tsx` |
| Formulário HTTP e link interno | `components/JsonForm/` e `components/AppLink/` |
| Cartões | `CardBox` para a caixa padrão, `AuthCard` para entrada e `StatisticsCard` para indicadores |
| Filtro de listagem com busca no servidor | `components/SelectControl/SearchFilter.tsx`. Em fichas, `RemoteSelect` |
| Filtros avançados de uma listagem | `components/CollapsePanel/CollapsePanel.tsx`, na propriedade `moreFilters` de `MainTable` |
| Exportar uma listagem em PDF e CSV | `components/ExportActions/ExportActions.tsx`, em `toolbarActions` de `MainTable` |
| Totais de uma listagem, acima da tabela | `components/Overview/Overview.tsx`, na propriedade `overview` de `MainTable` |
| Espaçamento, bordas e cores | `resources/js/styles/tokens.css` |
| Um exemplo visual do Bold | [Tema de referência](../../reference-theme/README.md) |

Os caminhos de frontend partem de `resources/js`. As pastas de módulos usam inglês e refletem os domínios em `app/Domains`. Exemplos incluem `items` e `Items`, `organization` e `Organization`, `employees` e `Employees`. `customers-suppliers` reúne a implementação compartilhada de Clientes e Fornecedores. Em `modules/items`, procure a listagem em `catalog`, Plano de contas e Centros de custos em `classifications`, e Unidades de medida em `units`. As rotas e os rótulos seguem o idioma da aplicação.

Os arquivos `*.screen.tsx` são entradas de tela. O editor, os campos, os estilos, os tipos e as regras de interação ficam junto da funcionalidade. `app/shared/` guarda peças usadas por vários fluxos internos, como o editor remoto de uma aba. Promova uma peça para `components/` quando ela representar um padrão do produto com a mesma responsabilidade em diferentes contextos. Componentes de apresentação recebem dados, callbacks e conteúdo React por propriedades. A página coordena navegação e regras de interação. O Laravel valida permissões e escopo.

## Endereços, endpoints e telas

| Conceito | Responsabilidade | Exemplo em Itens |
| --- | --- | --- |
| Rota web | Endereço que entrega o HTML inicial ao navegador | `GET /contas/{conta}/itens` |
| Endpoint de consulta | Retorna dados autorizados em JSON | `GET /contas/{conta}/itens` com `Accept: application/json`, ou `GET` no endereço de visualizar ou editar um registro |
| Endpoint de preparação do cadastro | Autoriza a inclusão e retorna opções atuais para a ficha | `GET /contas/{conta}/itens/cadastrar` |
| Endpoint de criação | Valida e grava um novo registro | `POST /contas/{conta}/itens` |
| Endpoint de atualização | Valida e grava alterações no registro | `PATCH /contas/{conta}/itens/{id}` |
| Registro de telas React | Associa nomes de rotas Laravel a módulos de interface | `account.items.index` seleciona `modules/items/catalog/items` |
| Estado das abas | Decide qual painel está visível dentro da página | `RecordTabs` alterna Listagem e Cadastro na mesma URL |
| Alterações não salvas | Pergunta uma vez, antes de sair por menu, link, aba, seletor de estabelecimentos, Voltar do navegador ou fechamento da página | `MainForm` já faz: compara os campos com o início e libera depois de gravar. Ficha com estado próprio usa `useUnsavedChanges`. `Modal` protege os próprios campos. `<form>` de página fora do `MainForm` usa `useFormChanges`. Seleção de linhas e paginação não contam. Ação que descarta a ficha sem navegar chama `askToLeave` |

O Laravel é a fonte de verdade de métodos HTTP, caminhos públicos, formatos de resposta, autorização e escopo. Um mesmo `GET` pode entregar HTML ou JSON pela negociação de conteúdo. Os endpoints JSON têm contrato próprio e podem ser usados por futuros clientes com autenticação adequada. Consulte as [rotas da conta](../../routes/account.php) e o [ApiPage](../../app/Support/ApiPage.php).

Ao criar uma página, nomeie a rota `GET` no Laravel e devolva os dados com `ApiPage::respond`. O JSON traz o nome da rota da requisição no campo `page_route`. Associe esse nome ao módulo em [applicationScreens.ts](../../resources/js/app/applicationScreens.ts). Rotas diferentes podem usar o mesmo módulo, como Plano de contas e Centros de custos. Uma escolha de apresentação da mesma rota usa os dados da página, como `forSecurity` na confirmação de senha. O Vite carrega os módulos de tela sob demanda.

Endpoints de detalhes, arquivos, consultas auxiliares e escritas mantêm seu contrato HTTP. Adicione ao registro React as rotas com tela web própria. Os testes conferem se cada nome registrado aceita `GET` no Laravel e se todos os módulos de tela estão representados. [Contrato das rotas](../../tests/Feature/ApplicationScreenRoutesTest.php) e [registro de telas](../../tests/Frontend/applicationScreens.test.ts).

[ApiApplication.tsx](../../resources/js/app/ApiApplication.tsx) coordena a navegação React. Resolve o endereço contextual da aba, cancela a navegação anterior, solicita o JSON via `apiRequest` e segue redirecionamentos. Usa o `page_route` da resposta final para carregar a tela e atualizar o histórico. Uma página aceita pelo Laravel é aberta com o caminho sem a barra final, preservando a consulta e a âncora. A aplicação também responde aos botões Voltar e Avançar, apresenta erros, trata falhas no carregamento de arquivos e fornece a página atual via `ApiPageContext`. A chave da tela inclui conta, contexto e seleção consolidada quando aplicáveis, para que o estado de uma ficha fique no seu contexto.

[ModuleLayout.tsx](../../resources/js/app/navigation/ModuleLayout.tsx) é a moldura das telas internas. Combina menu, seção ativa, cabeçalho e abas de registros no `AppShell`. O [accountNavigation.ts](../../resources/js/app/navigation/accountNavigation.ts) define grupos e visibilidade do menu pela plataforma, conta ou identidade. [organizationNavigation.ts](../../resources/js/app/navigation/organizationNavigation.ts) seleciona o destino de Configurações e ajuda os formulários a voltar para a árvore de organização. Os endereços `@/` e `~/` seguem a conta e o estabelecimento da URL da aba. `screenPath` normaliza o caminho para o destaque do menu e a ajuda contextual. Consulte o [contexto organizacional](contexto-organizacional.md#contexto-da-requisição).

## Duas tabelas de negócio

| Contexto | Componente | O que a tela entrega |
| --- | --- | --- |
| Listagem inteira, como Contas | `MainTable` | Colunas tipadas, função de renderização de célula, chave da linha, filtros, ações e página retornada pelo servidor |
| Ficha ou formulário, como os rateios de Itens e os contatos de Pessoas | `FormTable` | Título, cabeçalho, linhas, estado vazio, ações e rodapé. Seleção, paginação local e edição são controladas pelo módulo consumidor |

`MainTableHeader` apresenta o total centralizado e as ações de topo. Todas as colunas se redimensionam, menos a última e as travadas, e o conteúdo fica sempre à esquerda, junto da linha que se arrasta. `fixed` só protege a largura inicial. O cabeçalho da tabela define as colunas, e o corpo renderiza as linhas e o estado vazio. `MainTablePagination` compõe faixa de registros, navegação e registros por página. A mesma paginação atende listagens com links e tabelas de ficha com callbacks. `Table` é a base HTML compartilhada. Use `th scope="col"` nas colunas e identifique tabelas e controles. [W3C Tables Tutorial](https://www.w3.org/WAI/tutorials/tables/).

### Duplo clique na linha

`Table` centraliza o comportamento: o duplo clique numa linha aciona o botão de edição dela. Marque esse botão com `rowEdit` em `Button`. A edição abre na mesma aba de Cadastro, com as permissões e os bloqueios do botão. Cliques em botões, links e campos ficam de fora, e linhas sem edição não reagem. Não crie `onDoubleClick` na tela nem abra outra guia. Árvores fora de `Table` usam `editRowOnDoubleClick`.

## Fichas

Use a casca de página ou de aba e `MainFormSection` dentro de `MainForm`. O rodapé padrão da ficha tem separador, acompanha a rolagem e centraliza as ações. Use `MainFormActions` para Cancelar e Salvar e `MainFormFooter` quando uma ficha de consulta tiver ações próprias. A apresentação inline atende modais e editores internos. Ao alterar uma tela, confira o [guia visual](validacao-visual.md).

## Exemplo de Itens

1. O menu abre `/contas/{conta}/itens`. O [ItemController](../../app/Domains/Items/UI/Controllers/ItemController.php) entrega a listagem paginada, filtros e permissões. As opções de cadastro ficam no `GET /contas/{conta}/itens/cadastrar`, que substitui o campo `create_form` na resposta da listagem. O endpoint retorna `units`, `references` e as permissões da ficha.
2. A [tela de Itens](../../resources/js/app/modules/items/catalog/items.screen.tsx) passa filtros, colunas e ações a `MainTable`. **Cadastro** e **Cadastrar** abrem o [ItemEditor](../../resources/js/app/modules/items/catalog/ItemEditor.tsx) com os campos básicos disponíveis. `RemoteRecordForm` consulta as opções e atualiza a mesma ficha, preservando o preenchimento. Os controles que dependem das opções e o botão **Salvar** aguardam a consulta. **Listagem** e **Cancelar** voltam à tabela por estado local, com a mesma URL, filtros e página.
3. O ícone de informação consulta `GET .../{id}/visualizar` e mostra os dados do item em um modal sobre a listagem. O lápis consulta `GET .../{id}/editar` e abre a ficha na aba. Esses endpoints entregam JSON. Cadastro e edição usam a mesma consulta de unidades e referências financeiras.
4. Na ficha, [ItemFinancialFields](../../resources/js/app/modules/items/catalog/ItemFinancialFields.tsx) organiza os fluxos independentes de Receita e Despesa. [ItemAllocationTable](../../resources/js/app/modules/items/catalog/ItemAllocationTable.tsx) compõe `FormTable` e usa `MainTablePagination` para apresentar a paginação local. [ItemAllocationEditor](../../resources/js/app/modules/items/catalog/ItemAllocationEditor.tsx) edita uma linha e limita a soma durante o preenchimento a 100%. Na gravação do item, cada rateio preenchido precisa totalizar exatamente 100%.
5. **Salvar** envia `POST` para criar ou `PATCH` para atualizar. Após o sucesso, a aba fecha e a aplicação atualiza a listagem com os filtros atuais.

Departamentos e Funções seguem o mesmo fluxo. O campo `creatable` vem de `GET .../cadastrar`. O `GET .../{id}/editar` devolve `row` com o registro atual. O campo `companies` permanece na listagem para filtrar por empresa. Os endpoints dessas fichas servem JSON e ficam fora do registro de páginas React.

Cada abertura de cadastro solicita opções novas no escopo atual. Filtrar ou paginar a listagem não solicita dados da ficha. Para escolher um pré-carregamento no futuro, meça a frequência de abertura, o volume de opções e a latência. Vincule qualquer reuso à conta e ao contexto de acesso e considere mudanças nas opções em outra aba.

## Limite com o tema

O produto usa seus próprios componentes e tokens. Exemplos exclusivos ficam em `resources/js/reference`. A rota `saas.theme.preview` usa o import dinâmico de demonstrações em `ApiApplication`, o único acesso do produto a essa pasta. `npm run check:architecture` verifica essa fronteira. A demonstração pode usar as peças compartilhadas do Prospera. Os assets em `public/assets` exigem inventário próprio porque CSS, Blade e plugins podem acessá-los por URL. [Importação dinâmica no Vite](https://vite.dev/guide/features.html#dynamic-import).

## Menu lateral

Calcule a seção ativa pela rota da página e preserve o mesmo destaque na listagem e nas abas da ficha. Dentro da conta, `SidebarAreas` mostra os ícones das áreas e o painel com as telas da área aberta. Recolhido, o painel se projeta ao passar o mouse, e o clique o mantém aberto. Toda área tem painel, mesmo com uma tela só, e o painel desliza de dentro da barra. Títulos de seção ficam em maiúsculas, e grupos têm a pasta aberta ou fechada. Não use `Tooltip` no menu. O teclado abre com Enter e fecha com Esc. O Prospera usa seus tokens de cor e mantém autorização e resolução de contexto próprias. [Referência de comportamento no GNAI2](https://github.com/Woquiton/GNAI2/tree/286483f5f006b6806f4568b32261dae1a81b204c/resources/js/components/Navigation/SidebarPrimary).
