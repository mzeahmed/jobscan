export const fr = {
  prospecting: {
    eyebrow: 'Candidature spontanée',
    title: 'Entreprises',
    count_one: '{{count}} établissement',
    count_other: '{{count}} établissements',
    unknown: 'Inconnu',
    yes: 'Oui',
    no: 'Non',
    loadFailed: 'Impossible de charger les entreprises : {{message}}',
    disabled: {
      title: 'Prospection désactivée',
      text: 'Pour l’activer, mettez PROSPECTING_ENABLED=true dans app/.env.local.'
    },
    empty: {
      title: 'Aucune entreprise',
      none: 'Lancez un scan pour remplir la liste.',
      filtered: 'Aucun établissement ne correspond à ces filtres.'
    },
    scan: {
      title: 'Scan Sirene',
      zone: '{{radius}} km autour de {{commune}}, départements {{departments}} (réglé dans prospecting.yaml).',
      noSettings: 'prospecting.yaml est absent : lancez app:prospecting:init, puis complétez-le.',
      noKey: 'INSEE_TOKEN n’est pas configuré : Sirene ne peut pas être interrogé.',
      queued: 'Scan en attente. La planification le lance ; sans elle, exécutez « make prospecting-work ».',
      running: 'Scan en cours : lot {{processed}} sur {{total}}.',
      done: 'Dernier scan le {{date}} : {{added}} établissement(s) ajouté(s) dans {{communes}} commune(s).',
      rejected_one: '{{count}} commune a été refusée par Sirene.',
      rejected_other: '{{count}} communes ont été refusées par Sirene.',
      failed: 'Le dernier scan a échoué : {{message}}',
      start: 'Lancer un scan'
    },
    filters: {
      label: 'Filtrer les entreprises',
      all: 'Toutes',
      name: 'Nom',
      commune: 'Commune',
      naf: 'Code NAF',
      nature: 'Nature',
      status: 'Statut',
      employees: 'Effectif de l’entreprise',
      sort: 'Tri',
      sortName: 'Par nom',
      sortRecent: 'Ajoutées récemment',
      apply: 'Filtrer',
      reset: 'Réinitialiser'
    },
    employees: {
      3: '3 salariés ou plus',
      10: '10 salariés ou plus',
      50: '50 salariés ou plus',
      250: '250 salariés ou plus',
      unknown: 'Inconnu'
    },
    nature: {company: 'Entreprise', town_hall: 'Mairie', association: 'Association'},
    status: {to_contact: 'À étudier', ready: 'À contacter', out_of_scope: 'Hors périmètre'},
    table: {caption: 'Établissements', name: 'Nom', activity: 'Activité', employees: 'Effectif'},
    contacts: {
      title: 'Contacts',
      none: 'Aucun contact enregistré.',
      new: 'Nouveau contact',
      first_name: 'Prénom',
      last_name: 'Nom de famille',
      role: 'Fonction',
      email: 'Adresse email',
      linkedin_url: 'Profil LinkedIn',
      add: 'Ajouter',
      added: 'Déjà ajouté',
      edit: 'Modifier',
      editOf: 'Modifier {{name}}',
      save: 'Enregistrer le contact',
      cancel: 'Annuler',
      delete: 'Effacer',
      oppose: 'Ne plus solliciter',
      confirm: 'Confirmer',
      confirmDelete: 'Effacer cette fiche ? Elle pourra être saisie de nouveau.',
      confirmOppose:
        'Effacer et ne plus jamais solliciter cette personne ? Elle ne pourra plus être ajoutée. C’est définitif.',
      origin: 'Source : {{source}}, le {{date}}',
      profile: 'Ouvrir le profil',
      quality: {ok: 'Adresse utilisable', warn: 'À vérifier', bad: 'À ne pas utiliser'},
      officersHint:
        'La recherche des dirigeants envoie uniquement le SIREN à recherche-entreprises.api.gouv.fr. Rien n’est enregistré sans votre choix.',
      officers: 'Chercher les dirigeants',
      noOfficer: 'Aucun dirigeant personne physique publié pour cette entreprise.'
    },
    detail: {
      title: 'Entreprise',
      yours: 'Votre suivi',
      legal: 'Données Sirene',
      siret: 'SIRET',
      siren: 'SIREN',
      address: 'Adresse',
      activity: 'Activité',
      employees: 'Effectif',
      headquarters: 'Siège',
      foundedAt: 'Créé le',
      website: 'Site web',
      visit: 'Ouvrir le site',
      notes: 'Notes',
      save: 'Enregistrer'
    }
  }
} as const;
