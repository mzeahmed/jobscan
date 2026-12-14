# JOBSCAN — Roadmap

> Voir la [vision](VISION.md). Les contributions sont les bienvenues ([CONTRIBUTING.md](CONTRIBUTING.md)) ; le détail des évolutions est dans le [CHANGELOG](CHANGELOG.md).

**Contraintes de conception :** aucune dépendance payante ; rien n'est inventé ; compatibilité calculée en PHP ; annonces, emails et pages sont des données non fiables ; aucune donnée personnelle vers un service distant sans autorisation ; aucun envoi automatique.

« Testé » signifie couvert par des tests aux réponses simulées. « Validé en réel » signifie essayé contre le vrai service.

## Livré et testé

- **Offres** : collecte (RSS, RemoteOK, SearXNG, ATS), déduplication, analyse structurée, matching multi-profils, scoring de fraîcheur et de priorité
- **Alertes et suivi** : Telegram, rappels, candidatures, CV, brouillons de message
- **Interface et pilotage** : API et écran React, Analytics, santé, rapports, déploiement Docker autonome
- **LLM** : Ollama, LM Studio, Gemini, DeepSeek
- **Prospection** : scan Sirene, registre, contacts et droits, démarches, relances, qualification d'un site, trajets
- **Qualification en lot** des sites enregistrés
- **Recherche assistée** du site officiel

La prospection a été essayée le 27/11/2026 sur les vrais services Sirene, API Géo, Recherche d'Entreprises, sites, BAN et IGN.

## Codé mais non validé en réel

- [ ] Recherche assistée du site : essayée le 14/12/2026 sur dix entreprises avec une vraie instance SearXNG, sites proposés non vérifiés un par un ; homonymes à l'étranger possibles
- [ ] Qualification en lot sur de vrais sites, et cron de production
- [ ] Accroche par LLM et rappels Telegram de prospection
- [ ] DeepSeek avec une vraie clé
- [ ] Scan pendant une collecte d'offres (écritures SQLite concurrentes)
- [ ] Alertes email : testées sur des fichiers `.eml`, à valider sur de vrais emails ([EMAIL](features/EMAIL.md))
- [ ] France Travail : désactivé, accès à l'API restreint ([PROVIDERS](features/PROVIDERS.md))

## Optionnel, sur décision séparée (P2-P3)

Voir les motifs dans [JOBREACH_MIGRATION.md](JOBREACH_MIGRATION.md#lots-différés).

- [ ] Suggestions de contacts par un service tiers (payant, consentement explicite)
- [ ] Aperçu des entreprises hors rayon
- [ ] Recherche de sites en lot, après mesure des résultats unitaires
- [ ] Carte, annuaire French Tech

## Autres sujets reportés

- [ ] Front : passage à i18next 26 (avis de sécurité modéré sur la version 25)
- [ ] Prompt IA bilingue FR/EN
- [ ] PostgreSQL / MySQL (SQLite seul pris en charge)
- [ ] Plusieurs utilisateurs
- [ ] Pile Docker avec LLM conteneurisé
- [ ] Enrichissement optionnel des offres par un service tiers

## Hors périmètre

Envoi SMTP ou automatique, lecture de votre boîte personnelle, classement de réponses, SaaS.
**Symfony Scheduler et Messenger** : cron suffit ([SCHEDULER](technical/SCHEDULER.md)).
