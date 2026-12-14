import {expect, type Page, test} from '@playwright/test';
import {mockApi} from './mockApi.ts';
import {makeJob} from './mockJobs.ts';
import {makeCompany, type ProspectingMock} from './mockProspecting.ts';

async function open(page: Page, path: string, prospecting: Partial<ProspectingMock> = {}) {
  const api = await mockApi(page, {session: true, prospecting: {enabled: true, ...prospecting}});
  await page.goto(path);

  return api;
}

const nav = (page: Page) => page.getByRole('navigation', {name: 'Navigation principale'});

test.describe('prospection', () => {
  test('désactivée : aucune entrée de menu, et l’écran l’explique', async ({page}) => {
    await open(page, '/companies', {enabled: false});

    await expect(page.getByRole('heading', {name: 'Prospection désactivée'})).toBeVisible();
    await expect(nav(page).getByRole('link', {name: 'Entreprises'})).toHaveCount(0);
  });

  test('liste les établissements, filtre par l’adresse et dit « Inconnu »', async ({page}) => {
    const api = await open(page, '/', {companies: [makeCompany(1, {name: 'Alpha'}), makeCompany(2, {name: 'Bêta'})]});
    await nav(page).getByRole('link', {name: 'Entreprises'}).click();

    await expect(page.getByText('2 établissements')).toBeVisible();
    await expect(page.getByRole('row').filter({hasText: 'Alpha'})).toContainText('Inconnu');

    await page.getByLabel('Nom', {exact: true}).fill('alp');
    await page.getByRole('button', {name: 'Filtrer'}).click();

    await expect(page).toHaveURL(/q=alp/);
    await expect(page.getByRole('link', {name: 'Bêta'})).toHaveCount(0);
    expect(api.prospecting.listQueries.at(-1)).toBe('q=alp');
  });

  test('filtre par effectif, et le garde dans l’adresse', async ({page}) => {
    const api = await open(page, '/companies', {companies: [makeCompany(1)]});

    await page.getByLabel('Effectif de l’entreprise').selectOption('10');
    await page.getByRole('button', {name: 'Filtrer'}).click();

    await expect(page).toHaveURL(/employees=10/);
    await expect.poll(() => api.prospecting.listQueries.at(-1)).toBe('employees=10');
    await page.reload();
    await expect(page.getByLabel('Effectif de l’entreprise')).toHaveValue('10');
  });

  test('lance un scan, puis affiche l’erreur de l’API en clair', async ({page}) => {
    const api = await open(page, '/companies');

    await page.getByRole('button', {name: 'Lancer un scan'}).click();
    await expect(page.getByText(/Scan en attente/)).toBeVisible();
    await expect(page.getByRole('button', {name: 'Lancer un scan'})).toBeDisabled();
    expect(api.prospecting.scans).toBe(1);

    api.prospecting.runs = [{status: 'failed', error: 'Sirene : accès refusé (401), vérifiez INSEE_TOKEN.'}];
    await expect(page.getByRole('alert').filter({hasText: 'accès refusé (401)'})).toBeVisible({timeout: 10_000});
    await expect(page.getByRole('button', {name: 'Lancer un scan'})).toBeEnabled();
  });

  test('sans clé INSEE, le scan ne peut pas être lancé', async ({page}) => {
    await open(page, '/companies', {sireneKey: false});

    await expect(page.getByText(/INSEE_TOKEN n.est pas configuré/)).toBeVisible();
    await expect(page.getByRole('button', {name: 'Lancer un scan'})).toBeDisabled();
  });

  test('la fiche enregistre le suivi et garde la saisie refusée', async ({page}) => {
    const api = await open(page, '/companies/1', {companies: [makeCompany(1, {name: '<b>Alpha</b>'})]});

    await expect(page.getByRole('heading', {name: '<b>Alpha</b>', level: 1})).toBeVisible();

    await page.getByLabel('Statut').selectOption('ready');
    await page.getByLabel('Notes').fill('À rappeler');
    await page.getByRole('button', {name: 'Enregistrer', exact: true}).click();

    await expect(page.getByText('Fiche enregistrée.')).toBeVisible();
    expect(api.prospecting.patches[0]).toEqual({status: 'ready', website: null, notes: 'À rappeler'});

    await page.getByLabel('Site web').fill('ftp://exemple.test');
    await page.getByRole('button', {name: 'Enregistrer', exact: true}).click();

    await expect(page.getByText('Adresse http(s) attendue.')).toBeVisible();
    await expect(page.getByLabel('Site web')).toHaveValue('ftp://exemple.test');
  });
});

