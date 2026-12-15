import {useMutation, useQuery, useQueryClient} from '@tanstack/react-query';
import {useAuth} from '@/auth/useAuth.ts';
import {listOfficers} from '@/modules/Prospecting/api/contactsApi.ts';
import type {CompanyDetail} from '@/modules/Prospecting/domain/company.ts';
import type {ContactsResult} from '@/modules/Prospecting/domain/contact.ts';
import {companyKey} from '@/modules/Prospecting/hooks/useProspecting.ts';

/** Toute écriture renvoie la liste à jour : elle remplace celle de la fiche, sans nouvelle requête. */
export function useContactAction<T>(
  companyId: number,
  action: (token: string | null, input: T) => Promise<ContactsResult>
) {
  const {token} = useAuth();
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (input: T) => action(token, input),
    onSuccess: (result) => {
      queryClient.setQueryData<{company: CompanyDetail}>(companyKey(companyId), (data) =>
        data ? {company: {...data.company, contacts: result.contacts}} : data
      );

      return queryClient.invalidateQueries({queryKey: ['prospecting', 'officers', companyId]});
    }
  });
}

/** Interroge le registre seulement à la demande (`requested`). */
export function useOfficers(companyId: number, requested: boolean) {
  const {token} = useAuth();

  return useQuery({
    queryKey: ['prospecting', 'officers', companyId],
    queryFn: () => listOfficers(token, companyId),
    enabled: requested && token !== null,
    retry: false
  });
}
