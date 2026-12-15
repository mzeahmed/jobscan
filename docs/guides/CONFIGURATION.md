# Configuration

Le modèle complet et à jour des variables est [`app/.env.example`](../../app/.env.example).

## Variables d'environnement — `app/.env.local`

```dotenv
# Provider LLM actif
DEFAULT_LLM_PROVIDER=lmstudio

# Ollama (recommandé)
OLLAMA_BASE_URL=http://localhost:11434/v1
OLLAMA_MODEL=llama3.1:8b

# Si Symfony tourne dans Docker et Ollama sur l'hôte :
# OLLAMA_BASE_URL=http://host.docker.internal:11434/v1

# LM Studio (legacy)
LMSTUDIO_BASE_URL=http://localhost:1234/v1
LMSTUDIO_MODEL=local-model

# Gemini — clé sur https://aistudio.google.com/api-keys
GEMINI_API_KEY=
GEMINI_MODEL=gemini-2.0-flash

# DeepSeek — clé sur https://platform.deepseek.com/api_keys
DEEPSEEK_API_KEY=
DEEPSEEK_MODEL=deepseek-flash

# Telegram
TELEGRAM_BOT_TOKEN=...
TELEGRAM_CHAT_ID=...

# SearXNG
SEARXNG_URL=http://localhost:8080      # hors Docker
#SEARXNG_URL=http://searxng:8080       # dans Docker
# Sert à la collecte d'offres et, si la prospection est activée, à la recherche des sites d'entreprises.

# Flux RSS (optionnel)
# JOB_FEED_URL_1=https://www.reddit.com/r/forhire/.rss
JOB_FEED_URL_2=
JOB_FEED_URL_3=

# RemoteOK (API JSON)
REMOTEOK_API_URL=https://remoteok.com/api

# Profil métier (voir « Mots-clés, requêtes et stack » plus bas)
FILTER_KEYWORDS=php,symfony,wordpress,backend,fullstack,api
KNOWN_STACK=php,symfony,wordpress,mysql,postgresql,redis,docker,react,vue,api
SEARX_QUERIES="php symfony remote job,php symfony freelance remote"
JOB_LOCATIONS="Paris,Remote"
# Domaines que SearXNG et les flux RSS ne doivent pas collecter (restriction de collecte)
COLLECTION_BLOCKED_DOMAINS=linkedin.com
# Domaines dont les offres sont écartées quelle que soit leur provenance (exclusion métier)
EXCLUDED_PLATFORM_DOMAINS=
```

> Le moteur LLM actif se choisit avec `DEFAULT_LLM_PROVIDER` (`ollama`, `lmstudio`,
> `gemini` ou `deepseek`). Placez une surcharge propre à votre machine dans `.env.local`.

## Mots-clés, requêtes et stack — `app/.env`

Le profil métier (mots-clés, stack technique, requêtes SearXNG, localisations) est
configurable via des variables d'environnement — aucune modification de code PHP ni
de YAML n'est nécessaire pour adapter JOBSCAN à un autre profil technique.

```dotenv
FILTER_KEYWORDS=php,symfony,wordpress,backend,fullstack,api
KNOWN_STACK=php,symfony,wordpress,mysql,postgresql,redis,docker,react,vue,api,rabbitmq,laravel,typescript,javascript
SEARX_QUERIES="php symfony remote job,php symfony freelance remote,wordpress php remote developer,backend php api remote job,développeur php,mission freelance php symfony remote"
JOB_LOCATIONS="Marseille,Paris,Ile-de-France,Remote"
COLLECTION_BLOCKED_DOMAINS=linkedin.com,indeed.com
EXCLUDED_PLATFORM_DOMAINS=
```

`app/config/packages/jobscan.yaml` les expose comme paramètres de service via le
processeur d'environnement `csv` (`%env(csv:FILTER_KEYWORDS)%`, etc.), qui découpe
la chaîne sur les virgules — pas d'espace après la virgule, entourer de guillemets
toute valeur contenant elle-même un espace.

| Paramètre | Env var | Utilisé par | Rôle |
|---|---|---|---|
| `app.profile.filter_keywords` | `FILTER_KEYWORDS` | `JobProcessor` | Écarte les offres hors scope avant tout traitement IA |
| `app.profile.known_stack` | `KNOWN_STACK` | `AIClient` | Détecte la stack technique en fallback heuristique |
| `app.profile.searx_queries` | `SEARX_QUERIES` | `SearxProvider` | Requêtes envoyées à SearXNG à chaque run |
| `app.profile.job_locations` | `JOB_LOCATIONS` | `SearxProvider` | Localisations combinées aux requêtes non localisées |

