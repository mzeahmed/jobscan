# Installation

## Prérequis

* PHP 8.4.1+ (contrainte de Symfony 8.1 ; voir [Troubleshooting](TROUBLESHOOTING.md) si le `php` par défaut de la machine est plus ancien)
* Composer
* Symfony CLI
* SQLite
* Docker
* **mkcert** (certificats HTTPS locaux — requis uniquement pour `make up`)
* **Ollama** installé localement (moteur IA recommandé), ou une clé **Gemini** ou **DeepSeek** en alternative cloud
* **Go** 1.26+ (contrôle des clés d'environnement du hook pre-commit, compilé par `make env-check` ; `/usr/local/go` est trouvé même hors `PATH`)
* **pipx** + **pre-commit** (qualité de code — voir [guide pre-commit](https://blog.stephane-robert.info/docs/outils/qualite-code/pre-commit/))

```bash
# Ubuntu/Debian
sudo apt install pipx
pipx ensurepath
pipx install pre-commit
```

## Installation

```bash
git clone https://github.com/mzeahmed/jobscan.git
cd jobscan/app
cp .env.example .env     # requis AVANT composer install (cache:clear lit .env)
composer install
```

`app/.env` et `app/.env.local` sont ignorés par Git : `.env.example` est le seul
modèle versionné. Copiez-le en `.env`, puis placez vos valeurs propres à la machine
(tokens, clés, URLs) dans `app/.env.local`, qui surcharge `.env`.

Initialiser la base de données, depuis la racine du dépôt :

```bash
make migrate
# ou, sans Symfony CLI :
php bin/console doctrine:migrations:migrate --no-interaction
```

## Avec Docker

La stack Docker inclut Traefik en reverse proxy HTTPS, qui expose l'application et
SearXNG sur des domaines locaux (`jobscan.local`, `searxng.local`). Ouvrez toujours **`https://`** : le port `8443` est un port HTTPS (une URL `http://jobscan.local:8443` donne « 404 page not found »).

> **Pourquoi `:8443` dans les URLs ?**
> Traefik écoute sur les ports hôte `8443` (HTTPS) et `9080` (dashboard) plutôt que
> `443`/`8080`. Le port standard `443` est souvent déjà occupé par le Traefik d'un
> autre projet local (chaque projet Docker faisant tourner son propre Traefik) — un
> navigateur assumant toujours le port par défaut (`443` pour HTTPS) quand il est
> omis, il faut l'expliciter tant que ce port reste pris ailleurs.
>
> Pour retirer le suffixe (si le port `443` est libre sur la machine, ou si un seul
> projet Docker tourne à la fois) :
>
> 1. Dans `docker-compose.yml`, remplacer `"8443:443"` par `"443:443"` (et
>    `"9080:8080"` par `"8080:8080"` si `8080` est libre aussi).
> 2. Les URLs redeviennent `https://jobscan.local` et `https://searxng.local`,
>    sans rien changer côté `dynamic.yml`/`traefik.yml` (le port hôte est
>    uniquement une question de mapping Docker, pas de configuration Traefik).

### Premier lancement

```bash
mkcert -install
mkdir -p certs && cd certs && mkcert jobscan.local searxng.local && cd ..

make hosts   # ajoute jobscan.local et searxng.local dans /etc/hosts (sudo)
make up
make run-pipeline
make alerts
```

Accès application (écran React : offres, candidatures, analytics) :

* `https://jobscan.local:8443` (alias `https://app.jobscan.local:8443`)

Accès SearXNG :

* `https://searxng.local:8443`

Dashboard Traefik :

* `http://localhost:9080`

> Si Ollama tourne sur la machine hôte et Symfony dans Docker, `OLLAMA_BASE_URL` est automatiquement configuré sur `http://host.docker.internal:11434/v1` dans le `docker-compose.yml`.

Le conteneur de développement tourne sous **votre** identifiant (`HOST_UID`/`HOST_GID`, exportés par le `makefile`) : plus de fichiers appartenant à root dans `app/`.

## Automatisation (Cron)

JOBSCAN peut tourner de manière entièrement autonome via le crontab de votre machine. `make up` ne lance aucune tâche récurrente.

Le cron exécute les commandes directement sur votre machine : l'écran web n'a pas besoin de tourner. Il dépend de deux services qu'il ne démarre pas :

- **SearXNG** (conteneur Docker) : lancez `make up` une fois. Tous les services du `docker-compose.yml` de développement (Traefik, app, nginx, front, SearXNG) ont `restart: unless-stopped` : ils redémarrent avec Docker, sauf si vous les arrêtez vous-même avec `make down`. Si SearXNG est arrêté, cette source est ignorée, les autres continuent.
- **Ollama** : démarré par votre système. S'il est arrêté, les offres sont enregistrées sans analyse puis reprises par `app:jobs:analyze`.

```bash
crontab -e
```

### Tâches à planifier

Voici les tâches à planifier dans votre crontab local.

| Fréquence | Commande | Rôle |
|---|---|---|
| chaque minute | `app:prospecting:work` | traite la file de prospection (qualification en lot, recherche de sites) ; sans effet tant que `PROSPECTING_ENABLED` n'est pas à `true` |
| toutes les 3 h | `app:jobs:run` | collecte, analyse, matching, notifications |
| toutes les heures (:20) | `app:jobs:analyze` | reprend les analyses en attente ou en échec |
| toutes les heures (:05) | `app:reminders:send` | rappels de relance dues |
| toutes les heures (:10) | `app:health:check --alert` | alerte Telegram seulement quand l'état change |
| tous les jours à 18 h | `app:notifications:digest` | récapitulatif des offres secondaires, rattrapage |
| dimanche à 18 h 30 | `app:report:weekly --telegram` | rapport hebdomadaire |

Sans `app:prospecting:work`, les tâches de prospection restent en attente. Sans `app:jobs:analyze`, les offres « analyse en attente » ne sont reprises qu'avec `make jobs-analyze`.

### Exemple de crontab (avec verrou, recommandé)

Chaque tâche prend un verrou `flock` : une exécution encore en cours n'est jamais doublée.

```bash
APP=/home/USER/chemin/vers/jobscan/app

* * * * *     cd $APP && flock -n /tmp/prospecting.lock php bin/console app:prospecting:work --no-interaction >> var/cron.log 2>&1
0 */3 * * *   cd $APP && flock -n /tmp/jobs-run.lock php bin/console app:jobs:run --no-interaction >> var/cron.log 2>&1
20 * * * *    cd $APP && flock -n /tmp/jobs-analyze.lock php bin/console app:jobs:analyze --no-interaction >> var/cron.log 2>&1
5 * * * *     cd $APP && flock -n /tmp/reminders.lock php bin/console app:reminders:send --no-interaction >> var/cron.log 2>&1
10 * * * *    cd $APP && flock -n /tmp/health.lock php bin/console app:health:check --alert --no-interaction >> var/cron.log 2>&1
0 18 * * *    cd $APP && flock -n /tmp/digest.lock php bin/console app:notifications:digest --no-interaction >> var/cron.log 2>&1
30 18 * * 0   cd $APP && flock -n /tmp/report.lock php bin/console app:report:weekly --telegram --no-interaction >> var/cron.log 2>&1
```

Version minimale, si vous ne voulez que la collecte (toutes les 30 minutes) :

```bash
*/30 * * * * cd /home/USER/chemin/vers/jobscan/app && flock -n /tmp/jobscan.lock php bin/console app:jobs:run >> var/cron.log 2>&1
```

### Purges (désactivées par défaut)

Elles ne figurent pas dans le crontab fourni. La purge des offres épargne les offres suivies, sauvegardées, ignorées ou archivées, mais supprime les autres : n'activez-la qu'en connaissance de cause. Prévisualisez d'abord avec `make jobs-purge-preview`.

```bash
0 4 * * 0   cd $APP && flock -n /tmp/purge.lock php bin/console app:jobs:purge --older-than=60d --no-interaction
0 4 * * 1   cd $APP && flock -n /tmp/prospecting-purge.lock php bin/console app:prospecting:privacy purge --days=365 --force --no-interaction
```

La seconde supprime les contacts de prospection inchangés depuis un an.

### Logs cron

```bash
tail -f app/var/cron.log
```

### Vérifier que le cron tourne

```bash
systemctl status cron
```

> Adapter le chemin du projet et s'assurer que PHP est dans le `PATH` (`which php`). Ollama (ou LM Studio en mode legacy) et SearXNG doivent être démarrés pour que le pipeline complet fonctionne.

## Hooks de qualité (pre-commit)

Ce projet utilise [pre-commit](https://blog.stephane-robert.info/docs/outils/qualite-code/pre-commit/) pour automatiser les vérifications avant chaque commit et push. `make setup` configure le répertoire de hooks ; pre-commit doit être installé séparément (voir [Prérequis](#prérequis)).

| Moment | Vérifications |
|---|---|
| `git commit` | trailing whitespace, YAML/JSON, secrets (gitleaks), clés d'environnement, PHP-CS-Fixer, PHPStan |
| `git push` | PHPUnit |

**Clés d'environnement** (`make env-check`, outil Go dans `scripts/check-env-keys`, compilé dans `.githooks/check-env-keys` qui est ignoré par Git ; tests : `make env-check-test`) : le commit est refusé quand une variable lue par le code manque dans `app/.env.example`, quand `app/.env` ou `app/.env.local` contient une clé absente de l'exemple (clé non documentée ou devenue inutile : à ajouter à l'exemple ou à supprimer), ou quand une clé active de l'exemple n'est définie ni dans `app/.env` ni dans `app/.env.local`. Il est aussi refusé quand une variable annotée dans l'exemple n'a pas de valeur utilisable une fois `.env` et `.env.local` fusionnés : `# @requis [si VAR=valeur]` (non vide) ou `# @à-remplacer [si VAR=valeur]` (ni vide, ni égale à la valeur fictive de l'exemple), sur la ligne au-dessus de la clé ; une clé annotée reste active (non commentée) dans l'exemple, une clé commentée est facultative. Sont annotés : le mot de passe et le secret de l'écran, le moteur LLM et les réglages du moteur choisi, Telegram, la clé Sirene et la zone de prospection quand `PROSPECTING_ENABLED=true`. Aucune valeur n'est affichée : les valeurs ne sont lues que pour savoir si elles sont vides, fictives ou égales à la condition. Ce contrôle est local (hook pre-commit, `make env-check`) : il ne tourne pas en CI.env` et `.env.local` n'y existant pas.

Pour contourner ponctuellement un hook : `git commit --no-verify` (à éviter).
