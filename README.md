# JOBSCAN

[![CI](https://github.com/mzeahmed/jobscan/actions/workflows/ci.yml/badge.svg)](https://github.com/mzeahmed/jobscan/actions/workflows/ci.yml)
[![PHP Version](https://img.shields.io/badge/PHP-8.4+-777BB4?logo=php&logoColor=white)](https://github.com/mzeahmed/jobscan/blob/main/app/composer.json)
[![Symfony](https://img.shields.io/badge/Symfony-8.1-000000?logo=symfony&logoColor=white)](https://symfony.com)
[![Ollama](https://img.shields.io/badge/AI-Ollama%20%7C%20LM%20Studio%20%7C%20Gemini%20%7C%20DeepSeek-1793D1)](https://ollama.com)
[![License](https://img.shields.io/badge/License-MIT-yellow.svg)](#license)

Copilote de recherche d'emploi **auto-hébergé** : JOBSCAN collecte des offres (freelance ou CDI), les analyse avec le LLM de votre choix, les compare à votre profil, vous prévient sur Telegram et suit vos candidatures.

Il fonctionne **gratuitement** : en local avec Ollama ou LM Studio, au choix, sans aucune dépendance payante. D'autres providers sont disponibles : Gemini et DeepSeek (API distantes). Il n'envoie jamais rien à un recruteur.

Les réglages par défaut visent PHP / Symfony / WordPress, et s'adaptent à un autre métier sans toucher au code.

Deux piliers : la **veille d'offres** et, en option, la **candidature spontanée**. Voir la [vision](docs/VISION.md).

---

## Fonctionnalités

| Domaine | Ce que fait JOBSCAN | Documentation |
|---|---|---|
| Collecte | RSS, RemoteOK, recherche web (SearXNG), job boards ATS ; déduplication, monitoring | [Collecte](docs/features/COLLECTION.md), [Providers](docs/features/PROVIDERS.md) |
| Analyse | Extraction structurée, ancrée dans le texte de l'annonce | [Extraction](docs/features/EXTRACTION.md) |
| Matching | Compatibilité, fraîcheur et priorité selon vos profils de recherche | [Profil](docs/features/PROFILE.md), [Matching](docs/features/MATCHING.md) |
| Alertes | Notifications et boutons Telegram, rappels de relance | [Notifications](docs/features/NOTIFICATIONS.md), [Telegram](docs/features/TELEGRAM.md), [Rappels](docs/features/REMINDERS.md) |
| Candidatures | Suivi, versions de CV, brouillons de message | [Candidatures](docs/features/APPLICATIONS.md), [CV](docs/features/CV.md), [Assistant](docs/features/ASSISTANT.md) |
| Interface | Écran React protégé et API `/api/v1` | [Écran et accès](docs/guides/UI.md), [API](docs/technical/API.md) |
| Prospection (désactivée par défaut) | Entreprises, sites et qualification, contacts, démarches et relances, sans aucun envoi | [Prospection](docs/technical/PROSPECTION.md) |
| Pilotage | Analytics, contrôle de santé, rapports | [Analytics](docs/features/ANALYTICS.md), [Monitoring](docs/features/MONITORING.md) |

Les alertes par email et l'API France Travail sont codées mais **désactivées et non validées** ([Email](docs/features/EMAIL.md), [Providers](docs/features/PROVIDERS.md)).

## Architecture

```text
Providers → filtre + déduplication → SQLite → analyse LLM → scoring + matching → Telegram
                                        ↑
                              API /api/v1 ← écran React
```

Une offre est **enregistrée avant d'être analysée** : la collecte ne dépend jamais du LLM, et une analyse échouée est reprise plus tard.

**Stack :** PHP 8.4, Symfony 8.1, SQLite, React 19 (TypeScript), Docker, SearXNG, Telegram Bot API ; Ollama, LM Studio, Gemini ou DeepSeek.

## Démarrage avec Docker

Prérequis : Docker, [mkcert](https://github.com/FiloSottile/mkcert), PHP 8.4.1+, Composer, Symfony CLI et un LLM (Ollama ou LM Studio en local).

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

L'écran est sur `https://jobscan.local:8443`. Il reste **fermé** tant qu'un mot de passe et un secret de signature ne sont pas configurés : voir [Écran et accès](docs/guides/UI.md).

Installation hors Docker, ports, cron et hooks : [Installation](docs/guides/INSTALLATION.md). Déploiement autonome : [Déploiement](docs/guides/DEPLOY.md).

**Planification :** `make up` ne lance aucune tâche récurrente. Pour que la collecte, la reprise des analyses, les rappels et la file de prospection tournent seuls, ajoutez-les à votre crontab local : la liste des tâches et un exemple prêt à copier sont dans [Automatisation (Cron)](docs/guides/INSTALLATION.md#automatisation-cron). Sans cela, lancez les commandes à la main (`make run-pipeline`, `make jobs-analyze`, `make prospecting-work`). Le service `cron` du déploiement autonome ne concerne qu'une installation sur serveur.

## Configuration minimale

Placez vos valeurs dans `app/.env.local` (ignoré par Git) :

```dotenv
DEFAULT_LLM_PROVIDER=ollama      # ou lmstudio, gemini, deepseek
OLLAMA_MODEL=qwen3:1.7b          # voir la note ci-dessous
TELEGRAM_BOT_TOKEN=...
TELEGRAM_CHAT_ID=...
```

Modèle local : sur une petite machine (peu de mémoire libre, pas de GPU dédié), `qwen3:1.7b` analyse une offre en quelques secondes. Un modèle plus gros comme `qwen3:8b` peut dépasser le délai de 120 s et faire échouer l'analyse.

Puis décrivez votre profil, dans des fichiers locaux qui ne sont ni versionnés ni inclus dans les images :

```bash
cd app
php bin/console app:profile:init       # crée des exemples fictifs à remplacer
php bin/console app:profile:validate
```

Mots-clés, requêtes de recherche, moteurs LLM et scoring : [Configuration](docs/guides/CONFIGURATION.md).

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
make db-reset   # vide la base (destructif : sauvegarde automatique, double confirmation)
```

## Documentation et contribution

[Sommaire de la documentation](docs/README.md). Voir [Contribuer](docs/CONTRIBUTING.md), la [Roadmap](docs/ROADMAP.md), le [Journal des modifications](docs/CHANGELOG.md) et le [Dépannage](docs/guides/TROUBLESHOOTING.md).

## License

MIT
