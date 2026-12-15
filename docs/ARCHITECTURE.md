# Architecture

PHP 8.4, Symfony 8.1, Doctrine ORM sur SQLite (WAL), API JSON `/api/v1`, React 19 (TypeScript, TanStack Query, i18next), Docker, cron et `flock`.

## Vue d'ensemble

```mermaid
flowchart LR
    UI[Écran React] -->|JWT + cookie de rafraîchissement| API["/api/v1"]
    CLI[Commandes et cron] --> S[Services]
    TG[Telegram] <--> S
    API --> S
    S --> R[Repositories] --> DB[(SQLite WAL)]
    S --> LLM[LLM : Ollama, LM Studio, Gemini, DeepSeek]
    S --> NET[Réseau externe]
    Y[YAML locaux : candidat, profils, prospection] --> S
```

## Offres

```mermaid
flowchart LR
    P[Providers] --> F[Filtre et déduplication] --> J[(Offre enregistrée)]
    J --> A[Analyse LLM structurée] --> M[Matching déterministe en PHP]
    M --> N[Notification Telegram] --> D[Décision] --> AP[(job_application)]
```

Une offre est enregistrée **avant** d'être analysée : une panne du LLM ne perd rien.

## Prospection

```mermaid
flowchart LR
    SIR[Scan Sirene ou registre] --> C[(company)]
    C --> W[Site : saisi, ou candidats SearXNG que vous confirmez]
    W --> Q[Qualification 0-10]
    C --> CT[(company_contact)]
    Q --> O[(outreach)]
    CT --> O
    O --> E[Envoi par vous, déclaré] --> RL[Relances planifiées par vous]
    O --> AN[Analytics]
```

## Modules (`app/src/`)

| Module | Rôle |
|---|---|
| `Provider`, `Processor`, `Analysis`, `AI` | Collecte, filtrage, analyse |
| `Matching`, `Profile`, `Cv`, `Assistant` | Compatibilité, profil, brouillons |
| `Tracking` | Candidatures aux offres, statuts et canaux (réutilisés par la prospection) |
| `Prospecting` (`Sirene`, `Contact`, `Outreach`, `Qualification`, `Travel`, `WebsiteDiscovery`) | Candidature spontanée |
| `Reminder`, `Telegram`, `Notification`, `Analytics`, `Health`, `Report` | Pilotage |
| `Entity`, `Repository`, `Api`, `Command` | Persistance et points d'entrée |

## Données

| Table | Contenu | Liens |
|---|---|---|
| `job_application`, `job_application_status_change` | Candidature à une offre | une offre |
| `company` | Établissement (SIRET unique), site, notes, score, trajet | — |
| `company_contact` | Contact, avec source et date | une entreprise |
| `outreach`, `outreach_status_change` | Démarche spontanée et historique | une entreprise, un contact facultatif |
| `contact_opposition` | Empreintes à ne plus solliciter ni réimporter | aucun, par conception |
| `prospecting_run` | File des tâches longues | aucun |

Candidature et démarche restent deux entités distinctes. SQLite n'applique pas les suppressions en cascade : les effacements sont faits dans le code.

## Tâches longues

`POST /prospecting/runs` (ou la ligne de commande) crée une tâche `queued` ; `app:prospecting:work`, lancé chaque minute sous `flock`, en exécute **une seule à la fois** : `scan`, `distances` ou `qualification` (`TaskInterface`).

- La mise en file et la prise d'une tâche sont chacune une requête unique : deux demandes simultanées ne créent pas de doublon.
- Chaque tâche signale son avancement ; sans signe de vie depuis 15 minutes, elle passe en `failed` à l'exécution suivante du travailleur.
- Aucun appel réseau ne se fait dans une transaction d'écriture.
- Module désactivé : routes en `404`, et les tâches déjà en attente ne sont pas exécutées.

Les autres travaux planifiés sont dans [`.docker/cron/crontab`](../.docker/cron/crontab) : voir aussi [SCHEDULER.md](technical/SCHEDULER.md).

## Réseau sortant et sécurité

| Destination | Données envoyées |
|---|---|
| Sirene, API Géo, Recherche d'Entreprises | codes, SIREN, ou le texte que vous cherchez |
| BAN, IGN | adresses et coordonnées, votre point de départ |
| Site d'une entreprise | aucune ; `http(s)` 80/443, adresses privées refusées, chaque redirection revérifiée, taille et durée bornées |
| SearXNG (découverte de site) | nom et commune d'une entreprise, à votre demande |
| LLM distant | jamais de profil sans `ASSISTANT_ALLOW_REMOTE_LLM` ; jamais le nom d'un entrepreneur individuel |
| Telegram | ni contact ni adresse ; un entrepreneur individuel n'est pas nommé |

Réponses d'API, pages et résultats de recherche sont des données non fiables, affichées en texte brut. La confidentialité du profil repose sur `PrivacyGate` et `LlmLocality` ; le texte produit par un LLM passe par `DraftGuard`.

## Déploiement et reprise

`docker-compose.yml` pour le développement, `docker-compose.prod.yml` pour le déploiement autonome (services `app`, `nginx`, et `cron` / `telegram` sous le profil `workers`). La pile de production **n'embarque pas SearXNG** : la découverte de site et la collecte web supposent une instance indiquée par `SEARXNG_URL`.

Sauvegarde et reprise : voir [DEPLOY.md](guides/DEPLOY.md). La base est en mode WAL, copiez tout le dossier. Les sauvegardes conservent les données effacées jusqu'à leur remplacement.
