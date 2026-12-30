# Arquitetura do frontend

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
| Uma ficha de negócio | `components/MainForm/MainForm.tsx` e `components/MainForm/FormFields.tsx` |
| Formulário HTTP e link interno | `components/JsonForm/` e `components/AppLink/` |
| Cartões | `CardBox` para a caixa padrão, `AuthCard` para entrada e `StatisticsCard` para indicadores |
| Espaçamento, bordas e cores | `resources/js/styles/tokens.css` |
| Um exemplo visual do Bold | [Tema de referência](../../reference-theme/README.md) |

Os caminhos de frontend partem de `resources/js`. As pastas de módulos usam inglês e refletem os domínios em `app/Domains`. Exemplos incluem `items` e `Items`, `organization` e `Organization`, `employees` e `Employees`. `customers-suppliers` reúne a implementação compartilhada de Clientes e Fornecedores. Em `modules/items`, procure a listagem em `catalog`, Plano de contas e Centros de custo em `classifications`, e Unidades de medida em `units`. As rotas e os rótulos seguem o idioma da aplicação.

Os arquivos `*.screen.tsx` são entradas de rota. O editor, os campos, os estilos e os tipos usados por aquela tela ficam junto do módulo. `app/shared/` guarda somente peças usadas por vários fluxos internos, como o editor remoto de uma aba. A organização é por funcionalidade, conforme o padrão de co-localização documentado no [Redux Style Guide](https://redux.js.org/style-guide/#structure-files-as-feature-folders-with-single-file-logic). Coloque colunas específicas, formatação de dados, estado da tela e ações de negócio junto ao módulo consumidor. Suba para `components/` quando a peça representar um padrão do produto. Componentes de apresentação recebem dados, callbacks e conteúdo React por propriedades. A página coordena navegação e regras de interação. O Laravel valida permissões e escopo. [Thinking in React](https://react.dev/learn/thinking-in-react) e [Passing Props](https://react.dev/learn/passing-props-to-a-component).

## Duas tabelas de negócio

| Contexto | Componente | O que a tela entrega |
| --- | --- | --- |
| Listagem inteira, como Contas | `MainTable` | Colunas tipadas, função de renderização de célula, chave da linha, filtros, ações e página retornada pelo servidor |
| Ficha ou formulário, como os rateios de Itens | `FormTable` | Título, colunas, linhas, ações e, quando necessária, paginação. Seleção e edição pertencem ao módulo |

`MainTableHeader` apresenta o total centralizado e as ações de topo. O cabeçalho da tabela define as colunas, e o corpo renderiza as linhas e o estado vazio. `MainTablePagination` compõe faixa de registros, navegação e registros por página. A mesma paginação atende listagens com links e tabelas de ficha com callbacks. `Table` é a base HTML compartilhada. Use `th scope="col"` nas colunas e identifique tabelas e controles. [W3C Tables Tutorial](https://www.w3.org/WAI/tutorials/tables/).

## Fichas

Use a casca de página ou de aba e `MainFormSection` dentro de `MainForm`. O rodapé padrão da ficha tem separador, acompanha a rolagem e centraliza as ações. Use `MainFormActions` para Cancelar e Salvar e `MainFormFooter` quando uma ficha de consulta tiver ações próprias. A apresentação inline atende modais e editores internos. Ao alterar uma tela, confira o [guia visual](validacao-visual.md).

## Limite com o tema

O produto usa seus próprios componentes e tokens. Exemplos exclusivos ficam em `resources/js/reference`. O carregador de demonstrações em `ApiApplication` é o único acesso do produto a essa pasta e usa importação dinâmica. `npm run check:architecture` verifica essa fronteira. A demonstração pode usar as peças compartilhadas do Prospera. Os assets em `public/assets` exigem inventário próprio porque CSS, Blade e plugins podem acessá-los por URL. [Importação dinâmica no Vite](https://vite.dev/guide/features.html#dynamic-import).

## Menu lateral

Calcule a seção ativa pela rota da página e preserve o mesmo destaque na listagem e nas abas da ficha. No menu recolhido, o painel começa na linha do ícone. Grupos exibem os links abaixo do título. O teclado abre os grupos com Enter e fecha a projeção com Esc. O Prospera usa seus tokens de cor e mantém autorização e resolução de contexto próprias. [Referência de comportamento no GNAI2](https://github.com/Woquiton/GNAI2/tree/286483f5f006b6806f4568b32261dae1a81b204c/resources/js/components/Navigation/SidebarPrimary).