test.describe('contacts', () => {
  const contact = {id: 1, first_name: 'Alex', last_name: 'Martin', role: 'DRH', email: 'contact@exemple.fr'};

  async function openCompany(page: Page, contacts: unknown[] = []) {
    return open(page, '/companies/1', {
      companies: [makeCompany(1, {contacts: contacts as never})]
    });
  }

  test('les dirigeants ne sont cherchés et enregistrés qu’à la demande', async ({page}) => {
    const api = await openCompany(page);

    await expect(page.getByText(/envoie uniquement le SIREN/)).toBeVisible();
    expect(api.prospecting.officerCalls).toBe(0);

    await page.getByRole('button', {name: 'Chercher les dirigeants'}).click();
    const officer = page.getByRole('listitem', {name: 'Camille Dupont'});
    await expect(officer).toContainText('Président');
    expect(api.prospecting.contactPosts).toHaveLength(0);

    await officer.getByRole('button', {name: 'Ajouter'}).click();

    await expect(page.getByText(/Source : Recherche d’Entreprises/)).toBeVisible();
    await expect(page.getByRole('button', {name: 'Déjà ajouté'})).toBeDisabled();
    expect(api.prospecting.contactPosts[0]).toEqual({
      first_name: 'Camille',
      last_name: 'Dupont',
      role: 'Président',
      source: 'recherche_entreprises'
    });
  });

  test('une saisie refusée est signalée sous le champ et conservée', async ({page}) => {
    await openCompany(page);
    const form = page.getByRole('form', {name: 'Nouveau contact'});

    await form.getByLabel('Adresse email').fill('opposee@exemple.fr');
    await form.getByRole('button', {name: 'Ajouter'}).click();

    await expect(form.getByText('Cette personne s’est opposée.')).toBeVisible();
    await expect(form.getByLabel('Adresse email')).toHaveValue('opposee@exemple.fr');

    await form.getByLabel('Adresse email').fill('libre@exemple.fr');
    await form.getByRole('button', {name: 'Ajouter'}).click();

    await expect(page.getByRole('listitem', {name: 'libre@exemple.fr'})).toBeVisible();
    await expect(form.getByLabel('Adresse email')).toHaveValue('');
  });

  test('la qualité de l’adresse s’affiche ; « ne plus solliciter » demande confirmation', async ({page}) => {
    const api = await openCompany(page, [{...contact, linkedin_url: null}]);
    const item = page.getByRole('listitem', {name: 'Alex Martin'});

    await expect(item).toContainText('À vérifier : adresse générique');

    await item.getByRole('button', {name: 'Ne plus solliciter'}).click();
    await expect(item.getByText(/C’est définitif/)).toBeVisible();
    await item.getByRole('button', {name: 'Annuler'}).click();
    expect(api.prospecting.oppositions).toBe(0);

    await item.getByRole('button', {name: 'Ne plus solliciter'}).click();
    await item.getByRole('button', {name: 'Confirmer'}).click();

    await expect(page.getByText('Aucun contact enregistré.')).toBeVisible();
    expect(api.prospecting.oppositions).toBe(1);
  });

  test('un contact se modifie puis s’efface après confirmation', async ({page}) => {
    await openCompany(page, [{...contact, linkedin_url: null}]);

    await page.getByRole('button', {name: 'Modifier'}).click();
    const edit = page.getByRole('form', {name: 'Modifier Alex Martin'});
    await edit.getByLabel('Fonction').fill('Directeur technique');
    await edit.getByRole('button', {name: 'Enregistrer le contact'}).click();

    const item = page.getByRole('listitem', {name: 'Alex Martin'});
    await expect(item).toContainText('Directeur technique');

    await item.getByRole('button', {name: 'Effacer'}).click();
    await item.getByRole('button', {name: 'Confirmer'}).click();

    await expect(page.getByText('Aucun contact enregistré.')).toBeVisible();
  });
});

