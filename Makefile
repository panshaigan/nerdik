SHELL := /bin/bash

SAIL := ./vendor/bin/sail
APP_CMD := ./scripts/app-cmd.sh
PASSTHROUGH := ./scripts/make-passthrough.sh

SEED_DATASET ?= minimal

# Passthrough targets (artisan, npm, composer, test, maintenance) forward argv as-is.
# GNU Make eats unknown --flags and treats foo=bar as variables — use ./bin/make on PATH:
#   export PATH="$(CURDIR)/bin:$$PATH"
# so `make artisan sentry:publish --dsn=https://…` works. Alternatives without bin/:
#   make artisan ARGS='sentry:publish --dsn=https://…'
#   make -- artisan sentry:publish --dsn=https://…

# Reconstruct --flag=value from Make command-line variables (needs `make -- …`).
cmdline_eq_flags = $(strip $(foreach v,$(.VARIABLES),$(if $(and $(filter command line,$(origin $(v))),$(filter -%,$(v))),$(v)=$(value $(v)))))

# ARGS= wins; else forward remaining goals + reconstructed --flag=value vars.
# Each goal is shell-single-quoted so bash does not parse `(` in e.g. artisan tinker --execute.
passthrough_args = $(if $(ARGS),$(ARGS),$(foreach g,$(filter-out $@,$(MAKECMDGOALS)),'$(subst ','\'',$(g))') $(cmdline_eq_flags))

.PHONY: up down restart reload-env ps logs shell migrate refresh fresh seed seed-minimal seed-standard seed-maximal \
        test test-fast test-e2e test-coverage-services npm composer exec tinker serve cache artisan pint sail regenerate-tags test-all \
        maintenance deploy release release-push release-repush init dump-schema sync-from-prod sync-to-staging check \
        backup-prod backup-prod-dry-run restore-prod sail-build sail-rebuild sail-rebuild-app restart-db \
        regenerate-backgrounds regenerate-brand-logo regenerate-welcome-image boost

# Data sync flags
SYNC_FLAGS :=
ifeq ($(YES),1)
SYNC_FLAGS += --yes
endif
ifeq ($(BACKUP),1)
SYNC_FLAGS += --backup
endif
ifeq ($(DRY_RUN),1)
SYNC_FLAGS += --dry-run
endif
ifeq ($(DB),1)
SYNC_FLAGS += --db-only
endif
ifeq ($(STORAGE),1)
SYNC_FLAGS += --storage-only
endif

# Production restore on VPS (/opt/nerdik): ARCHIVE = backup dir or .tar.gz
# Recommended: make restore-prod ARCHIVE=... YES=1 RESTORE_BACKUP=1
# Optional: DRY_RUN=1, RESTORE_ENV=1, DB_ONLY=1, STORAGE_ONLY=1
RESTORE_FLAGS :=
ifeq ($(YES),1)
RESTORE_FLAGS += --yes
endif
ifeq ($(RESTORE_BACKUP),1)
RESTORE_FLAGS += --backup
endif
ifeq ($(RESTORE_ENV),1)
RESTORE_FLAGS += --restore-env
endif
ifeq ($(DRY_RUN),1)
RESTORE_FLAGS += --dry-run
endif
ifeq ($(DB_ONLY),1)
RESTORE_FLAGS += --db-only
endif
ifeq ($(STORAGE_ONLY),1)
RESTORE_FLAGS += --storage-only
endif

# Day-to-day commands: Sail when APP_ENV=local, compose stack when staging/production.
# Local `up` also runs boost:update and verifies Boost MCP (see scripts/lib/boost.sh).
# Destructive on production (fresh/refresh/seed/init + some artisan): type "production", or YES=1.
up:
	$(APP_CMD) up

down:
	$(APP_CMD) down

restart:
	$(APP_CMD) restart

# Recreate runtime containers with the current .env and local images only.
reload-env:
	$(APP_CMD) reload-env

# Refresh Laravel Boost guidelines/skills and verify MCP (Sail / local only)
boost:
	$(APP_CMD) boost

ps:
	$(APP_CMD) ps

logs:
	$(APP_CMD) logs

shell:
	$(APP_CMD) shell

# Standalone targets skip when the same word is passed to `make artisan …` (see artisan below).
tinker:
	@if ! echo ' $(MAKECMDGOALS) ' | grep -q ' artisan '; then $(APP_CMD) tinker; fi

migrate:
	@if ! echo ' $(MAKECMDGOALS) ' | grep -q ' artisan '; then $(APP_CMD) migrate; fi

init:
	$(APP_CMD) init

fresh:
	$(APP_CMD) fresh

refresh:
	SEED_DATASET=$(SEED_DATASET) $(APP_CMD) refresh

seed:
	SEED_DATASET=$(SEED_DATASET) $(APP_CMD) seed

seed-minimal:
	@$(MAKE) seed SEED_DATASET=minimal

seed-standard:
	@$(MAKE) seed SEED_DATASET=standard

seed-maximal:
	@$(MAKE) seed SEED_DATASET=maximal

dump-schema:
	$(SAIL) artisan schema:dump --prune

cache:
	@if ! echo ' $(MAKECMDGOALS) ' | grep -q ' artisan '; then $(APP_CMD) cache; fi

# Run tests — pass args through as-is (prefer ./bin/make on PATH for --flags).
# Examples:
#   make test                                    # full suite
#   make -- test --filter=ActivityBadgeGroupBuilderTest
#   make -- test tests/Feature/FooTest.php
#   ./scripts/run-tests.sh tests/Feature/FooTest.php   # agent-safe (no accidental full suite)
# Agents: avoid make test ARGS='…' through PowerShell/wsl -lc quoting — use paths above.
test:
	@$(PASSTHROUGH) test $(passthrough_args)

# Local fast loop: excludes #[Group('slow')] (media/image/PDF/series giants). CI / make test stay full.
test-fast:
	$(SAIL) artisan test --compact --exclude-group=slow $(ARGS)

# Local-only Services coverage report (pcov). Not gated in CI.
# Uses phpunit.services-coverage.xml (source = app/Services only).
# HTML: storage/coverage/services/index.html — optional ARGS e.g. --filter=ActivityHostingModesTest
test-coverage-services:
	@mkdir -p storage/coverage/services
	$(SAIL) php vendor/bin/phpunit \
		-c phpunit.services-coverage.xml \
		--coverage-html=storage/coverage/services \
		--coverage-text \
		--colors=always \
		$(ARGS)

test-all:
	$(SAIL) artisan test --parallel

# First-wave Playwright browser tests (Sail app must already be up).
# Chromium is installed as the sail user, outside node_modules, so npm ci can wipe node_modules.
test-e2e:
	$(SAIL) artisan e2e:prepare
	$(SAIL) exec -u root laravel.test ./scripts/ensure-playwright-chromium.sh
	$(SAIL) exec -u root laravel.test rm -rf test-results playwright-report
	$(SAIL) exec -u sail laravel.test env -u PLAYWRIGHT_BROWSERS_PATH npx playwright test $(ARGS)

regenerate-tags:
	$(SAIL) artisan tags:recalculate-popularity

regenerate-backgrounds:
	$(SAIL) artisan app:generate-shell-backgrounds

regenerate-brand-logo:
	$(SAIL) artisan app:generate-brand-logo

regenerate-welcome-image:
	$(APP_CMD) regenerate-welcome-image

# Sail-only: make npm install | make npm run build | …
npm:
	@$(PASSTHROUGH) npm $(passthrough_args)

# Sail-only: make composer install | make composer require vendor/pkg | …
composer:
	@$(PASSTHROUGH) composer $(passthrough_args)

# make artisan migrate | make artisan sentry:publish --dsn=…  (use ./bin/make for --flags)
# Multi-token artisan (e.g. tinker --execute 'echo config("x");'): use ./bin/make artisan …
# or make artisan ARGS='tinker --execute='\''…'\''' — GNU Make treats each extra word as another goal.
artisan:
	@$(PASSTHROUGH) artisan $(passthrough_args)

# VPS/staging: docker compose via compose-exec (image from running app). Examples:
#   make exec exec -T redis redis-cli LLEN queues:default
#   make exec logs --tail=50 worker
exec:
	@$(PASSTHROUGH) exec $(passthrough_args)

pint:
	$(SAIL) bin pint --dirty --format agent

# Local CI parity: gitleaks, compose, tests, composer audit, pint; FULL=1 adds Docker build
check:
	FULL=$(FULL) ./scripts/ci-check.sh

# Release: make check, then bump VERSION, push tag, watch CI/CD + deploy, smoke-check nerdik.app/up
# Examples: make release | make release feature | make release 1.12.5
release:
	VERSION=$(VERSION) ./scripts/release.sh $(passthrough_args)

# Same publish as make release, without make check. Run make check yourself first.
# Examples: make release-push | make release-push feature | make release-push 1.12.5
release-push:
	VERSION=$(VERSION) SKIP_CHECK=1 ./scripts/release.sh $(passthrough_args)

# Move the existing VERSION tag onto HEAD and push it again.
# Use when that tag was already pushed and GitHub CI failed. Deletes the remote
# tag first so Actions starts a new run. Does not bump VERSION or run make check.
# Examples: make release-repush | make release-repush 1.10.24
release-repush:
	REPUSH=1 ./scripts/release.sh $(passthrough_args)

# VPS Docker stack (not Sail) — env from APP_ENV in this checkout's .env
IMAGE_TAG ?=
BUILD ?=

# Production Caddy maintenance: make maintenance on|off|status
maintenance:
	@$(PASSTHROUGH) maintenance $(passthrough_args)

# Full VPS release: git pull + verify GHCR image + deploy this checkout
deploy:
	$(if $(IMAGE_TAG),IMAGE_TAG=$(IMAGE_TAG),) $(if $(BUILD),BUILD=$(BUILD),) ./scripts/vps-deploy.sh

# Prod → this checkout (local Sail or VPS staging). Blocked on production.
# Examples: make sync-from-prod YES=1
#           make sync-from-prod DB=1
#           make sync-from-prod tables users activities
sync-from-prod:
	./scripts/sync/sync-from-prod.sh $(SYNC_FLAGS) $(filter-out $@,$(MAKECMDGOALS))

# Local Sail → VPS staging (APP_ENV=local only)
sync-to-staging:
	./scripts/sync/sync-to-staging.sh $(SYNC_FLAGS) $(filter-out $@,$(MAKECMDGOALS))

backup-prod:
	./scripts/backup/backup-prod.sh

backup-prod-dry-run:
	DRY_RUN=1 ./scripts/backup/backup-prod.sh

# VPS: restore prod DB + storage/app from a backup folder or .tar.gz (see docs/deployment.md).
restore-prod:
	@if [ -z "$(ARCHIVE)" ]; then \
		echo "Usage: make restore-prod ARCHIVE=/path/to/backup_dir_or.tar.gz [YES=1] [RESTORE_BACKUP=1] [RESTORE_ENV=1] [DRY_RUN=1] [DB_ONLY=1] [STORAGE_ONLY=1]" >&2; \
		echo "Run on VPS from /opt/nerdik. Prefer RESTORE_BACKUP=1 to snapshot current prod to /tmp first." >&2; \
		exit 1; \
	fi
	./scripts/backup/restore-prod.sh "$(ARCHIVE)" $(RESTORE_FLAGS)

NO_CACHE ?=

# PHP app services that share image sail-8.5/app (not pgsql/mailpit/adminer).
SAIL_APP_SERVICES := laravel.test worker reverb scheduler pulse

sail-build:
	$(SAIL) build $(if $(NO_CACHE),--no-cache,)

# Full stack rebuild (including pgsql). Prefer sail-rebuild-app for PHP-only bumps.
sail-rebuild: down
	$(SAIL) build --no-cache
	$(SAIL) up -d

# Rebuild only the Sail PHP image and recreate app containers; leave pgsql running.
sail-rebuild-app:
	$(SAIL) build --no-cache laravel.test
	$(SAIL) up -d --force-recreate $(SAIL_APP_SERVICES)

restart-db:
	$(SAIL) build --no-cache pgsql
	$(SAIL) up -d --force-recreate pgsql

%:
	@:
