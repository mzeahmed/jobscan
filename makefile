.PHONY: email-inspect setup hosts help install build up up-fast down restart front-check front-e2e front-bash prod-up prod-up-workers prod-down prod-logs prod-ps logs ps bash console migrate db-reset run-pipeline jobs-analyze jobs-match jobs-priority jobs-explain jobs-decide jobs-stats jobs-export jobs-digest jobs-purge-preview jobs-purge env-check env-check-build env-check-test applications application-track application-status application-cv assistant-draft cv-list cv-recommend profile-init profile-validate password-hash reminders-preview reminders telegram-poll health analytics report prospecting-init prospecting-validate prospecting-scan prospecting-distances prospecting-clean-preview prospecting-clean prospecting-work privacy-export privacy-erase privacy-oppose privacy-purge-preview privacy-purge privacy-forget llm-load llm-status alerts pipeline-logs audit quality lint lintf stan rector rectorf hard clean upstream-add sync-upstream sync-upstream-rebase push-fork test test-unit test-integration commit fix-perms

COMPOSE = docker compose -f docker-compose.yml
COMPOSE_PROD = docker compose -f docker-compose.prod.yml

# Le conteneur de développement tourne sous votre identifiant (voir docker-compose.yml) : rien n'appartient à root.
export HOST_UID ?= $(shell id -u)
export HOST_GID ?= $(shell id -g)

# Le projet requiert PHP >= 8.4.1 : on prend php8.4 s'il existe, sinon le php par défaut.
# Surchargeable : make run-pipeline PHP=php8.5
PHP ?= $(shell command -v php8.4 2>/dev/null || command -v php)
# Go : celui du PATH, sinon l'installation standard (/usr/local/go).
GO ?= $(shell command -v go 2>/dev/null || echo /usr/local/go/bin/go)
ENV_CHECK_BIN := .githooks/check-env-keys
COMPOSER ?= $(PHP) $(shell command -v composer)

APP_CONTAINER = jobscan_app
LMSTUDIO_MODEL_KEY ?= qwen/qwen3-8b
LMSTUDIO_MODEL_ID ?= qwen3:8b
RESET ?= 0
PIPELINE_ARGS ?=
DB_FILE ?= $(CURDIR)/app/var/jobscan.db

DOMAINS = jobscan.local app.jobscan.local searxng.local