test.describe('démarches', () => {
  const contact = (email: string) => ({
    id: 1,
    first_name: null,
    last_name: null,
    role: null,
    email,
    linkedin_url: null
  });
  const draft = {id: 1, companyId: 1, role: 'Développeur', contactId: 1, subject: 'Mon objet', body: 'Mon message'};

  const openDraft = (page: Page, email = 'camille@exemple.fr') =>
    open(page, '/outreach/1', {
      companies: [makeCompany(1, {name: 'Alpha', contacts: [contact(email)]})],
      outreach: [{...draft, status: 'draft'}]
    });

  test('on prépare un brouillon depuis la fiche, avec une accroche proposée à la demande', async ({page}) => {
    const api = await open(page, '/companies/1', {companies: [makeCompany(1, {name: 'Alpha'})]});
    const form = page.getByRole('form', {name: 'Nouvelle démarche'});

    await expect(form.getByRole('button', {name: 'Proposer une accroche (LLM)'})).toBeDisabled();
    await form.getByLabel('Poste visé').fill('Développeur');
    await form.getByRole('button', {name: 'Proposer une accroche (LLM)'}).click();
    await expect(form.getByLabel('Accroche (facultative)')).toHaveValue('Votre activité rejoint mon travail.');
    await form.getByRole('button', {name: 'Préparer le brouillon'}).click();

    await expect(page).toHaveURL(/\/outreach\/1$/);
    await expect(page.getByLabel('Objet', {exact: true})).toHaveValue('Candidature Développeur');
    expect(api.prospecting.outreachWrites.at(-1)).toEqual({
      role: 'Développeur',
      contact_id: null,
      hook: 'Votre activité rejoint mon travail.'
    });
  });

  test('rien ne se copie ni ne se déclare tant que le texte n’est pas enregistré', async ({page, context}) => {
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await openDraft(page);
    const mail = page.getByRole('link', {name: 'Ouvrir dans ma messagerie'});

    await expect(mail).toHaveAttribute('href', 'mailto:camille@exemple.fr?subject=Mon%20objet&body=Mon%20message');
    await page.getByLabel('Corps du message').fill('Texte modifié');

    await expect(page.getByRole('button', {name: 'Je l’ai envoyé'})).toBeDisabled();
    await expect(page.getByRole('button', {name: 'Copier le message'})).toBeDisabled();
    await expect(mail).toHaveCount(0);

    await page.getByRole('button', {name: 'Enregistrer le message'}).click();
    await page.getByRole('button', {name: 'Copier le message'}).click();

    await expect(page.getByText('Message copié.')).toBeVisible();
    expect(await page.evaluate('navigator.clipboard.readText()')).toBe('Texte modifié');
  });

  test('une adresse à vérifier demande confirmation, une adresse inutilisable bloque le lien', async ({page}) => {
    await openDraft(page, 'contact@exemple.fr');
    const mail = page.getByRole('link', {name: 'Ouvrir dans ma messagerie'});

    await expect(mail).toHaveCount(0);
    await page.getByLabel('J’ai vérifié cette adresse').check();
    await expect(mail).toBeVisible();
  });

  test('déclarer l’envoi fige le message et propose les suites possibles', async ({page}) => {
    const api = await openDraft(page);

    await page.getByRole('button', {name: 'Je l’ai envoyé'}).click();

    await expect(page.getByLabel('Corps du message')).toHaveCount(0);
    await expect(page.getByRole('region', {name: 'Message'})).toContainText('Mon message');
    await expect(page.getByRole('button', {name: 'Effacer le brouillon'})).toHaveCount(0);
    expect(api.prospecting.outreachWrites[0]).toEqual({status: 'applied'});

    await page.getByLabel('Nouveau statut').selectOption('interview');
    await page.getByRole('button', {name: 'Consigner'}).click();
    await expect(page.getByText('Cette démarche est terminée.')).toBeVisible();
  });

  test('un brouillon s’efface après confirmation, et les démarches se retrouvent dans la liste', async ({page}) => {
    const api = await openDraft(page);
    await nav(page).getByRole('link', {name: 'Entreprises'}).click();
    await page.getByRole('link', {name: 'Alpha — Développeur'}).click();

    await page.getByRole('button', {name: 'Effacer le brouillon'}).click();
    await page.getByRole('button', {name: 'Confirmer'}).click();

    await expect(page).toHaveURL(/\/companies\/1$/);
    expect(api.prospecting.outreach).toHaveLength(0);
  });
});

