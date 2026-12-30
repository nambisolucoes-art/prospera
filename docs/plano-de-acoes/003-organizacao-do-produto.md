# 003. Organização do produto e do tema de referência

## Inventário inicial

- A casca autenticada carregava definições de páginas do Bold por meio de `App.tsx`, inclusive nas telas de conta. Gráficos, CRM, mapas e comércio eletrônico estavam no mesmo espaço que componentes do produto. A demonstração tem rotas administrativas próprias. A separação abaixo mantém esse ponto de entrada.
- O levantamento partiu dos imports de `main.tsx`, das telas em `app`, da Landing e das rotas de exemplos. Foram deslocadas 52 pastas de páginas de exemplo e 101 pastas de componentes exclusivos, além de hooks, utilitários e tipos correspondentes. Um componente ainda compartilhado pode conter dados de exemplo que mereçam extração. O inventário por import também depende de conferência de referências por URL.
- A lista de Contas já definia colunas em `MainTable`; o rateio de Itens usava a mesma paginação, mas tinha sua própria estrutura. Etiquetas solicitava ações inline mesmo na aba Cadastro. Os três fluxos formam os exemplos iniciais dos padrões do produto.
- A triagem encontrou outras tabelas de produto em Vínculos de colaboradores, Diretório institucional, Detalhes de mídia e Detalhes de auditoria. Algumas são exibições de pares campo/valor. Examine a semântica antes de converter cada uma em tabela de registros.
- `public/assets` tinha 394 arquivos versionados no início. A fonte de ícones do FooTable é consumida em Organização via CSS, embora o componente de demonstração tenha saído da área de produto. Plugins por URL, fontes, imagens, Blade e CSS precisam de conferência própria.
- O backend tem 14 domínios, 28 arquivos em Controllers, 92 em Actions e 126 em Queries no levantamento inicial. Preserve `UI → Application → Domain` e a [convenção existente](../convencoes/arquitetura.md). A busca por FormRequest não encontrou usos em `app`. A Action `SaveWorkspacePreferenceAction` merece revisar a nomenclatura na tarefa de preferências da área de trabalho. Escopo, transação e auditoria exigem revisão por operação.
- Havia 51 migrations e nenhum schema consolidado. Há reversões deliberadamente bloqueadas quando perdem dados, incluindo a estruturação das classificações de itens. A unificação do catálogo também descarta os registros anteriores por decisão historicamente registrada no código da migration. Uma consolidação deve partir da estrutura resultante e provar o caminho de atualização a partir de uma instalação existente.

## Etapa 1. Demarcação do tema e componentes base

Entregue no workspace. O original fica disponível em [reference-theme](../../reference-theme/README.md), e as demonstrações integradas ficam em `resources/js/reference`. A checagem de arquitetura impede dependência direta das telas do produto. `MainTable` passou a ter cabeçalho próprio, `FormTable` compõe as tabelas de rateio, e Itens e Etiquetas usam o rodapé compartilhado. Os demais consumidores do rodapé padrão já recebem o alinhamento central.

## Etapa 2. Telas restantes e assets

Faça por módulo. Comece por Colaboradores e Institucional, depois Mídia e Auditoria. Inventarie tabela ou ficha, estados vazio e preenchido, acesso de consulta e edição, paginação, foco, seletores e tours. Migre para o componente adequado preservando densidade e comportamento. Verifique larguras 1440, 390 e 320 px. Classifique assets por uso em entradas, CSS, fontes, templates Blade e cargas dinâmicas. Isole os exclusivos dos exemplos somente depois de conferir os usos em navegador e no build.

## Etapa 3. Revisão do backend por fluxo

Use Itens e Classificações como primeira trilha e siga por Organização, Acessos, Colaboradores e Institucional; depois cubra os demais domínios. Para cada fluxo, examine a rota, escopo da Query, autorização literal, Data, Action, transação, Model, auditoria e testes. Corrija desvios por operação e preserve a compatibilidade da API durante a migração das telas. O inventário inicial é de estrutura, não um certificado de autorização ou desempenho.

## Etapa 4. Consolidação do esquema

Gere primeiro um schema para PostgreSQL descartável e compare constraints e índices com um banco criado pelas migrations atuais. Prove instalação vazia e atualização a partir de cópia sintética de uma instalação existente, mantendo dados e verificando permissões e auditoria. Verifique também a suíte SQLite em memória e a estratégia específica de schema para ela. O Laravel carrega o dump em instalações sem histórico e suporta dumps por conexão. Planeje a retenção do histórico e restauração antes de usar `schema:dump --prune`. [Laravel 13: migrations](https://laravel.com/php/docs/13.x/migrations#squashing-migrations).

## Etapa 5. Retirada das demonstrações

Quando a casca do produto cobrir os estados necessários, remova o carregador e as rotas administrativas de demonstração, então a pasta integrada e os assets exclusivos já classificados. Prove que as rotas do produto, telas públicas e deploy local continuam funcionando. A revisão original do tema continua identificada no GitHub.

## Fluxo com Claude Code

Use o [índice curto](../../CLAUDE.md), a convenção pertinente e um consumidor do mesmo padrão. Leia o exemplo original quando faltar uma variante. Mantenha regras compartilhadas em uma fonte e abra detalhes por tarefa. [Claude Code: memória de projeto](https://code.claude.com/docs/en/memory).
