.PHONY: help setup up down restart build build-no-cache \
        shell shell-nginx shell-db shell-redis \
        artisan composer npm \
        migrate seed fresh cache cache-clear \
        logs logs-app logs-nginx logs-db \
        test test-coverage

DC  = docker compose
APP = $(DC) exec app

# ============================================================
# Help
# ============================================================

.DEFAULT_GOAL := help

help: ## Show available commands
	@echo ""
	@echo "  \033[1mBagisto AI — available commands\033[0m"
	@echo ""
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) \
		| awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-20s\033[0m %s\n", $$1, $$2}'
	@echo ""

# ============================================================
# Setup & Lifecycle
# ============================================================

setup: ## First run: build + start + build assets
	@cp -n .env.docker.example .env 2>/dev/null && echo "  .env created from .env.docker.example" || echo "  .env already exists, skipping"
	@$(DC) build
	@$(DC) up -d
	@echo "\n  Building frontend assets..."
	@$(MAKE) npm-build
	@echo "\033[32m\n  ✓ Setup complete! App running at http://localhost\033[0m\n"

up: ## Start all containers (app, nginx, mysql, redis, horizon, kafka, zookeeper, elasticsearch)
	$(DC) up -d
	@echo ""
	@$(DC) ps

down: ## Stop all containers
	$(DC) down

restart: ## Restart all containers
	$(DC) restart

build: ## Build Docker images
	$(DC) build

build-no-cache: ## Rebuild images without cache
	$(DC) build --no-cache

ps: ## Show running containers
	$(DC) ps

# ============================================================
# Shell Access
# ============================================================

shell: ## Enter app container (sh)
	$(DC) exec app sh

shell-nginx: ## Enter nginx container
	$(DC) exec nginx sh

shell-db: ## Open MySQL CLI
	$(DC) exec mysql mysql -u $${DB_USERNAME:-bagisto} -p$${DB_PASSWORD:-secret} $${DB_DATABASE:-bagisto}

shell-redis: ## Open redis-cli
	$(DC) exec redis redis-cli

shell-kafka: ## Open kafka-topics CLI
	$(DC) exec kafka kafka-topics --bootstrap-server localhost:9092 --list

# ============================================================
# Laravel / Artisan
# ============================================================

artisan: ## Run artisan: make artisan cmd="route:list"
	$(APP) php artisan $(cmd)

composer: ## Run composer: make composer cmd="require pkg"
	$(APP) composer $(cmd)

npm: ## Run npm: make npm cmd="run build"
	$(APP) npm $(cmd)

npm-build: ## Build all frontend assets (shop + admin)
	cd packages/Webkul/Shop && npm install && npm run build
	cd packages/Webkul/Admin && npm install && npm run build

npm-dev: ## Start Vite dev server for shop
	cd packages/Webkul/Shop && npm run dev

migrate: ## Run database migrations
	$(APP) php artisan migrate --force

seed: ## Run database seeders
	$(APP) php artisan db:seed --force

seed-products: ## Seed demo products from Bagisto installer (~10 products)
	$(APP) php artisan db:seed --class="Webkul\Installer\Database\Seeders\ProductTableSeeder"

fake-data: ## Generate fake data interactively (customers, categories, products)
	$(APP) php artisan bagisto:fake

fresh: ## Drop all tables, re-run migrations and seed
	$(APP) php artisan migrate:fresh --seed --force

cache: ## Cache config, routes and views
	$(APP) php artisan config:cache
	$(APP) php artisan route:cache
	$(APP) php artisan view:cache

cache-clear: ## Clear all caches
	$(APP) php artisan optimize:clear

key: ## Generate app key
	$(APP) php artisan key:generate

reindex: ## Reindex Elasticsearch (products for admin catalog)
	$(APP) php artisan indexer:index

horizon: ## Start Laravel Horizon (queue worker)
	$(APP) php artisan horizon

# ============================================================
# Testing
# ============================================================

test: ## Run PHPUnit tests
	$(APP) php artisan test

test-coverage: ## Run tests with HTML coverage report
	$(APP) php artisan test --coverage

# ============================================================
# Logs
# ============================================================

logs: ## Tail logs of all services
	$(DC) logs -f

logs-app: ## Tail app container logs
	$(DC) logs -f app

logs-nginx: ## Tail nginx logs
	$(DC) logs -f nginx

logs-db: ## Tail MySQL logs
	$(DC) logs -f mysql

logs-horizon: ## Tail Horizon logs
	$(DC) logs -f horizon

logs-kafka: ## Tail Kafka logs
	$(DC) logs -f kafka

logs-recommendations: ## Tail Recommendations service logs
	$(DC) logs -f recommendations

# ============================================================
# Recommendations (Task 6)
# ============================================================

seed-store: ## Seed 1000 realistic products + 50 customers + 8000 behaviors for AI training
	$(APP) php artisan app:seed-realistic-store --fresh

seed-store-small: ## Quick seed: 100 products + 10 customers + 500 behaviors
	$(APP) php artisan app:seed-realistic-store --fresh --products=100 --customers=10 --behaviors=500

train-recommendations: ## Trigger LightFM model training
	curl -s -X POST http://localhost:$${FORWARD_RECOMMENDATIONS_PORT:-8001}/train | python3 -m json.tool

shell-recommendations: ## Enter recommendations container
	$(DC) exec recommendations sh

# ============================================================
# Demo / Presentation
# ============================================================

demo-user: ## Create demo user with behaviors: make demo-user PERSONA=tech_enthusiast [BEHAVIORS=15] [EMAIL=custom@mail.com]
	$(APP) php artisan app:demo-user --persona=$${PERSONA:-tech_enthusiast} --behaviors=$${BEHAVIORS:-15} $${EMAIL:+--email=$$EMAIL}

demo-interact: ## Add interactions in new category: make demo-interact EMAIL=demo@example.com CATEGORY=beauty COUNT=5
	$(APP) php artisan app:demo-interact --email=$${EMAIL:-demo@example.com} --category=$${CATEGORY:-beauty} --count=$${COUNT:-5}

demo-recs: ## Get recommendations for demo user (pass TOKEN=...)
	@curl -s http://localhost:$${FORWARD_APP_PORT:-8000}/api/v1/recommendations?limit=10 \
		-H "Authorization: Bearer $${TOKEN}" | python3 -m json.tool
