# Nativa Kernel Sample — the kernel with nothing installed.
#
# This file is GENERATED into the sample repository from nativa-php-core.
# `.nativa-kernel-export.json` names the commit it came from. A target that
# cannot run here is not listed, because a red gate on a fresh clone teaches a
# reader that the gates do not hold. The source repository keeps the full
# Makefile.
#
# Every target below is registered in toolchain.json with the question it
# answers; `make gates` prints the registry.

PHP ?= php
COMPOSER ?= composer
MAGO_ARGS ?=

##@ Help
help: ## Show available targets
	@awk 'BEGIN {FS = ":.*##"; printf "\nUsage:\n  make \033[36m<target>\033[0m\n"} /^[a-zA-Z_-]+:.*?##/ { printf "  \033[36m%-18s\033[0m %s\n", $$1, $$2 } /^##@/ { printf "\n\033[1m%s\033[0m\n", substr($$0, 5) } ' $(MAKEFILE_LIST)

##@ Setup
install: ## Install PHP dev dependencies (the runtime itself has none)
	$(COMPOSER) install

##@ Toolchain
gates: ## Print the toolchain registry: every pin, every gate and the question it answers
	@$(PHP) bin/ops/toolchain-report.php

##@ Quality
lint: ## Lint all PHP files (php -l), non-zero on a real syntax error
	@find src modules public tests bin -name '*.php' -not -path '*/vendor/*' -print0 | xargs -0 -n1 $(PHP) -l >/dev/null

test: ## Run PHPUnit after migrating the installed site
	$(PHP) bin/nativa migrate
	$(COMPOSER) test

security-audit: ## Gate: no tracked .env, no secret-shaped literal in tracked code
	@bin/build/security-audit.sh

##@ Catalogue
catalogue-check: ## Gate: modules/catalogue.json matches every module and its closure
	@$(PHP) bin/build/module-catalogue.php --check

##@ Mago
mago-guard: ## Gate: the kernel to module dependency rule
	@bin/build/mago-spike.sh --only=guard --strict

mago-lint: ## Gate: curated lint findings must be zero
	@bin/build/mago-spike.sh --only=lint --max-issues=0

##@ Development
dev: ## Start the local dev server (localhost:8000)
	$(PHP) -S 127.0.0.1:8000 -t public/ bin/dev/dev-server-router.php
