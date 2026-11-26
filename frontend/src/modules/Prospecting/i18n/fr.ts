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
      sort: 'Tri',
      sortName: 'Par nom',
      sortRecent: 'Ajoutées récemment',
      apply: 'Filtrer',
      reset: 'Réinitialiser'
    },
    nature: {company: 'Entreprise', town_hall: 'Mairie', association: 'Association'},
    status: {to_contact: 'À étudier', ready: 'À contacter', out_of_scope: 'Hors périmètre'},
    table: {caption: 'Établissements', name: 'Nom', activity: 'Activité', employees: 'Effectif'},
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