**Budget de requêtes.** `app.profile.searx_max_queries` (20) borne les requêtes d'un passage. Les requêtes déjà localisées partent d'abord, puis chaque lieu pour toutes les autres : un plafond trop bas retranche les derniers lieux, jamais les dernières requêtes. Les pages de listes (« 404 offres d'emploi », « PHP Jobs | … ») sont écartées à la collecte, de même que les portfolios et profils de freelances (Malt, Codeur.com, sites personnels à la racine d'un domaine, « Prénom Nom, Développeur… », « for hire ») ; un mot-clé d'une ou deux lettres comme `go` ne compte que comme mot entier.
| `app.profile.excluded_platform_domains` | `EXCLUDED_PLATFORM_DOMAINS` | `JobProcessor` | Exclusion métier : écarte les offres de ces domaines (sous-domaines inclus), quelle que soit leur provenance |
| `app.profile.collection_blocked_domains` | `COLLECTION_BLOCKED_DOMAINS` | `SearxProvider`, `RsFeedProvider` | Restriction de collecte : ces providers ne récupèrent pas les URLs de ces domaines |
| `app.profile.analysis_max_attempts` | — (YAML) | `AnalysisRetryPolicy` | Tentatives d'analyse maximum par offre |
| `app.profile.analysis_initial_delay_minutes` / `_retry_multiplier` / `_max_delay_minutes` | — (YAML) | `AnalysisRetryPolicy` | Backoff des reprises d'analyse |
| `app.profile.analysis_batch_limit` | — (YAML) | `app:jobs:run`, `app:jobs:analyze` | Offres analysées par exécution |
| `app.profile.freshness_bands` / `_older_score` / `_unknown_score` / `_low_confidence_cap` | — (YAML) | `FreshnessScorer` | Barème de fraîcheur |
| `app.profile.searx_max_pages` | — (reste en YAML) | `SearxProvider` | Nombre maximal de pages récupérées par requête |
| `app.profile.searx_query_delay_ms` | — (reste en YAML) | `SearxProvider` | Délai entre les lots concurrents (`0` le désactive) |
| `app.profile.searx_blocked_patterns` | — (reste en YAML) | `SearxNoiseFilter` | Patterns qui écartent un résultat de recherche (docs, tutoriels…) |
| `app.profile.searx_job_signals` | — (reste en YAML) | `SearxNoiseFilter` | Mots-clés attestant qu'un résultat est bien une offre |
| `app.profile.persistence_batch_size` | — (reste en YAML) | `JobProcessor` | Nombre d'offres persistées par lot Doctrine |
| `app.profile.ai_max_retries` | — (reste en YAML) | Clients LLM | Nombre de retries après l'appel initial |
| `app.profile.ai_initial_retry_delay_ms` | — (reste en YAML) | Clients LLM | Délai initial du backoff exponentiel |
| `app.profile.ai_retry_multiplier` | — (reste en YAML) | Clients LLM | Multiplicateur appliqué au délai de retry |
| `app.ai_system_prompt` | — (reste en YAML) | `AIClient` | Prompt système envoyé au provider IA |

Pour adapter JOBSCAN à un autre profil (ex : Python / Django, ou Java / Spring), il suffit d'ajuster ces variables dans `app/.env.local`.

Les pondérations, seuils, retries LLM et Telegram ainsi que les limites SearXNG sont
regroupés sous `app.profile.*` dans `config/packages/jobscan.yaml`. Les appels LLM
réessaient les erreurs transitoires au maximum deux fois avant le fallback. SearXNG met ses réponses en
cache chaque page, limite le nombre de requêtes et de pages par exécution, espace
les lots concurrents et n'ajoute pas une seconde localisation aux requêtes qui en
contiennent déjà une.

## Moteur d'analyse IA

