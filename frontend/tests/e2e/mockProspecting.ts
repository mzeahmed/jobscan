import type {Route} from '@playwright/test';

/** Établissements et tâches simulés : mêmes champs que l'API `/api/v1/prospecting`. */
export interface MockCompany {
  id: number;
  name: string;
  commune: string | null;
  website: string | null;
  notes: string | null;
  status: string;
  contacts: MockContact[];
  score?: number | null;
  travel?: {minutes: number; km: number; precise: boolean} | null;
}

export interface MockContact {
  id: number;
  first_name: string | null;
  last_name: string | null;
  role: string | null;
  email: string | null;
  linkedin_url: string | null;
  source?: string;
}

export interface MockOutreach {
  id: number;
  companyId: number;
  role: string;
  contactId: number | null;
  subject: string;
  body: string;
  status: 'draft' | 'applied' | 'interview';
  followUpAt?: string | null;
  followUps?: number;
}

export interface MockRun {
  type?: 'scan' | 'distances' | 'qualification';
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
  /** Corps reçus par l'ajout de contact. */
  contactPosts: unknown[];
  officerCalls: number;
  oppositions: number;
  /** Sites proposés par la recherche simulée ; `null` : moteur en panne. */
  candidates?: {url: string; title: string; confidence: string; reasons: string[]}[] | null;
  searches?: unknown[];
  outreach: MockOutreach[];
  /** Corps reçus par les écritures sur les démarches. */
  outreachWrites: unknown[];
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
  contacts: [],
  ...overrides
});

const success = (data: Record<string, unknown>) => ({code: 'success', success: true, data: {message: 'OK', ...data}});

const failure = (message: string, errors?: Record<string, string>) => ({
  code: 'unprocessable',
  success: false,
  data: {message, ...(errors ? {errors} : {})}
});

const presentContact = (contact: MockContact) => ({
  ...contact,
  email_quality: contact.email?.startsWith('contact@') ? {level: 'warn', note: 'adresse générique'} : null,
  source: contact.source === 'recherche_entreprises' ? 'Recherche d’Entreprises' : 'Saisi par vous',
  collected_at: '2026-11-20T10:00:00+00:00'
});

const LABELS = {draft: 'Brouillon', applied: 'Postulé', interview: 'Entretien'} as const;

function presentOutreach(mock: ProspectingMock, item: MockOutreach) {
  const company = mock.companies.find((candidate) => candidate.id === item.companyId)!;
  const contact = company.contacts.find((candidate) => candidate.id === item.contactId);
  const quality = contact ? presentContact(contact).email_quality : null;

  return {
    id: item.id,
    company: {id: company.id, name: company.name},
    recipient: contact?.email ?? null,
    target_role: item.role,
    status: {value: item.status, label: LABELS[item.status]},
    sent_at: item.status === 'draft' ? null : '2026-11-20T10:00:00+00:00',
    updated_at: `${item.status}-${item.subject}`,
    follow_up_at: item.followUpAt ?? null,
    follow_up_due: (item.followUpAt ?? '9999') <= '2026-11-20',
    follow_up: {
      count: item.followUps ?? 0,
      max: 2,
      blocked_reason: item.status === 'applied' ? null : 'Une réponse est enregistrée, ou la démarche est terminée.',
      proposed: item.status === 'applied' ? '2026-11-25' : null,
      message: item.status === 'applied' ? {subject: 'Relance — Développeur', body: 'Je reviens vers vous.'} : null
    },
    contact_id: item.contactId,
    email: contact?.email ?? null,
    email_quality: quality,
    subject: item.subject,
    body: item.body,
    hook: null,
    editable: item.status === 'draft',
    channel: null,
    cv: null,
    notes: null,
    allowed_transitions: item.status === 'applied' ? [{value: 'interview', label: 'Entretien'}] : [],
    history: [{to: {value: item.status, label: LABELS[item.status]}, at: '2026-11-20T10:00:00+00:00', note: null}],
    options: {
      channels: [{value: 'email', label: 'Email'}],
      cv_versions: [],
      contacts: company.contacts.map((candidate) => ({id: candidate.id, label: candidate.email ?? 'Contact'}))
    }
  };
}

