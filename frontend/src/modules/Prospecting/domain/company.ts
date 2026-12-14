import type {Pagination} from '@/modules/Jobs/domain/job.ts';
import type {Contact} from '@/modules/Prospecting/domain/contact.ts';
import type {OutreachSummary} from '@/modules/Prospecting/domain/outreach.ts';

export interface Choice {
  value: string;
  label: string;
}

export const natureValues = ['company', 'town_hall', 'association'] as const;
export const statusValues = ['to_contact', 'ready', 'out_of_scope'] as const;
/** Effectif minimal, ou `unknown` : mêmes valeurs que le paramètre `employees` de l'API. */
export const employeeValues = ['3', '10', '50', '250', 'unknown'] as const;
export const minuteValues = ['15', '30', '45', '60'] as const;
const sortValues = ['name', 'recent', 'score', 'distance'] as const;

/** Trajet en voiture depuis le départ actuel. `precise` faux : seul le centre de la commune est connu. */
export interface Travel {
  minutes: number;
  km: number;
  precise: boolean;
}

/** Établissement tel que l'API le publie (`docs/technical/PROSPECTION.md`). Une valeur inconnue est `null`. */
export interface CompanySummary {
  id: number;
  name: string;
  siret: string;
  commune: string | null;
  naf_code: string | null;
  naf_label: string | null;
  employee_range: string | null;
  nature: Choice;
  status: Choice;
  /** Score 0–10 d'après le site ; `null` : jamais évaluée (ce n'est pas un zéro). */
  score: number | null;
  travel: Travel | null;
}

export interface Qualification {
  score: number;
  signals: {label: string; weight: number; evidence: string}[];
  unknown: string[];
  pages: number;
  at: string;
}

/** Site **possible** : rien ne prouve qu’il appartient à l’entreprise. */
export interface WebsiteCandidate {
  url: string;
  title: string;
  confidence: 'high' | 'medium' | 'low';
  reasons: string[];
}

export interface RegistryItem {
  siret: string;
  name: string;
  commune: string | null;
  activity: string | null;
  company_id: number | null;
}

export interface CompanyDetail extends CompanySummary {
  siren: string;
  address: string | null;
  postal_code: string | null;
  legal_category: string | null;
  /** Entrepreneur individuel : la dénomination est le nom d’une personne. */
  sole_trader: boolean;
  headquarters: boolean;
  founded_at: string | null;
  website: string | null;
  notes: string | null;
  created_at: string;
  updated_at: string;
  statuses: Choice[];
  qualification: Qualification | null;
  contacts: Contact[];
  outreach: OutreachSummary[];
}

export interface CompaniesPage {
  items: CompanySummary[];
  pagination: Pagination;
  communes: string[];
  naf_codes: string[];
}

export interface CompanyPatch {
  status?: string;
  website?: string | null;
  notes?: string | null;
}

export interface ProspectingStatus {
  enabled: boolean;
  sirene_key: boolean;
  settings_error: string | null;
  search: {point_reference: string; radius_km: number; departments: string[]} | null;
}

export interface ProspectingRun {
  id: number;
  type: 'scan' | 'distances' | 'qualification';
  status: 'queued' | 'running' | 'done' | 'failed';
  processed: number;
  total: number | null;
  result: {
    added?: number;
    communes?: number;
    rejected_queries?: number;
    located?: number;
    unknown?: number;
    targets?: number;
    evaluated?: number;
    unreadable?: number;
    skipped?: number;
    errors?: number;
  } | null;
  error: string | null;
  created_at: string;
  finished_at: string | null;
}

export const isActive = (run: ProspectingRun | undefined): boolean =>
  run?.status === 'queued' || run?.status === 'running';

export interface CompanyFilters {
  q: string;
  commune: string;
  naf: string;
  nature: string;
  status: string;
  employees: string;
  max_minutes: string;
  sort: 'name' | 'recent' | 'score' | 'distance';
  page: number;
}

export const defaultCompanyFilters: CompanyFilters = {
  q: '',
  commune: '',
  naf: '',
  nature: '',
  status: '',
  employees: '',
  max_minutes: '',
  sort: 'name',
  page: 1
};

const oneOf = (value: string, allowed: readonly string[]): string => (allowed.includes(value) ? value : '');

/** L'adresse est relue sans jamais échouer : une valeur absurde retombe sur le défaut. */
export function parseCompanyFilters(params: URLSearchParams): CompanyFilters {
  const text = (name: string) => (params.get(name) ?? '').trim().slice(0, 100);
  const page = Number(params.get('page') ?? '1');

  return {
    q: text('q'),
    commune: text('commune'),
    naf: text('naf'),
    nature: oneOf(text('nature'), natureValues),
    status: oneOf(text('status'), statusValues),
    employees: oneOf(text('employees'), employeeValues),
    max_minutes: oneOf(text('max_minutes'), minuteValues),
    sort: sortValues.find((value) => value === text('sort')) ?? 'name',
    page: Number.isInteger(page) && page >= 1 && page <= 100000 ? page : 1
  };
}

export function companyFiltersToParams(filters: CompanyFilters): URLSearchParams {
  const params = new URLSearchParams();

  for (const name of ['q', 'commune', 'naf', 'nature', 'status', 'employees', 'max_minutes'] as const) {
    if (filters[name] !== '') {
      params.set(name, filters[name]);
    }
  }

  if (filters.sort !== 'name') {
    params.set('sort', filters.sort);
  }

  if (filters.page > 1) {
    params.set('page', String(filters.page));
  }

  return params;
}