JOBSCAN analyse les offres via un moteur LLM choisi par `DEFAULT_LLM_PROVIDER` :
`ollama` (provider local compatible OpenAI),
`lmstudio` (legacy, même famille qu'Ollama), `gemini` (API Google, cloud) ou `deepseek` (API DeepSeek, cloud).

Le reste de l'application ne dépend que de `LLMClientInterface::analyze()` — jamais
d'un provider concret. La sélection est faite par `LLMClientFactory` — voir
`src/AI/Provider/` pour ajouter un futur provider (Claude, OpenAI, ...) sans toucher
à `AIClient` : créer une classe implémentant `LLMClientInterface`, la déclarer dans
`config/services.yaml`, et ajouter une entrée dans le `match()` de `LLMClientFactory`.

### Ollama (recommandé)

#### Installer Ollama

```bash
curl -fsSL https://ollama.com/install.sh | sh
```

#### Lancer Ollama

```bash
ollama serve
```

#### Télécharger un modèle

```bash
ollama pull llama3.1:8b
```

#### Vérifier l'API

```bash
curl http://localhost:11434/v1/models
```

Le champ `id` retourné correspond à la valeur à utiliser dans `OLLAMA_MODEL`.

#### Configuration `.env.local`

```dotenv
DEFAULT_LLM_PROVIDER=ollama
OLLAMA_BASE_URL=http://localhost:11434/v1
OLLAMA_MODEL=llama3.1:8b
```

### LM Studio (legacy — conservé pour compatibilité, non recommandé)

LM Studio reste fonctionnel et peut être utilisé en remplacement d'Ollama sans aucune
modification du code.

#### Installer et démarrer LM Studio

Télécharge LM Studio depuis le site officiel, ou via le paquet `.deb` sur Linux :

```bash
sudo apt install ./LM-Studio-0.4.12-1-x64.deb
lm-studio
lms server start
```

Le serveur écoute sur `http://localhost:1234` par défaut.

#### Vérifier le serveur

```bash
curl http://localhost:1234/v1/models
```

#### Configuration `.env.local`

```dotenv
DEFAULT_LLM_PROVIDER=lmstudio
LMSTUDIO_BASE_URL=http://localhost:1234/v1
LMSTUDIO_MODEL=local-model
```

### Gemini (alternative cloud)

Gemini est utile quand aucun modèle local n'est disponible (machine sans GPU, CI, etc.).

#### Obtenir une clé d'API

Créer une clé sur [Google AI Studio](https://aistudio.google.com/api-keys).

#### Configuration `.env.local`

```dotenv
DEFAULT_LLM_PROVIDER=gemini
GEMINI_API_KEY=votre-clé
GEMINI_MODEL=gemini-2.0-flash
```

### DeepSeek (alternative cloud)

API distante et payante, compatible OpenAI. Le texte des annonces est envoyé à DeepSeek.

#### Obtenir une clé d'API

Créer une clé sur [la plateforme DeepSeek](https://platform.deepseek.com/api_keys).

#### Configuration `.env.local`

```dotenv
DEFAULT_LLM_PROVIDER=deepseek
DEEPSEEK_API_KEY=votre-clé
DEEPSEEK_MODEL=deepseek-flash
```

Le mode raisonnement est désactivé par JOBSCAN.

### Ce que le LLM extrait

L'analyse est effectuée par `AIClient`, qui délègue l'appel au client sélectionné par
`DEFAULT_LLM_PROVIDER` (via `LLMClientFactory`) : `OllamaClient`, `LMStudioClient`
ou `DeepSeekClient` (API compatible OpenAI, `POST {BASE_URL}/chat/completions`) ou `GeminiClient`
(API Gemini de Google).

L'IA extrait, **indépendamment de tout profil candidat**, les exigences structurées de l'annonce :

* compétences **exigées**, **appréciées** et simplement **citées**
* séniorité et années d'expérience demandées
* langues, mode de travail (sur site, hybride, remote)
* types de contrat (`freelance`, `cdi`, `cdd`, `alternance`, `stage`)
* rémunération annoncée (jamais convertie)
* lieux

Chaque information est **ancrée dans le texte de l'annonce** : ce que le modèle invente est écarté. Une information absente reste
inconnue, jamais « non ». L'annonce est traitée comme une donnée non fiable (consignes détectées et retirées, réponse validée).
Le score final reste calculé en PHP. Voir [docs/features/EXTRACTION.md](../features/EXTRACTION.md).

En cas d'échec de l'analyse IA, JOBSCAN utilise un **fallback heuristique** basé sur des règles locales. Les offres analysées avant
l'extraction structurée se mettent à jour avec `php bin/console app:jobs:analyze --outdated`.

## SearXNG

[SearXNG](https://github.com/searxng/searxng) est un méta-moteur de recherche open-source, auto-hébergé, qui agrège les résultats de plusieurs moteurs (Google, Bing, DuckDuckGo, etc.) sans tracking ni coût d'API.

JOBSCAN l'utilise comme moteur de recherche d'offres d'emploi, en alternative gratuite aux API de recherche tierces payantes.

**Pourquoi SearXNG ?**

* Gratuit, open-source, sans clé API
* Hébergé localement → aucune fuite de données
* Résultats web en temps réel
* Compatible JSON natif

### Installation SearXNG (Docker)

SearXNG est inclus dans le `docker-compose.yml` du projet. Aucun port n'est publié sur l'hôte : SearXNG est exposé via Traefik (`https://searxng.local:8443`,
voir [Domaines locaux](INSTALLATION.md#avec-docker)) et le conteneur `app` y accède directement via le réseau
Docker interne :

```dotenv
SEARXNG_URL=http://searxng:8080
```

### Vérifier que SearXNG fonctionne

```bash
curl "https://searxng.local:8443/search?q=php+symfony+remote&format=json"
```

Une réponse JSON contenant un tableau `results` confirme que SearXNG est opérationnel.

> **Note** : SearXNG doit avoir `format: json` activé dans `.docker/searxng/settings.yml` pour retourner des réponses JSON.

## Scoring historique

Le score sur 100 est calculé en PHP à partir de `app.profile.scoring.compute` (`config/packages/jobscan.yaml`), qui fait foi.

| Critère | Points |
|---|---:|
| PHP dans le titre | +20 |
| Symfony dans la stack | +30 |
| WordPress dans la stack | +20 |
| Freelance | +15 |
| CDI (si non freelance) | +10 |
| Remote | +10 |
| Offre récente | +20 |
| Mention « mission » | +10 |
| « urgent » / « asap » (chacun) | +15 |
| Séniorité : senior / intermédiaire / junior | +15 / +5 / −10 |
| Budget (TJM ≥ 500 € ou salaire annuel ≥ 55 k€) | +10 |
| Stage | −50 |
| Alternance | −50 |

Sans profil de recherche actif, une notification part à partir de **60/100** ; avec un profil, c'est le [matching](../features/MATCHING.md) qui décide.
