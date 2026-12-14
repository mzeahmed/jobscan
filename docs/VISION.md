# Vision

JOBSCAN est un copilote **personnel** de recherche d'emploi, auto-hébergé : CDI ou freelance, avec des réglages par défaut PHP / Symfony / WordPress qui s'adaptent à un autre métier sans toucher au code.

## Le problème

Chercher un emploi disperse le temps entre des sources d'offres qui se répètent, des entreprises qu'on voudrait contacter sans offre publiée, et des démarches dont on perd le fil.

## Deux piliers

1. **Veille d'offres** : collecter, dédupliquer, analyser, comparer à votre profil, prévenir.
2. **Prospection spontanée** (module facultatif, désactivé par défaut) : trouver des entreprises, les qualifier, préparer un message, suivre la démarche.

La boucle est la même : **découvrir → qualifier → décider → préparer → agir vous-même → suivre → mesurer**.

## Principes

| Principe | Conséquence |
|---|---|
| Gratuit et autonome | Services publics gratuits et LLM local d'abord ; aucune dépendance payante requise |
| IA au choix | Ollama ou LM Studio en local ; Gemini ou DeepSeek seulement si vous les choisissez, sans repli automatique |
| Confidentialité | Profil, CV et contacts ne partent pas vers un service distant sans autorisation |
| Rien d'inventé | Une information inconnue reste inconnue ; aucune adresse n'est devinée |
| Scores explicables | Calculés en PHP, avec leurs raisons ; la compatibilité d'une offre et le score d'un site sont deux choses distinctes |
| Vous décidez | Choix d'un site, d'un contact, envoi et relance restent manuels |
| Mono-utilisateur | Un compte, une base SQLite |

## Disponible et prévu

Ce qui est livré, validé ou non en conditions réelles, et ce qui est reporté est tenu à jour dans la [roadmap](ROADMAP.md). En V1, JOBSCAN **n'envoie rien** : ni SaaS, ni envoi automatisé, ni lecture de votre boîte personnelle.

## JobReach

[JobReach](https://github.com/mzeahmed/jobreach) est en stand-by. C'est une référence métier en lecture seule, pas une dépendance ni une application à fusionner : voir [JOBREACH_MIGRATION.md](JOBREACH_MIGRATION.md).
