# Journal des modifications

Les changements notables de JOBSCAN sont documentés dans ce fichier à partir du
11 août 2026.

Le format suit [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/) et le projet
utilise le [versionnage sémantique](https://semver.org/lang/fr/). La dernière release
publiée est `v0.4.0` ; la prochaine sera constituée du contenu de la section
`Unreleased` lors de la création de son tag.

## [Unreleased]

### 2026-12-14

#### Added

- DeepSeek comme moteur LLM (`DEFAULT_LLM_PROVIDER=deepseek`), traité comme un service distant pour la confidentialité du profil.
- Prospection : qualification en lot des sites enregistrés (tâche `qualification`).
- Prospection : recherche assistée du site officiel par SearXNG, à confirmer.
- Documentation : vision, architecture, reprise de JobReach.
- Mots-clés `go` et `golang` dans le pré-score et le score du titre.
- `make db-reset` : vide la base après sauvegarde et double confirmation.
- Prospection : la zone du scan Sirene (commune, rayon, départements) se règle dans `.env.local` (`PROSPECTING_REFERENCE_CITY`, `PROSPECTING_RADIUS_KM`, `PROSPECTING_DEPARTMENTS`) et n'est plus dans `prospecting.yaml` ; un ancien fichier qui la contient reste lu, l'environnement l'emporte.
- Contrôle des clés d'environnement en Go (`scripts/check-env-keys`, binaire compilé dans `.githooks` ; `make env-check`, hook pre-commit, pas en CI) : toute variable lue par le code doit figurer dans `app/.env.example`, et `app/.env` et `app/.env.local` ne doivent contenir que des clés documentées ; les variables annotées `@requis` ou `@à-remplacer` dans l'exemple (moteur LLM, Telegram, accès à l'écran, prospection) doivent avoir une vraie valeur et y restent actives (non commentées) ; aucune valeur n'est affichée.

#### Fixed

- Deux demandes simultanées ne peuvent plus créer deux tâches du même type.
- Lecture d'un site : chaque redirection est revérifiée (domaines exclus, ports, identifiants).
- Le nom d'un entrepreneur individuel ne part plus vers Telegram ni vers un LLM distant.
- Un ancien bouton Telegram ne consigne plus une relance reportée.
- Attribut `#[\Override]` manquant sur `DeepSeekClient`.
- Recherche SearXNG : le plafond de requêtes ne supprime plus les dernières requêtes (certaines, dont celles sur Go, ne partaient jamais).
- Portfolios, profils de freelances (Malt, Codeur.com, annuaires) et pages d'accueil de sites personnels écartés à la collecte.
- Pages de listes d'offres écartées à la collecte ; `go` ne correspond plus à « google » ou « gouvernance ».
- Ollama : la « réflexion » des modèles comme qwen3 est réellement désactivée (analyses bien plus rapides).

### 2026-11-27

#### Added

- `app:email:inspect` (`make email-inspect`) : vérifier les parsers sur des alertes enregistrées en `.eml`, sans boîte ni enregistrement.
- `makefile` : une cible pour chaque commande de l'application, aide groupée par thème.
- Prospection : trajets en voiture depuis un point de départ (`app:prospecting:distances` ou bouton), tri et durée maximale, BAN puis itinéraire IGN. Réglage facultatif `travel.origin`. Colonnes ajoutées à `company`, migration non destructive. 2 tests Playwright.
- Prospection, lot 5 (partiel) : ajout d'une entreprise depuis le registre (et depuis une offre), score expliqué d'après le site officiel, `app:prospecting:clean` (marque sans supprimer), candidatures spontanées dans Analytics, contrôle de santé. Colonnes ajoutées à `company`, migration non destructive. 3 tests Playwright.
- Prospection, lot 4 : relances d'une démarche (date proposée puis planifiée par vous, deux au plus, jamais pour une mairie), message à copier, rappels Telegram avec boutons via `app:reminders:send`. Colonnes ajoutées à `outreach`, migration non destructive. 3 tests Playwright.
- Prospection, lot 3 : démarches (brouillon d'après les modèles, copie ou `mailto:`, envoi **déclaré**, statuts et historique), accroche facultative par LLM contrôlée, liste « Mes démarches ». Tables `outreach` et `outreach_status_change`, migration non destructive. Aucune route n'envoie de message. 5 tests Playwright.

#### Fixed

- Écran Entreprises : sur mobile, le tableau défile dans son cadre au lieu d'élargir la page.

#### Changed

- Effacement et opposition d'un contact : ses brouillons sont supprimés, les démarches envoyées conservées sans lien ; la purge épargne les contacts à qui vous avez écrit.

### 2026-11-26

#### Added

- Prospection : filtre des entreprises par effectif minimal ou inconnu.
- Prospection, lot 2 : contacts d'une entreprise (saisie, ou dirigeants publiés choisis un par un), qualité d'adresse, « ne plus solliciter », commande `app:prospecting:privacy` (export, effacement, opposition, purge, oubli d'un établissement). Tables `company_contact` et `contact_opposition`, migration non destructive. Non essayé sur la vraie API. 4 tests Playwright.
- Prospection, lot 1 : scan Sirene (`app:prospecting:scan` ou bouton de l'écran), entreprises dédupliquées par SIRET (table `company`, migration non destructive), routes `/api/v1/prospecting/*`, écrans Entreprises (liste filtrable et fiche). Réglage `INSEE_TOKEN`. Non essayé sur la vraie API. 5 tests Playwright.
- Prospection, lot 0 (désactivée par défaut, `PROSPECTING_ENABLED`) : réglages locaux `prospecting.yaml` (`app:prospecting:init|validate`), file de tâches `prospecting_run` exécutée par `app:prospecting:work` (crontab, `make prospecting-work`). Migration non destructive.

#### Fixed

- Prospection : d'une commune, le scan ne garde que le siège (il importait aussi écoles, crèches, cimetières comme « mairies »).
- Écran React : un champ ne déborde plus d'une colonne de filtres étroite (page Offres comprise).

#### Changed

- SQLite : la base passe en mode WAL (fichiers `-wal` et `-shm` à côté d'elle ; à inclure dans les sauvegardes).
- Docs : plan du module Prospection (`docs/technical/PROSPECTION.md`).
- Docs rangées dans `docs/guides/`, `docs/features/` et `docs/technical/`, avec un sommaire `docs/README.md` ; trois providers ATS ajoutés au tableau.
- README ramené à l'essentiel ; le détail est dans `docs/INSTALLATION.md`, `docs/CONFIGURATION.md`, `docs/COLLECTION.md` et `docs/PROVIDERS.md`. Barème de scoring corrigé d'après `jobscan.yaml`.
- Docs : commandes `make` et exemple de provider corrigés, `ROADMAP.md` réécrite, dates du journal alignées sur les commits.

#### Removed

- `docs/BACKLOG.md` (spécifications anciennes, conservées dans l'historique Git).

#### Sécurité

- Paquets Symfony mis à jour (8.1.12 au plus haut) : `composer audit` ne remonte plus d'avis (27 avis distincts
  auparavant). Le plus exposé était CVE-2026-108082 (`Cache-Control`, atteignable sans connexion).

### 2026-11-25

#### Added

- Image nginx de production : étape Node qui construit l'écran React (`frontend/dist`) et le sert, repli sur `index.html`, `/api/` et `/health` relayés à php-fpm (`.docker/nginx/prod.conf`).
- Travail `frontend` dans la CI (types, ESLint, Prettier, build, Playwright).
- Tests de l'API : en-têtes de sécurité sur toutes les réponses, cookie de rafraîchissement `Secure` derrière un proxy de confiance (et seulement celui-là), absence des anciennes pages.
- Front 3 : écran Analytics (`/analytics`) — choix de la période dans l'adresse, parcours des candidatures, répartitions (source, CV, profil, canal), rendement des sources ; taux affichés « x/y » sous l'effectif minimal. 6 tests Playwright supplémentaires (60 au total).
- Front 2 : écrans Candidatures (`/applications`, `/applications/:id`) — onglets par statut avec compteurs, relances dues, changement de statut limité aux transitions permises, édition des informations (erreurs par champ, saisie conservée), historique. 20 tests Playwright supplémentaires (55 au total).
- API : `GET /api/v1/applications/{id}` renvoie aussi `options` (`channels`, `cv_versions` du profil candidat) pour alimenter les formulaires.
- Front 1 : écran Offres (`/jobs`) — liste paginée, filtres et tri conservés dans l'adresse, anneau de score, suivre une offre, sauvegarder/ignorer/archiver. Annonces rendues en texte, lien externe sans transmission de l'origine, score inconnu affiché « — ». 15 tests Playwright supplémentaires (35 au total) ; composants du design-system `SelectField` et `Pagination`.
- API 3 : routes d'écriture (voir `docs/API.md`) — `POST /api/v1/jobs/{id}/application` (suivre, idempotent), `PUT /api/v1/jobs/{id}/decision`, `POST /api/v1/applications/{id}/status` (transitions contrôlées, historique) et `PATCH /api/v1/applications/{id}` (mise à jour partielle). Saisies validées strictement (jamais tronquées en silence), aucune écriture partielle, aucun envoi à un tiers.
- API 2 : routes de lecture (voir `docs/API.md`) — `GET /api/v1/jobs` (filtres validés strictement, pagination bornée), `GET /api/v1/jobs/{id}`, `GET /api/v1/applications` (+ compteurs par statut, relances dues), `GET /api/v1/applications/{id}` (historique, transitions permises), `GET /api/v1/analytics` (taux `null` sous l'échantillon minimal). Contenus d'annonces exposés en texte brut avec URL `http(s)` seulement.
- API 1 : authentification de l'API (voir `docs/API.md`) — `POST /api/v1/auth/login|refresh|logout` et `GET /api/v1/auth/me`, jeton d'accès JWT (HS256, 15 min, `firebase/php-jwt`), cookie de rafraîchissement HttpOnly/SameSite=Strict à rotation et usage unique (empreinte SHA-256 en base, révocation de la famille en cas de réutilisation), pare-feu `api` sans état, limitation du débit de la connexion. Migration `refresh_token` (non destructive). Variable `JOBSCAN_API_JWT_SECRET` (sans elle, l'authentification de l'API est désactivée).
- Front 0 : squelette React (`frontend/`, voir `docs/API.md`) — Vite, TypeScript strict, ESLint/Prettier, design-system, routeur protégé, client HTTP avec rafraîchissement de jeton, écrans Connexion/Accueil, 20 tests Playwright (CSP stricte, jeton en mémoire).
- Conteneurisation du front sur le modèle de Coelbook : service `frontend` (Vite) dans `docker-compose.yml`, domaine `app.jobscan.local` (nginx + Traefik), cibles `make front-check|front-e2e|front-bash`.

#### Changed

- Docs : accès à l'API France Travail noté comme bloqué (`docs/PROVIDERS.md`).
- `frontend/nginx.conf` devient `frontend/security-headers.conf` (en-têtes seuls, source unique pour nginx et Vite).
- `SecurityHeadersSubscriber` : en-têtes adaptés à une API JSON (plus de nonce).
- Développement : `jobscan.local` et `app.jobscan.local` servent l'écran React.
- `docs/UI.md` réécrit pour l'écran React et l'API ; `docs/DEPLOY.md`, `README.md` mis à jour.
- Design system : `Card` avec titre devient une région nommée par ce titre (`aria-labelledby`).
- La liste des offres est triée avec un départage par identifiant : deux offres de même date ou de même score ne changent plus de page d'un appel à l'autre.
- Le filtre Twig `safe_url` s'appuie sur `App\Api\Shared\SafeUrl` (même règle, une seule implémentation).

#### Fixed

- **Tests : ils ne peuvent plus atteindre une vraie base.** Lancés dans le conteneur de développement, ils utilisaient `app/var/jobscan.db` (la variable du conteneur l'emportait sur `phpunit.dist.xml`) et en recréaient le schéma, ce qui en effaçait les données. `tests/bootstrap.php` impose désormais une base en mémoire.
- Écran React : sous-titre de transition retiré de l'accueil.
- Écran React : une authentification non configurée (`503 auth_not_configured`) n'est plus présentée comme un serveur injoignable ; l'écran nomme les deux réglages à vérifier. 1 test Playwright.
- Développement : front publié sur `5174` par défaut (`FRONTEND_PORT`) ; `.env.example` documente `JOBSCAN_API_JWT_SECRET`.

#### Removed

- **Interface Twig** : contrôleurs, gabarits, assets, extensions Twig, formulaire de connexion, tests associés. Les adresses `/job`, `/applications`, `/login` n'existent plus côté Symfony.
- Paquets `symfony/twig-bundle`, `symfony/asset`, `symfony/asset-mapper`, `sensiolabs/typescript-bundle` (14 avis de sécurité restent, contre 23 avant).
- Commandes `make w` et `make b`, hook `assets-build`.
- Écran provisoire « Bientôt disponible » (plus aucun écran à migrer).

### 2026-11-24

#### Added

- API 0 (chantier front React + API Symfony, voir `docs/API.md`) : enveloppe de réponse `{code, success, data:{message,…}}` (`ApiResponse`, `AbstractApiController`), catalogue de codes et de messages d'erreur en français,
  gestionnaire d'erreurs qui met toute erreur de `/api/*` dans l'enveloppe (401/403 JSON au lieu d'une redirection, aucun texte d'exception renvoyé), sondes publiques `/health` et `/health/ready` (sans enveloppe, hors préfixe),
  racine `GET /api/v1/`.
- `docs/SCHEDULER.md` : évaluation de Symfony Scheduler (et Messenger) fondée sur un prototype jetable : cadence, exécution en série des tâches lentes, échec sans rejeu, rattrapage des exécutions
  manquées (stateful), dépendance supplémentaire pour les horaires cron, coût mémoire. Décision : ne pas adopter pour l'instant ; conditions de révision et esquisse d'adoption.
- Monitoring avancé : `app:health:check` (`--format=json`, `--strict`, `--alert`) contrôle base, migrations, chaque source d'offres, file d'analyses, part d'analyses de repli (LLM), notifications et
  rappels en retard, disque, profils ; sans appel réseau ni LLM ; seuils `app.health.*`. Alerte Telegram une seule fois par changement d'état (empreinte dans `var/health.state`, mémorisée seulement si Telegram
  a reçu le message). Un contrôle qui plante est signalé lisiblement sans empêcher les autres.
- Rapports : `app:report:weekly` (`--days`, `--output`, `--telegram`) : collecte, candidatures de la période, relances à faire, cinq meilleures offres à trier, santé ; résumé Telegram sans donnée de recruteur.
- Planification Docker : contrôle de santé toutes les heures avec alerte, rapport le dimanche à 18 h 30. `docs/MONITORING.md`.
- Analytics : `app:analytics:report` (`--since=30d|12w|all`, `--format=json`) et page `/analytics` : parcours des candidatures envoyées lu dans l'historique (réponses, entretiens, propositions, délai médian
  de première réponse), répartitions par source, version de CV, profil de recherche et canal, rendement des sources (collectées, compatibles, notifiées, suivies, postulées ; doublons exclus). Un pourcentage
  n'apparaît qu'à partir de 5 candidatures. Calcul local, sans nouvelle table. `docs/ANALYTICS.md`.
- Déploiement Docker autonome (`docker-compose.prod.yml`, `make prod-up`, `make prod-up-workers`) : image multi-étapes (`dev`, `build`, `prod`) avec code figé, dépendances sans `--dev`, ressources compilées et
  OPcache de production ; utilisateur sans privilège, racine en lecture seule, aucune capacité Linux ; migrations au démarrage ; services optionnels `cron` (supercronic épinglé par empreinte, tâches sous `flock`)
  et `telegram` ; web publié uniquement sur `127.0.0.1`. Pile testée de bout en bout dans un projet Docker isolé. `docs/DEPLOY.md`.
- Extension PHP `pcntl` dans l'image (arrêt propre des services de longue durée).
- Providers ATS **Recruitee**, **Workable** et **SmartRecruiters** (`RECRUITEE_BOARDS`, `WORKABLE_BOARDS`, `SMARTRECRUITERS_BOARDS`), désactivés tant qu'aucun board n'est configuré. Forme des réponses relevée sur de vraies API
  publiques puis providers exécutés contre elles (lecture seule). Recruitee et Workable ne sont pas documentés par leur éditeur ; SmartRecruiters ne fournit la description que par offre (plafonnée par
  `app.profile.smartrecruiters_max_details`, 30 par board). Dates de publication de confiance moyenne ; nom d'entreprise de l'API en repli de celui configuré. Voir `docs/PROVIDERS.md`.
- Rappels de relance : `app:reminders:send` (`--dry-run`, `--limit`) envoie par Telegram un rappel pour chaque relance planifiée dont la date est atteinte, une seule fois par date, sans
  rappel pour un brouillon ni une candidature terminée. Boutons ✅ Relancé et ⏰ +3 j / +7 j. Message sans contact ni nom de recruteur. Relances dues signalées dans l'interface web et `app:applications:list`.
- Migration non destructive (`job_application.follow_up_reminded_at`). `docs/REMINDERS.md`.
- Telegram interactif : boutons sur les notifications immédiates (Suivre, Garder, Ignorer, Annuler, J'ai postulé) et commandes `/offres`, `/candidatures`, `/aide`. `app:telegram:poll` (`--once`, `--max-seconds`)
  interroge Telegram : aucun port exposé. Position de lecture mémorisée (`var/telegram.offset`). `docs/TELEGRAM.md`.
- Sécurité : seul le chat configuré peut agir (chat privé : son titulaire ; groupe : liste `TELEGRAM_ALLOWED_USER_IDS` obligatoire), mises à jour étrangères ignorées sans réponse, données des boutons validées strictement.
- Interface de suivi sécurisée : `/applications` (liste filtrable, compteurs) et détail d'une candidature (statut avec transitions autorisées, recruteur, contact, canal, CV, relance, message envoyé, notes, historique) ;
  sur `/job` : suivre, sauvegarder, ignorer, archiver une offre, filtre « Décision ». Écritures en POST uniquement, avec les mêmes règles de validation que les commandes.
- Sécurité : `symfony/security-bundle` et `symfony/rate-limiter` ; compte unique configuré par hash (`app:ui:hash-password`, `JOBSCAN_UI_PASSWORD_HASH`) ; jeton CSRF par action et par objet ;
  limitation à 5 tentatives de connexion par 15 minutes ; cookie de session `HttpOnly`/`SameSite=Lax`/`Secure` ; CSP à nonce, `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `no-store` ;
  `TRUSTED_PROXIES` optionnel derrière un proxy inverse. `docs/UI.md`.
- Application Assistant : `app:assistant:draft` prépare un brouillon de message de candidature à partir des seuls faits déclarés dans le profil et rencontrés par l'offre. Brouillon déterministe par
  défaut ; `--llm` fait rédiger le texte par le LLM, qui n'est retenu qu'après contrôle (chiffres, compétences, liens, consignes), sinon repli sans LLM avec la raison.
- Confidentialité : un moteur LLM distant ne reçoit aucune donnée du profil sans `ASSISTANT_ALLOW_REMOTE_LLM=true` ; jamais nom, email, téléphone, salaire, fichier de CV ni texte brut de l'annonce.
  Reconnaissance des moteurs locaux (localhost, réseau privé, hôte Docker) ; une adresse publique est « distante ». `docs/ASSISTANT.md`.
- Gestion des CV : `app:cv:list` (état du fichier sans le lire, profils de recherche utilisateurs, candidatures envoyées et réponses par version), `app:cv:recommend` (CV du profil de recherche
  le plus pertinent, sans rien deviner), `app:applications:cv` (associer, changer ou retirer). `app:applications:track` suggère le CV recommandé sans l'appliquer. `docs/CV.md`.
- Suivi des candidatures : entités `Application` (statut, dates d'envoi, de réponse et de dernier contact, version de CV, recruteur, canal, message envoyé, notes, relance) et historique
  des changements de statut ; transitions validées (statuts finaux, chronologie), sans rien envoyer ni déduire.
- Décision sur une offre (`saved`, `ignored`, `archived`) ; une offre décidée n'est plus notifiée.
- Commandes `app:applications:track|status|list` et `app:jobs:decide`.
- **Protection contre la purge** : `app:jobs:purge` épargne les offres avec candidature ou décision utilisateur et indique combien ont été conservées.
- Migration non destructive (`job_application`, `job_application_status_change`, `job.user_state`). `docs/APPLICATIONS.md`.
- Notifications Telegram fondées sur le matching, sur trois niveaux : opportunité prioritaire (immédiate, sonore), offre intéressante (immédiate silencieuse, en récapitulatif
  ou désactivée, selon `app.notifications.interesting_mode`), offre secondaire (récapitulatif périodique). Seuils et modes configurables (`app.notifications.*`). Seules
  les offres compatibles sont notifiées : la fraîcheur seule ne rend jamais une offre incompatible notifiable, et une extraction heuristique ne peut être que « intéressante ».
- Messages enrichis (poste, entreprise, lieu, contrat, salaire, télétravail, date de publication distinguée de la détection, ancienneté, compatibilité, fraîcheur, priorité,
  profil et CV recommandés, principales raisons, lien), limités aux informations disponibles, échappés et bornés sous la limite de Telegram.
- `notification_log` (migration non destructive) : une offre est notifiée au plus une fois, immédiatement ou en récapitulatif ; respect de `job.notified_at`.
- `app:notifications:digest` (`--dry-run`, `--max-items`, `--no-catchup`) : récapitulatif borné, marquage des seules offres reprises, rien de marqué en cas d'échec d'envoi, rattrapage
  des notifications immédiates manquées, limite d'ancienneté (`app.notifications.max_age_days`).
- `TelegramNotifier::send()` accepte des notifications silencieuses et la désactivation de l'aperçu des liens.
- `docs/NOTIFICATIONS.md`.
- Matching multi-profils : compatibilité (`MatchScorer`, 0–100), fraîcheur et priorité (`PriorityCalculator`, 75 % / 25 %), entièrement déterministes et
  calculés en PHP à partir des exigences extraites et du profil déclaré. Critères éliminatoires évalués indépendamment du score ; une information inconnue
  ou sans objet sort du calcul (elle n'est jamais une incompatibilité) et réduit une **couverture** qui conditionne le verdict (`eligible`, `below_threshold`,
  `insufficient_data`, `eliminated`). Garde-fou : la fraîcheur seule ne rend jamais prioritaire une offre incompatible.
- Résultats conservés par offre et par profil de recherche (`job_match`, migration non destructive), explicables (critères, compétences correspondantes ou
  manquantes, éliminations, inconnus, arguments tirés du profil déclaré, CV recommandé), marqués d'une empreinte (profil + règles) : **recalculables sans appel au LLM**
  et recalculés seulement s'ils sont périmés.
- Rapprochement des compétences par alias (`app.profile.skill_aliases`), en ignorant casse, accents, ponctuation et numéros de version.
- Commandes `app:jobs:match` (`--all`, `--priorities`), `app:jobs:priority` (`--search-profile`, `--all`, `--limit`) et `app:jobs:explain` (`--recompute`).
- Le matching s'exécute après chaque analyse et ré-extraction ; son échec n'empêche jamais l'analyse. La purge et la réinitialisation des offres suppriment leurs résultats.
- `docs/MATCHING.md`.
- Extraction IA structurée (`JobRequirements`) : compétences exigées / appréciées / citées, séniorité, années d'expérience,
  langues, mode de travail, types de contrat, rémunération et lieux, extraits **indépendamment du profil candidat** par un seul
  appel LLM, validés strictement (`RequirementsValidator`) et stockés dans `job.requirements` avec leur version de schéma
  (`job.extraction_version`). Migration non destructive (deux colonnes nullables).
- Ancrage dans le texte : toute compétence, langue, contrat, mode de travail, montant ou lieu absent de l'annonce est écarté avec un
  avertissement. Une information absente reste inconnue, jamais « non ».
- Durcissement contre l'injection de prompt : règles de sécurité ajoutées par le code, annonce entre balises à identifiant aléatoire,
  neutralisation des consignes détectées (retirées avant l'envoi et avant l'ancrage), sortie du modèle jamais interprétée.
- `app:jobs:analyze --outdated` : ré-extraction explicite des offres dont le schéma est périmé, sans notification et sans jamais
  remplacer une analyse LLM par un repli heuristique. `app:jobs:stats` signale les offres à ré-extraire.
- Types de contrat `cdd`, `alternance` et `stage` (`ContractType`), utilisables dans les profils.
- `docs/EXTRACTION.md`.
- Profil candidat et profils de recherche : fichiers YAML locaux `candidate.yaml` et `search_profiles.yaml`
  (dossier `config/profile/local/`, ignoré par Git et exclu des images Docker, surchargeable par
  `JOBSCAN_PROFILE_DIR`), objets immuables (`CandidateProfile`, `SearchProfile`, `Skill`, `ScoringWeights`…),
  validation par schémas Symfony Config (clés inconnues rejetées) et contrôles croisés (compétence à la fois
  déclarée et exclue, CV inexistant, doublons…). Une compétence n'est jamais supposée : niveau et années
  restent inconnus tant qu'ils ne sont pas renseignés.
- Commandes `app:profile:init` (crée les fichiers depuis les exemples sans jamais écraser, en `0600`) et
  `app:profile:validate` (résumé sans contenu personnel, avertissement si les fichiers sont identiques aux exemples).
- Pondérations par défaut des critères de compatibilité (`app.profile.match_weights`) et seuil par défaut
  (`app.profile.default_min_match_score`), surchargeables par profil de recherche.
- Fichiers d'exemple fictifs versionnés et `docs/PROFILE.md`. Le profil n'est pas encore utilisé par le
  scoring (lots 2.2 et 2.3).
- `GreenhouseProvider`, `LeverProvider`, `AshbyProvider` : offres des job boards d'entreprises via les API
  publiques des ATS, pour une liste configurable de boards (`GREENHOUSE_BOARDS`, `LEVER_BOARDS`,
  `ASHBY_BOARDS`, `LEVER_REGION`). Socle commun `AbstractAtsProvider` : retry avec backoff, limitation de
  débit, validation stricte des identifiants de board, un board en échec n'empêche pas les autres.
  Dates de publication inconnues pour Greenhouse et Lever, confiance moyenne pour Ashby. Testés avec des
  réponses simulées (documentation officielle vérifiée, pas de test sur de vrais boards).
- `EmailJobProvider` : offres des emails d'alerte reçus dans une boîte IMAP dédiée (client
  `ImapEmailClient` via `directorytree/imapengine`, mot de passe d'application ou jeton OAuth2),
  parsers extensibles (`EmailParserInterface`, tag `app.email_parser`) pour LinkedIn, Indeed, HelloWork,
  Apec, France Travail et Welcome to the Jungle, plus un parser générique opt-in. Liens de suivi
  non suivis (pas de SSRF), URLs normalisées, date de publication toujours inconnue.
- Table `processed_email` : suivi persistant des emails traités. Un email n'est marqué traité qu'après
  ingestion réussie (`IngestionAwareProviderInterface::acknowledge`), jamais sur le statut lu/non lu.
- Fixtures d'emails anonymisées et reconstruites ; `docs/EMAIL.md`. **Désactivé par défaut ; parsers non validés sur de vrais emails.**
- `FranceTravailProvider` : API « Offres d'emploi » v2 de France Travail (OAuth2 client credentials
  avec jeton en cache, collecte incrémentale depuis le dernier succès, pagination, limitation de débit,
  retry avec backoff sur 429/5xx, renouvellement du jeton sur 401). **Désactivé par défaut
  (`FRANCE_TRAVAIL_ENABLED`) et non validé contre la documentation officielle** : voir `docs/PROVIDERS.md`.
- `docs/PROVIDERS.md` : tableau des providers et checklist de validation France Travail.
- Persistance avant analyse : `JobProcessor` ne fait plus d'appel LLM ; les offres sont
  enregistrées avec un statut d'analyse (`pending`, `done`, `fallback`, `failed`), un compteur
  de tentatives, une dernière erreur et une prochaine tentative (backoff exponentiel).
- `PendingAnalysisRunner` et commande `app:jobs:analyze` (`--limit`) : reprise des analyses en
  attente, heuristiques ou en échec. `app:jobs:run --no-analyze` collecte sans analyser.
- Modèle temporel : `firstSeenAt`, `lastSeenAt`, `analyzedAt`, `publicationDateSource` et
  `publicationDateConfidence` sur `Job` ; enums `PublicationDateSource`, `PublicationDateConfidence`.
- Table `job_source` : provenance multi-sources (URL, identifiant externe, date rapportée,
  dates de détection) ; backfill d'une source par offre existante.
- Table `provider_run` et `ProviderRunStatus` : suivi de chaque exécution de provider
  (succès, sans nouveauté, partiel, échec, désactivé) ; `FetchDiagnostics` relève les erreurs
  que les providers absorbent. Affiché par `app:jobs:stats`.
- `FreshnessScorer` : score de fraîcheur configurable (`app.profile.freshness_*`).
- `COLLECTION_BLOCKED_DOMAINS` : restriction de collecte distincte de l'exclusion métier.

#### Changed

- `config/routes.yaml` : chargeurs explicites (`src/Api/` sous `/api/v1`, sondes sans préfixe, `src/Controller/` inchangé) à la place du chargeur générique. Toutes les routes existantes sont conservées.
- `access_control` : `/health`, `/health/ready` et `/api/v1/` sont publics (ils ne révèlent rien de l'installation).
- Interface : refonte visuelle des pages de suivi dans le système de design existant. Connexion en carte centrée avec logo ; messages en bannières ; liste des candidatures avec filtres en pastilles, statuts colorés et
  encart « relances à faire » ; détail en deux colonnes (statut et informations, historique en chronologie) ; Analytics avec indicateurs, barres de progression (élément natif `<progress>`, compatible avec la CSP) et tableaux
  en panneaux ; actions des offres sous leur carte, « Suivre » mis en avant et « Ignorer » en rouge au survol. Compteurs de la barre du haut réservés à la liste des offres.
- Variantes de boutons (`btn--primary`, `btn--ghost`) à spécificité renforcée : Bootstrap, chargé après le style maison, les rendait transparentes.
- Le conteneur de développement tourne sous l'identifiant de l'utilisateur (`HOST_UID`/`HOST_GID`) au lieu de root : plus de fichiers appartenant à root dans `app/` (cause du `chmod -R 777 app/var` et des
  `composer install` impossibles depuis l'hôte).
- `docker/nginx/default.conf` : `server_name _`, `server_tokens off`, corps de requête limité à 1 Mo.
- `labelled()` remonté dans `AbstractAtsProvider` (supprimé des copies d'Ashby et Lever).
- **`/job` exige désormais une connexion** (il était public). Tant qu'aucun mot de passe n'est configuré, personne ne peut se connecter.
- Les offres ignorées et archivées sont masquées de la liste par défaut.
- `AIClient::extract()` est le point d'entrée ; `analyze()` en reste la vue historique pour le scoring existant. Prompt
  `app.ai_system_prompt` remplacé par le schéma d'extraction ; texte envoyé au modèle porté à 6000 caractères
  (`app.profile.ai_max_input_chars`) et réponse jusqu'à 2048 jetons.
- Les rémunérations ne sont plus converties en euros : une offre en devise étrangère n'obtient plus le bonus de budget du scoring.
- Clé de cache IA : schéma + prompt + texte (les anciennes entrées ne sont plus lues).
- `.env.test` vide `EXCLUDED_PLATFORM_DOMAINS` et `COLLECTION_BLOCKED_DOMAINS` : les tests ne dépendent plus des
  exclusions propres à la machine.
- Déduplication : les doublons certains (URL, URL canonique, identifiant externe) mettent à
  jour l'offre existante ; une empreinte titre/entreprise/lieu identique ne fait plus supprimer
  l'offre, elle la signale comme doublon probable (jamais notifié). L'index `fingerprint` n'est
  plus unique.
- Les paramètres `ref` et `source` ne sont plus retirés des URLs canoniques.
- Une offre n'est notifiée qu'une fois son analyse définitive.
- `RunPipelineCommand` : l'analyse et la notification ont lieu après la collecte.
- `.env.example` : `DEFAULT_LLM_PROVIDER=ollama`.

#### Fixed

- L'historique d'une candidature saisie après coup (brouillon créé aujourd'hui, envoi daté d'il y a dix jours) était trié par date et présentait « Brouillon » comme dernière étape, donc comme statut actuel ; il suit désormais l'ordre
  réel des statuts.
- Derrière Traefik (pile de développement), les redirections de l'application sortaient en `http://` (connexion, déconnexion, `/job` → `/login`), ce qui menait à une erreur 404 sur le port HTTPS 8443. `TRUSTED_PROXIES=REMOTE_ADDR` est désormais
  fixé dans `docker-compose.yml` (et, par défaut, dans `docker-compose.prod.yml`) : l'application relaie le schéma, l'hôte et le port de Traefik, et le cookie de session est « secure ». Tests de non-régression ; comportement par défaut
  inchangé hors Docker (les en-têtes `X-Forwarded-*` restent ignorés sans proxy de confiance).
- `app:telegram:poll` plantait sans l'extension `pcntl` (constantes `SIGINT`/`SIGTERM` indéfinies), donc dans l'image PHP officielle ; il fonctionne désormais sans, et l'image l'inclut.
- Le jeton du bot Telegram pouvait apparaître dans les journaux (message d'erreur réseau contenant l'URL de l'API) : il est désormais masqué.
- Une URL d'annonce `javascript:` était insérée telle quelle dans un `href` de la liste des offres : seules les URL `http(s)` sont désormais cliquables.
- Échappement Telegram : les apostrophes des titres produisaient `&apos;`, entité que Telegram ne reconnaît pas ; elles produisent maintenant `&#039;` (y compris pour l'ancien message).
- Tests : `.env.test` ne dépend plus du dossier de profil de la machine (`JOBSCAN_PROFILE_DIR` hermétique).
- Installation depuis un clone neuf : `cp .env.example .env` avant `composer install`,
  `typescript:build` avant PHPUnit (CI et `Dockerfile` corrigés).
- Documentation alignée sur le code (clients LLM, classes, roadmap).
- `makefile` : suppression de `COMPOSE_PROD`, qui référençait un fichier inexistant.
- `AIClient` : l'indisponibilité du LLM est réinitialisée à chaque lot d'analyses.

#### Security

- `.dockerignore` n'excluait ni `app/.env` ni `app/.env.local` : le `COPY` du Dockerfile les embarquait dans l'image. Ils sont exclus, ainsi que `app/tests` ; l'image part du modèle `.env.example`.
- Tableau de bord Traefik (sans authentification) publié sur `127.0.0.1:9080` au lieu de toutes les interfaces.
- Documentation et exemple de `TRUSTED_PROXIES` : l'adresse exacte du proxy remplace `private_ranges` (CVE-2026-121619).

### 2026-09-02

#### Added

- `JobProviderInterface::isHealthy()` : sonde légère de disponibilité, appelée au
  démarrage de `app:jobs:run`. Un provider injoignable est ignoré (warning) sans
  annuler le run ; option `--skip-health-check` pour contourner.
- Filtre de bruit SearXNG extrait dans `SearxNoiseFilter`, avec listes
  `app.profile.searx_blocked_patterns` / `app.profile.searx_job_signals`
  configurables dans `jobscan.yaml` et couvertes par des tests unitaires.

- Commande `app:jobs:purge` : supprime les offres ingérées au-delà d'un seuil
  (`--older-than=30d` / `4w`), avec un mode `--dry-run`.
- Commande `app:jobs:export` : export CSV ou JSON des offres scorées, vers stdout
  ou un fichier (`--format`, `--min-score`, `--output`).

#### Changed

- Liste des signaux emploi SearXNG élargie (engineer, ingénieur, poste,
  opportunité, contractor, lead, architect…) pour réduire les faux négatifs.

### 2026-08-11

#### Changed

- Messages Telegram envoyés en HTML avec échappement des données provenant des offres.

#### Fixed

- Arrêt immédiat des retries Telegram sur les erreurs HTTP définitives.
- Prise en compte de `retry_after` lors d'une limitation de débit Telegram.

## [0.4.0] - 2026-08-11

### 2026-08-11

#### Added

- Pagination configurable des résultats SearXNG avec arrêt sur une page vide.
- Tests d'intégration de `JobProcessor` sur une base SQLite isolée.
- Retry avec backoff exponentiel sur les erreurs transitoires des providers LLM.

#### Changed

- Temporisation configurable entre les lots de requêtes SearXNG concurrents.
- Cache SearXNG séparé pour chaque requête et chaque page.
- Persistance Doctrine groupée par lots configurables.
- Envoi des notifications Telegram après la persistance réussie de chaque lot.
- Séparation des tests PHPUnit en suites unitaires et d'intégration exécutables indépendamment.

#### Fixed

- Identification des offres RSS à partir du domaine de leur flux d'origine.

## [0.3.0] - 2026-08-11

### 2026-08-11

#### Added

- Déduplication avancée par URL canonique et empreinte métier.
- Persistance de l'analyse IA, du détail du score, de l'entreprise, de la localisation
  et de la date de publication.
- Provider RemoteOK basé sur son API JSON officielle.
- Cache, quota et exécution concurrente des recherches SearXNG.
- Retry exponentiel et confirmation de livraison pour les notifications Telegram.
- Commandes Make pour charger et inspecter le modèle LM Studio.
- Options `--dry-run`, `--provider` et `--reset` pour piloter le pipeline.
- Résumé détaillé de chaque exécution et commande `app:jobs:stats`.
- Tests unitaires des providers, notifications, identités, commandes et fallbacks IA.

#### Changed

- Sélection du provider LLM via `DEFAULT_LLM_PROVIDER`.
- Centralisation des seuils, pondérations et limites sous `app.profile.*`.
- Calcul déterministe de la récence depuis la date de publication.
- Utilisation explicite de PHP 8.4 pour les hooks et outils du projet.
- Qwen3 utilise le mode `/no_think` afin de produire directement le JSON attendu.
- Chaque commande exposée par `make help` inclut désormais un exemple.

#### Fixed

- Migration de rattrapage des identités canoniques déjà présentes en base.
- Prévention des violations d'unicité entre URL brute et URL canonique.
- Poursuite des recherches SearXNG lorsqu'une requête échoue.
- Arrêt des avertissements IA répétés après une indisponibilité confirmée du provider.
- Résolution de LM Studio depuis l'hôte et depuis Docker.
- Gestion des URLs de flux RSS optionnelles ou inaccessibles.
- Protection du reset de la table `job` en production et avec le mode dry-run.
