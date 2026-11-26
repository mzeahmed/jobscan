/** Contact tel que l'API le publie. La qualité de l'adresse est calculée par le serveur, jamais par le front. */
export interface Contact {
  id: number;
  first_name: string | null;
  last_name: string | null;
  role: string | null;
  email: string | null;
  linkedin_url: string | null;
  email_quality: {level: 'ok' | 'warn' | 'bad'; note: string | null} | null;
  source: string;
  collected_at: string;
}

export interface ContactInput {
  first_name?: string | null;
  last_name?: string | null;
  role?: string | null;
  email?: string | null;
  linkedin_url?: string | null;
  source?: 'manual' | 'recherche_entreprises';
}

export interface ContactsResult {
  contacts: Contact[];
  message: string;
}

export interface Officer {
  first_name: string;
  last_name: string;
  role: string | null;
  already_added: boolean;
}
