import {symfonyClient} from '@/api/symfonyClient.ts';
import {
  companyFiltersToParams,
  type CompaniesPage,
  type CompanyDetail,
  type CompanyFilters,
  type CompanyPatch,
  type ProspectingRun,
  type ProspectingStatus,
  type RegistryItem,
  type WebsiteCandidate
} from '@/modules/Prospecting/domain/company.ts';

export function getProspectingStatus(token: string | null, signal?: AbortSignal): Promise<ProspectingStatus> {
  return symfonyClient.fetch('/prospecting', token, {signal});
}

export function listCompanies(
  token: string | null,
  filters: CompanyFilters,
  signal?: AbortSignal
): Promise<CompaniesPage> {
  return symfonyClient.fetch('/prospecting/companies', token, {
    query: Object.fromEntries(companyFiltersToParams(filters)),
    signal
  });
}

export function getCompany(token: string | null, id: number, signal?: AbortSignal): Promise<{company: CompanyDetail}> {
  return symfonyClient.fetch(`/prospecting/companies/${id}`, token, {signal});
}

export function updateCompany(
  token: string | null,
  id: number,
  patch: CompanyPatch
): Promise<{company: CompanyDetail; message: string}> {
  return symfonyClient.fetch(`/prospecting/companies/${id}`, token, {method: 'PATCH', body: JSON.stringify(patch)});
}

export function listRuns(token: string | null, signal?: AbortSignal): Promise<{items: ProspectingRun[]}> {
  return symfonyClient.fetch('/prospecting/runs', token, {signal});
}

export function startTask(
  token: string | null,
  type: ProspectingRun['type']
): Promise<{run: ProspectingRun; message: string}> {
  return symfonyClient.fetch('/prospecting/runs', token, {method: 'POST', body: JSON.stringify({type})});
}

export function findWebsites(
  token: string | null,
  id: number,
  confirmPersonalName: boolean
): Promise<{query: string; candidates: WebsiteCandidate[]}> {
  return symfonyClient.fetch(`/prospecting/companies/${id}/website-candidates`, token, {
    method: 'POST',
    body: JSON.stringify({confirm_personal_name: confirmPersonalName})
  });
}

export function searchRegistry(token: string | null, query: string): Promise<{items: RegistryItem[]}> {
  return symfonyClient.fetch('/prospecting/registry', token, {query: {q: query}});
}

export function addCompany(token: string | null, siret: string): Promise<{id: number; message: string}> {
  return symfonyClient.fetch('/prospecting/companies', token, {method: 'POST', body: JSON.stringify({siret})});
}

export function qualifyCompany(token: string | null, id: number): Promise<{company: CompanyDetail; message: string}> {
  return symfonyClient.fetch(`/prospecting/companies/${id}/qualification`, token, {method: 'POST'});
}
