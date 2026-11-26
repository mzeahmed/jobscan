import {symfonyClient} from '@/api/symfonyClient.ts';
import type {ContactInput, ContactsResult, Officer} from '@/modules/Prospecting/domain/contact.ts';

const base = (companyId: number) => `/prospecting/companies/${companyId}`;

export function addContact(token: string | null, companyId: number, input: ContactInput): Promise<ContactsResult> {
  return symfonyClient.fetch(`${base(companyId)}/contacts`, token, {method: 'POST', body: JSON.stringify(input)});
}

export function updateContact(
  token: string | null,
  companyId: number,
  contactId: number,
  input: ContactInput
): Promise<ContactsResult> {
  return symfonyClient.fetch(`${base(companyId)}/contacts/${contactId}`, token, {
    method: 'PATCH',
    body: JSON.stringify(input)
  });
}

export function deleteContact(token: string | null, companyId: number, contactId: number): Promise<ContactsResult> {
  return symfonyClient.fetch(`${base(companyId)}/contacts/${contactId}`, token, {method: 'DELETE'});
}

export function opposeContact(token: string | null, companyId: number, contactId: number): Promise<ContactsResult> {
  return symfonyClient.fetch(`${base(companyId)}/contacts/${contactId}/opposition`, token, {method: 'POST'});
}

export function listOfficers(token: string | null, companyId: number): Promise<{items: Officer[]}> {
  return symfonyClient.fetch(`${base(companyId)}/officers`, token);
}
