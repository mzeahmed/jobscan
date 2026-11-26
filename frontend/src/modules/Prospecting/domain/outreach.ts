import type {Choice} from '@/modules/Prospecting/domain/company.ts';

export interface OutreachSummary {
  id: number;
  company: {id: number; name: string};
  recipient: string | null;
  target_role: string;
  status: Choice;
  sent_at: string | null;
  updated_at: string;
  follow_up_at: string | null;
  follow_up_due: boolean;
}

export type FollowUpAction = {action: 'plan'; at: string} | {action: 'cancel'} | {action: 'done'};

export interface FollowUpRules {
  count: number;
  max: number;
  blocked_reason: string | null;
  /** Date suggérée : elle n'est planifiée que si vous la validez. */
  proposed: string | null;
  message: {subject: string; body: string} | null;
}

export interface Outreach extends OutreachSummary {
  contact_id: number | null;
  email: string | null;
  email_quality: {level: 'ok' | 'warn' | 'bad'; note: string | null} | null;
  subject: string;
  body: string;
  hook: string | null;
  editable: boolean;
  channel: string | null;
  cv: {id: string; label: string} | null;
  notes: string | null;
  allowed_transitions: Choice[];
  follow_up: FollowUpRules;
  history: {to: Choice; at: string; note: string | null}[];
  options: {channels: Choice[]; cv_versions: {id: string; label: string}[]; contacts: {id: number; label: string}[]};
}

export interface OutreachPatch {
  role?: string;
  contact_id?: number | null;
  subject?: string;
  body?: string;
  regenerate?: boolean;
  channel?: string | null;
  cv?: string | null;
  notes?: string | null;
}

export interface OutreachResult {
  outreach: Outreach;
  message?: string;
}

/**
 * Lien `mailto:` vers votre messagerie. Il ne joint rien et certaines messageries tronquent un long message : la copie
 * reste le moyen fiable.
 */
export function mailtoLink(email: string, subject: string, body: string): string {
  const address = encodeURIComponent(email).replace('%40', '@');
  const text = body.replace(/\r?\n/g, '\r\n');

  return `mailto:${address}?subject=${encodeURIComponent(subject)}&body=${encodeURIComponent(text)}`;
}
