# Collecte et pipeline

## Fiabilité de la collecte

**Statut d'analyse.** Chaque offre porte un statut : `pending` (jamais analysée), `done` (analysée par le LLM),
`fallback` (analyse heuristique, LLM indisponible — sera retentée) ou `failed` (erreur — sera retentée).
Les reprises suivent un backoff exponentiel (`app.profile.analysis_*` : 5 tentatives, 15 min initiales, plafond 24 h).
Une analyse heuristique n'empêche jamais une analyse LLM ultérieure. Une offre non analysée de façon définitive n'est pas
notifiée ; si le LLM reste indisponible jusqu'à épuisement des tentatives, l'analyse heuristique devient définitive.

**Dates.** Quatre notions distinctes : `publishedAt` (publication réelle, parfois inconnue), `firstSeenAt` (première détection
par Jobscan), `lastSeenAt` (dernière observation par un provider) et `analyzedAt`. `publicationDateSource` et
`publicationDateConfidence` (`high`, `medium`, `low`, `unknown`) qualifient la date de publication. Une date inconnue reste
inconnue, et une republication ne remplace jamais une date plus fiable ou plus ancienne à fiabilité égale.

| Provider | Date de publication | Confiance |
|---|---|---|
| RemoteOK | champ `date` de l'API | `high` |
| RSS / Atom | `pubDate` ou `published` | `medium` |
| RSS / Atom | `updated` seulement (n'est pas une date de publication) | `low` |
| SearXNG | `publishedDate` / `pubdate` | `medium` |
| SearXNG | date devinée dans un extrait ou un titre | `low` |

**Déduplication.** Un doublon est *certain* s'il partage une URL, une URL canonique ou un identifiant externe (même provider) :
l'offre existante reçoit une nouvelle source et une nouvelle observation. Un doublon est *probable* s'il partage seulement titre,
entreprise et lieu : l'offre est conservée, signalée (`probableDuplicateOfId`) et jamais notifiée, mais jamais fusionnée ni supprimée.
Les paramètres `ref` et `source` ne sont plus retirés des URLs canoniques : ils peuvent identifier la ressource.

**Restriction de collecte et exclusion métier.** `COLLECTION_BLOCKED_DOMAINS` empêche SearXNG et les flux RSS de récupérer des
URLs de ces domaines (plateformes interdisant l'extraction automatisée). `EXCLUDED_PLATFORM_DOMAINS` écarte une offre quelle
que soit sa provenance. Pour garder LinkedIn hors du scraping tout en acceptant ses alertes email futures, placez-le dans
`COLLECTION_BLOCKED_DOMAINS` et non dans `EXCLUDED_PLATFORM_DOMAINS`.

**Fraîcheur.** `FreshnessScorer` convertit l'ancienneté de la date de publication en score 0–100 selon le barème
`app.profile.freshness_*` (hypothèse métier configurable : < 6 h = 100, < 24 h = 90, < 48 h = 75, < 96 h = 60, < 7 j = 40,
< 14 j = 20, au-delà 5). Une date inconnue, de fiabilité inconnue ou située dans le futur reçoit `unknown_score` (25), jamais le
maximum ; une date de fiabilité faible est plafonnée (`low_confidence_cap`, 50). La priorité combine ce score à la compatibilité
(voir [MATCHING.md](MATCHING.md)).

**Monitoring.** Chaque exécution d'un provider est tracée (table `provider_run`) avec son statut — `succeeded`, `no_new_jobs`,
`partial`, `failed` ou `disabled` —, ses compteurs (récupérées, nouvelles, doublons, erreurs), sa durée et sa dernière erreur.
Un provider en échec n'empêche pas les autres de s'exécuter. `app:jobs:stats` affiche la dernière exécution et le dernier succès.

## Lancer le pipeline manuellement

```bash
make run-pipeline
# ou
cd app && php bin/console app:jobs:run
```

Pour simuler un run sans écriture ni notification, ou limiter les sources :

```bash
php bin/console app:jobs:run --dry-run
php bin/console app:jobs:run --provider=remoteok --provider=searxng
php bin/console app:jobs:run --skip-health-check
php bin/console app:jobs:run --no-analyze   # collecte et persiste sans appeler le LLM
php bin/console app:jobs:stats
```

## Reprendre les analyses

Les offres persistées en attente, analysées par heuristique ou en échec sont reprises à la fin de `app:jobs:run`
(`app.profile.analysis_batch_limit`) et à la demande :

```bash
php bin/console app:jobs:analyze --limit=100
```

## Maintenance et export des offres

```bash
# Prévisualiser puis supprimer les offres ingérées il y a plus de 30 jours
php bin/console app:jobs:purge --older-than=30d --dry-run
php bin/console app:jobs:purge --older-than=4w

# Exporter les offres scorées (stdout par défaut)
php bin/console app:jobs:export --format=csv --min-score=60
php bin/console app:jobs:export --format=json --output=var/export.json
```

`--older-than` accepte `Nd` (jours) ou `Nw` (semaines). `app:jobs:export` produit
les colonnes `id,title,score,source,contract,remote,url,created_at`.

Pour vider uniquement les offres avant un test complet, sans toucher aux migrations :

```bash
make run-pipeline RESET=1
make run-pipeline RESET=1 PIPELINE_ARGS="--provider=remoteok"
```

Le reset est réservé aux environnements `dev` et `test`, et ne peut pas être combiné
avec `--dry-run`.

## Suivre les alertes en temps réel

```bash
make alerts
# ou
tail -f app/var/alerts.log
```

## Base de données

SQLite :

* `app/var/jobscan.db`

```bash
sqlite3 app/var/jobscan.db "SELECT id, title, score, source FROM job ORDER BY score DESC;"
```
