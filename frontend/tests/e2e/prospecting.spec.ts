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
    await page.getByRole('button', {name: 'Enregistrer'}).click();

    await expect(page.getByText('Fiche enregistrée.')).toBeVisible();
    expect(api.prospecting.patches[0]).toEqual({status: 'ready', website: null, notes: 'À rappeler'});

    await page.getByLabel('Site web').fill('ftp://exemple.test');
    await page.getByRole('button', {name: 'Enregistrer'}).click();

    await expect(page.getByText('Adresse http(s) attendue.')).toBeVisible();
    await expect(page.getByLabel('Site web')).toHaveValue('ftp://exemple.test');
  });
});
