# Plan : module Prospection (candidature spontanée)

> **Statut : livré** (voir [Utiliser le module](#utiliser-le-module)), dont la qualification en lot et la recherche assistée des sites ; la carte et l'annuaire French Tech sont écartés. Essayés sur de vrais services le 27/11/2026 : scan Sirene, API Géo, recherche au registre, dirigeants, lecture de sites, BAN et itinéraire IGN. **Codés et testés mais pas encore validés en réel** : l'accroche par LLM, les rappels Telegram de prospection, la qualification en lot et la recherche de site par SearXNG. Les sections 3 à 7 gardent le plan d'origine, corrigé sur les points qui ne correspondaient plus au code.

## 1. Objectif

Ajouter à Jobscan la candidature spontanée, aujourd'hui assurée par le projet séparé **Jobreach** : trouver des entreprises, noter des contacts, préparer un message, suivre les démarches et les relances.

### Décisions prises

| Sujet | Décision |
|---|---|
| Forme | Un **module de Jobscan** : même base, même API, même écran React, même connexion |
| Envoi | **Aucun envoi** pour commencer. Jobscan prépare le message ; vous l'envoyez depuis votre messagerie puis le déclarez envoyé |
| Reprise | Le métier de Jobreach est porté ; ses contrôleurs, gabarits Twig, worker Messenger et sa base MariaDB ne le sont pas |

Jobreach prévoyait d'être indépendant de Jobscan : ce plan remplace ce choix.

### Hors périmètre

Envoi SMTP, relance automatique, suivi d'ouverture des emails, plusieurs utilisateurs, campagnes en masse.

## 2. Principes (ceux de Jobscan, inchangés)

- Rien n'est inventé : nom, email, fonction ou activité inconnus restent inconnus. Aucune adresse n'est devinée à partir d'un prénom et d'un domaine par Jobscan lui-même.
- Un score est calculé en PHP, explicable, et « inconnu » ne vaut pas « incompatible ».
- Réponses d'API, pages web et emails sont des **données non fiables**.
- Aucune donnée personnelle (la vôtre ou celle d'un contact) ne part vers un service tiers sans autorisation explicite.
- Migrations non destructives. Aucun envoi à un recruteur ni à une entreprise.

## 3. Architecture

```text
app/src/Prospecting/        métier : Sirene, communes, mapping, scan, score, contacts, brouillons
app/src/Api/Prospecting/    contrôleurs /api/v1/prospecting/*
app/src/Entity/             nouvelles entités
app/src/Command/            app:prospecting:*
frontend/src/modules/Prospecting/   écrans
```

Le module est **désactivé par défaut** (`PROSPECTING_ENABLED`) : sans lui, Jobscan se comporte comme aujourd'hui.

### 3.1 Modèle de données

| Table | Contenu principal |
|---|---|
| `company` | SIRET (unique), SIREN, dénomination, adresse, commune, tranche d'effectif, NAF, nature (entreprise, mairie, association), siège, coordonnées, site, statut de prospection, score et ses raisons, notes, source, dates |
| `company_contact` | entreprise, prénom, nom, fonction, email (et son empreinte), profil LinkedIn, source, date de collecte. La fiabilité (`ok`, `warn`, `bad`) est **recalculée à l'affichage**, pas stockée |
| `outreach` | entreprise, contact (facultatif), poste visé, objet, corps, version de CV, canal, statut, date d'envoi **déclarée**, date de relance, réponse, notes |
| `outreach_status_change` | historique daté des statuts |
| `contact_opposition` | empreinte (adresse, personne dans une entreprise, ou SIRET) à ne plus solliciter ni réimporter, date |
| `prospecting_run` | type de tâche, paramètres, état (`queued`, `running`, `done`, `failed`), progression, résultat, erreur |

Choix à noter :

- `outreach` est **distincte** de `job_application`, qui exige une offre. La table existante n'est pas touchée.
- `outreach` réutilise l'énumération `App\Tracking\ApplicationStatus` (brouillon, postulé, entretien, test technique, proposition, acceptée, refusée, retirée, sans réponse) et ses transitions : même vocabulaire à l'écran et dans les analytics.
- `contact_opposition` ne garde qu'une empreinte : elle survit à l'effacement du contact sans conserver son adresse.
- Aucun CV n'est copié en base : les versions restent celles de `candidate.yaml`.

### 3.2 Réglages et modèles de message

Un fichier local `prospecting.yaml`, dans le dossier du profil (ignoré par Git, exclu des images), validé comme `candidate.yaml` : point de référence, rayon, départements (ces trois-là peuvent venir de `.env.local` : `PROSPECTING_REFERENCE_CITY`, `PROSPECTING_RADIUS_KM`, `PROSPECTING_DEPARTMENTS`, qui l'emportent sur le fichier quand ils sont renseignés), codes NAF, inclusion des mairies et associations, modèles d'objet et de corps (`{salutation}`, `{denomination}`, `{poste}`, `{accroche}`, `{mon_nom}`), délais de relance (5 puis 7 jours, deux au plus).

Décidé : un fichier local. L'écran affichera ces réglages sans les modifier, comme pour le profil.

### 3.3 Tâches longues

Un scan Sirene dure plusieurs minutes (2,5 s entre deux appels pour respecter la limite de l'INSEE). Messenger reste écarté ([SCHEDULER.md](SCHEDULER.md)) :

1. l'écran crée une ligne `prospecting_run` à l'état `queued` ;
2. `app:prospecting:work`, lancé chaque minute par cron sous `flock`, exécute la plus ancienne ;
3. l'écran suit la progression par interrogation périodique.

Une seule tâche s'exécute à la fois. Une tâche `running` sans signe de vie depuis 15 minutes est repassée en `failed` : chaque type de tâche doit signaler son avancement plus souvent. En développement, sans service cron, la commande se lance à la main.

**SQLite et écritures concurrentes.** La base passe en mode WAL à la connexion : les lectures ne sont plus bloquées par une écriture longue. Le délai d'attente d'un verrou est celui de PDO (60 s, vérifié). Reste à faire au lot 1 : valider par petites transactions (une page à la fois) et tester un scan pendant une collecte d'offres.

### 3.4 API (jeton exigé, comme le reste)

| Méthode et route | Rôle |
|---|---|
| `GET /api/v1/prospecting/companies` | liste filtrée et paginée |
| `GET`, `PATCH /api/v1/prospecting/companies/{id}` | fiche, notes, statut, site |
| `POST /api/v1/prospecting/companies` | saisie manuelle |
| `POST`, `PATCH`, `DELETE …/companies/{id}/contacts[/{contactId}]` | contacts |
| `POST`, `GET /api/v1/prospecting/runs[/{id}]` | lancer et suivre une tâche |
| `POST …/companies/{id}/qualification` | noter d'après le site |
| `POST …/companies/{id}/website-candidates` | chercher le site (rien n'est enregistré) |
| `POST …/companies/{id}/outreach` | créer un brouillon |
| `GET`, `PATCH /api/v1/prospecting/outreach/{id}` | lire, corriger le brouillon |
| `POST …/outreach/{id}/status` | déclarer envoyé, entretien, refus… |

Mêmes règles que l'API actuelle : enveloppe commune, saisies validées et jamais tronquées en silence, `422` par champ, textes externes en texte brut, URL `http(s)` seulement.

### 3.5 Écrans

- **Entreprises** : tableau filtrable (commune, NAF, effectif, nature, statut, contact connu, score), lancement et suivi d'un scan.
- **Fiche entreprise** : données légales, notes, contacts, démarches, historique.
- **Démarche** : brouillon modifiable, qualité de l'adresse, boutons *Copier l'objet*, *Copier le message*, *Ouvrir dans ma messagerie*, puis *Je l'ai envoyé*.

*Ouvrir dans ma messagerie* utilise un lien `mailto:` : il ne peut pas joindre le CV et tronque parfois les longs messages. L'écran rappelle quel CV joindre ; la copie reste le moyen fiable.

## 4. Sécurité et données personnelles

| Risque | Réponse prévue |
|---|---|
| Visite d'un site d'entreprise (SSRF) | `http(s)` seulement, adresses privées et locales refusées après résolution, redirections revérifiées, taille et durée bornées |
| Contenu hostile (site, annuaire) | texte brut, jamais de HTML affiché, jamais d'instruction suivie par un LLM sans contrôle |
| Fuite vers un LLM distant | `PrivacyGate` existant ; pas de repli automatique vers Gemini (Jobreach en a un) |
| Envoi de noms à Hunter ou SerpAPI | clés absentes par défaut ; l'écran indique quelles données partent avant chaque enrichissement |
| Contacts conservés sans limite | export, effacement, purge après 365 jours sans démarche, liste d'opposition consultée avant tout brouillon ou enrichissement |
| Notifications | aucun nom ni adresse de contact dans Telegram, comme aujourd'hui |

Chaque contact garde sa **source et sa date de collecte**. Vous restez responsable de l'usage de ces données (RGPD, information et droit d'opposition) ; ce plan n'est pas un avis juridique.

## 5. Lots

Chaque lot est utilisable seul et se termine par PHPUnit, PHPStan, Rector, php-cs-fixer, les tests Playwright des écrans touchés, la documentation et un message de commit proposé.

### Lot 0 — Socle ✅

- Interrupteur `PROSPECTING_ENABLED`, `prospecting.yaml` et son exemple, validation.
- Mode WAL de SQLite, `prospecting_run`, `app:prospecting:work`, ligne de crontab.

**Fini quand :** une tâche factice passe de `queued` à `done`, et un second lancement simultané ne la double pas.

### Lot 1 — Entreprises ✅

- Portage : `SireneClient`, `GeoApiClient`, `EtablissementMapper`, `SireneReference`, `ProspectingScanService`.
- Table `company`, `app:prospecting:scan`, routes de liste et de fiche, écran Entreprises.
- Réglage : `INSEE_TOKEN` (dans `.env.local`).

**Fini quand :** un scan crée des entreprises dédupliquées par SIRET, le relancer n'ajoute pas de doublon, et une erreur de l'API est lisible à l'écran.

### Lot 2 — Contacts ✅ (SerpAPI et Hunter reportés)

- Table `company_contact` et `contact_opposition`, saisie manuelle, `EmailQualityAssessor`.
- Dirigeants par l'API Recherche d'Entreprises, choisis un par un. SerpAPI et Hunter : reportés.
- `app:prospecting:privacy` (export, effacement, purge, opposition).

**Fini quand :** un contact effacé disparaît partout, une adresse opposée ne peut plus être ni ajoutée ni utilisée.

### Lot 3 — Démarches ✅

- Table `outreach` et historique, brouillon par modèle ; accroche par LLM **local** en option, via le contrôle existant.
- Écran Démarche, déclaration d'envoi.
- Une adresse `bad` désactive le lien de messagerie ; `warn` demande confirmation.

**Fini quand :** un brouillon rend toutes ses variables, aucune requête n'envoie de message, et l'historique reflète ce que vous avez déclaré.

### Lot 4 — Suivi et relances ✅

- En déclarant l'envoi, une date de relance est **proposée** (J+5), modifiable ou supprimable ; rien n'est planifié sans votre validation. Aucune relance proposée pour une mairie, deux au plus.
- Rappels Telegram par le mécanisme existant, brouillon de relance à copier.
- Réponses **saisies à la main** (statut, date, note).

**Fini quand :** une relance due est rappelée une seule fois et s'arrête dès qu'une réponse est enregistrée.

### Lot 5 — Confort (carte et French Tech écartés pour l'instant)

- Analytics communs (la candidature spontanée devient une source), contrôle de santé.
- Score de qualification d'après le site officiel (`CompanyWebsiteInspector`, `CompanyQualificationScorer`), nettoyage « hors périmètre » sans suppression.
- Géocodage BAN, trajets IGN, carte (Leaflet à intégrer sans assouplir la CSP : les tuiles sont une source d'images tierce à autoriser explicitement).
- Depuis une offre : créer ou retrouver l'entreprise. Le rapprochement par nom est ambigu, vous le confirmez.
- Annuaire French Tech : **à décider** (collecte d'une page tierce, utile pour un seul chapitre).

### Utiliser le module

Dans `app/.env.local` : `PROSPECTING_ENABLED=true` et `INSEE_TOKEN=…` (clé du [portail API de l'INSEE](https://portail-api.insee.fr/), application « Simple » abonnée à l'API Sirene), puis :

```bash
make migrate                                   # tables prospecting_run et company
cd app
php bin/console app:prospecting:init           # prospecting.yaml dans le dossier du profil
php bin/console app:prospecting:validate       # contrôle, sans afficher le contenu
php bin/console app:prospecting:scan           # scan immédiat, en ligne de commande
```

L'écran **Entreprises** apparaît dans le menu. Son bouton met un scan en attente : en production, le service `cron` le lance dans la minute ; en développement, lancez `make prospecting-work`.

- Un scan ajoute les établissements **nouveaux** (identité : SIRET). Un établissement déjà connu n'est ni dupliqué ni mis à jour : votre statut, votre site et vos notes ne sont jamais écrasés, mais les données Sirene ne sont pas rafraîchies.
- D'une commune, seul le **siège** (la mairie) est gardé : ses écoles, crèches ou cimetières sont écartés.
- L'effectif est celui de l'**entreprise** entière (tranche INSEE), pas de l'établissement ; il est souvent non renseigné.
- Les établissements fermés ou non diffusibles sont écartés. Une information absente de Sirene reste « Inconnu ».
- Un **entrepreneur individuel** (catégorie juridique 1000) a pour nom celui de la personne : c'est une donnée personnelle. `forget-company` l'efface (voir ci-dessous).
- Une entreprise que le scan n'a pas trouvée s'ajoute par **Ajouter une entreprise** (recherche au registre, vous choisissez).

### Contacts et droits des personnes

Sur la fiche d'une entreprise : saisie d'un contact, ou **Chercher les dirigeants** (seul le SIREN est envoyé à `recherche-entreprises.api.gouv.fr` ; vous choisissez qui enregistrer). Chaque adresse est appréciée sur sa forme et le site de l'entreprise, sans rien vérifier à distance : « adresse utilisable » ne prouve pas qu'elle existe.

- **Effacer** retire la fiche ; elle peut être saisie de nouveau.
- **Ne plus solliciter** efface et enregistre une opposition : ni l'adresse (casse et suffixe `+…` ignorés), ni la même personne dans la même entreprise ne pourront être ajoutées.

```bash
php bin/console app:prospecting:privacy export personne@exemple.fr    # accès (JSON), notes citant l'adresse comprises
php bin/console app:prospecting:privacy erase personne@exemple.fr     # effacement
php bin/console app:prospecting:privacy oppose personne@exemple.fr    # opposition et effacement
php bin/console app:prospecting:privacy purge --days=365 --dry-run    # conservation (30 jours au minimum)
php bin/console app:prospecting:privacy forget-company 12345678900012 # établissement et contacts, jamais réimporté
```

Ces commandes demandent confirmation (`--force` pour l'automatisation) et fonctionnent même module désactivé. La purge n'est **pas planifiée** par défaut (ligne commentée dans le crontab).

Limites :
- L'opposition ne garde qu'une empreinte, sans sel secret : qui détient la base peut vérifier si une adresse précise y figure.
- Les **notes** d'entreprise sont votre texte libre : elles ne sont pas effacées automatiquement. `export` les signale.
- Une faute de frappe ou une autre adresse de la même personne n'est pas reconnue.
- Les **sauvegardes** de la base conservent les données effacées jusqu'à leur remplacement.

### Préparer et suivre une démarche

Sur la fiche d'une entreprise, **Nouvelle démarche** : poste visé, destinataire facultatif, accroche. Le brouillon vient des modèles de `prospecting.yaml` ; votre nom vient de `candidate.yaml` (sinon `[Votre nom]`). La page de la démarche permet de le modifier, de **copier** l'objet et le message ou d'ouvrir votre messagerie, puis de déclarer **Je l'ai envoyé**. La liste « Mes démarches » est en haut de l'écran Entreprises.

- Jobscan n'envoie rien et ne joint aucun CV.
- Une adresse « à ne pas utiliser » n'a pas de lien de messagerie ; une adresse « à vérifier » demande confirmation.
- Le message d'une démarche déclarée envoyée n'est plus modifiable ; un brouillon peut être effacé, une démarche envoyée se marque « Retirée ».
- **Accroche par LLM** (facultative) : le moteur reçoit le nom, la commune et l'activité de l'entreprise, le poste, vos compétences et votre titre — ni le contact, ni vos notes, ni vos coordonnées. Un moteur distant exige `ASSISTANT_ALLOW_REMOTE_LLM=true`. La réponse est contrôlée (chiffres, compétences, liens) ; relisez-la. Le nom d'un entrepreneur individuel n'est jamais envoyé à un moteur distant.
- **Droits des personnes** : effacer un contact supprime les brouillons qui lui étaient destinés. Une démarche envoyée reste dans votre historique, sans lien vers la fiche — **son texte peut encore citer son prénom**. La purge épargne les contacts à qui vous avez écrit ; `export` joint les démarches qui leur sont adressées.

### Relances

Une fois la démarche déclarée envoyée, la carte **Relance** propose une date (J+5, puis 7 jours après votre première relance ; délais dans `prospecting.yaml`). **Rien n'est planifié tant que vous ne validez pas.** Le message de relance est à copier ; ses modèles sont `follow_up_subject` et `follow_up_body` (facultatifs). Vous déclarez ensuite **J'ai relancé**, déplacez la date ou l'annulez.

- Jamais de relance pour une mairie, deux au plus, aucune après une réponse enregistrée.
- Effacer le contact annule la relance prévue ; une **opposition** l'interdit définitivement pour cette démarche.
- Le rappel Telegram part **une fois par date**, avec le poste et l'entreprise seulement, et trois boutons (relancé, +3 j, +7 j). Un entrepreneur individuel n'y est pas nommé (« Entrepreneur individuel (démarche n° …) »). Un ancien bouton n'agit plus si la relance a été reportée à une date à venir.
- Les rappels sont envoyés par `app:reminders:send` : chaque heure en production (service `cron`). En développement, lancez la commande vous-même ; les boutons exigent `app:telegram:poll`.

### Confort

- **Depuis une offre**, *Chercher l'entreprise* préremplit la recherche au registre avec le nom lu dans l'annonce. Le rapprochement par nom est ambigu : rien n'est ajouté sans votre choix.
- **Score d'après le site** (0 à 10) : sur la fiche, après avoir enregistré le site officiel, *Analyser le site* lit au plus 4 pages (accueil et pages carrière du même hôte). Chaque point est justifié par un extrait ; vos compétences de `candidate.yaml` (à défaut `known_stack`) comptent comme technologies. Les indices faibles seuls ne dépassent pas 7. Un site illisible ne donne **aucun** score, et changer le site efface l'ancien.
- La lecture est bornée : `http(s)` sur les ports 80 et 443, adresses privées et locales refusées, chaque redirection (deux au plus) revérifiée, 1 Mo par page, 20 secondes environ, domaines exclus de la collecte respectés. `robots.txt` n'est pas consulté : c'est une visite ponctuelle que vous déclenchez.
- **Qualifier les sites connus** (écran Entreprises, après confirmation) : une tâche note jusqu'à 50 entreprises au site enregistré, jamais évaluées, hors « hors périmètre ». Un site inconnu ou illisible reste **non évalué** ; un résultat antérieur n'est pas effacé par une panne. Chaque lancement reprend après la dernière entreprise traitée. Aucun LLM. L'API accepte `limit` (1 à 100) et `only_unqualified` (défaut `true`).
- **Rechercher le site** (fiche) : le nom et la commune partent vers votre SearXNG (`SEARXNG_URL`), qui peut interroger des moteurs externes. Jusqu'à cinq sites **possibles** sont proposés avec leurs raisons ; annuaires, réseaux sociaux, plateformes d'offres et domaines exclus sont écartés. Un domaine qui porte le nom passe devant une page qui ne fait que le citer (« confiance faible ») ; un sous-domaine de recrutement renvoie au site principal. Rien n'est enregistré sans votre choix, et la confiance affichée n'est pas une preuve. Pour un entrepreneur individuel, une confirmation est exigée. SearXNG indisponible : saisissez le site à la main.
- **Nettoyage**, sans suppression :

  ```bash
  php bin/console app:prospecting:clean --dry-run   # combien seraient marqués
  php bin/console app:prospecting:clean             # marque « hors périmètre »
  ```

  Ne concerne que les entreprises de 0 à 2 salariés et les associations sans salarié, restées « À étudier » et sans note, site, contact ni démarche. Un effectif inconnu n'écarte jamais ; une mairie n'est jamais concernée.
- Les candidatures spontanées envoyées entrent dans **Analytics** (source « candidature spontanée ») ; le contrôle de santé signale les tâches et rappels en souffrance.

### Trajets

```bash
php bin/console app:prospecting:distances           # ou le bouton « Calculer les trajets »
php bin/console app:prospecting:distances --retry   # reprend aussi les introuvables
```

- Départ : `travel.origin` dans `prospecting.yaml` (adresse ou commune), à défaut le centre de `point_reference`.
- Services publics sans clé : l'adresse de chaque entreprise et votre point de départ vont à la **BAN** (géocodage), puis les **coordonnées** à l'**IGN** (itinéraire). Pour un entrepreneur individuel, l'adresse peut être celle de son domicile.
- Itinéraire en voiture **le plus rapide, péages non exclus** : le service n'offre pas ce critère (l'option `exclusions=Toll` de Jobreach est sans effet).
- « ≈ … (commune) » : l'adresse n'a pas été trouvée à la rue près. Un trajet inconnu n'est jamais compté comme proche.
- Seul ce qui manque est calculé ; changer de départ masque les anciens temps jusqu'au prochain calcul. Les entreprises hors périmètre sont ignorées.
- Comptez environ 5 à 10 minutes pour un millier d'entreprises. En cas de panne d'un service, le calcul s'arrête et reprendra où il en était.

## 6. Ce que « sans envoi » change pour les réponses

Jobreach reliait une réponse à sa candidature par le `Message-ID` de l'email qu'il avait envoyé. Ici, c'est votre messagerie qui envoie : **cet identifiant est inconnu de Jobscan**.

De plus, la boîte IMAP de Jobscan est une boîte **dédiée aux alertes**, pas votre boîte personnelle. La lecture automatique des réponses n'est donc pas prévue dans ces lots. Si elle devient utile, il faudra choisir entre lire un dossier de votre messagerie (corrélation par adresse et objet, moins fiable) ou introduire l'envoi par Jobscan.

## 7. Portage et réécriture

| De Jobreach | Traitement |
|---|---|
| Clients Sirene, communes, Recherche d'Entreprises, BAN, IGN | portés, avec leurs tests ajustés |
| Clients Hunter et SerpAPI | **non portés** (services payants, reportés) |
| Score, nettoyage, qualité d'adresse, règles de relance, droits RGPD | portés (logique) |
| Entités | réécrites pour le modèle ci-dessus |
| Règles d'envoi écrites dans les contrôleurs | extraites en services |
| Contrôleurs, formulaires, Twig, AssetMapper | remplacés par l'API et React |
| Messenger, worker, MariaDB, utilisateur en base | abandonnés |
| `ApplicationMailer`, lecture IMAP, classement des réponses | non repris |

Les tests de Jobreach n'ont pas été exécutés pour établir ce plan : chaque brique est revérifiée au moment de son portage.

## 8. À décider

Déjà tranché : modèles dans un fichier local ; aucune donnée de Jobreach à reprendre.

| Question | Avant le | Proposition |
|---|---|---|
| SerpAPI et Hunter (services payants qui reçoivent des noms) ? | à votre demande | reportés au lot 2 : la saisie et les dirigeants suffisent pour commencer |
| Annuaire French Tech ? | lot 5 | seulement si vous visez ce chapitre |
| Que devient le dépôt Jobreach ? | après le lot 4 | le conserver en lecture seule |
