import type {Route} from '@playwright/test';

/** Établissements et tâches simulés : mêmes champs que l'API `/api/v1/prospecting`. */
export interface MockCompany {
  id: number;
  name: string;
  commune: string | null;
  website: string | null;
  notes: string | null;
  status: string;
}

export interface MockRun {
  status: 'queued' | 'running' | 'done' | 'failed';
  error?: string | null;
}

export interface ProspectingMock {
  enabled: boolean;
  sireneKey: boolean;
  companies: MockCompany[];
  runs: MockRun[];
  listQueries: string[];
  patches: unknown[];
  scans: number;
}

const STATUSES: Record<string, string> = {
  to_contact: 'À étudier',
  ready: 'À contacter',
  out_of_scope: 'Hors périmètre'
};

export const makeCompany = (id: number, overrides: Partial<MockCompany> = {}): MockCompany => ({
  id,
  name: `Exemple ${id}`,
  commune: 'Marseille',
  website: null,
  notes: null,
  status: 'to_contact',
  ...overrides
});

const success = (data: Record<string, unknown>) => ({code: 'success', success: true, data: {message: 'OK', ...data}});

const failure = (message: string, errors?: Record<string, string>) => ({
  code: 'unprocessable',
  success: false,
  data: {message, ...(errors ? {errors} : {})}
});

function present(company: MockCompany) {
  return {
    ...company,
    siret: '12345678900012',
    siren: '123456789',
    naf_code: '62.01Z',
    naf_label: 'Programmation informatique',
    employee_range: null,
    nature: {value: 'company', label: 'Entreprise'},
    status: {value: company.status, label: STATUSES[company.status]},
    address: '10 RUE DE LA REPUBLIQUE',
    postal_code: '13001',
    legal_category: '5710',
    headquarters: true,
    founded_at: null,
    created_at: '2026-11-20T10:00:00+00:00',
    updated_at: `2026-11-20T10:00:00+00:00-${company.status}-${company.website}-${company.notes}`,
    statuses: Object.entries(STATUSES).map(([value, label]) => ({value, label}))
  };
}

export async function handleProspecting(
  mock: ProspectingMock,
  route: Route,
  method: string,
  path: string,
  url: URL
): Promise<boolean> {
  if (!path.startsWith('/prospecting')) {
    return false;
  }

  const json = async (status: number, body: unknown) => {
    await route.fulfill({status, json: body});

    return true;
  };

  if (path === '/prospecting') {
    return json(
      200,
      success({
        enabled: mock.enabled,
        sirene_key: mock.sireneKey,
        settings_error: null,
        search: {point_reference: 'Marseille', radius_km: 20, departments: ['13']}
      })
    );
  }

  if (path === '/prospecting/runs') {
    if (method === 'POST') {
      mock.scans++;
      mock.runs = [{status: 'queued'}];

      return json(202, success({run: mock.runs[0]}));
    }

    const items = mock.runs.map((run, index) => ({
      id: index + 1,
      type: 'scan',
      status: run.status,
      processed: 1,
      total: 2,
      result: {added: 3, communes: 4, rejected_queries: 0},
      error: run.error ?? null,
      created_at: '2026-11-20T10:00:00+00:00',
      finished_at: '2026-11-20T10:05:00+00:00'
    }));

    return json(200, success({items}));
  }

  if (path === '/prospecting/companies') {
    mock.listQueries.push(url.searchParams.toString());
    const q = (url.searchParams.get('q') ?? '').toLowerCase();
    const items = mock.companies.filter((company) => company.name.toLowerCase().includes(q));

    return json(
      200,
      success({
        items: items.map(present),
        pagination: {page: 1, per_page: 25, total: items.length, total_pages: 1},
        communes: ['Marseille'],
        naf_codes: ['62.01Z']
      })
    );
  }

  const company = mock.companies.find((candidate) => path === `/prospecting/companies/${candidate.id}`);

  if (!company) {
    return json(404, failure('Entreprise introuvable.'));
  }

  if (method === 'PATCH') {
    const patch = route.request().postDataJSON() as Partial<MockCompany>;
    mock.patches.push(patch);

    if (patch.website?.startsWith('ftp:')) {
      return json(422, failure('Un ou plusieurs champs sont invalides.', {website: 'Adresse http(s) attendue.'}));
    }

    Object.assign(company, patch);

    return json(200, {...success({company: present(company), message: 'Fiche enregistrée.'})});
  }

  return json(200, success({company: present(company)}));
}
