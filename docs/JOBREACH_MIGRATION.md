# Reprise de JobReach

« Migration » désigne la **reprise de comportements métier**. Aucune donnée n'est migrée (ni MariaDB vers SQLite), et JOBSCAN ne dépend d'aucun code ni service JobReach.

## Références

| Dépôt | Branche | Commit de départ (14/12/2026) |
|---|---|---|
| [jobscan](https://github.com/mzeahmed/jobscan/tree/copilot) | `copilot` | `d7018d80b20fdde5683914b99496a47fd1717ae8` |
| [jobreach](https://github.com/mzeahmed/jobreach/tree/develop) (lecture seule) | `develop` | `544dd456e5be60598ed128f80f86d95a586abec6` |

**Droits.** JOBSCAN est sous licence MIT ; le `composer.json` de JobReach déclare `proprietary`. Les comportements des lots B et C ont été **réimplémentés**, sans reprise littérale de fichiers. À confirmer par le propriétaire avant tout portage littéral.

## Correspondance

Chemins relatifs à `app/src/` de chaque dépôt.

| JobReach | JOBSCAN | Statut | Écart ou adaptation | Tests JOBSCAN |
|---|---|---|---|---|
| `Prospecting/SireneClient`, `GeoApiClient`, `EtablissementMapper`, `ProspectingScanService` | `Prospecting/Sirene/*`, `Prospecting/ScanTask` | Présent | — | `ScanTaskTest` |
| `Prospecting/RechercheEntreprisesClient`, `Dirigeant` | `Prospecting/Sirene/RegistrySearch`, `OfficerLookup` | Présent | Sélection humaine | `OfficerLookupTest`, `ProspectingConfortTest` |
| `Entity/Contact`, `EmailQualityAssessor`, services d'effacement | `Entity/CompanyContact`, `Prospecting/Contact/*` | Présent | Opposition par empreinte | `ProspectingContactsApiTest` |
| `Application/*`, `Llm/AccrocheGenerator` | `Prospecting/Outreach/*` | Présent | Aucun envoi | `ProspectingOutreachApiTest`, `HookWriterTest` |
| `FollowUp/*` | `Outreach/FollowUpPolicy`, `Reminder/OutreachReminder` | Présent | Deux au plus, jamais une mairie | `OutreachFollowUpTest` |
| `Company/CompanyWebsiteInspector`, `CompanyQualificationScorer` | `Prospecting/Qualification/*` | Présent, durci | Redirections vérifiées une à une | `WebsiteQualificationTest` |
| `Company/CompanyQualificationService::run`, commande et handler | `Qualification/QualificationService`, `QualificationTask` | **Lot B** | File existante, aucun LLM, curseur de reprise | `QualificationTaskTest`, `ProspectingApiTest`, Playwright |
| `Prospecting/CompanyLinkPicker`, `NameMatcher`, `CompanyEnrichmentService::enrichLinks` | `Prospecting/WebsiteDiscovery/*`, `Api/Prospecting/WebsiteCandidatesController` | **Lot C** | SearXNG au lieu de SerpAPI ; plusieurs candidats, aucun enregistrement automatique, pas de LinkedIn | `WebsiteDiscoveryTest`, `ProspectingApiTest`, Playwright |
| `BanGeoClient`, `IgnRouteClient` | `Prospecting/Travel/*` | Présent | — | `DistanceTaskTest` |
| `CompanyCleaningService`, `RelevanceScorer` | `app:prospecting:clean` | Partiel, voulu | Marque sans supprimer ; pas de score 0-100 | `ProspectingConfortTest` |
| `Statistics/*` | `Analytics/*` | Présent | — | tests Analytics |
| `Message/RunMessage`, handler Messenger | `RunQueue`, `RunWorker` | Comportement seulement | Pas de Messenger | `ProspectingQueueTest` |

## Décisions

- Une seule file (`prospecting_run`), cron et `flock`.
- La reprise d'une qualification repart après la dernière entreprise traitée (`last_id` dans le résultat), sans nouvelle colonne : **aucune migration** dans ces lots.
- La découverte est synchrone : une seule requête par clic, bornée à 15 secondes.
- Le nom d'un entrepreneur individuel n'est recherché qu'après confirmation, et ne part ni vers un LLM distant ni vers Telegram.

## Lots

| Lot | Contenu | État |
|---|---|---|
| A — consolidation | Documentation, mise en file atomique, redirections, entrepreneurs individuels, anciens boutons Telegram, Rector | Fait |
| B — qualification en lot | Tâche `qualification`, API, écran | Fait, testé, non validé en réel |
| C — découverte des sites | Client SearXNG, classement, API, écran | Fait, testé ; premier essai réel sur dix entreprises (classement corrigé ensuite) |

**Critères B :** sites inconnus ou illisibles jamais notés ; succès non retraités par défaut ; résultat antérieur gardé en cas de panne ; site changé en cours de lecture jamais noté ; contrat de l'endpoint individuel conservé.

**Critères C :** homonymes tous proposés ; annuaires, réseaux, plateformes et adresses piégées écartés ; panne signalée comme telle, jamais comme « aucun site » ; module désactivé sans aucun appel.

## Résultats

Mesurés le 14/12/2026 sur l'hôte (PHP 8.4.28, Node 20.20.2 ; la CI utilise Node 24), base de test `:memory:`, réseau simulé.

| Commande | Avant | Après |
|---|---|---|
| `make quality` | échec Rector (`DeepSeekClient`, introduit par `8ead2f4`) ; après correction, 1324 tests | vert, 1356 tests |
| `make front-check` | vert | vert |
| `make front-e2e` | 84 réussis | 88 réussis |
| `make audit` | 2 avis moyens `nesbot/carbon` ; npm : 1 faible, 1 modéré, 1 critique (`cross-spawn`, Windows) | dépendances inchangées |

Les avis sont antérieurs à ces lots et ne sont pas traités ici.

## Lots différés

| Fonction JobReach | Raison |
|---|---|
| `ContactSearcher`, Hunter, SerpAPI, enrichissement d'emails | Services payants recevant des noms ; consentement, budget et protection des contacts à décider |
| Nettoyage hors rayon | Utile seulement avec aperçu et protection des fiches suivies |
| Carte | Ergonomie ; tuiles tierces et CSP à traiter |
| French Tech | Parseur propre à Toulon ; à faire seulement si ce chapitre est visé |
| Qualification par LLM | Écartée : le score PHP explicable suffit |
| Envoi, IMAP, classement des réponses | Hors périmètre V1 : le `Message-ID` d'un envoi manuel est inconnu |
| Utilisateur en base, Twig, MariaDB, Messenger | JOBSCAN a ses propres équivalents |

## Risques et retour arrière

- **Retour arrière** : aucune migration ni nouvelle dépendance ; revenir au commit précédent suffit. Les scores et sites enregistrés restent valides.
- Un site proposé peut appartenir à un homonyme : la confiance affichée est indicative.
- SearXNG peut interroger des moteurs externes, qui reçoivent alors le nom et la commune.
- Aucune limite de fréquence côté serveur sur la recherche de site : un clic, une requête.
- Une entreprise dont la catégorie juridique est inconnue n'est pas traitée comme un entrepreneur individuel ; une dénomination sociale peut contenir un nom de personne.
- Un rappel Telegram peut partir deux fois si le processus s'arrête entre l'envoi et l'enregistrement.
