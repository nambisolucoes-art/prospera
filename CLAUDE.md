# Prospera

Laravel 13 e PostgreSQL com Octane/FrankenPHP. React e TypeScript consomem respostas JSON do Laravel.

- Use [AGENTS.md](AGENTS.md) como índice. Abra as convenções da tarefa e a seção da etapa em andamento.
- Para React, comece em [Arquitetura do frontend](docs/convencoes/frontend.md). Listagens usam `MainTable`. Tabelas dentro de fichas usam `FormTable`. Fichas usam `MainForm` e o rodapé compartilhado.
- Procure o componente existente e um consumidor do produto antes de criar uma variante. Consulte `reference-theme/` somente quando precisar do exemplo original.
- Conta e estabelecimento vêm da URL. Mantenha escopo e autorização no servidor e teste com SQLite em memória.
