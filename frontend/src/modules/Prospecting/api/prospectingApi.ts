import {symfonyClient} from '@/api/symfonyClient.ts';
import {
  companyFiltersToParams,
  type CompaniesPage,
  type CompanyDetail,
  type CompanyFilters,
  type CompanyPatch,
  type ProspectingRun,
  type ProspectingStatus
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

export function startScan(token: string | null): Promise<{run: ProspectingRun; message: string}> {
  return symfonyClient.fetch('/prospecting/runs', token, {method: 'POST', body: JSON.stringify({type: 'scan'})});
}
