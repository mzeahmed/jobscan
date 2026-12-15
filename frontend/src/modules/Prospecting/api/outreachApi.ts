import {symfonyClient} from '@/api/symfonyClient.ts';
import type {
  FollowUpAction,
  OutreachPatch,
  OutreachResult,
  OutreachSummary
} from '@/modules/Prospecting/domain/outreach.ts';

const post = (body: unknown) => ({method: 'POST', body: JSON.stringify(body)});

export function listOutreach(token: string | null, signal?: AbortSignal): Promise<{items: OutreachSummary[]}> {
  return symfonyClient.fetch('/prospecting/outreach', token, {signal});
}

export function getOutreach(token: string | null, id: number, signal?: AbortSignal): Promise<OutreachResult> {
  return symfonyClient.fetch(`/prospecting/outreach/${id}`, token, {signal});
}

export function createOutreach(
  token: string | null,
  companyId: number,
  input: {role: string; contact_id: number | null; hook: string | null}
): Promise<OutreachResult> {
  return symfonyClient.fetch(`/prospecting/companies/${companyId}/outreach`, token, post(input));
}

export function suggestHook(
  token: string | null,
  companyId: number,
  role: string
): Promise<{hook: string | null; message: string}> {
  return symfonyClient.fetch(`/prospecting/companies/${companyId}/hook`, token, post({role}));
}

export function updateOutreach(token: string | null, id: number, patch: OutreachPatch): Promise<OutreachResult> {
  return symfonyClient.fetch(`/prospecting/outreach/${id}`, token, {method: 'PATCH', body: JSON.stringify(patch)});
}

export function changeOutreachStatus(
  token: string | null,
  id: number,
  change: {status: string; at?: string; note?: string}
): Promise<OutreachResult> {
  return symfonyClient.fetch(`/prospecting/outreach/${id}/status`, token, post(change));
}

export function followUp(token: string | null, id: number, action: FollowUpAction): Promise<OutreachResult> {
  return symfonyClient.fetch(`/prospecting/outreach/${id}/follow-up`, token, post(action));
}

export function deleteOutreach(token: string | null, id: number): Promise<{message: string}> {
  return symfonyClient.fetch(`/prospecting/outreach/${id}`, token, {method: 'DELETE'});
}
