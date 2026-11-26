# JOBSCAN

[![CI](https://github.com/mzeahmed/jobscan/actions/workflows/ci.yml/badge.svg)](https://github.com/mzeahmed/jobscan/actions/workflows/ci.yml)
[![PHP Version](https://img.shields.io/badge/PHP-8.4+-777BB4?logo=php&logoColor=white)](https://github.com/mzeahmed/jobscan/blob/main/app/composer.json)
[![Symfony](https://img.shields.io/badge/Symfony-8.1-000000?logo=symfony&logoColor=white)](https://symfony.com)
[![Ollama](https://img.shields.io/badge/AI-Ollama%20%7C%20Gemini-1793D1)](https://ollama.com)
[![License](https://img.shields.io/badge/License-MIT-yellow.svg)](#license)

Copilote de recherche d'emploi **auto-hébergé** : JOBSCAN collecte des offres (freelance ou CDI), les analyse avec le LLM de votre choix, les compare à votre profil, vous prévient sur Telegram et suit vos candidatures.

Il fonctionne **gratuitement** : en local avec Ollama, sans aucune dépendance payante. Il n'envoie jamais rien à un recruteur.

Les réglages par défaut visent PHP / Symfony / WordPress, et s'adaptent à un autre métier sans toucher au code.

---

## Fonctionnalités

| Domaine | Ce que fait JOBSCAN | Documentation |
|---|---|---|
| Collecte | RSS, RemoteOK, recherche web (SearXNG), job boards ATS ; déduplication, monitoring | [Collecte](docs/COLLECTION.md), [Providers](docs/PROVIDERS.md) |
| Analyse | Extraction structurée, ancrée dans le texte de l'annonce | [Extraction](docs/EXTRACTION.md) |
| Matching | Compatibilité, fraîcheur et priorité selon vos profils de recherche | [Profil](docs/PROFILE.md), [Matching](docs/MATCHING.md) |
| Alertes | Notifications et boutons Telegram, rappels de relance | [Notifications](docs/NOTIFICATIONS.md), [Telegram](docs/TELEGRAM.md), [Rappels](docs/REMINDERS.md) |
| Candidatures | Suivi, versions de CV, brouillons de message | [Candidatures](docs/APPLICATIONS.md), [CV](docs/CV.md), [Assistant](docs/ASSISTANT.md) |
| Interface | Écran React protégé et API `/api/v1` | [Écran et accès](docs/UI.md), [API](docs/API.md) |
| Pilotage | Analytics, contrôle de santé, rapports | [Analytics](docs/ANALYTICS.md), [Monitoring](docs/MONITORING.md) |

Les alertes par email et l'API France Travail sont codées mais **désactivées et non validées** ([Email](docs/EMAIL.md), [Providers](docs/PROVIDERS.md)).

## Architecture

```text
Providers → filtre + déduplication → SQLite → analyse LLM → scoring + matching → Telegram
                                        ↑
                              API /api/v1 ← écran React
```

Une offre est **enregistrée avant d'être analysée** : la collecte ne dépend jamais du LLM, et une analyse échouée est reprise plus tard.

**Stack :** PHP 8.4, Symfony 8.1, SQLite, React 19 (TypeScript), Docker, SearXNG, Telegram Bot API ; Ollama, LM Studio ou Gemini.

## Démarrage avec Docker

Prérequis : Docker, [mkcert](https://github.com/FiloSottile/mkcert), PHP 8.4.1+, Composer, Symfony CLI et un LLM (Ollama recommandé).

```bash
git clone https://github.com/mzeahmed/jobscan.git
cd jobscan

cd app
cp .env.example .env     # requis AVANT composer install
composer install
cd ..

mkcert -install
mkdir -p certs && cd certs && mkcert jobscan.local searxng.local && cd ..

make hosts               # ajoute les domaines locaux dans /etc/hosts (sudo)
make up
make migrate
make run-pipeline
```

L'écran est sur `https://jobscan.local:8443`. Il reste **fermé** tant qu'un mot de passe et un secret de signature ne sont pas configurés : voir [Écran et accès](docs/UI.md).

Installation hors Docker, ports, cron et hooks : [Installation](docs/INSTALLATION.md). Déploiement autonome : [Déploiement](docs/DEPLOY.md).

## Configuration minimale

Placez vos valeurs dans `app/.env.local` (ignoré par Git) :

```dotenv
DEFAULT_LLM_PROVIDER=ollama      # ou lmstudio, gemini
TELEGRAM_BOT_TOKEN=...
TELEGRAM_CHAT_ID=...
```

Puis décrivez votre profil, dans des fichiers locaux qui ne sont ni versionnés ni inclus dans les images :

```bash
cd app
php bin/console app:profile:init       # crée des exemples fictifs à remplacer
php bin/console app:profile:validate
```

Mots-clés, requêtes de recherche, moteurs LLM et scoring : [Configuration](docs/CONFIGURATION.md).

## Commandes principales

```bash
php bin/console app:jobs:run             # collecte puis analyse
php bin/console app:jobs:priority        # offres compatibles, par priorité
php bin/console app:jobs:explain 123     # pourquoi cette offre
php bin/console app:applications:list    # vos candidatures
php bin/console app:health:check         # état de l'installation
```

```bash
make help       # toutes les cibles
make lint       # PHP-CS-Fixer (lintf pour corriger)
make rector     # Rector en simulation (rectorf pour appliquer)
make stan       # PHPStan
make test       # PHPUnit
```

## Contribuer

Voir [Contribuer](docs/CONTRIBUTING.md), la [Roadmap](docs/ROADMAP.md), le [Journal des modifications](docs/CHANGELOG.md) et le [Dépannage](docs/TROUBLESHOOTING.md).

## License

MIT
