# Installation

## Prérequis

* PHP 8.4.1+ (contrainte de Symfony 8.1 ; voir [Troubleshooting](TROUBLESHOOTING.md) si le `php` par défaut de la machine est plus ancien)
* Composer
* Symfony CLI
* SQLite
* Docker
* **mkcert** (certificats HTTPS locaux — requis uniquement pour `make up`)
* **Ollama** installé localement (moteur IA recommandé), ou une clé **Gemini** ou **DeepSeek** en alternative cloud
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

**Déploiement autonome** (`docker-compose.prod.yml`) : code figé dans l'image, utilisateur sans privilège, planification (`cron`) et boutons Telegram en services optionnels, aucun secret dans les images. `make prod-up` / `make prod-up-workers` ; voir [DEPLOY.md](DEPLOY.md).

## Automatisation (Cron)

JOBSCAN peut tourner de manière entièrement autonome via un cron local (ou, dans Docker, via le service `cron` du [déploiement autonome](DEPLOY.md)).

```bash
crontab -e
```

### Toutes les 30 minutes

```bash
*/30 * * * * cd /home/USER/chemin/vers/jobscan/app && php bin/console app:jobs:run >> var/cron.log 2>&1
```

### Version avec lock (recommandée)

Évite les exécutions simultanées si le pipeline est long :

```bash
*/30 * * * * cd /home/USER/chemin/vers/jobscan/app && flock -n /tmp/jobscan.lock php bin/console app:jobs:run >> var/cron.log 2>&1
```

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
| `git commit` | trailing whitespace, YAML/JSON, secrets (gitleaks), PHP-CS-Fixer, PHPStan |
| `git push` | PHPUnit |

Pour contourner ponctuellement un hook : `git commit --no-verify` (à éviter).
