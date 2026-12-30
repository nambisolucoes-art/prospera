# Prospera: ambiente Docker local
#
# make up: o código e os assets (npm run build) ficam dentro da imagem, como em produção.
# make dev: o código é montado no container, o Vite atualiza o frontend com HMR e o Octane
# reinicia os workers quando o PHP muda. Nos dois, docker/start.sh executa as migrations,
# permissions:sync e audit:check.

COMPOSE     := docker compose
UP_BUILD    ?= --build
DEV_COMPOSE := APP_UID=$$(id -u) APP_GID=$$(id -g) $(COMPOSE) -f compose.yaml -f compose.dev.yaml
APP         := $(COMPOSE) exec app
ARTISAN     := $(APP) php artisan

.DEFAULT_GOAL := help

.PHONY: help up dev dev-up dev-logs update down restart build rebuild ps logs logs-all shell tinker art \
        migrate migrate-status rollback fresh seed permissions-sync audit-check clear \
        test lint create-user prepare-sqlite

help: ## Lista os comandos disponíveis
	@awk 'BEGIN {FS = ":.*## "} /^[a-zA-Z_-]+:.*## / { printf "  \033[32m%-18s\033[0m %s\n", $$1, $$2 }' $(MAKEFILE_LIST)

# Aplicação

ifneq ($(filter dev dev-up,$(MAKECMDGOALS)),)
up: dev
else
up: ## Sobe a imagem com os assets compilados e roda as migrations
	$(COMPOSE) up $(UP_BUILD) --wait --remove-orphans
	@echo "Aplicação: http://localhost:$${APP_PORT:-8000}  Mailpit: http://localhost:$${MAILPIT_PORT:-8025}"
endif

dev: ## Sobe em desenvolvimento: Vite com HMR e Octane --watch, sem rebuild a cada alteração
	$(DEV_COMPOSE) up --build --wait --remove-orphans
	@echo "Aplicação: http://localhost:$${APP_PORT:-8000}  Vite: http://localhost:$${VITE_PORT:-5174}  Mailpit: http://localhost:$${MAILPIT_PORT:-8025}"

dev-up: dev ## Equivale a make dev

dev-logs: ## Acompanha os logs do app e do Vite no desenvolvimento
	$(DEV_COMPOSE) logs -f --tail=100 app vite

update: ## Atualiza pelo git (somente fast-forward) e mantém o modo Docker atual
	git pull --ff-only
	@services=$$($(DEV_COMPOSE) ps --all --services) && \
	if printf '%s\n' "$$services" | grep -qx vite; then \
		$(DEV_COMPOSE) up --build --force-recreate --wait app vite; \
	else \
		$(MAKE) --no-print-directory up; \
	fi

down: ## Para os containers, inclusive os do make dev, e preserva os volumes
	$(DEV_COMPOSE) down

restart: ## Reinicia o app sem rebuild e roda as migrations da inicialização
	$(COMPOSE) restart app

build: ## Somente reconstrói a imagem, sem subir
	$(COMPOSE) build app

rebuild: ## Reconstrói a imagem sem cache e sobe
	$(COMPOSE) build --no-cache app
	@$(MAKE) --no-print-directory up

ps: ## Mostra o estado dos containers
	$(COMPOSE) ps

logs: ## Acompanha os logs do app
	$(COMPOSE) logs -f --tail=100 app

logs-all: ## Acompanha os logs de todos os serviços
	$(COMPOSE) logs -f --tail=100

shell: ## Abre um shell no container do app
	$(APP) sh

tinker: ## Abre o Tinker
	$(ARTISAN) tinker

art: ## Executa um comando Artisan. Uso: make art ARGS="route:list"
	@test -n "$(ARGS)" || { echo 'Informe ARGS, por exemplo: make art ARGS="route:list"' >&2; exit 1; }
	$(ARTISAN) $(ARGS)

# Banco de dados

migrate: ## Executa as migrations pendentes no container em execução
	$(ARTISAN) migrate --force

migrate-status: ## Mostra o estado das migrations
	$(ARTISAN) migrate:status

rollback: ## Desfaz o último lote de migrations
	$(ARTISAN) migrate:rollback

fresh: ## APAGA todas as tabelas e roda as migrations de novo
	@printf 'Isso apaga todos os dados do banco local. Digite sim para continuar: '; read answer; [ "$$answer" = sim ] || { echo Cancelado.; exit 1; }
	$(ARTISAN) migrate:fresh --force
	$(ARTISAN) permissions:sync --no-interaction

seed: ## APAGA o banco local e popula o cenário de desenvolvimento. Sem pergunta: make seed CONFIRM=sim
	@if [ "$(CONFIRM)" != sim ]; then \
		printf 'Isso apaga todos os dados do banco local e recria o cenário de testes. Digite sim para continuar: '; \
		read answer; [ "$$answer" = sim ] || { echo Cancelado.; exit 1; }; \
	fi
	$(ARTISAN) migrate:fresh --force --seed
	$(ARTISAN) audit:check

permissions-sync: ## Sincroniza o catálogo de permissões
	$(ARTISAN) permissions:sync

audit-check: ## Verifica a cobertura da auditoria
	$(ARTISAN) audit:check

clear: ## Limpa os caches do Laravel
	$(ARTISAN) optimize:clear

# Qualidade

test: ## Roda os testes, que sempre usam SQLite em memória. Filtro: make test ARGS="--filter=Etiqueta"
	$(ARTISAN) test $(ARGS)

lint: ## Verifica o estilo PHP com o Pint
	$(APP) ./vendor/bin/pint --test

# Usuários e banco em arquivo

create-user: ## Cria um usuário
	$(ARTISAN) auth:create-user

prepare-sqlite: ## Cria e migra o banco SQLite separado em storage/app
	$(ARTISAN) db:prepare-sqlite