test.describe('relances', () => {
  const openSent = (page: Page, followUpAt: string | null = null) =>
    open(page, '/outreach/1', {
      companies: [makeCompany(1, {name: 'Alpha'})],
      outreach: [
        {
          id: 1,
          companyId: 1,
          role: 'Développeur',
          contactId: null,
          subject: 'Objet',
          body: 'Message',
          status: 'applied',
          followUpAt
        }
      ]
    });

  test('la date est proposée, et rien n’est planifié sans validation', async ({page}) => {
    const api = await openSent(page);
    const card = page.getByRole('region', {name: 'Relance'});

    await expect(card.getByText(/Aucune relance prévue/)).toBeVisible();
    await expect(card.getByLabel('Date de relance')).toHaveValue('2026-11-25');
    expect(api.prospecting.outreachWrites).toHaveLength(0);

    await card.getByLabel('Date de relance').fill('2026-11-28');
    await card.getByRole('button', {name: 'Planifier la relance'}).click();

    await expect(card.getByText('Relance prévue le 28/11/2026')).toBeVisible();
    expect(api.prospecting.outreachWrites[0]).toEqual({action: 'plan', at: '2026-11-28'});
  });

  test('une relance due se copie puis se consigne', async ({page, context}) => {
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    const api = await openSent(page, '2026-11-10');
    const card = page.getByRole('region', {name: 'Relance'});

    await expect(card.getByText('Relance à faire (prévue le 10/11/2026)')).toBeVisible();
    await card.getByRole('button', {name: 'Copier la relance'}).click();
    expect(await page.evaluate('navigator.clipboard.readText()')).toBe('Je reviens vers vous.');

    await card.getByRole('button', {name: 'J’ai relancé'}).click();

    await expect(card.getByText('Relances envoyées : 1 sur 2 au plus.')).toBeVisible();
    expect(api.prospecting.outreachWrites.at(-1)).toEqual({action: 'done'});
  });

  test('la liste signale la relance due, et une réponse enregistrée y met fin', async ({page}) => {
    await openSent(page, '2026-11-10');
    await page.getByLabel('Nouveau statut').selectOption('interview');
    await page.getByRole('button', {name: 'Consigner'}).click();

    await expect(page.getByRole('region', {name: 'Relance'}).getByText(/Une réponse est enregistrée/)).toBeVisible();
    await expect(page.getByRole('button', {name: 'Planifier la relance'})).toHaveCount(0);
  });
});

test.describe('confort', () => {
  test('depuis une offre, on cherche l’entreprise au registre puis on la choisit', async ({page}) => {
    const api = await mockApi(page, {
      session: true,
      jobs: [makeJob(1, {company: 'Gamma & Cie'})],
      prospecting: {enabled: true}
    });
    await page.goto('/jobs');
    await page.getByRole('link', {name: 'Chercher l’entreprise'}).click();
    const form = page.getByRole('form', {name: 'Ajouter une entreprise'});

    await expect(form.getByLabel('Nom ou SIRET')).toHaveValue('Gamma & Cie');
    expect(api.prospecting.outreachWrites).toHaveLength(0);

    await form.getByRole('button', {name: 'Chercher au registre'}).click();
    await page.getByRole('listitem', {name: 'GAMMA'}).getByRole('button', {name: 'Ajouter'}).click();

    await expect(page).toHaveURL(/\/companies\/9$/);
    expect(api.prospecting.outreachWrites[0]).toEqual({registry: 'Gamma & Cie'});
  });

  test('sans module, l’offre ne propose pas la recherche', async ({page}) => {
    await mockApi(page, {session: true, jobs: [makeJob(1)]});
    await page.goto('/jobs');

    await expect(page.getByRole('article')).toBeVisible();
    await expect(page.getByRole('link', {name: 'Chercher l’entreprise'})).toHaveCount(0);
  });

  test('le score demande un site, puis s’affiche avec ses raisons', async ({page}) => {
    await open(page, '/companies/1', {companies: [makeCompany(1)]});
    await expect(page.getByRole('button', {name: 'Analyser le site'})).toBeDisabled();

    await page.getByLabel('Site web').fill('https://alpha.example');
    await page.getByRole('button', {name: 'Enregistrer', exact: true}).click();
    await page.getByRole('button', {name: 'Analyser le site'}).click();

    const card = page.getByRole('region', {name: 'Score d’après le site'});
    await expect(card.getByText('Score : 8 sur 10')).toBeVisible();
    await expect(card.getByText('Produit logiciel ou plateforme (+4)')).toBeVisible();
    await expect(card.getByText('Non trouvé : Équipe logicielle ou technique.')).toBeVisible();
  });
});