RED=\033[0;31m
GREEN=\033[0;32m
YELLOW=\033[0;33m
BLUE=\033[0;34m
NO_COLOR=\033[0m

SCRIPTS_DIR=./app/tools/scripts

##@ Mise en route

setup: ## Configure le dépôt (git hooks, etc.) — Exemple : make setup
	git config core.hooksPath .githooks
	@echo "$(GREEN)Git hooks configurés → .githooks$(NO_COLOR)"

hosts: ## Ajoute les domaines locaux dans /etc/hosts (nécessite sudo) — Exemple : make hosts
	@echo "$(YELLOW)Mise à jour de /etc/hosts...$(NO_COLOR)"
	@for domain in $(DOMAINS); do \
		if grep -qE "^127\.0\.0\.1[[:space:]]+$$domain$$" /etc/hosts; then \
			echo "$(GREEN)$$domain déjà présent$(NO_COLOR)"; \
		else \
			echo "127.0.0.1 $$domain" | sudo tee -a /etc/hosts > /dev/null; \
			echo "$(GREEN)$$domain ajouté$(NO_COLOR)"; \
		fi; \
	done

help: ## Affiche la liste des commandes disponibles — Exemple : make help
	@echo ""
	@echo "Usage: make [target]"
	@echo "--------------------------------------------"
	@awk 'BEGIN {FS = ":.*?## "} /^##@ / {printf "\n%s\n", substr($$0, 5)} /^[a-zA-Z0-9_-]+:.*?## / {printf "  %-28s %s\n", $$1, $$2}' $(MAKEFILE_LIST)
	@echo ""

##@ Installation et conteneurs

install: ## Installe les dépendances PHP et front
	cd app && $(COMPOSER) install
	cd frontend && npm ci

build: ## Build les conteneurs — Exemple : make build
	@echo "$(YELLOW)Construction des conteneurs...$(NO_COLOR)"
	$(COMPOSE) build
	@echo "$(GREEN)Conteneurs construits$(NO_COLOR)"

up: build ## Démarre les conteneurs — Exemple : make up
	@echo "$(YELLOW)Démarrage des conteneurs...$(NO_COLOR)"
	$(COMPOSE) up -d
	@echo "$(GREEN)Conteneurs démarrés$(NO_COLOR)"
	@echo "$(BLUE)Dashboard Traefik: http://localhost:9080$(NO_COLOR)"
	@echo "$(BLUE)Application: https://jobscan.local:8443$(NO_COLOR)"
	@echo "$(BLUE)SearXNG: https://searxng.local:8443$(NO_COLOR)"

up-fast: ## Démarre sans rebuild — Exemple : make up-fast
	@echo "$(YELLOW)Démarrage sans rebuild des conteneurs...$(NO_COLOR)"
	$(COMPOSE) up -d
	@echo "$(GREEN)Conteneurs démarrés$(NO_COLOR)"
	@echo "$(BLUE)Dashboard Traefik: http://localhost:9080$(NO_COLOR)"
	@echo "$(BLUE)Application: https://jobscan.local:8443$(NO_COLOR)"
	@echo "$(BLUE)SearXNG: https://searxng.local:8443$(NO_COLOR)"

down: ## Stop les conteneurs — Exemple : make down
	@echo "$(YELLOW)Arrêt des conteneurs...$(NO_COLOR)"
	$(COMPOSE) down
	@echo "$(GREEN)Conteneurs arrêtés$(NO_COLOR)"

restart: down up ## Redémarre les conteneurs — Exemple : make restart

##@ Front

front-check: ## Front React : types, lint, format et build — Exemple : make front-check
	cd frontend && npm run typecheck && npm run lint && npm run format:check && npm run build

front-e2e: ## Front React : tests de bout en bout (build de production, API simulée) — Exemple : make front-e2e
	cd frontend && npm run e2e

front-bash: ## Accède au conteneur du front — Exemple : make front-bash
	docker exec -it jobscan_frontend sh

##@ Déploiement autonome

prod-up: ## Déploiement autonome : web seul — Exemple : make prod-up
	$(COMPOSE_PROD) up -d --build
	@echo "$(BLUE)Application : http://127.0.0.1:$${JOBSCAN_HTTP_PORT:-8088}/ (derrière votre proxy HTTPS)$(NO_COLOR)"

prod-up-workers: ## Déploiement autonome avec planification et boutons Telegram — Exemple : make prod-up-workers
	$(COMPOSE_PROD) --profile workers up -d --build

prod-down: ## Arrête le déploiement autonome (les données sont conservées) — Exemple : make prod-down
	$(COMPOSE_PROD) --profile workers down

prod-logs: ## Journaux du déploiement autonome — Exemple : make prod-logs
	$(COMPOSE_PROD) --profile workers logs -f

prod-ps: ## Conteneurs du déploiement autonome — Exemple : make prod-ps
	$(COMPOSE_PROD) --profile workers ps

##@ Journaux et accès

logs: ## Logs des conteneurs — Exemple : make logs
	@echo "$(YELLOW)Affichage des logs...$(NO_COLOR)"
	$(COMPOSE) logs -f

ps: ## Liste les conteneurs — Exemple : make ps
	@echo "$(YELLOW)Listing des conteneurs...$(NO_COLOR)"
	$(COMPOSE) ps

bash: ## Accède au container app — Exemple : make bash
	@echo "$(YELLOW)Accès au container app...$(NO_COLOR)"
	docker exec -it $(APP_CONTAINER) bash

# ========================
# SYMFONY
# ========================

##@ Symfony

console: ## Affiche les commandes Symfony — Exemple : make console
	cd app && symfony console $(filter-out $@,$(MAKECMDGOALS))

migrate: ## Lance les migrations — Exemple : make migrate
	@echo "$(YELLOW)Lancement des migrations...$(NO_COLOR)"
	cd app && symfony console doctrine:migrations:migrate --no-interaction
	@echo "$(GREEN)Migrations terminées$(NO_COLOR)"

db-reset: ## Vide la base de données, après sauvegarde et double confirmation (destructif) — Exemple : make db-reset
	@test -f "$(DB_FILE)" || { echo "$(RED)Base introuvable : $(DB_FILE)$(NO_COLOR)"; exit 1; }
	@echo "$(RED)⚠️  Toutes les données seront effacées : offres, candidatures, entreprises, contacts, démarches et oppositions.$(NO_COLOR)"
	@echo "Base : $(DB_FILE)"
	@printf "Confirmation 1/2 — continuer ? [y/N] " && read ans && [ "$$ans" = "y" ] || { echo "$(YELLOW)Annulé.$(NO_COLOR)"; exit 1; }
	@printf "Confirmation 2/2 — tapez SUPPRIMER : " && read ans && [ "$$ans" = "SUPPRIMER" ] || { echo "$(YELLOW)Annulé.$(NO_COLOR)"; exit 1; }
	@backup="$(DB_FILE).backup-$$(date +%Y%m%d-%H%M%S)"; \
	$(PHP) -r '$$db = new PDO("sqlite:" . $$argv[1]); $$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $$db->exec("VACUUM INTO " . $$db->quote($$argv[2]));' "$(DB_FILE)" "$$backup" \
		&& echo "$(GREEN)Sauvegarde : $$backup$(NO_COLOR)"
	cd app && DATABASE_URL="sqlite:///$(DB_FILE)" $(PHP) bin/console doctrine:schema:drop --full-database --force
	cd app && DATABASE_URL="sqlite:///$(DB_FILE)" $(PHP) bin/console doctrine:migrations:migrate --no-interaction
	@echo "$(GREEN)Base réinitialisée.$(NO_COLOR)"

run-pipeline: ## Lance la pipeline JOBSCAN — Exemple : make run-pipeline RESET=1
	@echo "$(YELLOW)Lancement de la pipeline JOBSCAN...$(NO_COLOR)"
	cd app && $(PHP) bin/console app:jobs:run $(if $(filter 1 true yes,$(RESET)),--reset,) $(PIPELINE_ARGS)
	@echo "$(GREEN)Pipeline JOBSCAN terminée$(NO_COLOR)"

# Commandes de l'application, lancées sur l'hôte. Options supplémentaires : ARGS="--help".
APP = cd app && $(PHP) bin/console

# Une valeur obligatoire doit être donnée sur la ligne de commande : une variable d'environnement du même nom
# (EMAIL, STATUS…) ne doit jamais être prise à sa place.
need = @test "$(origin $(1))" = "command line" -a -n "$($(1))" || { echo "$(RED)Usage : make $@ $(2)$(NO_COLOR)"; exit 1; }
confirm = @printf "$(RED)$(1) [y/N] $(NO_COLOR)"; read ans && [ "$$ans" = "y" ] || { echo "Annulé."; exit 1; }

##@ Offres

jobs-analyze: ## Analyse les offres en attente — Exemple : make jobs-analyze ARGS="--limit=100"
	$(APP) app:jobs:analyze $(ARGS)

jobs-match: ## Recalcule la compatibilité avec vos profils (sans LLM)
	$(APP) app:jobs:match $(ARGS)

jobs-priority: ## Offres les plus prioritaires
	$(APP) app:jobs:priority $(ARGS)

jobs-explain: ## Pourquoi cette offre — Exemple : make jobs-explain ID=12
	$(call need,ID,ID=12)
	$(APP) app:jobs:explain '$(ID)' $(ARGS)

jobs-decide: ## Garder, ignorer, archiver — Exemple : make jobs-decide ID=12 STATE=ignored
	$(call need,ID,ID=12 STATE=saved|ignored|archived|none)
	$(call need,STATE,ID=12 STATE=saved|ignored|archived|none)
	$(APP) app:jobs:decide '$(ID)' '$(STATE)'

jobs-stats: ## Statistiques des offres et des sources
	$(APP) app:jobs:stats $(ARGS)

jobs-export: ## Export des offres — Exemple : make jobs-export ARGS="--format=json --output=var/offres.json"
	$(APP) app:jobs:export $(ARGS)

jobs-digest: ## Récapitulatif Telegram et notifications manquées (envoie des messages)
	$(APP) app:notifications:digest $(ARGS)

jobs-purge-preview: ## Compte les offres que la purge supprimerait — Exemple : make jobs-purge-preview ARGS="--older-than=60d"
	$(APP) app:jobs:purge --dry-run $(ARGS)

jobs-purge: ## Supprime les anciennes offres (destructif) — Exemple : make jobs-purge AGE=60d
	$(call need,AGE,AGE=60d)
	$(call confirm,Supprimer définitivement les offres de plus de $(AGE) ?)
	$(APP) app:jobs:purge --older-than='$(AGE)'

email-inspect: ## Analyse des alertes enregistrées en .eml — Exemple : make email-inspect FILES=~/alertes
	$(call need,FILES,FILES=~/alertes)
	$(APP) app:email:inspect '$(abspath $(FILES))' $(ARGS)

##@ Candidatures et CV

applications: ## Liste vos candidatures
	$(APP) app:applications:list $(ARGS)

application-track: ## Suit une offre (brouillon) — Exemple : make application-track ID=12
	$(call need,ID,ID=<offre>)
	$(APP) app:applications:track '$(ID)' $(ARGS)

application-status: ## Consigne un statut — Exemple : make application-status ID=3 STATUS=applied
	$(call need,ID,ID=3 STATUS=applied)
	$(call need,STATUS,ID=3 STATUS=applied)
	$(APP) app:applications:status '$(ID)' '$(STATUS)' $(ARGS)

application-cv: ## Associe un CV — Exemple : make application-cv ID=3 CV=backend-php
	$(call need,ID,ID=3 CV=<version|none>)
	$(call need,CV,ID=3 CV=<version|none>)
	$(APP) app:applications:cv '$(ID)' '$(CV)'

assistant-draft: ## Brouillon de message pour une offre — Exemple : make assistant-draft ID=12
	$(call need,ID,ID=<offre>)
	$(APP) app:assistant:draft '$(ID)' $(ARGS)

cv-list: ## Versions de CV déclarées
	$(APP) app:cv:list $(ARGS)

cv-recommend: ## CV conseillé pour une offre — Exemple : make cv-recommend ID=12
	$(call need,ID,ID=<offre>)
	$(APP) app:cv:recommend '$(ID)'

##@ Profil et accès

profile-init: ## Crée les fichiers de profil depuis les exemples (n'écrase rien)
	$(APP) app:profile:init

profile-validate: ## Contrôle le profil sans l'afficher
	$(APP) app:profile:validate

password-hash: ## Calcule le hash du mot de passe de l'interface (saisie masquée)
	$(APP) app:ui:hash-password

##@ Suivi et pilotage

reminders-preview: ## Montre les rappels de relance qui partiraient
	$(APP) app:reminders:send --dry-run $(ARGS)

reminders: ## Envoie les rappels de relance par Telegram
	$(APP) app:reminders:send $(ARGS)

telegram-poll: ## Écoute les boutons et commandes Telegram (Ctrl+C pour arrêter)
	$(APP) app:telegram:poll $(ARGS)

health: ## Contrôle de santé de l'installation
	$(APP) app:health:check $(ARGS)

analytics: ## Parcours des candidatures — Exemple : make analytics ARGS="--since=all"
	$(APP) app:analytics:report $(ARGS)

report: ## Rapport de période — Exemple : make report ARGS="--days=30"
	$(APP) app:report:weekly $(ARGS)

##@ Prospection (PROSPECTING_ENABLED=true)

prospecting-init: ## Crée prospecting.yaml depuis l'exemple (n'écrase rien)
	$(APP) app:prospecting:init

prospecting-validate: ## Contrôle prospecting.yaml sans l'afficher
	$(APP) app:prospecting:validate

prospecting-scan: ## Scan Sirene des entreprises
	$(APP) app:prospecting:scan $(ARGS)

prospecting-distances: ## Trajets en voiture — Exemple : make prospecting-distances ARGS=--retry
	$(APP) app:prospecting:distances $(ARGS)

prospecting-clean-preview: ## Compte les très petites structures à écarter
	$(APP) app:prospecting:clean --dry-run

prospecting-clean: ## Les marque hors périmètre (rien n'est supprimé)
	$(APP) app:prospecting:clean

prospecting-work: ## Exécute une tâche de prospection en attente — Exemple : make prospecting-work ARGS=--ping
	$(APP) app:prospecting:work -v $(ARGS)

privacy-export: ## Données détenues sur une adresse — Exemple : make privacy-export ADDRESS=nom@exemple.fr
	$(call need,ADDRESS,ADDRESS=nom@exemple.fr)
	$(APP) app:prospecting:privacy export '$(ADDRESS)'

privacy-erase: ## Efface un contact (destructif, demande confirmation) — ADDRESS=
	$(call need,ADDRESS,ADDRESS=nom@exemple.fr)
	$(APP) app:prospecting:privacy erase '$(ADDRESS)'

privacy-oppose: ## Ne plus jamais solliciter une adresse (destructif, demande confirmation) — ADDRESS=
	$(call need,ADDRESS,ADDRESS=nom@exemple.fr)
	$(APP) app:prospecting:privacy oppose '$(ADDRESS)'

privacy-purge-preview: ## Compte les contacts inchangés depuis un an
	$(APP) app:prospecting:privacy purge --dry-run $(ARGS)

privacy-purge: ## Les efface (destructif, demande confirmation) — Exemple : make privacy-purge ARGS=--days=365
	$(APP) app:prospecting:privacy purge $(ARGS)

privacy-forget: ## Efface un établissement, jamais réimporté (destructif) — SIRET=
	$(call need,SIRET,SIRET=<14 chiffres>)
	$(APP) app:prospecting:privacy forget-company '$(SIRET)'

##@ LLM local

llm-load: ## Charge le modèle LM Studio utilisé par JOBSCAN — Exemple : make llm-load
	@command -v lms >/dev/null 2>&1 || (echo "$(RED)CLI LM Studio 'lms' introuvable.$(NO_COLOR)" && exit 1)
	@if lms ps --json | grep -Fq '$(LMSTUDIO_MODEL_ID)'; then \
		echo "$(GREEN)Modèle LM Studio déjà chargé : $(LMSTUDIO_MODEL_ID)$(NO_COLOR)"; \
	else \
		echo "$(YELLOW)Chargement de $(LMSTUDIO_MODEL_KEY)...$(NO_COLOR)"; \
		lms load '$(LMSTUDIO_MODEL_KEY)' --identifier '$(LMSTUDIO_MODEL_ID)' --yes; \
	fi

llm-status: ## Affiche les modèles actuellement chargés dans LM Studio — Exemple : make llm-status
	@command -v lms >/dev/null 2>&1 || (echo "$(RED)CLI LM Studio 'lms' introuvable.$(NO_COLOR)" && exit 1)
	lms ps

# ========================
# LOGS / UTILES
# ========================

##@ Journaux du pipeline

alerts: ## Affiche les alertes JOBSCAN — Exemple : make alerts
	@echo "$(YELLOW)Affichage des alertes JOBSCAN...$(NO_COLOR)"
	tail -f app/var/alerts.log

pipeline-logs: ## Logs du cron (si configuré) — Exemple : make pipeline-logs
	@echo "$(YELLOW)Affichage des logs du pipeline...$(NO_COLOR)"
	tail -f /var/log/jobscan.log

##@ Qualité

audit: ## Avis de sécurité des dépendances (PHP et front)
	cd app && $(COMPOSER) audit
	cd frontend && npm audit

env-check-build: ## Compile le contrôle des clés d'environnement (Go) dans .githooks — Exemple : make env-check-build
	cd scripts/check-env-keys && $(GO) build -trimpath -o ../../$(ENV_CHECK_BIN) .

env-check-test: ## Tests du contrôle des clés d'environnement (Go) — Exemple : make env-check-test
	cd scripts/check-env-keys && $(GO) vet ./... && $(GO) test ./...

env-check: env-check-build ## Vérifie les clés de app/.env.example, .env et .env.local (aucune valeur affichée) — Exemple : make env-check
	./$(ENV_CHECK_BIN)

quality: lint rector stan test ## Vérifications PHP : style, Rector, PHPStan, tests

lint: ## Lancement de php-cs-fixer en mode test — Exemple : make lint
	@echo "$(YELLOW)Lancement de php-cs-fixer...$(NO_COLOR)"
	cd app && $(COMPOSER) run lint
	@echo "$(GREEN)php-cs-fixer terminé$(NO_COLOR)"

lintf: ## Lancement de php-cs-fixer avec correction — Exemple : make lintf
	@echo "$(YELLOW)Lancement de php-cs-fixer avec correction$(NO_COLOR)"
	cd app && $(COMPOSER) run lint:fix
	@echo "$(GREEN)php-cs-fixer terminé$(NO_COLOR)"

stan: ## Lancement de PHPStan — Exemple : make stan
	@echo "$(YELLOW)Lancement de PHPStan...$(NO_COLOR)"
	cd app && $(PHP) ./vendor/bin/phpstan analyse -c phpstan.neon
	@echo "$(GREEN)PHPStan terminé$(NO_COLOR)"

rector: ## Vérifie Rector sans appliquer les changements — Exemple : make rector
	@echo "$(YELLOW)Vérification des transformations de Rector...$(NO_COLOR)"
	cd app && $(PHP) ./vendor/bin/rector process --dry-run
	@echo "$(GREEN)Vérification des transformations de Rector terminée$(NO_COLOR)"

rectorf: ## Applique les transformations de Rector — Exemple : make rectorf
	@echo "$(YELLOW)Application des transformations de Rector...$(NO_COLOR)"
	cd app && $(PHP) ./vendor/bin/rector process
	@echo "$(GREEN)Transformations de Rector appliquées$(NO_COLOR)"

hard: ## Réinitialise le dépôt (destructif : changements perdus) — Exemple : make hard
	@echo "$(RED)⚠️  Cette action va supprimer toutes les modifications non commitées.$(NO_COLOR)"
	@printf "Confirmer ? [y/N] " && read ans && [ "$$ans" = "y" ] || (echo "Annulé." && exit 1)
	@echo "$(YELLOW)Réinitialisation du dépôt...$(NO_COLOR)"
	git reset --hard
	git clean -fd
	@echo "$(GREEN)Dépôt réinitialisé.$(NO_COLOR)"

# Branches que clean ne supprime jamais (noms entiers). La branche courante est
# toujours conservée ; HEAD est la référence symbolique du remote.
PROTECTED_BRANCHES := ^(main|develop|copilot|HEAD)$$

LOCAL_BRANCHES  = git branch --format='%(refname:short)' | grep -vE '$(PROTECTED_BRANCHES)' | grep -vxF "$$(git branch --show-current)"
REMOTE_BRANCHES = git branch -r --format='%(refname:lstrip=3)' | grep -vE '$(PROTECTED_BRANCHES)'

clean: ## Supprime toutes les branches locales sauf main (destructif) — Exemple : make clean
	@git fetch --prune -q
	@echo "$(YELLOW)Branches locales à supprimer :$(NO_COLOR)"
	@out="$$($(LOCAL_BRANCHES))"; [ -n "$$out" ] && echo "$$out" | sed 's/^/  /' || echo "  (aucune)"
	@echo "$(YELLOW)Branches distantes à supprimer :$(NO_COLOR)"
	@out="$$($(REMOTE_BRANCHES))"; [ -n "$$out" ] && echo "$$out" | sed 's/^/  /' || echo "  (aucune)"
	@echo ""
	@printf "$(RED)⚠️  Confirmer la suppression ? [y/N] $(NO_COLOR)" && read ans && [ "$${ans}" = "y" ] || { echo "$(YELLOW)Annulé.$(NO_COLOR)"; exit 1; }

	@echo "$(YELLOW)Suppression des branches locales...$(NO_COLOR)"
	@$(LOCAL_BRANCHES) | xargs -r git branch -D || true

	@#echo "$(YELLOW)Suppression des branches distantes...$(NO_COLOR)"
	@#$(REMOTE_BRANCHES) | xargs -r -I {} git push origin --delete {} || true

	@echo "$(GREEN)Nettoyage des branches terminé$(NO_COLOR)"

# ==============================================================================
# Fork
# ==============================================================================

# BRANCH accepts BRANCH=, branch= B= or b= (defaults to main)
BRANCH := $(or $(BRANCH),$(branch),$(B),$(b),main)

##@ Fork

upstream-add: ## Ajoute le dépôt upstream — Exemple : make upstream-add URL=git@github.com:owner/repo.git
	@test -n "$(URL)" || (echo "Usage: make upstream-add URL=git@github.com:owner/repo.git" && exit 1)
	git remote add upstream $(URL)
	@echo "$(GREEN)✓ Upstream remote added$(RESET)"

sync-upstream: ## Fusionne upstream dans la branche — Exemple : make sync-upstream BRANCH=main
	git fetch upstream
	git merge upstream/$(BRANCH)
	@echo "$(GREEN)✓ Branch synced with upstream/$(BRANCH)$(RESET)"

sync-upstream-rebase: ## Rebase sur upstream — Exemple : make sync-upstream-rebase BRANCH=main
	git fetch upstream
	git rebase upstream/$(BRANCH)
	@echo "$(GREEN)✓ Branch rebased onto upstream/$(BRANCH)$(RESET)"

push-fork: ## Pousse la branche vers origin — Exemple : make push-fork BRANCH=main
	git push origin $(BRANCH)
	@echo "$(GREEN)✓ Pushed to origin/$(BRANCH)$(RESET)"

# ========================
# TESTES
# ========================
##@ Tests

test: ## Lance les tests PHPUnit — Exemple : make test
	@echo "$(YELLOW)Lancement des tests PHPUnit...$(NO_COLOR)"
	cd app && $(PHP) bin/phpunit
	@echo "$(GREEN)Tests PHPUnit terminés$(NO_COLOR)"

test-unit: ## Lance uniquement les tests unitaires — Exemple : make test-unit
	@echo "$(YELLOW)Lancement des tests unitaires...$(NO_COLOR)"
	cd app && $(PHP) bin/phpunit --testsuite Unit
	@echo "$(GREEN)Tests unitaires terminés$(NO_COLOR)"

test-integration: ## Lance uniquement les tests d'intégration — Exemple : make test-integration
	@echo "$(YELLOW)Lancement des tests d'intégration...$(NO_COLOR)"
	cd app && $(PHP) bin/phpunit --testsuite Integration
	@echo "$(GREEN)Tests d'intégration terminés$(NO_COLOR)"

##@ Divers

commit: ## Commit rapide (make commit m="message" b=branche)
	@echo "$(YELLOW)Ajout des modifications et commit (${m}) ...$(NO_COLOR)"
	@$(SCRIPTS_DIR)/commit.sh "$(m)" $(b)

# ========================
# PERMISSIONS
# ========================

fix-perms: ## Corrige les permissions SQLite/cache — Exemple : make fix-perms
	sudo chmod -R 777 app/var