function present(mock: ProspectingMock, company: MockCompany) {
  return {
    ...company,
    score: company.score ?? null,
    travel: company.travel ?? null,
    qualification:
      company.score === undefined || company.score === null
        ? null
        : {
            score: company.score,
            signals: [{label: 'Produit logiciel ou plateforme', weight: 4, evidence: 'Notre SaaS…'}],
            unknown: ['Équipe logicielle ou technique'],
            pages: 2,
            at: '2026-11-20T10:00:00+00:00'
          },
    contacts: company.contacts.map(presentContact),
    outreach: mock.outreach.filter((item) => item.companyId === company.id).map((item) => presentOutreach(mock, item)),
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
    sole_trader: false,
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
      const {type} = route.request().postDataJSON() as {type: 'scan' | 'distances' | 'qualification'};
      mock.scans++;
      mock.runs = [{type, status: 'queued'}];

      return json(202, success({run: mock.runs[0]}));
    }

    const items = mock.runs.map((run, index) => ({
      id: index + 1,
      type: run.type ?? 'scan',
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

  if (path === '/prospecting/companies' && method === 'GET') {
    mock.listQueries.push(url.searchParams.toString());
    const q = (url.searchParams.get('q') ?? '').toLowerCase();
    const items = mock.companies.filter((company) => company.name.toLowerCase().includes(q));

    return json(
      200,
      success({
        items: items.map((item) => present(mock, item)),
        pagination: {page: 1, per_page: 25, total: items.length, total_pages: 1},
        communes: ['Marseille'],
        naf_codes: ['62.01Z']
      })
    );
  }

  if (path === '/prospecting/registry') {
    mock.outreachWrites.push({registry: url.searchParams.get('q')});

    return json(
      200,
      success({
        items: [{siret: '55555555500055', name: 'GAMMA', commune: 'Aix', activity: '62.01Z', company_id: null}]
      })
    );
  }

  if (path === '/prospecting/companies' && method === 'POST') {
    mock.companies.push(makeCompany(9, {name: 'GAMMA'}));

    return json(201, success({id: 9, message: 'Entreprise ajoutée.'}));
  }

  const discovery = /^\/prospecting\/companies\/(\d+)\/website-candidates$/.exec(path);

  if (discovery) {
    (mock.searches ??= []).push(route.request().postDataJSON());

    return mock.candidates === null
      ? json(502, failure('SearXNG injoignable ou réponse illisible.'))
      : json(200, success({query: '"Exemple 1" Marseille', candidates: mock.candidates ?? []}));
  }

  const qualification = /^\/prospecting\/companies\/(\d+)\/qualification$/.exec(path);

  if (qualification) {
    const target = mock.companies.find((candidate) => candidate.id === Number(qualification[1]))!;
    target.score = 8;

    return json(200, success({company: present(mock, target), message: '2 page(s) lue(s).'}));
  }

  if (path === '/prospecting/outreach') {
    return json(200, success({items: mock.outreach.map((item) => presentOutreach(mock, item))}));
  }

  const creation = /^\/prospecting\/companies\/(\d+)\/(outreach|hook)$/.exec(path);

  if (creation) {
    const input = route.request().postDataJSON() as {role: string; contact_id: number | null; hook: string | null};
    mock.outreachWrites.push(input);

    if (creation[2] === 'hook') {
      return json(200, success({hook: 'Votre activité rejoint mon travail.', message: 'Proposée puis contrôlée.'}));
    }

    const item: MockOutreach = {
      id: mock.outreach.length + 1,
      companyId: Number(creation[1]),
      role: input.role,
      contactId: input.contact_id,
      subject: `Candidature ${input.role}`,
      body: `Madame, Monsieur,\n\n${input.hook ?? ''}`,
      status: 'draft'
    };
    mock.outreach.push(item);

    return json(201, success({outreach: presentOutreach(mock, item), message: 'Brouillon créé.'}));
  }

  const outreachRoute = /^\/prospecting\/outreach\/(\d+)(\/status|\/follow-up)?$/.exec(path);

  if (outreachRoute) {
    const item = mock.outreach.find((candidate) => candidate.id === Number(outreachRoute[1]));

    if (!item) {
      return json(404, failure('Démarche introuvable.'));
    }

    if (method === 'DELETE') {
      mock.outreach = mock.outreach.filter((candidate) => candidate !== item);

      return json(200, success({message: 'Brouillon effacé.'}));
    }

    if (outreachRoute[2] === '/follow-up') {
      const input = route.request().postDataJSON() as {action: string; at?: string};
      mock.outreachWrites.push(input);
      item.followUpAt = input.action === 'plan' ? input.at : null;
      item.followUps = (item.followUps ?? 0) + (input.action === 'done' ? 1 : 0);

      return json(200, success({outreach: presentOutreach(mock, item), message: 'Relance enregistrée.'}));
    }

    if (method !== 'GET') {
      const input = route.request().postDataJSON() as Partial<MockOutreach>;
      mock.outreachWrites.push(input);
      Object.assign(item, input);
    }

    return json(200, success({outreach: presentOutreach(mock, item), message: 'Démarche enregistrée.'}));
  }

  const contactRoute = /^\/prospecting\/companies\/(\d+)\/(contacts|officers)(?:\/(\d+))?(\/opposition)?$/.exec(path);

  if (contactRoute) {
    const [, companyId, kind, contactId, opposition] = contactRoute;
    const owner = mock.companies.find((candidate) => candidate.id === Number(companyId));

    if (!owner) {
      return json(404, failure('Entreprise introuvable.'));
    }

    if (kind === 'officers') {
      mock.officerCalls++;
      const added = owner.contacts.some((contact) => contact.last_name === 'Dupont');

      return json(
        200,
        success({items: [{first_name: 'Camille', last_name: 'Dupont', role: 'Président', already_added: added}]})
      );
    }

    const list = () => owner.contacts.map(presentContact);

    if (method === 'POST' && !contactId) {
      const input = route.request().postDataJSON() as MockContact;
      mock.contactPosts.push(input);

      if (input.email === 'opposee@exemple.fr') {
        return json(422, failure('Saisie refusée.', {email: 'Cette personne s’est opposée.'}));
      }

      owner.contacts.push({...input, id: owner.contacts.length + 1});

      return json(201, success({contacts: list(), message: 'Contact ajouté.'}));
    }

    if (opposition) {
      mock.oppositions++;
    }

    if (opposition || method === 'DELETE') {
      owner.contacts = owner.contacts.filter((contact) => contact.id !== Number(contactId));
    } else {
      const patch = route.request().postDataJSON() as Partial<MockContact>;
      owner.contacts = owner.contacts.map((contact) =>
        contact.id === Number(contactId) ? {...contact, ...patch} : contact
      );
    }

    return json(200, success({contacts: list(), message: 'Enregistré.'}));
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

    return json(200, {...success({company: present(mock, company), message: 'Fiche enregistrée.'})});
  }

  return json(200, success({company: present(mock, company)}));
}
