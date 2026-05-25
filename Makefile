SHELL := /bin/bash

COMPOSE         ?= docker compose
COMPOSE_PROD    ?= docker compose -f docker-compose.yml -f docker-compose.prod.yml
APP             ?= app
DB              ?= postgres
DOCKER_BUILDKIT ?= 1
COMPOSE_BAKE    ?= true

export DOCKER_BUILDKIT
export COMPOSE_BAKE

.DEFAULT_GOAL := help

.PHONY: help up up-watch up-tools bootstrap-app down restart build build-prod rebuild logs ps health shell artisan composer test pint pint-test migrate fresh seed key bridge bridge-install bridge-run bridge-test issue-token prod-build prod-up prod-down

help: ## Show this help.
	@awk 'BEGIN {FS = ":.*##"; printf "Targets:\n"} /^[a-zA-Z_-]+:.*?##/ { printf "  \033[36m%-18s\033[0m %s\n", $$1, $$2 }' $(MAKEFILE_LIST)

up: ## Boot the full dev stack, run migrations, and build frontend assets.
	$(COMPOSE) up -d --wait
	$(MAKE) bootstrap-app

up-watch: ## Boot + bootstrap, then watch host paths to sync into the container.
	$(COMPOSE) up -d --wait
	$(MAKE) bootstrap-app
	$(COMPOSE) watch

up-tools: ## Boot the stack + optional tools profile (pgadmin), then bootstrap.
	$(COMPOSE) --profile tools up -d --wait
	$(MAKE) bootstrap-app

bootstrap-app: ## Run migrations and build frontend assets in the running app container.
	$(COMPOSE) exec -T $(APP) php artisan migrate --force
	$(COMPOSE) exec -T $(APP) npm run build
	@echo "Heartbeat is ready → $${APP_URL:-http://localhost:8080}"

down: ## Stop the Docker stack and remove containers.
	$(COMPOSE) down

restart: ## Restart the application + worker containers.
	$(COMPOSE) restart app queue scheduler nginx

build: ## Build the dev `app-dev` image stage.
	$(COMPOSE) build app

build-prod: ## Build the production `app-prod` image stage with BuildKit cache mounts.
	$(COMPOSE_PROD) build app

rebuild: ## Force-rebuild every image without using BuildKit cache.
	$(COMPOSE) build --no-cache

logs: ## Tail logs for all services.
	$(COMPOSE) logs -f --tail=200

ps: ## Show container status.
	$(COMPOSE) ps

health: ## Show health status for each container.
	@$(COMPOSE) ps --format '{{.Service}}\t{{.State}}\t{{.Status}}'

prod-build: ## Build the production-target images via the prod compose override.
	$(COMPOSE_PROD) build

prod-up: ## Boot the production-target stack (immutable image, no source bind mount).
	$(COMPOSE_PROD) up -d

prod-down: ## Tear down the production-target stack.
	$(COMPOSE_PROD) down

shell: ## Open an interactive shell in the app container.
	$(COMPOSE) exec $(APP) bash

artisan: ## Run an artisan command. Usage: make artisan c="route:list".
	$(COMPOSE) exec $(APP) php artisan $(c)

composer: ## Run a composer command. Usage: make composer c="install".
	$(COMPOSE) exec $(APP) composer $(c)

test: ## Run the PHPUnit test suite.
	$(COMPOSE) exec $(APP) php artisan test --compact

pint: ## Apply Pint formatting to dirty files.
	$(COMPOSE) exec $(APP) vendor/bin/pint --dirty --format agent

pint-test: ## Check Pint formatting without applying changes.
	$(COMPOSE) exec $(APP) vendor/bin/pint --test --format agent

migrate: ## Run database migrations.
	$(COMPOSE) exec $(APP) php artisan migrate

fresh: ## Drop everything and re-migrate + seed.
	$(COMPOSE) exec $(APP) php artisan migrate:fresh --seed

seed: ## Run database seeders.
	$(COMPOSE) exec $(APP) php artisan db:seed

key: ## Generate APP_KEY if missing.
	$(COMPOSE) exec $(APP) php artisan key:generate

bridge: bridge-install bridge-run ## Install and run the Python scale bridge.

bridge-install: ## Install the Python scale-bridge sidecar in a local venv.
	cd tools/scale-bridge && python3 -m venv .venv && .venv/bin/pip install --upgrade pip && .venv/bin/pip install -e .

bridge-run: ## Run the scale-bridge sidecar against the local API.
	cd tools/scale-bridge && .venv/bin/scale-bridge run --api-url $${APP_URL:-http://localhost:8080} --token $${SCALE_BRIDGE_TOKEN:?set SCALE_BRIDGE_TOKEN first}

bridge-test: ## Run the Python sidecar test suite.
	cd tools/scale-bridge && .venv/bin/pip install -e ".[dev]" >/dev/null && .venv/bin/pytest -q

issue-token: ## Issue a Sanctum token for the Python sidecar. Usage: make issue-token user=you@example.com
	$(COMPOSE) exec $(APP) php artisan scale:issue-token $(user)