test.describe('trajets', () => {
  test('le trajet s’affiche, approximatif quand seule la commune est connue, et inconnu sinon', async ({page}) => {
    await open(page, '/companies', {
      companies: [
        makeCompany(1, {name: 'Proche', travel: {minutes: 12.4, km: 5.2, precise: true}}),
        makeCompany(2, {name: 'Vague', travel: {minutes: 40, km: 30, precise: false}}),
        makeCompany(3, {name: 'Perdue'})
      ]
    });

    await expect(page.getByRole('row').filter({hasText: 'Proche'})).toContainText('12 min · 5 km');
    await expect(page.getByRole('row').filter({hasText: 'Vague'})).toContainText('≈ 40 min · 30 km (commune)');
    await expect(page.getByRole('row').filter({hasText: 'Perdue'})).toContainText('Inconnu');
  });

  test('le calcul se lance à la demande, et le tri comme le filtre passent par l’adresse', async ({page}) => {
    const api = await open(page, '/companies', {companies: [makeCompany(1)]});

    await expect(page.getByText(/péages non exclus/)).toBeVisible();
    await page.getByRole('button', {name: 'Calculer les trajets'}).click();
    await expect(page.getByText(/Calcul en attente/)).toBeVisible();
    // Le scan reste disponible : les deux tâches sont distinctes.
    await expect(page.getByRole('button', {name: 'Lancer un scan'})).toBeEnabled();
    expect(api.prospecting.runs[0]?.type).toBe('distances');

    await page.getByLabel('Trajet maximal').selectOption('30');
    await page.getByLabel('Tri').selectOption('distance');
    await page.getByRole('button', {name: 'Filtrer'}).click();

    await expect(page).toHaveURL(/max_minutes=30/);
    await expect.poll(() => api.prospecting.listQueries.at(-1)).toBe('max_minutes=30&sort=distance');
  });
});

test.describe('qualification en lot', () => {
  test('se confirme avant de partir, puis suit la tâche', async ({page}) => {
    const api = await open(page, '/companies', {companies: [makeCompany(1)]});
    const card = page.getByRole('region', {name: 'Qualification des sites'});

    await card.getByRole('button', {name: 'Qualifier les sites connus'}).click();
    await expect(card.getByText(/Jusqu’à 50 sites/)).toBeVisible();
    await card.getByRole('button', {name: 'Annuler'}).click();
    expect(api.prospecting.scans).toBe(0);

    await card.getByRole('button', {name: 'Qualifier les sites connus'}).click();
    await card.getByRole('button', {name: 'Lancer la qualification'}).click();
    await expect(card.getByText(/Qualification en attente/)).toBeVisible();
    await expect(card.getByRole('button', {name: 'Qualifier les sites connus'})).toBeDisabled();
    expect(api.prospecting.runs[0]?.type).toBe('qualification');

    const before = api.prospecting.listQueries.length;
    api.prospecting.runs = [{type: 'qualification', status: 'done'}];
    await expect(card.getByText(/Dernière qualification/)).toBeVisible({timeout: 10_000});
    await expect.poll(() => api.prospecting.listQueries.length).toBeGreaterThan(before);
  });

  test('un échec est affiché en clair', async ({page}) => {
    await open(page, '/companies', {
      companies: [makeCompany(1)],
      runs: [{type: 'qualification', status: 'failed', error: 'Aucune entreprise n’a pu être traitée.'}]
    });

    await expect(page.getByText('Aucune entreprise n’a pu être traitée.')).toBeVisible();
  });
});

test.describe('découverte du site', () => {
  const candidate = {
    url: 'https://exemple.example/',
    title: 'Exemple 1',
    confidence: 'high',
    reasons: ['domain_exact', 'commune']
  };

  test('on cherche, on choisit, puis on analyse, sans perdre les notes en cours', async ({page}) => {
    const api = await open(page, '/companies/1', {companies: [makeCompany(1)], candidates: [candidate]});

    await page.getByLabel('Notes').fill('brouillon de note');
    await page.getByRole('button', {name: 'Rechercher le site'}).click();
    await expect(page.getByText('Confiance forte — domaine identique au nom, commune citée')).toBeVisible();
    expect(api.prospecting.patches).toHaveLength(0);

    await page.getByRole('button', {name: 'Enregistrer ce site'}).click();
    await expect(page.getByRole('button', {name: 'Site enregistré'})).toBeDisabled();
    await expect(page.getByLabel('Site web')).toHaveValue(candidate.url);
    await expect(page.getByLabel('Notes')).toHaveValue('brouillon de note');
    expect(api.prospecting.patches).toEqual([{website: candidate.url}]);

    await page.getByRole('button', {name: 'Analyser le site'}).click();
    await expect(page.getByText('Score : 8 sur 10')).toBeVisible();
  });

  test('une recherche en panne laisse la saisie manuelle', async ({page}) => {
    await open(page, '/companies/1', {companies: [makeCompany(1)], candidates: null});

    await page.getByRole('button', {name: 'Rechercher le site'}).click();
    await expect(page.getByText('SearXNG injoignable ou réponse illisible.')).toBeVisible();
    await expect(page.getByLabel('Site web')).toBeEditable();
  });
});
