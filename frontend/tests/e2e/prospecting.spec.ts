import {expect, type Page, test} from '@playwright/test';
import {mockApi} from './mockApi.ts';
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

    await page.getByLabel('Nom').fill('alp');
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
